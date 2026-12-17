<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\ProjectTask;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1bSuperadminCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_superadmin_cannot_read_or_create_tenant_calendar_events(): void
    {
        $superadmin = User::query()->where('email', 'superadmin@aerohr.id')->firstOrFail();
        $ownerA = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        CalendarEvent::query()->create([
            'tenant_id' => $ownerA->tenant_id,
            'created_by' => $ownerA->id,
            'title' => 'Rapat Rahasia Direksi Nusantara',
            'category' => 'Meeting',
            'event_date' => now()->addDay()->toDateString(),
        ]);

        // Superadmin opens /calendar cleanly (200) but MUST NOT see Tenant A's event
        $this->actingAs($superadmin)
            ->get(route('calendar.index'))
            ->assertOk()
            ->assertDontSee('Rapat Rahasia Direksi Nusantara');

        // Superadmin MUST NOT create tenant calendar events
        $this->actingAs($superadmin)
            ->post(route('calendar.events.store'), [
                'title' => 'Agenda Ilegal Superadmin',
                'category' => 'Agenda',
                'event_date' => now()->addDays(2)->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_cross_tenant_and_private_calendar_isolation_and_authorized_creation(): void
    {
        $ownerA = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $staffA = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();

        $tenantB = Tenant::query()->create([
            'name' => 'PT Tenant Calendar B',
            'slug' => 'pt-tenant-cal-b',
            'email' => 'calb@tenantb.id',
            'industry_type' => 'office',
            'plan_slug' => 'growth',
            'max_employees' => 50,
            'is_active' => true,
        ]);
        $roleB = CompanyRole::query()->create([
            'tenant_id' => $tenantB->id,
            'slug' => 'owner',
            'name' => 'Owner B',
            'portal_access' => 'management',
            'default_scope' => 'tenant',
            'workspace_type' => 'office',
            'permissions' => PermissionRegistry::allKeys(),
            'is_system' => true,
        ]);
        $deptB = Department::query()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Divisi Cal B',
            'workspace_mode' => 'full',
        ]);
        $ownerB = User::query()->create([
            'tenant_id' => $tenantB->id,
            'company_role_id' => $roleB->id,
            'department_id' => $deptB->id,
            'name' => 'Owner Cal B',
            'email' => 'owner.cal@tenantb.id',
            'password' => 'password',
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'is_active' => true,
        ]);

        // Authorized Tenant A Owner creates event
        $this->actingAs($ownerA)
            ->post(route('calendar.events.store'), [
                'title' => 'Townhall Internal Tenant A',
                'category' => 'Agenda',
                'event_date' => now()->addDays(3)->toDateString(),
            ])
            ->assertRedirect();

        // Tenant A sees it; Tenant B MUST NOT see it
        $this->actingAs($ownerA)->get(route('calendar.index'))->assertOk()->assertSee('Townhall Internal Tenant A');
        $this->actingAs($ownerB)->get(route('calendar.index'))->assertOk()->assertDontSee('Townhall Internal Tenant A');

        // Private task of Owner A MUST NOT appear on Staff A's calendar
        ProjectTask::query()->create([
            'tenant_id' => $ownerA->tenant_id,
            'department_id' => $staffA->department_id,
            'created_by' => $ownerA->id,
            'assigned_to' => $ownerA->id,
            'title' => 'Tugas Pribadi Rahasia Owner',
            'task_kind' => 'daily',
            'status' => 'Dikerjakan',
            'priority' => 'Tinggi',
            'due_date' => now()->addDays(4)->toDateString(),
            'visibility' => 'private',
        ]);

        $this->actingAs($staffA)
            ->get(route('calendar.index'))
            ->assertOk()
            ->assertDontSee('Tugas Pribadi Rahasia Owner');
    }
}
