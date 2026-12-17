<?php

namespace Tests\Feature;

use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftHandover;
use App\Models\FactoryShiftLog;
use App\Models\FactoryShiftPlan;
use App\Models\User;
use App\Models\WorkShift;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapSixFactoryOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_mandor_and_operator_end_to_end_shift_production_monitoring_and_csv_recap(): void
    {
        $mandor = User::query()->where('email', 'mandor@nusantara.id')->firstOrFail();
        $operator = User::query()->where('email', 'operator@nusantara.id')->firstOrFail();
        $shift = WorkShift::query()->where('tenant_id', $mandor->tenant_id)->firstOrFail();

        // Operator cannot create shift plan (Mandor only)
        $this->actingAs($operator)
            ->post(route('factory.plans.store'), [
                'plan_date' => now()->toDateString(),
                'work_shift_id' => $shift->id,
                'line_area' => 'Line B — Packing',
                'sop_title' => 'SOP Packing',
                'work_instructions' => 'Cek segel.',
                'target_output' => 500,
                'output_unit' => 'Box',
            ])
            ->assertForbidden();

        // Operator is kept away from office Kanban/Gantt project workspace
        $this->actingAs($operator)
            ->get(route('projects.index'))
            ->assertRedirect(route('ess.dashboard'));

        // Mandor creates Shift Plan with material/machine & safety notes
        $this->actingAs($mandor)
            ->post(route('factory.plans.store'), [
                'plan_date' => now()->toDateString(),
                'work_shift_id' => $shift->id,
                'line_area' => 'Line C — Assembly',
                'assigned_operator_ids' => [$operator->id],
                'sop_title' => 'SOP Assembly Modul Motor',
                'work_instructions' => '1. Kalibrasi torsi\n2. Uji fungsi 5 menit',
                'material_machine_notes' => 'Siapkan 200 baut M8 dan cek pelumas mesin #3.',
                'safety_notes' => 'Wajib sarung tangan anti-statis & earplug.',
                'target_output' => 1000,
                'output_unit' => 'Unit',
            ])
            ->assertRedirect();

        $plan = FactoryShiftPlan::query()->where('line_area', 'Line C — Assembly')->firstOrFail();
        $this->assertStringContainsString('baut M8', (string) $plan->material_machine_notes);
        $this->assertStringContainsString('earplug', (string) $plan->safety_notes);

        // Operator records actual output, reject, QC status, downtime & notes
        $this->actingAs($operator)
            ->post(route('factory.logs.store'), [
                'factory_shift_plan_id' => $plan->id,
                'actual_output' => 940,
                'reject_output' => 12,
                'quality_status' => 'Lulus QC',
                'downtime_minutes' => 25,
                'downtime_reason' => 'Ganti roll label conveyor',
                'operator_notes' => 'Mesin berjalan stabil setelah pergantian roll.',
                'checks' => ['Kalibrasi & kesiapan mesin sebelum jalan', 'Penggunaan APD & kepatuhan K3 lengkap'],
            ])
            ->assertRedirect();

        $log = FactoryShiftLog::query()->where('factory_shift_plan_id', $plan->id)->latest()->firstOrFail();
        $this->assertSame(940, $log->actual_output);
        $this->assertSame(12, $log->reject_output);
        $this->assertSame(25, $log->downtime_minutes);
        $this->assertSame('Lulus QC', $log->quality_status);

        // Mandor monitors production filtered by line & date, updates status, and exports CSV recap
        $this->actingAs($mandor)
            ->get(route('factory.monitoring', [
                'shift_id' => $shift->id,
                'line_area' => 'Line C — Assembly',
                'from_date' => now()->toDateString(),
                'to_date' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Line C — Assembly')
            ->assertSee('Ganti roll label conveyor');

        $this->actingAs($mandor)
            ->patch(route('factory.plans.status', $plan), ['status' => 'Selesai'])
            ->assertRedirect();
        $this->assertSame('Selesai', $plan->fresh()->status);

        $csvResponse = $this->actingAs($mandor)
            ->get(route('factory.monitoring.export-csv', ['line_area' => 'Line C — Assembly']))
            ->assertOk();
        $csv = $csvResponse->getContent();
        $this->assertStringContainsString('Line C — Assembly', $csv);
        $this->assertStringContainsString('940', $csv);
        $this->assertStringContainsString('12', $csv);
        $this->assertStringContainsString('25', $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'factory.monitoring_exported']);

        // Operator cannot export monitoring CSV
        $this->actingAs($operator)
            ->get(route('factory.monitoring.export-csv'))
            ->assertForbidden();
    }

    public function test_issue_k3_report_with_pic_and_structured_shift_handover(): void
    {
        $mandor = User::query()->where('email', 'mandor@nusantara.id')->firstOrFail();
        $operator = User::query()->where('email', 'operator@nusantara.id')->firstOrFail();
        $shifts = WorkShift::query()->where('tenant_id', $mandor->tenant_id)->orderBy('id')->get();
        $fromShift = $shifts->first();
        $toShift = $shifts->last();

        // Operator submits Machine Damage / K3 report
        $this->actingAs($operator)
            ->post(route('factory.safety.store'), [
                'incident_type' => 'Kerusakan Mesin',
                'severity' => 'Tinggi',
                'location_detail' => 'Mesin Press #2 Line A',
                'description' => 'Sensor pengaman pintu mesin terlambat merespons.',
                'immediate_action' => 'Mesin dihentikan sementara dan diberi tanda bahaya.',
            ])
            ->assertRedirect();

        $incident = FactorySafetyIncident::query()->where('location_detail', 'Mesin Press #2 Line A')->firstOrFail();
        $this->assertSame('Kerusakan Mesin', $incident->incident_type);

        // Mandor assigns PIC and closes issue
        $this->actingAs($mandor)
            ->patch(route('factory.safety.update', $incident), [
                'status' => 'Ditutup',
                'pic_id' => $mandor->id,
                'follow_up_note' => 'Sensor telah diganti tim maintenance dan diuji normal.',
            ])
            ->assertRedirect();

        $incident->refresh();
        $this->assertSame('Ditutup', $incident->status);
        $this->assertSame($mandor->id, $incident->pic_id);
        $this->assertNotNull($incident->resolved_at);

        // Mandor submits structured Shift Handover with machine/quality/safety/operator/supervisor notes
        $this->actingAs($mandor)
            ->post(route('factory.handover.store'), [
                'handover_date' => now()->toDateString(),
                'from_shift_id' => $fromShift->id,
                'to_shift_id' => $toShift->id,
                'completed_summary' => 'Target Line C tercapai 94%.',
                'pending_tasks' => 'Lanjutkan packing batch #14.',
                'unresolved_issues' => 'Pantau suhu motor conveyor #2.',
                'machine_condition' => 'Semua mesin normal kecuali conveyor #2 agak hangat.',
                'quality_issues' => '12 unit reject karena label miring.',
                'safety_issues' => 'Area lantai dekat press sudah dikeringkan.',
                'operator_notes' => 'Roll label cadangan ada di rak B.',
                'supervisor_notes' => 'Prioritaskan batch #14 di jam pertama.',
            ])
            ->assertRedirect();

        $handover = FactoryShiftHandover::query()->where('completed_summary', 'Target Line C tercapai 94%.')->firstOrFail();
        $this->assertStringContainsString('conveyor #2', (string) $handover->machine_condition);
        $this->assertStringContainsString('label miring', (string) $handover->quality_issues);

        // Next shift acknowledges handover
        $this->actingAs($operator)
            ->patch(route('factory.handover.ack', $handover))
            ->assertRedirect();

        $handover->refresh();
        $this->assertSame('Diterima Shift Berikutnya', $handover->status);
        $this->assertSame($operator->id, $handover->received_by);
    }
}
