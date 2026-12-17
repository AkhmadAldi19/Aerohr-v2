<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\ApprovalWorkflow;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundationV3RolesScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_ten_roles_load_their_dedicated_portal_and_sidebar(): void
    {
        $matrix = [
            ['superadmin@aerohr.id', '/superadmin', 'Pengaturan Platform'],
            ['owner@nusantara.id', '/app', 'Dashboard Eksekutif'],
            ['hr@nusantara.id', '/app', 'Administrasi HR'],
            ['hrstaff@nusantara.id', '/app', 'Ruang Kerja HR'],
            ['finance@nusantara.id', '/app', 'Manajemen Payroll'],
            ['manager@nusantara.id', '/app', 'Tugas Tim'],
            ['mandor@nusantara.id', '/app', 'Checklist Produksi'],
            ['staff@nusantara.id', '/ess', 'Tugas Saya'],
            ['operator@nusantara.id', '/ess', 'Instruksi Kerja'],
            ['pelamar@email.com', '/career', 'Karier &amp; Lamaran'],
        ];

        foreach ($matrix as [$email, $url, $expectedSidebarLabel]) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user)
                ->get($url)
                ->assertOk()
                ->assertSee($expectedSidebarLabel, false);
        }
    }

    public function test_superadmin_is_strictly_blocked_from_tenant_operational_routes(): void
    {
        $superadmin = User::where('email', 'superadmin@aerohr.id')->firstOrFail();

        $this->actingAs($superadmin)->get('/superadmin')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/settings')->assertOk();

        // Strictly denied tenant operational data
        $this->actingAs($superadmin)->get('/app')->assertForbidden();
        $this->actingAs($superadmin)->get('/app/employees')->assertForbidden();
        $this->actingAs($superadmin)->get('/ess')->assertForbidden();
        $this->actingAs($superadmin)->get('/projects')->assertForbidden();
        $this->actingAs($superadmin)->get('/hub')->assertForbidden();
        $this->actingAs($superadmin)->get('/factory/instructions')->assertForbidden();

        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $this->assertFalse(AccessScope::canAccessUser($superadmin, $staff));
    }

    public function test_hr_staff_sub_role_is_restricted_at_backend_level(): void
    {
        $hrStaff = User::where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $leave = LeaveRequest::firstOrFail();

        // Allowed daily HR operations
        $this->actingAs($hrStaff)->get('/app')->assertOk();
        $this->actingAs($hrStaff)->get('/app/employees')->assertOk();
        $this->actingAs($hrStaff)->get('/app/attendance')->assertOk();
        $this->actingAs($hrStaff)->get('/app/approvals')->assertOk();
        $this->actingAs($hrStaff)->get('/app/recruitment')->assertOk();
        $this->actingAs($hrStaff)->get('/app/assets')->assertOk();

        // Strictly DENIED policy, config, billing, payroll, offboarding & final approval
        $this->actingAs($hrStaff)->get('/app/roles')->assertForbidden();
        $this->actingAs($hrStaff)->get('/app/settings')->assertForbidden();
        $this->actingAs($hrStaff)->get('/app/billing')->assertForbidden();
        $this->actingAs($hrStaff)->get('/app/payroll')->assertForbidden();
        $this->actingAs($hrStaff)->get('/app/offboarding')->assertForbidden();

        // Cannot execute final leave approval
        $this->actingAs($hrStaff)
            ->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'approve'])
            ->assertForbidden();
    }

    public function test_factory_routes_rbac_and_access_scope_boundaries(): void
    {
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $officeStaff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $officeMgr = User::where('email', 'manager@nusantara.id')->firstOrFail();

        // Mandor & Operator CAN access factory operational routes
        $this->actingAs($mandor)->get('/factory/instructions')->assertOk();
        $this->actingAs($mandor)->get('/factory/checklist')->assertOk();
        $this->actingAs($operator)->get('/factory/instructions')->assertOk();
        $this->actingAs($operator)->get('/factory/handover')->assertOk();

        // Office Staff is DENIED factory routes at backend
        $this->actingAs($officeStaff)->get('/factory/instructions')->assertForbidden();
        $this->actingAs($officeStaff)->get('/factory/checklist')->assertForbidden();

        // Scope checks: Manager Kantor can access Office Staff (same dept), NOT Factory Operator
        $this->assertTrue(AccessScope::canAccessUser($officeMgr, $officeStaff));
        $this->assertFalse(AccessScope::canAccessUser($officeMgr, $operator));

        // Cross-tenant isolation check
        $otherTenant = Tenant::create([
            'name' => 'PT Kompetitor Lain',
            'slug' => 'kompetitor-lain',
            'email' => 'ceo@kompetitor.id',
            'industry_type' => 'office',
            'plan_slug' => 'starter',
            'max_employees' => 10,
            'is_active' => true,
        ]);
        $outsider = User::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'User Tenant Lain',
            'email' => 'outsider@kompetitor.id',
            'password' => 'password',
            'account_type' => 'company',
            'is_active' => true,
        ]);

        $owner = User::where('email', 'owner@nusantara.id')->firstOrFail();
        $this->assertFalse(AccessScope::canAccessUser($owner, $outsider));
        $this->actingAs($owner)->get(route('app.employees.show', $outsider))->assertForbidden();

        // Standard approval workflow stages check
        $this->assertSame(
            [ApprovalWorkflow::STATUS_PENDING_L1, ApprovalWorkflow::STATUS_PENDING_HR, ApprovalWorkflow::STATUS_APPROVED],
            ApprovalWorkflow::stagesFor('leave')
        );
    }
}
