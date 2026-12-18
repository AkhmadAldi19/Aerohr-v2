<?php

namespace Tests\Feature;

use App\Http\Controllers\PayrollV2Controller;
use App\Models\ApprovalAuthority;
use App\Models\ClaimRequest;
use App\Models\CompanyHoliday;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollConfig;
use App\Models\PayrollItem;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2cFinalAuditTest extends TestCase
{
    use RefreshDatabase;

    private function makeEnterpriseTenant(string $slug): array
    {
        SubscriptionPlan::ensureDefaultTemplates();
        $plan = SubscriptionPlan::query()->where('code', 'enterprise')->firstOrFail();

        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'subscription_plan_id' => $plan->id,
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => ['leave.approve_final', 'payroll.manage', 'payroll.view', 'payroll.approve_final', 'factory.instructions', 'factory.issues'],
            'is_system' => true,
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => "Ops {$slug}",
            'workspace_mode' => 'office',
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'department_id' => $dept->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 6000000,
            'annual_leave_quota' => 10,
            'is_active' => true,
        ]);

        $staff = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'name' => "Staff {$slug}",
            'email' => "staff@{$slug}.test",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 4000000,
            'annual_leave_quota' => 10,
            'is_active' => true,
        ]);

        return [$tenant, $owner, $staff];
    }

    public function test_legacy_leave_balance_nullable_safety_on_reapprove_and_reject(): void
    {
        [$tenant, $owner, $staff] = $this->makeEnterpriseTenant('lv-leg');

        // Legacy already-approved leave with NULL balance_deducted (pre-0020 row)
        $legacyApproved = LeaveRequest::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'days_count' => 2,
            'reason' => 'Legacy',
            'status' => 'Disetujui',
            'balance_deducted' => null,
            'is_paid' => null,
        ]);

        // Re-approving legacy approved leave MUST NOT deduct balance again (stays 10)
        $this->actingAs($owner)->patch(route('app.approvals.leaves.review', $legacyApproved), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(10, $staff->fresh()->annual_leave_quota);

        // Rejecting legacy row with NULL balance_deducted MUST NOT falsely restore unknown balance (stays 10)
        $this->actingAs($owner)->patch(route('app.approvals.leaves.review', $legacyApproved), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame(10, $staff->fresh()->annual_leave_quota);
    }

    public function test_payroll_cutoff_adjacent_periods_have_zero_gaps_and_zero_overlaps(): void
    {
        foreach ([1, 15, 24, 25, 26, 28, 30, 31] as $cutoff) {
            // Leap year Feb -> Mar + Dec -> Jan transition (explicit cutoff_day mode)
            foreach ([['2024-01', '2024-02'], ['2024-02', '2024-03'], ['2026-12', '2027-01']] as [$p1, $p2]) {
                $w1 = PayrollV2Controller::resolveCutoffWindow($p1, $cutoff, 'cutoff_day');
                $w2 = PayrollV2Controller::resolveCutoffWindow($p2, $cutoff, 'cutoff_day');

                // Period 2 start must be EXACTLY 1 day after Period 1 end (zero gap, zero overlap)
                $this->assertSame(
                    $w1['end']->copy()->startOfDay()->addDay()->toDateString(),
                    $w2['start']->copy()->startOfDay()->toDateString(),
                    "Mismatch for cutoff={$cutoff} between {$p1} and {$p2}"
                );
            }
        }
        // Explicit calendar_month mode always yields full calendar month regardless of cutoff_day
        $cal = PayrollV2Controller::resolveCutoffWindow('2026-02', 20, 'calendar_month');
        $this->assertSame('2026-02-01', $cal['start']->toDateString());
        $this->assertSame('2026-02-28', $cal['end']->toDateString());
        $this->assertSame('calendar_month', $cal['mode']);
    }

    public function test_distinct_payroll_proration_modes_working_vs_calendar_vs_none(): void
    {
        [$tenant, $owner, $staff] = $this->makeEnterpriseTenant('pror-2cf');

        // December 2026 (31 calendar days, 23 weekdays minus Dec 25 holiday = 22 working days)
        CompanyHoliday::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Natal',
            'holiday_date' => '2026-12-25',
            'is_national' => true,
        ]);

        // Employee joined Dec 16, 2026 (16 calendar days remaining; 11 working days remaining excluding Dec 25)
        $staff->update(['join_date' => '2026-12-16', 'base_salary' => 2200000]);

        $cfg = PayrollConfig::query()->create([
            'tenant_id' => $tenant->id,
            'allowance_rate_percent' => 0,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'bpjs_rate_percent' => 0,
            'tax_rate_percent' => 0,
            'tax_threshold' => 10000000,
            'late_penalty_per_day' => 0,
            'unpaid_leave_deduction_per_day' => 0,
            'cutoff_day' => 31,
            'proration_mode' => 'working_days',
            'rounding_unit' => 1,
        ]);

        $this->actingAs($owner)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();
        $workingBase = PayrollItem::query()->where('tenant_id', $tenant->id)->where('user_id', $staff->id)->value('base_salary');
        $this->assertSame(1100000, $workingBase); // 11/22 of 2,200,000

        $cfg->update(['proration_mode' => 'calendar_days']);
        $this->actingAs($owner)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();
        $calendarBase = PayrollItem::query()->where('tenant_id', $tenant->id)->where('user_id', $staff->id)->value('base_salary');
        $this->assertNotSame($workingBase, $calendarBase);

        $cfg->update(['proration_mode' => 'none']);
        $this->actingAs($owner)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();
        $noneBase = PayrollItem::query()->where('tenant_id', $tenant->id)->where('user_id', $staff->id)->value('base_salary');
        $this->assertSame(2200000, $noneBase);
    }

    public function test_overtime_and_claim_snapshot_capture_and_reports_advanced_gate(): void
    {
        [$tenant, $owner, $staff] = $this->makeEnterpriseTenant('snap-adv');

        ApprovalAuthority::query()->create([
            'tenant_id' => $tenant->id, 'workflow_type' => 'overtime', 'stage_order' => 1, 'stage_name' => 'OT Stage',
            'approver_type' => 'role', 'approver_role_slug' => 'hr_manager', 'workflow_version' => 3, 'is_active' => true,
        ]);
        ApprovalAuthority::query()->create([
            'tenant_id' => $tenant->id, 'workflow_type' => 'claim', 'stage_order' => 1, 'stage_name' => 'Claim Stage',
            'approver_type' => 'role', 'approver_role_slug' => 'finance_payroll', 'workflow_version' => 2, 'is_active' => true,
        ]);

        $this->actingAs($staff)->post(route('ess.requests.overtime'), [
            'overtime_date' => '2026-12-19', 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'reason' => 'Deploy',
        ])->assertRedirect();
        $this->actingAs($staff)->post(route('ess.requests.claim'), [
            'category' => 'Transportasi', 'amount' => 50000, 'claim_date' => '2026-12-19', 'description' => 'Taksi',
        ])->assertRedirect();

        $ot = OvertimeRequest::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $claim = ClaimRequest::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(3, $ot->workflow_version);
        $this->assertIsArray($ot->workflow_snapshot);
        $this->assertSame(2, $claim->workflow_version);
        $this->assertIsArray($claim->workflow_snapshot);

        // Enterprise tenant with factory_operations enabled but reports_advanced disabled -> 403 on production/issues CSV
        $tenant->update(['enabled_modules' => ['employees', 'attendance', 'reports_basic', 'factory_operations']]);
        EntitlementService::clearCache($tenant->id);

        $this->actingAs($owner->fresh())->get(route('app.reports.export', 'production'))->assertForbidden();
        $this->actingAs($owner->fresh())->get(route('app.reports.export', 'issues'))->assertForbidden();
        $this->actingAs($owner->fresh())->get(route('app.reports.export', 'employees'))->assertOk();
    }
}
