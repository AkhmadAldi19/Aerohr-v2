<?php

namespace Tests\Feature;

use App\Models\ProjectTask;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1bQuickSearchScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_quick_search_enforces_access_scope_private_visibility_and_hr_ops_isolation(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::query()->where('email', 'operator@nusantara.id')->firstOrFail();

        // Private task owned by Owner in Staff's department
        ProjectTask::query()->create([
            'tenant_id' => $owner->tenant_id,
            'department_id' => $staff->department_id,
            'created_by' => $owner->id,
            'assigned_to' => $owner->id,
            'title' => 'Rahasia Privat Evaluasi Direksi',
            'task_kind' => 'daily',
            'status' => 'Dikerjakan',
            'priority' => 'Urgent',
            'visibility' => 'private',
        ]);

        // HR Ops task owned by HR Manager
        ProjectTask::query()->create([
            'tenant_id' => $owner->tenant_id,
            'department_id' => $hrManager->department_id,
            'created_by' => $hrManager->id,
            'assigned_to' => $hrManager->id,
            'title' => 'Operasional HR Audit Kontrak Rahasia',
            'task_kind' => 'hr_ops',
            'status' => 'Dikerjakan',
            'priority' => 'Tinggi',
            'visibility' => 'division',
        ]);

        // Staff MUST NOT see Owner's private task or HR Ops task in Quick Search
        $this->actingAs($staff)
            ->getJson(route('search.quick', ['q' => 'Rahasia']))
            ->assertOk()
            ->assertDontSee('Rahasia Privat Evaluasi Direksi')
            ->assertDontSee('Operasional HR Audit Kontrak Rahasia');

        // Owner CAN see private task; HR Manager CAN see HR Ops task
        $this->actingAs($owner)
            ->getJson(route('search.quick', ['q' => 'Privat Evaluasi']))
            ->assertOk()
            ->assertSee('Rahasia Privat Evaluasi Direksi');

        $this->actingAs($hrManager)
            ->getJson(route('search.quick', ['q' => 'Operasional HR Audit']))
            ->assertOk()
            ->assertSee('Operasional HR Audit Kontrak Rahasia');

        // Department-scoped Manager MUST NOT see Factory Operator (different department) in Quick Search
        $this->actingAs($manager)
            ->getJson(route('search.quick', ['q' => $operator->name]))
            ->assertOk()
            ->assertDontSee($operator->name);
    }
}
