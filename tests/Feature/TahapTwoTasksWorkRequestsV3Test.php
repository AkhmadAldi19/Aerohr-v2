<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestActivity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapTwoTasksWorkRequestsV3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_shared_task_management_entity_linking_and_recurring_spawn(): void
    {
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // Create weekly recurring daily task linked to employee
        $this->actingAs($mgrIt)
            ->post(route('tasks.store'), [
                'title' => 'Laporan Mingguan Progres UI',
                'description' => 'Rekap komponen selesai tiap Jumat.',
                'task_kind' => 'daily',
                'assigned_to' => $staff->id,
                'reviewer_id' => $mgrIt->id,
                'priority' => 'Tinggi',
                'due_date' => '2026-12-18',
                'recurrence_rule' => 'weekly',
                'visibility' => 'division',
                'linked_entity_type' => 'employee',
                'linked_entity_id' => $staff->id,
                'checklist_lines' => "Cek komponen\nUpload ringkasan",
            ])
            ->assertRedirect();

        $task = ProjectTask::where('title', 'Laporan Mingguan Progres UI')->firstOrFail();
        $this->assertSame('daily', $task->task_kind);
        $this->assertSame('employee', $task->linked_entity_type);
        $this->assertSame("Karyawan: {$staff->name}", $task->linked_entity_label);

        // Notification sent to assignee
        $this->assertTrue(
            AppNotification::where('user_id', $staff->id)->where('title', 'like', '%Laporan Mingguan Progres UI%')->exists()
        );

        // Staff completes the recurring task -> next week's occurrence auto-spawns
        $this->actingAs($staff)
            ->patch(route('tasks.status', $task), ['status' => 'Selesai'])
            ->assertRedirect();

        $this->assertSame(2, ProjectTask::where('title', 'Laporan Mingguan Progres UI')->count());
        $spawned = ProjectTask::where('title', 'Laporan Mingguan Progres UI')->where('id', '!=', $task->id)->firstOrFail();
        $this->assertSame('Belum Mulai', $spawned->status);
        $this->assertSame('2026-12-25', $spawned->due_date->toDateString());
    }

    public function test_hr_staff_workspace_and_hr_manager_review_flow(): void
    {
        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $officeStaff = User::where('email', 'staff@nusantara.id')->firstOrFail();

        // Office Staff cannot access HR Workspace -> 403
        $this->actingAs($officeStaff)->get(route('hr.workspace'))->assertForbidden();

        // HR Staff CAN access HR Workspace & sees seeded HR operational task
        $this->actingAs($hrStaff)
            ->get(route('hr.workspace'))
            ->assertOk()
            ->assertSee('Verifikasi Dokumen Onboarding');

        $hrTask = ProjectTask::where('task_kind', 'hr_ops')->firstOrFail();

        // HR Manager requests revision -> status returns to Dikerjakan + notification sent
        $this->actingAs($hrMgr)
            ->post(route('tasks.review', $hrTask), [
                'decision' => 'revision',
                'review_note' => 'Lampirkan scan NPWP halaman depan.',
            ])
            ->assertRedirect();

        $hrTask->refresh();
        $this->assertSame('Dikerjakan', $hrTask->status);
        $this->assertSame('Revision', $hrTask->review_status);
        $this->assertTrue(
            AppNotification::where('user_id', $hrStaff->id)->where('title', 'like', '%Revisi Tugas%')->exists()
        );

        // HR Manager approves -> status Selesai & Approved
        $this->actingAs($hrMgr)
            ->post(route('tasks.review', $hrTask), [
                'decision' => 'approve',
                'review_note' => 'Dokumen lengkap dan valid.',
            ])
            ->assertRedirect();

        $hrTask->refresh();
        $this->assertSame('Selesai', $hrTask->status);
        $this->assertSame('Approved', $hrTask->review_status);
    }

    public function test_cross_division_work_request_security_reason_and_no_silent_pic_change(): void
    {
        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $mgrIt = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $deptIt = Department::where('name', 'IT & Produk Digital')->firstOrFail();

        // 1. HR submits private Work Request to IT (PIC: Nadia)
        $this->actingAs($hrMgr)
            ->post(route('work-requests.store'), [
                'title' => 'Buat Akun Email Karyawan Baru',
                'purpose' => 'Akses email @nusantara.id sebelum hari pertama kerja.',
                'brief' => 'Mohon buatkan email siti@nusantara.id dan akses Google Workspace.',
                'expected_output' => 'Kredensial Email Aktif',
                'priority' => 'Urgent',
                'due_date' => '2026-12-19',
                'target_department_id' => $deptIt->id,
                'pic_id' => $staff->id,
                'visibility' => 'private',
            ])
            ->assertRedirect();

        $wr = WorkRequest::where('title', 'Buat Akun Email Karyawan Baru')->firstOrFail();
        $this->assertSame('Submitted', $wr->status);

        // 2. Security: uninvolved user (Operator Pabrik) gets 403 on private ticket
        $this->actingAs($operator)
            ->patch(route('work-requests.status', $wr), ['status' => 'Accepted'])
            ->assertForbidden();

        // 3. Security: Target PIC (Nadia) sees the ticket, but still gets 403 on HR's internal employee directory
        $this->actingAs($staff)->get(route('work-requests.index'))->assertOk()->assertSee($wr->ticket_code);
        $this->actingAs($staff)->get(route('app.employees.index'))->assertForbidden();

        // 4. Mandatory reason check: Rejected without reason fails validation
        $this->actingAs($staff)
            ->patch(route('work-requests.status', $wr), ['status' => 'Rejected', 'status_reason' => ''])
            ->assertSessionHasErrors('status_reason');

        // 5. Valid workflow transition: Submitted -> Accepted -> In Progress -> Revision (with reason)
        $this->actingAs($staff)
            ->patch(route('work-requests.status', $wr), ['status' => 'Accepted'])
            ->assertRedirect();
        $this->assertSame('Accepted', $wr->fresh()->status);

        $this->actingAs($hrMgr)
            ->patch(route('work-requests.status', $wr), [
                'status' => 'Revision',
                'status_reason' => 'Tambahkan alias hr-onboarding@nusantara.id',
            ])
            ->assertRedirect();
        $this->assertSame('Revision', $wr->fresh()->status);

        // 6. No silent PIC change: reassign PIC from Nadia to Manager IT -> logged + audited + notified
        $this->actingAs($hrMgr)
            ->patch(route('work-requests.reassign', $wr), [
                'pic_id' => $mgrIt->id,
                'visibility' => 'involved',
            ])
            ->assertRedirect();

        $wr->refresh();
        $this->assertSame($mgrIt->id, $wr->pic_id);
        $this->assertTrue(WorkRequestActivity::where('work_request_id', $wr->id)->where('action', 'reassigned')->exists());
        $this->assertTrue(AuditLog::where('action', 'work_request.reassigned')->where('target_label', $wr->ticket_code)->exists());
        $this->assertTrue(AppNotification::where('user_id', $mgrIt->id)->where('title', 'like', "%{$wr->ticket_code}%")->exists());
        $this->assertTrue(AppNotification::where('user_id', $staff->id)->where('title', 'like', "%Perubahan PIC/Owner {$wr->ticket_code}%")->exists());
    }
}
