<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkRequest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TahapFiveTaskProjectWorkRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_task_management_supports_reminder_overdue_monitoring_and_escalation(): void
    {
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();

        $task = ProjectTask::query()->create([
            'tenant_id' => $manager->tenant_id,
            'department_id' => $manager->department_id,
            'created_by' => $manager->id,
            'assigned_to' => $staff->id,
            'title' => 'Rekap Laporan Mingguan Klien',
            'task_kind' => 'daily',
            'status' => 'Dikerjakan',
            'priority' => 'Normal',
            'due_date' => now()->subDays(2)->toDateString(),
            'visibility' => 'division',
        ]);

        // Overdue monitoring view shows the overdue task
        $this->actingAs($manager)
            ->get(route('tasks.index', ['view' => 'overdue']))
            ->assertOk()
            ->assertSee('Rekap Laporan Mingguan Klien');

        // Send deadline reminder
        $this->actingAs($manager)
            ->post(route('tasks.remind', $task))
            ->assertRedirect();

        $task->refresh();
        $this->assertNotNull($task->last_reminded_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'task.reminded',
            'entity_id' => $task->id,
        ]);

        // Escalate overdue task
        $this->actingAs($manager)
            ->post(route('tasks.escalate', $task), [
                'escalation_reason' => 'Sudah lewat deadline 2 hari, butuh bantuan tambahan.',
            ])
            ->assertRedirect();

        $task->refresh();
        $this->assertNotNull($task->escalated_at);
        $this->assertSame('Urgent', $task->priority);
        $this->assertDatabaseHas('task_activity_logs', [
            'project_task_id' => $task->id,
            'action' => 'escalated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'task.escalated',
            'entity_id' => $task->id,
        ]);
    }

    public function test_project_management_workspace_members_milestones_and_csv_report(): void
    {
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();

        // Create Project Workspace
        $this->actingAs($manager)
            ->post(route('projects.workspaces.store'), [
                'name' => 'Peluncuran Portal Rekrutmen v3',
                'description' => 'Kolaborasi lintas divisi IT, HR, dan Design.',
                'project_manager_id' => $manager->id,
                'member_ids' => [$staff->id],
                'visibility' => 'cross_division',
            ])
            ->assertRedirect();

        $project = Project::query()->where('name', 'Peluncuran Portal Rekrutmen v3')->firstOrFail();
        $this->assertTrue($project->members->contains('id', $manager->id));
        $this->assertTrue($project->members->contains('id', $staff->id));

        // Add cross-division member (HR Manager)
        $this->actingAs($manager)
            ->post(route('projects.workspaces.members.store', $project), [
                'user_id' => $hrManager->id,
                'member_role' => 'Member',
            ])
            ->assertRedirect();

        $project->refresh();
        $this->assertTrue($project->members->contains('id', $hrManager->id));

        // Add Milestone Task inside Project Workspace
        $this->actingAs($manager)
            ->post(route('projects.tasks.store'), [
                'department_id' => $manager->department_id,
                'project_id' => $project->id,
                'title' => 'Milestone Go-Live Portal Karir',
                'assigned_to' => $staff->id,
                'priority' => 'Tinggi',
                'status' => 'Dikerjakan',
                'is_milestone' => true,
            ])
            ->assertRedirect();

        // Export Project Report CSV
        $reportResponse = $this->actingAs($hrManager)
            ->get(route('projects.workspaces.report-csv', $project))
            ->assertOk();

        $csv = $reportResponse->getContent();
        $this->assertStringContainsString($project->code, $csv);
        $this->assertStringContainsString('Peluncuran Portal Rekrutmen v3', $csv);
        $this->assertStringContainsString('Milestone Go-Live Portal Karir', $csv);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'project.report_exported',
            'entity_id' => $project->id,
        ]);
    }

    public function test_mandatory_nine_step_work_request_to_task_sync_and_revision_flow(): void
    {
        Storage::fake('local');

        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $designPic = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $targetDept = Department::query()->findOrFail($designPic->department_id);

        // 1. HR creates Work Request (Poster Lowongan)
        $this->actingAs($hrManager)
            ->post(route('work-requests.store'), [
                'title' => 'Poster Lowongan Backend Laravel',
                'category' => 'Desain & Kreatif',
                'purpose' => 'Publikasi lowongan di LinkedIn & Instagram perusahaan',
                'brief' => 'Gunakan brand Aero Blue #0066FF dan cantumkan kualifikasi Laravel 13.',
                'expected_output' => 'PNG 1080x1350 + PDF',
                'priority' => 'Tinggi',
                'due_date' => now()->addDays(2)->toDateString(),
                'target_department_id' => $targetDept->id,
                'pic_id' => $designPic->id,
                'visibility' => 'involved',
            ])
            ->assertRedirect();

        $wr = WorkRequest::query()->where('title', 'Poster Lowongan Backend Laravel')->firstOrFail();
        $this->assertSame('Desain & Kreatif', $wr->category);
        $this->assertSame('Submitted', $wr->status);

        // 2-3. PIC requests more info first
        $this->actingAs($designPic)
            ->patch(route('work-requests.status', $wr), [
                'status' => 'Need Information',
                'status_reason' => 'Mohon konfirmasi batas akhir pendaftaran yang dicantumkan.',
            ])
            ->assertRedirect();
        $this->assertSame('Need Information', $wr->fresh()->status);

        // 4. PIC accepts Work Request -> Execution Task is automatically created & linked!
        $this->actingAs($designPic)
            ->patch(route('work-requests.status', $wr), [
                'status' => 'Accepted',
            ])
            ->assertRedirect();

        $wr->refresh();
        $this->assertNotNull($wr->linked_task_id);
        $linkedTask = ProjectTask::query()->findOrFail($wr->linked_task_id);
        $this->assertSame($wr->id, $linkedTask->work_request_id);
        $this->assertSame($designPic->id, $linkedTask->assigned_to);

        // 5-6. PIC uploads deliverable -> WR becomes In Review, Linked Task becomes Review
        $this->actingAs($designPic)
            ->post(route('work-requests.deliverable.upload', $wr), [
                'deliverable_note' => 'Draft pertama poster lowongan siap direview HR.',
                'deliverable' => UploadedFile::fake()->create('poster-lowongan-v1.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $wr->refresh();
        $linkedTask->refresh();
        $this->assertSame('In Review', $wr->status);
        $this->assertSame('Review', $linkedTask->status);
        $this->assertNotNull($wr->deliverable_path);

        // 7-8. HR requests revision -> Linked Task automatically returned to Dikerjakan (Perlu Revisi)
        $this->actingAs($hrManager)
            ->patch(route('work-requests.status', $wr), [
                'status' => 'Revision',
                'status_reason' => 'Mohon perbesar ukuran font judul lowongan.',
            ])
            ->assertRedirect();

        $linkedTask->refresh();
        $this->assertSame('Dikerjakan', $linkedTask->status);
        $this->assertSame('Perlu Revisi', $linkedTask->review_status);

        // 9. PIC uploads revised deliverable & HR approves -> Request Completed, Linked Task Selesai!
        $this->actingAs($designPic)
            ->post(route('work-requests.deliverable.upload', $wr), [
                'deliverable_note' => 'Revisi ukuran font selesai.',
            ])
            ->assertRedirect();

        $this->actingAs($hrManager)
            ->patch(route('work-requests.status', $wr), [
                'status' => 'Completed',
            ])
            ->assertRedirect();

        $wr->refresh();
        $linkedTask->refresh();
        $this->assertSame('Completed', $wr->status);
        $this->assertSame($hrManager->id, $wr->approved_by);
        $this->assertNotNull($wr->approved_at);
        $this->assertSame('Selesai', $linkedTask->status);
        $this->assertSame('Disetujui', $linkedTask->review_status);
    }
}
