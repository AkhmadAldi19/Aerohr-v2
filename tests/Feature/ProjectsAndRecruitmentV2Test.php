<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\ProjectAsset;
use App\Models\ProjectTask;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectsAndRecruitmentV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_project_management_and_recruitment_onboarding_flow(): void
    {
        $this->seed(DatabaseSeeder::class);

        $hr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $applicant = User::where('email', 'pelamar@email.com')->firstOrFail();

        // 1. Office Staff can access Overview, Board, List, Gantt & Assets
        $this->actingAs($staff)->get('/projects?view=overview')->assertOk()->assertSee('Progres Penyelesaian Proyek');
        $this->actingAs($staff)->get('/projects?view=board')->assertOk()->assertSee('Redesign UI Portal Karir v2');
        $this->actingAs($staff)->get('/projects?view=list')->assertOk()->assertSee('Sprint Q4');
        $this->actingAs($staff)->get('/projects?view=gantt')->assertOk()->assertSee('Gantt Chart');
        $this->actingAs($staff)->get('/projects?view=assets')->assertOk()->assertSee('Pustaka Aset');

        // 2. Factory Operator is gracefully redirected away from Project Management to /ess
        $this->actingAs($operator)->get('/projects')->assertRedirect(route('ess.dashboard'));

        // 3. Monu Slide-over Task Details, Checklist, Comments & Assets
        Storage::fake('local');
        $task = ProjectTask::where('title', 'Redesign UI Portal Karir v2')->firstOrFail();

        $this->actingAs($staff)->getJson(route('projects.tasks.show', $task))
            ->assertOk()
            ->assertJsonPath('task.title', 'Redesign UI Portal Karir v2');

        $this->actingAs($staff)->patchJson(route('projects.tasks.checklist', $task), [
            'action' => 'add',
            'text' => 'Uji Dark Mode di Mobile',
        ])->assertOk();

        $this->actingAs($staff)->postJson(route('projects.tasks.comments.store', $task), [
            'body' => 'Wireframe sudah siap direview!',
        ])->assertCreated();

        $pdf = UploadedFile::fake()->create('spec-ui.pdf', 100, 'application/pdf');
        $assetRes = $this->actingAs($staff)->postJson(route('projects.assets.store'), [
            'department_id' => $task->department_id,
            'project_task_id' => $task->id,
            'title' => 'Spesifikasi UI v2',
            'file' => $pdf,
        ])->assertCreated()->assertJsonPath('asset.category', 'Dokumen');

        $asset = ProjectAsset::findOrFail($assetRes->json('asset.id'));
        $this->actingAs($staff)->get(route('projects.assets.download', $asset))->assertOk();
        $this->actingAs($staff)->deleteJson(route('projects.assets.destroy', $asset))->assertOk();

        $this->actingAs($staff)->patch(route('projects.tasks.status', $task), ['status' => 'Review'])->assertRedirect();
        $this->assertSame('Review', $task->fresh()->status);

        // 4. Applicant applies to Supervisor QC opening
        $qcJob = JobOpening::where('title', 'Supervisor QC Produksi')->firstOrFail();
        $this->actingAs($applicant)->post(route('applicant.apply', $qcJob), [
            'cover_note' => 'Berpengalaman QC manufaktur 4 tahun.',
        ])->assertRedirect();

        // 5. HR views recruitment pipeline and 1-Click Onboards applicant into active company employee
        $this->actingAs($hr)->get(route('app.recruitment.index'))->assertOk()->assertSee('Siti Rahmawati');
        $app = JobApplication::where('applicant_id', $applicant->id)->firstOrFail();

        $this->actingAs($hr)->post(route('app.recruitment.applications.onboard', $app))->assertRedirect();

        $converted = $applicant->fresh();
        $this->assertSame('company', $converted->account_type);
        $this->assertNotNull($converted->tenant_id);
        $this->assertSame('Diterima', $app->fresh()->stage);
    }
}
