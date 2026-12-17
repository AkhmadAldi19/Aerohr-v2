<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\EmployeeDocument;
use App\Models\EmployeeFeedback;
use App\Models\FactorySafetyIncident;
use App\Models\PayrollRun;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TahapFourHrisAndAutomationV3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sensitive_document_privacy_lifecycle_org_chart_and_leave_policy(): void
    {
        Storage::fake('local');

        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. HR Manager uploads sensitive contract document for Staff
        $this->actingAs($hrMgr)->post(route('hris.documents.store'), [
            'user_id' => $staff->id,
            'title' => 'Kontrak Kerja PKWTT Nadia',
            'category' => 'Kontrak',
            'expires_at' => now()->addDays(20)->toDateString(),
            'is_sensitive' => 1,
            'file' => UploadedFile::fake()->create('kontrak_nadia.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $doc = EmployeeDocument::where('title', 'Kontrak Kerja PKWTT Nadia')->firstOrFail();

        // Staff (owner of doc) & HR Manager CAN download -> 200 + AuditLog recorded
        $this->actingAs($staff)->get(route('hris.documents.download', $doc))->assertOk();
        $this->actingAs($hrMgr)->get(route('hris.documents.download', $doc))->assertOk();
        $this->assertTrue(AuditLog::where('action', 'document.downloaded')->where('target_label', $doc->title)->exists());

        // HR Staff & Finance are DENIED sensitive HR document -> 403
        $this->actingAs($hrStaff)->get(route('hris.documents.download', $doc))->assertForbidden();
        $this->actingAs($finance)->get(route('hris.documents.download', $doc))->assertForbidden();

        // 2. Lifecycle update & Org Chart
        $this->actingAs($hrMgr)->patch(route('hris.lifecycle.update', $staff), [
            'contract_type' => 'PKWT',
            'contract_end_date' => now()->addDays(15)->toDateString(),
            'onboarding_stage' => 'Probation',
        ])->assertRedirect();
        $this->assertSame('PKWT', $staff->fresh()->contract_type);

        $this->actingAs($hrMgr)->get(route('hris.suite', ['tab' => 'org-chart']))->assertOk()->assertSee('Hendra Wijaya');

        // 3. Leave Policy blocked for HR Staff (403), allowed for HR Manager
        $this->actingAs($hrStaff)->get(route('hris.suite', ['tab' => 'leave-policies']))->assertForbidden();
        $this->actingAs($hrMgr)->post(route('hris.leave-policies.store'), [
            'name' => 'Cuti Melahirkan',
            'annual_quota' => 90,
            'accrual_type' => 'Tahunan',
            'requires_attachment' => 1,
            'approval_flow' => 'Manager L1 -> HR Final',
        ])->assertRedirect();
        $this->assertDatabaseHas('leave_policies', ['name' => 'Cuti Melahirkan', 'annual_quota' => 90]);
    }

    public function test_payroll_reconciliation_factory_safety_and_anonymous_feedback(): void
    {
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // 1. Payroll Control Reconciliation + Audit Log
        $this->actingAs($finance)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();
        $run = PayrollRun::where('period', '2026-12')->firstOrFail();

        $this->actingAs($finance)
            ->getJson(route('app.payroll.reconcile', $run))
            ->assertOk()
            ->assertJson(['ok' => true, 'period' => '2026-12', 'ready_for_approval' => true]);
        $this->assertTrue(AuditLog::where('action', 'payroll.reconciled')->where('target_label', '2026-12')->exists());

        // 2. Factory Safety K3 & Near Miss (blocked for Office Staff)
        $this->actingAs($staff)->get(route('factory.safety'))->assertForbidden();

        $this->actingAs($operator)->post(route('factory.safety.store'), [
            'incident_type' => 'Bahaya K3',
            'severity' => 'Tinggi',
            'location_detail' => 'Panel Listrik Line A',
            'description' => 'Kabel pelindung terkelupas di dekat saklar utama.',
            'immediate_action' => 'Area dipasangi garis kuning.',
        ])->assertRedirect();

        $incident = FactorySafetyIncident::where('location_detail', 'Panel Listrik Line A')->firstOrFail();
        $this->actingAs($mandor)->patch(route('factory.safety.update', $incident), [
            'status' => 'Ditutup',
            'follow_up_note' => 'Kabel sudah diganti tim teknisi listrik.',
        ])->assertRedirect();
        $this->assertSame('Ditutup', $incident->fresh()->status);

        // 3. Anonymous Employee Feedback & HR Response
        $this->actingAs($staff)->post(route('feedback.store'), [
            'category' => 'Saran',
            'mood_score' => 4,
            'message' => 'Mohon tambah jadwal sesi sharing desain bulanan.',
            'is_anonymous' => 1,
        ])->assertRedirect();

        $fb = EmployeeFeedback::where('message', 'like', '%sharing desain%')->firstOrFail();
        $this->assertNull($fb->user_id);
        $this->assertTrue($fb->is_anonymous);

        $this->actingAs($hrMgr)->patch(route('feedback.respond', $fb), [
            'hr_response' => 'Ide bagus! Akan kami jadwalkan mulai Januari.',
        ])->assertRedirect();
        $this->assertSame('Ide bagus! Akan kami jadwalkan mulai Januari.', $fb->fresh()->hr_response);
    }

    public function test_integrations_machine_push_ics_export_and_automated_reminders(): void
    {
        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();

        // 1. Fingerprint Machine Push API rejects bad key -> 401
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
            'attendance_date' => '2026-12-20',
            'clock_in' => '06:58',
        ], ['X-Aero-Integration-Key' => 'invalid-key'])->assertUnauthorized();

        // Valid API key pushes attendance cleanly -> 200
        $this->postJson(route('integrations.attendance-push'), [
            'employee_code' => 'EMP-007',
            'attendance_date' => '2026-12-20',
            'clock_in' => '06:58',
        ], ['X-Aero-Integration-Key' => 'aero_demo_fingerprint_key_2026'])
            ->assertOk()
            ->assertJson(['ok' => true, 'employee' => $operator->name]);

        $this->assertTrue(AttendanceLog::where('user_id', $operator->id)->whereDate('attendance_date', '2026-12-20')->exists());

        // 2. iCalendar (.ics) Export
        $ics = $this->actingAs($hrMgr)->get(route('app.integrations.ics'));
        $ics->assertOk();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics->getContent());
        $this->assertStringContainsString('Hari Raya Natal', $ics->getContent());

        // 3. Automated Expiry Reminders (picks up Operator's expiring K3 certification)
        $this->actingAs($hrMgr)->post(route('app.integrations.reminders'))->assertRedirect();
        $this->assertTrue(AppNotification::where('user_id', $operator->id)->where('title', 'like', '%Pengingat Sertifikat%')->exists());
        $this->assertTrue(AuditLog::where('action', 'automation.reminders_executed')->exists());
    }
}
