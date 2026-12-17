<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportingCenterController;
use App\Models\CompanyRole;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapEightFinalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_ten_roles_login_and_reach_their_respective_dashboards(): void
    {
        $matrix = [
            'superadmin@aerohr.id' => '/superadmin',
            'owner@nusantara.id' => '/app',
            'hr@nusantara.id' => '/app',
            'hrstaff@nusantara.id' => '/app',
            'finance@nusantara.id' => '/app',
            'manager@nusantara.id' => '/app',
            'mandor@nusantara.id' => '/app',
            'staff@nusantara.id' => '/ess',
            'operator@nusantara.id' => '/ess',
            'pelamar@email.com' => '/career',
        ];

        foreach ($matrix as $email => $expectedPath) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->actingAs($user)->get($expectedPath)->assertOk();
        }
    }

    public function test_strict_cross_tenant_isolation_blocks_foreign_tenant_access(): void
    {
        $ownerA = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $staffA = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();

        $tenantB = Tenant::query()->create([
            'name' => 'PT Kompetitor Global',
            'slug' => 'pt-kompetitor-global',
            'email' => 'admin@kompetitor.id',
            'plan' => 'Growth',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRoleB = CompanyRole::query()->create([
            'tenant_id' => $tenantB->id,
            'slug' => 'owner',
            'name' => 'Owner',
            'portal_access' => 'management',
            'default_scope' => 'tenant',
            'workspace_type' => 'office',
            'permissions' => $ownerA->companyRole->permissions,
            'is_system' => true,
        ]);

        $ownerB = User::query()->create([
            'tenant_id' => $tenantB->id,
            'company_role_id' => $ownerRoleB->id,
            'name' => 'Direktur Tenant B',
            'email' => 'owner@kompetitor.id',
            'password' => 'password',
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'is_active' => true,
        ]);

        // Owner of Tenant B MUST be blocked 403 from viewing Tenant A employee profile
        $this->actingAs($ownerB)
            ->get(route('app.employees.show', $staffA))
            ->assertForbidden();
    }

    public function test_global_features_notifications_calendar_profile_search_and_hub_work(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();

        $this->actingAs($owner)->post(route('notifications.read-all'))->assertRedirect();
        $this->actingAs($owner)->get(route('calendar.index'))->assertOk();
        $this->actingAs($owner)->get(route('profile.show'))->assertOk();
        $this->actingAs($owner)->get(route('search.quick', ['q' => 'Nusantara']))->assertOk();
        $this->actingAs($owner)->get(route('hub.index'))->assertOk();
        $this->actingAs($owner)->get(route('app.settings.index'))->assertOk();
    }

    public function test_all_ten_unified_reports_export_with_rbac_enforcement(): void
    {
        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();

        $this->actingAs($owner)->get(route('app.reports.index'))->assertOk();

        foreach (array_keys(ReportingCenterController::REPORTS) as $reportType) {
            $resp = $this->actingAs($owner)
                ->get(route('app.reports.export', $reportType))
                ->assertOk();
            $this->assertNotEmpty($resp->getContent());
        }

        // Non-payroll role (Manager Kantor & HR Staff) MUST be blocked from Payroll Report
        $this->actingAs($manager)->get(route('app.reports.export', 'payroll'))->assertForbidden();
        $this->actingAs($hrStaff)->get(route('app.reports.export', 'payroll'))->assertForbidden();

        // HR Staff employee report MUST hide salary & bank columns
        $hrStaffEmpCsv = $this->actingAs($hrStaff)
            ->get(route('app.reports.export', 'employees'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('Gaji Pokok', $hrStaffEmpCsv);
        $this->assertStringNotContainsString('No Rekening', $hrStaffEmpCsv);
    }

    public function test_ess_leave_overtime_claim_and_resignation_submissions_work(): void
    {
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();

        $this->actingAs($staff)->post(route('ess.requests.leave'), [
            'type' => 'Cuti Tahunan',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
            'reason' => 'Acara keluarga.',
        ])->assertRedirect();

        $this->actingAs($staff)->post(route('ess.requests.overtime'), [
            'overtime_date' => now()->addDays(2)->toDateString(),
            'start_time' => '18:00',
            'end_time' => '20:00',
            'hours' => 2,
            'reason' => 'Penyelesaian laporan akhir bulan.',
        ])->assertRedirect();

        $this->actingAs($staff)->post(route('ess.requests.claim'), [
            'category' => 'Transportasi',
            'claim_date' => now()->toDateString(),
            'amount' => 150000,
            'description' => 'Biaya perjalanan dinas.',
        ])->assertRedirect();

        $this->actingAs($staff)->post(route('ess.requests.resign'), [
            'last_working_day' => now()->addDays(30)->toDateString(),
            'reason' => 'Melanjutkan pendidikan S2.',
        ])->assertRedirect();

        $this->assertDatabaseHas('leave_requests', ['user_id' => $staff->id, 'reason' => 'Acara keluarga.']);
        $this->assertDatabaseHas('overtime_requests', ['user_id' => $staff->id, 'reason' => 'Penyelesaian laporan akhir bulan.']);
        $this->assertDatabaseHas('claim_requests', ['user_id' => $staff->id, 'amount' => 150000]);
        $this->assertDatabaseHas('offboarding_cases', ['user_id' => $staff->id, 'exit_type' => 'Resign']);
    }
}
