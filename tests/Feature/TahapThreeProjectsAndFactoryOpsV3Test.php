<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Department;
use App\Models\FactoryShiftHandover;
use App\Models\FactoryShiftLog;
use App\Models\FactoryShiftPlan;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkShift;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapThreeProjectsAndFactoryOpsV3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_project_management_milestones_dependencies_and_excludes_daily_tasks(): void
    {
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $deptIt = Department::where('name', 'IT & Produk Digital')->firstOrFail();

        // Create a small daily routine task in the same department -> must NOT clutter /projects
        $this->actingAs($mgrIt)->post(route('tasks.store'), [
            'title' => 'Rutinitas Cek Email Harian',
            'task_kind' => 'daily',
            'department_id' => $deptIt->id,
            'assigned_to' => $staff->id,
            'priority' => 'Normal',
            'recurrence_rule' => 'daily',
            'visibility' => 'division',
        ])->assertRedirect();

        // Create a project milestone depending on an existing project task
        $prereq = ProjectTask::where('department_id', $deptIt->id)->where('task_kind', 'project')->firstOrFail();
        $this->actingAs($mgrIt)->post(route('projects.tasks.store'), [
            'department_id' => $deptIt->id,
            'title' => 'Milestone Go-Live v3 Production',
            'project_group' => 'Release v3',
            'assigned_to' => $staff->id,
            'priority' => 'Urgent',
            'status' => 'Belum Mulai',
            'is_milestone' => 1,
            'depends_on_task_id' => $prereq->id,
        ])->assertRedirect();

        $milestone = ProjectTask::where('title', 'Milestone Go-Live v3 Production')->firstOrFail();
        $this->assertTrue($milestone->is_milestone);
        $this->assertSame($prereq->id, $milestone->depends_on_task_id);
        $this->assertSame('project', $milestone->task_kind);

        // /projects shows the milestone, NOT the small daily routine task
        $this->actingAs($mgrIt)
            ->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Milestone Go-Live v3 Production')
            ->assertDontSee('Rutinitas Cek Email Harian');
    }

    public function test_factory_five_stage_shift_workflow_and_area_rbac(): void
    {
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $officeStaff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $shift1 = WorkShift::where('name', 'Shift 1 (Pagi)')->firstOrFail();
        $shift2 = WorkShift::where('name', 'Shift 2 (Siang)')->firstOrFail();

        // Office staff strictly blocked from factory routes
        $this->actingAs($officeStaff)->get(route('factory.instructions'))->assertForbidden();
        $this->actingAs($officeStaff)->get(route('factory.checklist'))->assertForbidden();
        $this->actingAs($officeStaff)->get(route('factory.handover'))->assertForbidden();

        // Operator cannot create shift plan (Mandor only -> 403)
        $this->actingAs($operator)->post(route('factory.plans.store'), [
            'plan_date' => now()->toDateString(),
            'work_shift_id' => $shift1->id,
            'line_area' => 'Line B',
            'sop_title' => 'SOP Test',
            'work_instructions' => 'Test',
            'target_output' => 100,
            'output_unit' => 'Unit',
        ])->assertForbidden();

        // Stage 1: Mandor publishes Shift Plan
        $this->actingAs($mandor)->post(route('factory.plans.store'), [
            'plan_date' => now()->toDateString(),
            'work_shift_id' => $shift1->id,
            'line_area' => 'Line A — Assembly',
            'assigned_operator_ids' => [$operator->id],
            'sop_title' => 'SOP Assembly Batch Sore',
            'work_instructions' => 'Cek torsi baut & gunakan sarung tangan anti-statis.',
            'target_output' => 1200,
            'output_unit' => 'Unit',
        ])->assertRedirect();

        $plan = FactoryShiftPlan::where('line_area', 'Line A — Assembly')->firstOrFail();
        $this->assertTrue(AppNotification::where('user_id', $operator->id)->where('title', 'like', '%Line A — Assembly%')->exists());

        // Stage 2: Operator views mobile-first SOP & Instructions (no Kanban/Gantt clutter)
        $this->actingAs($operator)
            ->get(route('factory.instructions'))
            ->assertOk()
            ->assertSee('SOP Assembly Batch Sore')
            ->assertDontSee('Gantt Timeline');

        // Stage 3: Operator submits output + checklist + issue report
        $this->actingAs($operator)->post(route('factory.logs.store'), [
            'factory_shift_plan_id' => $plan->id,
            'actual_output' => 640,
            'checks' => [
                'Kalibrasi & kesiapan mesin sebelum jalan',
                'Penggunaan APD & kepatuhan K3 lengkap',
            ],
            'issue_category' => 'Mesin',
            'issue_description' => 'Sensor conveyor #2 sempat macet 10 menit.',
        ])->assertRedirect();

        $log = FactoryShiftLog::where('factory_shift_plan_id', $plan->id)->firstOrFail();
        $this->assertSame(640, $log->actual_output);
        $this->assertSame('Terbuka', $log->issue_status);

        // Stage 4: Mandor reviews & escalates issue -> Operator notified
        $this->actingAs($mandor)->patch(route('factory.logs.review', $log), [
            'issue_status' => 'Eskalasi',
            'supervisor_review_note' => 'Sudah panggil teknisi maintenance untuk ganti sensor.',
        ])->assertRedirect();

        $log->refresh();
        $this->assertSame('Eskalasi', $log->issue_status);
        $this->assertSame($mandor->id, $log->reviewed_by);

        // Stage 5: Shift Handover created & acknowledged by next shift
        $this->actingAs($mandor)->post(route('factory.handover.store'), [
            'handover_date' => now()->toDateString(),
            'from_shift_id' => $shift1->id,
            'to_shift_id' => $shift2->id,
            'completed_summary' => '640 unit selesai pada Shift 1.',
            'pending_tasks' => 'Sisa 560 unit dilanjutkan Shift 2.',
            'unresolved_issues' => 'Pantau sensor conveyor #2 pasca perbaikan teknisi.',
        ])->assertRedirect();

        $handover = FactoryShiftHandover::where('completed_summary', '640 unit selesai pada Shift 1.')->firstOrFail();
        $this->assertSame('Dikirim', $handover->status);

        $this->actingAs($operator)->patch(route('factory.handover.ack', $handover))->assertRedirect();
        $this->assertSame('Diterima Shift Berikutnya', $handover->fresh()->status);
    }
}
