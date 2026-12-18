<?php

namespace Tests\Feature;

use App\Models\ApprovalAuthority;
use App\Models\ClaimRequest;
use App\Models\CompanyHoliday;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollConfig;
use App\Models\PayrollGroup;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\PayrollGroupService;
use App\Services\PayrollPaymentScheduleService;
use App\Services\PayrollPeriodService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2cgMultiFrequencyPayrollTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenant(string $slug): array
    {
        SubscriptionPlan::ensureDefaultTemplates();
        $entPlan = SubscriptionPlan::query()->where('code', 'enterprise')->firstOrFail();

        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'subscription_plan_id' => $entPlan->id,
            'max_employees' => 200,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => ['payroll.manage', 'payroll.view', 'payroll.approve_final', 'leave.approve_final', 'claim.approve_final'],
            'is_system' => true,
        ]);
        $hrRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'HR Manager',
            'slug' => 'hr_manager',
            'permissions' => ['leave.approve_l1', 'leave.approve_final', 'claim.approve_l1', 'claim.approve_final'],
            'is_system' => true,
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => "Prod {$slug}",
            'workspace_mode' => 'field',
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id, 'company_role_id' => $ownerRole->id, 'department_id' => $dept->id,
            'name' => "Owner {$slug}", 'email' => "owner@{$slug}.test", 'password' => Hash::make('secret123'),
            'account_type' => 'company', 'base_salary' => 6000000, 'is_active' => true,
        ]);
        $hr1 = User::query()->create([
            'tenant_id' => $tenant->id, 'company_role_id' => $hrRole->id, 'department_id' => $dept->id,
            'name' => "HR1 {$slug}", 'email' => "hr1@{$slug}.test", 'password' => Hash::make('secret123'),
            'account_type' => 'company', 'base_salary' => 4500000, 'is_active' => true,
        ]);
        $hr2 = User::query()->create([
            'tenant_id' => $tenant->id, 'company_role_id' => $hrRole->id, 'department_id' => $dept->id,
            'name' => "HR2 {$slug}", 'email' => "hr2@{$slug}.test", 'password' => Hash::make('secret123'),
            'account_type' => 'company', 'base_salary' => 4500000, 'is_active' => true,
        ]);
        $staff = User::query()->create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id,
            'name' => "Staff {$slug}", 'email' => "staff@{$slug}.test", 'password' => Hash::make('secret123'),
            'account_type' => 'company', 'base_salary' => 3000000, 'annual_leave_quota' => 12, 'is_active' => true,
        ]);

        return [$tenant, $owner, $hr1, $hr2, $staff, $dept];
    }

    public function test_approval_center_runtime_enforces_snapshot_and_blocks_self_approval(): void
    {
        [$tenant, , $hr1, $hr2, $staff] = $this->seedTenant('app-rt');

        // Configure v1 leave, overtime, claim workflows -> specific_user = hr1
        foreach (['leave', 'overtime', 'claim'] as $wf) {
            ApprovalAuthority::query()->create([
                'tenant_id' => $tenant->id, 'workflow_type' => $wf, 'stage_order' => 2,
                'stage_name' => 'Stage 2 V1', 'approver_type' => 'specific_user',
                'approver_role_slug' => 'hr_manager', 'approver_user_id' => $hr1->id,
                'workflow_version' => 1, 'is_active' => true,
            ]);
        }

        // Staff submits leave, overtime, claim under v1
        $this->actingAs($staff)->post(route('ess.requests.leave'), [
            'type' => 'Cuti Tahunan', 'start_date' => '2026-12-21', 'end_date' => '2026-12-22', 'reason' => 'V1 leave',
        ])->assertRedirect();
        $this->actingAs($staff)->post(route('ess.requests.overtime'), [
            'overtime_date' => '2026-12-21', 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'reason' => 'V1 OT',
        ])->assertRedirect();
        $this->actingAs($staff)->post(route('ess.requests.claim'), [
            'category' => 'Transportasi', 'amount' => 50000, 'claim_date' => '2026-12-21', 'description' => 'V1 Claim',
        ])->assertRedirect();

        $leaveV1 = LeaveRequest::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $otV1 = OvertimeRequest::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $claimV1 = ClaimRequest::query()->where('tenant_id', $tenant->id)->firstOrFail();

        // Update all workflows to v2 -> specific_user = hr2
        ApprovalAuthority::query()->where('tenant_id', $tenant->id)->update([
            'approver_user_id' => $hr2->id, 'workflow_version' => 2,
        ]);

        // HR2 (v2 approver) MUST BE REJECTED (403) on v1-bound requests!
        $this->actingAs($hr2)->patch(route('app.approvals.leaves.review', $leaveV1), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($hr2)->patch(route('app.approvals.overtimes.review', $otV1), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($hr2)->patch(route('app.approvals.claims.review', $claimV1), ['decision' => 'approve'])->assertForbidden();

        // HR1 (v1 approver) SUCCEEDS on v1-bound requests!
        $this->actingAs($hr1)->patch(route('app.approvals.leaves.review', $leaveV1), ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($hr1)->patch(route('app.approvals.overtimes.review', $otV1), ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($hr1)->patch(route('app.approvals.claims.review', $claimV1), ['decision' => 'approve'])->assertRedirect();

        $this->assertSame('Disetujui', $leaveV1->fresh()->status);
        $this->assertSame('Disetujui', $otV1->fresh()->status);
        $this->assertSame('Disetujui', $claimV1->fresh()->status);

        // Self-approval MUST BE REJECTED (403) even when user holds final approval permission
        $hr1OwnLeave = LeaveRequest::query()->create([
            'tenant_id' => $tenant->id, 'user_id' => $hr1->id, 'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'days_count' => 1,
            'reason' => 'Self test', 'status' => 'Menunggu HR',
        ]);
        $this->actingAs($hr1)->patch(route('app.approvals.leaves.review', $hr1OwnLeave), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_employee_specific_six_day_factory_shift_proration_denominator(): void
    {
        [$tenant, $owner, , , $staff] = $this->seedTenant('pror-6d');

        // 6-day factory shift (Mon-Sat = [1,2,3,4,5,6])
        $factoryShift = WorkShift::query()->create([
            'tenant_id' => $tenant->id, 'name' => 'Factory 6-Day', 'schedule_type' => 'factory',
            'start_time' => '07:00:00', 'end_time' => '15:00:00', 'late_tolerance_minutes' => 15,
            'working_days' => [1, 2, 3, 4, 5, 6], 'is_active' => true,
        ]);

        // Dec 2026 has 27 Mon-Sat days; joined Dec 18 -> 12 Mon-Sat days remaining (18,19,21..26,28..31)
        $staff->update(['work_shift_id' => $factoryShift->id, 'join_date' => '2026-12-18', 'base_salary' => 2700000]);

        PayrollConfig::query()->create([
            'tenant_id' => $tenant->id, 'allowance_rate_percent' => 0, 'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5, 'bpjs_rate_percent' => 0, 'tax_rate_percent' => 0,
            'tax_threshold' => 10000000, 'late_penalty_per_day' => 0, 'unpaid_leave_deduction_per_day' => 0,
            'cutoff_mode' => 'calendar_month', 'cutoff_day' => 31, 'proration_mode' => 'working_days', 'rounding_unit' => 1,
        ]);

        $this->actingAs($owner)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();
        $item = PayrollItem::query()->where('tenant_id', $tenant->id)->where('user_id', $staff->id)->firstOrFail();

        // Exact 12 / 27 * 2,700,000 = 1,200,000 (proves 6-day employee-specific denominator, NOT global Mon-Fri!)
        $this->assertSame(1200000, $item->base_salary);
    }

    public function test_multi_frequency_payroll_periods_payment_schedule_groups_and_conversion_guard(): void
    {
        [$tenant, $owner, , , $staff] = $this->seedTenant('mf-pay');

        // 1. Weekly (7-day continuous across month/year boundary)
        $weekly = PayrollPeriodService::generateCyclePeriods('weekly', '2026-12-21', '2026-12-21', '2027-01-10');
        $this->assertCount(3, $weekly);
        $this->assertSame('2026-12-21', $weekly[0]['start']->toDateString());
        $this->assertSame('2026-12-27', $weekly[0]['end']->toDateString());
        $this->assertSame('2026-12-28', $weekly[1]['start']->toDateString());
        $this->assertSame('2027-01-03', $weekly[1]['end']->toDateString());

        // 2. Biweekly (14-day continuous — does NOT reset on Feb 1!)
        $biweekly = PayrollPeriodService::generateCyclePeriods('biweekly', '2026-01-01', '2026-01-01', '2026-02-11');
        $this->assertCount(3, $biweekly);
        $this->assertSame('2026-01-29', $biweekly[2]['start']->toDateString());
        $this->assertSame('2026-02-11', $biweekly[2]['end']->toDateString());

        // 3. Semi-monthly (2 non-empty periods covering complete Feb 2024 leap year)
        $semi = PayrollPeriodService::resolveSemiMonthlyPeriods('2024-02', 15);
        $this->assertSame('2024-02-01', $semi[0]['start']->toDateString());
        $this->assertSame('2024-02-15', $semi[0]['end']->toDateString());
        $this->assertSame('2024-02-16', $semi[1]['start']->toDateString());
        $this->assertSame('2024-02-29', $semi[1]['end']->toDateString());

        // 4. Explicit monthly cutoff_mode = cutoff_day with day 30 clamped on Feb 2026 (28 days)
        $febCutoff = PayrollPeriodService::resolveMonthlyPeriod('2026-02', 'cutoff_day', 30);
        $this->assertSame('2026-01-31', $febCutoff['start']->toDateString());
        $this->assertSame('2026-02-28', $febCutoff['end']->toDateString());
        $marCutoff = PayrollPeriodService::resolveMonthlyPeriod('2026-03', 'cutoff_day', 30);
        $this->assertSame('2026-03-01', $marCutoff['start']->toDateString());
        $this->assertSame('2026-03-30', $marCutoff['end']->toDateString());

        // 5. PayrollGroup + Effective-dated Assignment + Transfer (no overlapping primary)
        $defaultGroup = PayrollGroup::defaultForTenant($tenant->id);
        $biweeklyGroup = PayrollGroup::query()->create([
            'tenant_id' => $tenant->id, 'code' => 'factory-biweekly', 'name' => 'Factory Biweekly',
            'payroll_frequency' => 'biweekly', 'salary_basis_policy' => 'daily',
            'cycle_anchor_date' => '2026-01-01', 'payment_schedule_type' => 'days_after_period_end',
            'payment_day_value' => 2, 'weekend_adjustment' => 'previous_working_day',
            'holiday_adjustment' => 'previous_working_day', 'is_active' => true,
        ]);

        PayrollGroupService::assignEmployee($defaultGroup, $staff, '2026-01-01', $owner->id);
        PayrollGroupService::assignEmployee($biweeklyGroup, $staff, '2026-06-01', $owner->id);

        $this->assertSame($defaultGroup->id, PayrollGroupService::resolveGroupForEmployee($staff, '2026-05-15')->id);
        $this->assertSame($biweeklyGroup->id, PayrollGroupService::resolveGroupForEmployee($staff, '2026-06-15')->id);

        // 6. Payment Schedule Service: Dec 26 2026 is Saturday + Dec 25 is Holiday -> previous_working_day = Dec 24 (Thu)
        CompanyHoliday::query()->create([
            'tenant_id' => $tenant->id, 'name' => 'Natal', 'holiday_date' => '2026-12-25', 'is_national' => true,
        ]);
        $payDate = PayrollPaymentScheduleService::resolvePaymentDate(
            $biweeklyGroup,
            Carbon::parse('2026-12-11'),
            Carbon::parse('2026-12-24') // +2 days = Dec 26 (Sat) -> adjust back past Dec 25 (Holiday) -> Dec 24 (Thu)
        );
        $this->assertSame('2026-12-24', $payDate->toDateString());

        // 7. Unapproved salary_basis (monthly) + payroll_frequency (biweekly) MUST BE BLOCKED cleanly!
        $compatBlocked = PayrollGroupService::validateCompensationCompatibility('monthly', 'biweekly');
        $this->assertFalse($compatBlocked['allowed']);
        $this->assertTrue(PayrollGroupService::validateCompensationCompatibility('daily', 'biweekly')['allowed']);

        $this->actingAs($owner)->post(route('app.payroll.generate'), [
            'period' => '2026-12',
            'payroll_group_id' => $biweeklyGroup->id,
        ])->assertSessionHasErrors('payroll');

        // 8. Monthly/Annual aggregation helper across multiple runs
        PayrollRun::query()->create([
            'tenant_id' => $tenant->id, 'period' => '2026-11', 'period_code' => '2026-11',
            'payroll_group_id' => $defaultGroup->id, 'status' => 'Dibayar', 'is_locked' => true,
            'total_gross' => 10000000, 'total_deductions' => 500000, 'total_net' => 9500000, 'created_by' => $owner->id,
        ]);
        $agg = PayrollGroupService::aggregateRuns($tenant->id, '2026');
        $this->assertSame(1, $agg['run_count']);
        $this->assertSame(9500000, $agg['total_net']);
    }
}
