<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\PayrollConfig;
use App\Models\PayrollGroup;
use App\Models\PayrollGroupAssignment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\NavigationRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase3DesignSystemAndPayrollGroupsUiTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantWithUsers(string $slug, ?SubscriptionPlan $plan = null): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'PT ' . strtoupper($slug),
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'plan_slug' => $plan?->slug ?? 'enterprise',
            'subscription_plan_id' => $plan?->id,
            'is_active' => true,
            'currency' => 'IDR',
            'brand_primary_color' => '#1E40AF',
            'brand_accent_color' => '#D97706',
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Finance & Ops',
            'code' => 'FIN',
            'work_mode' => 'office',
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner / Director',
            'slug' => 'owner',
            'is_system' => true,
            'permissions' => ['*'],
        ]);

        $staffRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Karyawan Kantor',
            'slug' => 'office_employee',
            'is_system' => true,
            'permissions' => ['ess.self', 'tasks.own'],
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'password' => Hash::make('Password123!'),
            'account_type' => 'company',
            'is_active' => true,
            'base_salary' => 12000000,
        ]);

        $staff = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $staffRole->id,
            'name' => "Staff {$slug}",
            'email' => "staff@{$slug}.test",
            'password' => Hash::make('Password123!'),
            'account_type' => 'company',
            'is_active' => true,
            'base_salary' => 5000000,
        ]);

        return [$tenant, $owner, $staff];
    }

    public function test_payroll_groups_crud_server_six_period_preview_and_cross_tenant_rejection(): void
    {
        [$tenantA, $ownerA, $staffA] = $this->makeTenantWithUsers('p3a');
        [$tenantB, $ownerB] = $this->makeTenantWithUsers('p3b');

        // 1. Authorized owner can view payroll page with Payroll Groups UI
        $this->actingAs($ownerA)->get(route('app.payroll.index'))
            ->assertOk()
            ->assertSee('Payroll Groups', false);

        // 2. Create a biweekly Payroll Group
        $this->actingAs($ownerA)->post(route('app.payroll.groups.store'), [
            'name' => 'Operator Pabrik Biweekly',
            'code' => 'factory-biweekly',
            'payroll_frequency' => 'biweekly',
            'salary_basis_policy' => 'daily',
            'cycle_anchor_date' => '2026-01-01',
            'payment_schedule_type' => 'days_after_period_end',
            'payment_day_value' => 2,
            'weekend_adjustment' => 'previous_working_day',
            'holiday_adjustment' => 'previous_working_day',
        ])->assertRedirect();

        $groupA = PayrollGroup::query()->where('tenant_id', $tenantA->id)->where('code', 'factory-biweekly')->firstOrFail();
        $this->assertSame('biweekly', $groupA->payroll_frequency);

        // 3. Server-side 6-period preview returns 6 periods + compatibility warning and creates ZERO PayrollRuns
        $runCountBefore = PayrollRun::query()->count();
        $previewRes = $this->actingAs($ownerA)
            ->getJson(route('app.payroll.groups.preview', $groupA))
            ->assertOk()
            ->assertJsonPath('group_id', $groupA->id)
            ->assertJsonPath('frequency', 'biweekly')
            ->assertJsonPath('monthly_salary_compatible', false);

        $this->assertCount(6, $previewRes->json('periods'));
        $this->assertSame($runCountBefore, PayrollRun::query()->count());

        // 4. Effective-dated employee assignment
        $this->actingAs($ownerA)->post(route('app.payroll.groups.assign'), [
            'payroll_group_id' => $groupA->id,
            'user_id' => $staffA->id,
            'effective_start_date' => '2026-06-01',
            'notes' => 'Transfer ke shift pabrik',
        ])->assertRedirect();

        $this->assertDatabaseHas('payroll_group_assignments', [
            'tenant_id' => $tenantA->id,
            'payroll_group_id' => $groupA->id,
            'user_id' => $staffA->id,
            'is_primary' => true,
        ]);

        // 5. NEGATIVE SECURITY: Tenant B owner CANNOT preview or update Tenant A's Payroll Group
        $this->actingAs($ownerB)->getJson(route('app.payroll.groups.preview', $groupA))->assertStatus(403);
        $this->actingAs($ownerB)->patch(route('app.payroll.groups.update', $groupA), ['is_active' => false])->assertStatus(403);

        // 6. NEGATIVE SECURITY: Regular office_employee CANNOT create Payroll Group or preview
        $this->actingAs($staffA)->post(route('app.payroll.groups.store'), [
            'name' => 'Illegal Group',
            'code' => 'illegal',
            'payroll_frequency' => 'weekly',
            'salary_basis_policy' => 'daily',
            'payment_schedule_type' => 'period_end',
            'weekend_adjustment' => 'none',
            'holiday_adjustment' => 'none',
        ])->assertStatus(403);
        $this->actingAs($staffA)->getJson(route('app.payroll.groups.preview', $groupA))->assertStatus(403);
    }

    public function test_navigation_registry_hides_unentitled_modules_for_basic_plan(): void
    {
        $basicPlan = SubscriptionPlan::query()->create([
            'name' => 'Basic',
            'code' => 'basic-p3',
            'module_entitlements' => ['attendance', 'leave', 'ess'],
            'max_employees' => 25,
            'is_active' => true,
        ]);

        [$tenant, $owner, $staff] = $this->makeTenantWithUsers('p3basic', $basicPlan);

        $ownerGroups = NavigationRegistry::forUser($owner);
        $ownerUrls = collect($ownerGroups)->flatMap(fn ($g) => collect($g['items'])->pluck('url'))->all();
        $this->assertNotContains(route('projects.index'), $ownerUrls);

        $staffGroups = NavigationRegistry::forUser($staff);
        $staffUrls = collect($staffGroups)->flatMap(fn ($g) => collect($g['items'])->pluck('url'))->all();
        $this->assertNotContains(route('projects.index'), $staffUrls);
        $this->assertNotContains(route('ess.payslips.index'), $staffUrls);
    }

    public function test_payslip_renders_footer_note_payroll_group_and_blocks_other_employees(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenantWithUsers('p3slip');
        $otherStaff = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $staff->department_id,
            'company_role_id' => $staff->company_role_id,
            'name' => 'Other Employee',
            'email' => 'other@p3slip.test',
            'password' => Hash::make('Password123!'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        PayrollConfig::query()->create([
            'tenant_id' => $tenant->id,
            'allowance_rate_percent' => 10,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'bpjs_rate_percent' => 2,
            'tax_rate_percent' => 5,
            'tax_threshold' => 10000000,
            'late_penalty_per_day' => 0,
            'unpaid_leave_deduction_per_day' => 0,
            'payslip_footer_note' => 'Dokumen rahasia PT P3SLIP — berlaku tanpa tanda tangan basah.',
        ]);

        $group = PayrollGroup::defaultForTenant($tenant->id);
        $run = PayrollRun::query()->create([
            'tenant_id' => $tenant->id,
            'payroll_group_id' => $group->id,
            'period' => '2026-12',
            'payment_date' => '2026-12-28',
            'status' => 'Dibayar',
            'is_locked' => true,
            'total_gross' => 5500000,
            'total_deductions' => 100000,
            'total_net' => 5400000,
            'created_by' => $owner->id,
        ]);

        $item = PayrollItem::query()->create([
            'tenant_id' => $tenant->id,
            'payroll_run_id' => $run->id,
            'user_id' => $staff->id,
            'base_salary' => 5000000,
            'allowance' => 500000,
            'bpjs_deduction' => 100000,
            'tax_deduction' => 0,
            'net_salary' => 5400000,
            'payment_status' => 'Dibayar',
            'transfer_status' => 'Berhasil',
        ]);

        // Employee can view own payslip with Payroll Group & configured footer note
        $this->actingAs($staff)->get(route('ess.payslips.show', $item))
            ->assertOk()
            ->assertSee($group->name, false)
            ->assertSee('Dokumen rahasia PT P3SLIP', false);

        // NEGATIVE SECURITY: Another employee in the SAME tenant CANNOT view someone else's payslip
        $this->actingAs($otherStaff)->get(route('ess.payslips.show', $item))->assertStatus(403);
    }

    public function test_ten_roles_shell_localization_and_mobile_operator_navigation(): void
    {
        $this->seed();

        $roleMatrix = [
            ['superadmin@aerohr.id', route('superadmin.dashboard')],
            ['owner@nusantara.id', route('app.dashboard')],
            ['hr@nusantara.id', route('app.dashboard')],
            ['hrstaff@nusantara.id', route('hr.workspace')],
            ['finance@nusantara.id', route('app.payroll.index')],
            ['manager@nusantara.id', route('app.dashboard')],
            ['mandor@nusantara.id', route('factory.handover')],
            ['staff@nusantara.id', route('ess.dashboard')],
            ['operator@nusantara.id', route('factory.checklist')],
            ['pelamar@email.com', route('applicant.dashboard')],
        ];

        foreach ($roleMatrix as [$email, $url]) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $res = $this->actingAs($user)->get($url)->assertOk();
            $res->assertSee('aero-skip-link', false);
        }

        // Verify mobile bottom nav renders for Operator Pabrik and ID/EN switching works
        $operator = User::query()->where('email', 'operator@nusantara.id')->firstOrFail();
        $this->actingAs($operator)->get(route('ess.dashboard'))
            ->assertOk()
            ->assertSee('aero-mobile-nav', false);

        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $this->actingAs($owner)->get(route('locale.switch', 'en'))->assertRedirect();
        $this->actingAs($owner)->get(route('app.payroll.index'))
            ->assertOk()
            ->assertSee('Payroll Groups', false)
            ->assertSee('lang="en"', false);
    }

    public function test_historical_payslip_preserves_financial_amounts_and_snapshot_when_current_config_changes(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenantWithUsers('p3hist');

        $cfg = PayrollConfig::query()->create([
            'tenant_id' => $tenant->id,
            'allowance_rate_percent' => 10,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'bpjs_rate_percent' => 2,
            'tax_rate_percent' => 5,
            'tax_threshold' => 10000000,
            'late_penalty_per_day' => 0,
            'unpaid_leave_deduction_per_day' => 0,
            'payslip_footer_note' => 'Original Footer v1',
        ]);

        $group = PayrollGroup::defaultForTenant($tenant->id);
        $run = PayrollRun::query()->create([
            'tenant_id' => $tenant->id,
            'payroll_group_id' => $group->id,
            'period' => '2026-10',
            'cutoff_start_date' => '2026-10-01',
            'cutoff_end_date' => '2026-10-31',
            'payment_date' => '2026-10-28',
            'status' => 'Dibayar',
            'is_locked' => true,
            'total_gross' => 5500000,
            'total_deductions' => 100000,
            'total_net' => 5400000,
            'created_by' => $owner->id,
            'config_snapshot' => [
                'bpjs_rate_percent' => 2,
                'allowance_rate_percent' => 10,
                'cutoff_mode' => 'calendar_month',
                'cutoff_day' => 31,
            ],
        ]);

        $item = PayrollItem::query()->create([
            'tenant_id' => $tenant->id,
            'payroll_run_id' => $run->id,
            'user_id' => $staff->id,
            'base_salary' => 5000000,
            'allowance' => 500000,
            'bpjs_deduction' => 100000,
            'tax_deduction' => 0,
            'net_salary' => 5400000,
            'payment_status' => 'Dibayar',
            'transfer_status' => 'Berhasil',
        ]);

        // Mutate current config & group AFTER historical payroll was finalized
        $cfg->update(['bpjs_rate_percent' => 9, 'allowance_rate_percent' => 25]);
        $group->update(['cutoff_mode' => 'cutoff_day', 'cutoff_day' => 20]);

        // Historical payslip MUST still display historical amounts (5.400.000) and snapshot BPJS rate (2%), NOT mutated 9%
        $this->actingAs($staff)->get(route('ess.payslips.show', $item))
            ->assertOk()
            ->assertSee('5.400.000', false)
            ->assertSee('BPJS Karyawan (2%)', false)
            ->assertDontSee('BPJS Karyawan (9%)', false)
            ->assertSee('2026-10', false);
    }

    public function test_cross_tenant_employee_assignment_to_payroll_group_is_rejected(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithUsers('p3xa');
        [$tenantB, $ownerB, $staffB] = $this->makeTenantWithUsers('p3xb');

        $groupA = PayrollGroup::defaultForTenant($tenantA->id);
        $beforeCount = PayrollGroupAssignment::query()->count();

        $this->actingAs($ownerA)->post(route('app.payroll.groups.assign'), [
            'payroll_group_id' => $groupA->id,
            'user_id' => $staffB->id,
            'effective_start_date' => '2026-07-01',
        ])->assertStatus(404);

        $this->assertSame($beforeCount, PayrollGroupAssignment::query()->count());
    }

    public function test_public_branding_shows_ten_roles_and_production_login_hides_demo_credentials(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('AEROHR HRIS', false)
            ->assertSee('10 Role', false)
            ->assertDontSee('7 Role', false);

        // Simulate production environment: login MUST NOT expose demo buttons, demo email, or prefilled password
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $res = $this->get(route('login'))->assertOk();
            $res->assertSee('AEROHR HRIS', false);
            $res->assertDontSee('Klik Cepat Akun Demo', false);
            $res->assertDontSee('owner@nusantara.id', false);
            $res->assertDontSee('value="password"', false);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_sidebar_navigation_has_lucide_icons_and_user_scoped_collapse_persistence_for_all_ten_roles(): void
    {
        $this->seed();

        $emails = [
            'superadmin@aerohr.id',
            'owner@nusantara.id',
            'hr@nusantara.id',
            'hrstaff@nusantara.id',
            'finance@nusantara.id',
            'manager@nusantara.id',
            'mandor@nusantara.id',
            'staff@nusantara.id',
            'operator@nusantara.id',
            'pelamar@email.com',
        ];

        foreach ($emails as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $groups = NavigationRegistry::forUser($user);
            $this->assertNotEmpty($groups, "No nav groups for {$email}");
            foreach ($groups as $g) {
                foreach ($g['items'] as $item) {
                    $this->assertNotEmpty($item['icon'] ?? null, "Missing icon for {$email}: {$item['label']}");
                    $this->assertMatchesRegularExpression('/^[a-z0-9\-]+$/', $item['icon']);
                }
            }
        }

        $owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $expectedKey = 'aerohr_sidebar_collapsed_u' . $owner->id . '_t' . $owner->tenant_id;
        $this->actingAs($owner)->get(route('app.dashboard'))
            ->assertOk()
            ->assertSee('v2SidebarCollapseBtn', false)
            ->assertSee($expectedKey, false)
            ->assertSee('data-tooltip=', false)
            ->assertSee('viewBox="0 0 24 24"', false);
    }
}
