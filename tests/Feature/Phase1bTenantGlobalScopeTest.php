<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionRegistry;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1bTenantGlobalScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_global_scope_automatically_isolates_tenant_queries_and_auto_fills_tenant_id(): void
    {
        $ownerA = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        $tenantB = Tenant::query()->create([
            'name' => 'PT Tenant Scope B',
            'slug' => 'pt-tenant-scope-b',
            'email' => 'scopeb@tenantb.id',
            'industry_type' => 'office',
            'plan_slug' => 'growth',
            'max_employees' => 50,
            'is_active' => true,
        ]);

        // Seed records in Tenant B directly
        $annB = Announcement::query()->create([
            'tenant_id' => $tenantB->id,
            'created_by' => $ownerA->id,
            'title' => 'Pengumuman Rahasia Tenant B',
            'body' => 'Hanya untuk Tenant B.',
            'is_pinned' => false,
        ]);

        // Inside Tenant A context, an UNSCOPED Announcement::all() MUST NOT return Tenant B's announcement
        TenantContext::runAs($ownerA->tenant_id, function () use ($annB, $ownerA): void {
            $visibleIds = Announcement::query()->pluck('id')->all();
            $this->assertNotContains($annB->id, $visibleIds);

            // Auto-populates tenant_id from TenantContext when omitted on create
            $autoAnn = Announcement::query()->create([
                'created_by' => $ownerA->id,
                'title' => 'Pengumuman Auto Tenant A',
                'body' => 'Otomatis masuk Tenant A.',
                'is_pinned' => false,
            ]);
            $this->assertSame($ownerA->tenant_id, $autoAnn->tenant_id);

            // Explicit withoutTenantScope() returns cross-tenant record when intentionally invoked
            $this->assertTrue(Announcement::query()->withoutTenantScope()->where('id', $annB->id)->exists());
        });

        // After runAs(), TenantContext MUST be cleanly cleared
        $this->assertFalse(TenantContext::hasTenant());

        // Missing tenant context on scopeForTenant(null) fails closed (0 rows)
        $this->assertSame(0, Announcement::query()->forTenant(null)->count());
    }

    public function test_cross_tenant_route_binding_and_http_isolation_enforced_with_global_scope(): void
    {
        $ownerA = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $tenantB = Tenant::query()->create([
            'name' => 'PT Scope HTTP B',
            'slug' => 'pt-scope-http-b',
            'email' => 'httpb@tenantb.id',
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
            'name' => 'Divisi B',
            'workspace_mode' => 'full',
        ]);
        $ownerB = User::query()->create([
            'tenant_id' => $tenantB->id,
            'company_role_id' => $roleB->id,
            'department_id' => $deptB->id,
            'name' => 'Owner B',
            'email' => 'owner.httpb@tenantb.id',
            'password' => 'password',
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'is_active' => true,
        ]);

        $projectA = Project::query()->create([
            'tenant_id' => $ownerA->tenant_id,
            'department_id' => $ownerA->department_id,
            'code' => 'PRJ-ISO-001',
            'name' => 'Proyek Rahasia Tenant A',
            'project_manager_id' => $ownerA->id,
            'status' => 'Berjalan',
            'visibility' => 'cross_division',
        ]);

        // Tenant B Owner MUST NOT see Tenant A's project or export its report
        $this->actingAs($ownerB)
            ->get(route('projects.workspaces.report-csv', $projectA))
            ->assertForbidden();

        // TenantContext is cleared after HTTP request finishes
        $this->assertFalse(TenantContext::hasTenant());
    }
}
