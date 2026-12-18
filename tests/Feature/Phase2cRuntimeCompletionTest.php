<?php

namespace Tests\Feature;

use App\Models\ApprovalAuthority;
use App\Models\CompanyHoliday;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\PayrollConfig;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\ApprovalWorkflowService;
use App\Services\LeavePolicyService;
use App\Services\WorkScheduleService;
use App\Support\TenantFormatting;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2cRuntimeCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenant(?string $planCode, string $slug, array $tenantOverrides = []): array
    {
        SubscriptionPlan::ensureDefaultTemplates();
        $plan = $planCode ? SubscriptionPlan::query()->where('code', $planCode)->firstOrFail() : null;

        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => $plan?->code ?? 'enterprise',
            'subscription_plan_id' => $plan?->id,
            'max_employees' => 100,
            'is_active' => true,
            ...$tenantOverrides,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => [
                'settings.manage', 'schedule.manage', 'payroll.manage', 'payroll.view',
                'payroll.approve_final', 'leave.approve_final', 'approvals.configure',
            ],
            'is_system' => true,
        ]);

        $staffRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Karyawan',
            'slug' => 'office_employee',
            'permissions' => [],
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
            'annual_leave_quota' => 12,
            'is_active' => true,
        ]);

        $staff = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $staffRole->id,
            'department_id' => $dept->id,
            'name' => "Staff {$slug}",
            'email' => "staff@{$slug}.test",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 3000000,
            'annual_leave_quota' => 12,
            'is_active' => true,
        ]);

        return [$tenant, $owner, $staff, $dept];
    }

    public function test_company_formatting_locale_precedence_and_branding_entitlement(): void
    {
        [$basicTenant, $basicOwner] = $this->makeTenant('basic', 'fmt-basic', [
            'timezone' => 'Asia/Jakarta',
            'default_locale' => 'id',
            'currency' => 'IDR',
            'date_format' => 'd/m/Y',
            'time_format' => 'H:i',
            'brand_primary_color' => '#112233',
        ]);

        [$proTenant, $proOwner] = $this->makeTenant('professional', 'fmt-pro', [
            'timezone' => 'Asia/Jayapura',
            'default_locale' => 'en',
            'currency' => 'USD',
            'date_format' => 'Y-m-d',
            'time_format' => 'h:i A',
            'display_name' => 'Pro Corp Brand',
            'brand_primary_color' => '#224466',
        ]);

        $utcMoment = Carbon::parse('2026-12-19 02:30:00', 'UTC');
        $this->assertSame('19/12/2026', TenantFormatting::formatDate($utcMoment, $basicTenant));
        $this->assertSame('09:30', TenantFormatting::formatTime($utcMoment, $basicTenant));
        $this->assertSame('Rp 1.500.000', TenantFormatting::formatMoney(1500000, $basicTenant));

        $this->assertSame('2026-12-19', TenantFormatting::formatDate($utcMoment, $proTenant));
        $this->assertSame('11:30 AM', TenantFormatting::formatTime($utcMoment, $proTenant));
        $this->assertSame('$ 1,500', TenantFormatting::formatMoney(1500, $proTenant));

        // Branding gated by entitlement
        $this->assertSame('#0066FF', TenantFormatting::branding($basicTenant)['primary_color']);
        $this->assertSame('#224466', TenantFormatting::branding($proTenant)['primary_color']);

        // Basic tenant blocked (403) from writing custom branding
        $this->actingAs($basicOwner)->patch(route('app.settings.company'), [
            'name' => 'PT Basic',
            'email' => 'admin@fmt-basic.test',
            'industry_type' => 'office',
            'display_name' => 'Unauthorized Brand',
        ])->assertForbidden();

        // Locale fallback uses tenant default_locale ('en') when no user session/cookie set
        $this->actingAs($proOwner)->get(route('app.dashboard'))->assertOk();
        $this->assertSame('en', app()->getLocale());
    }

    public function test_work_schedule_overnight_attribution_working_days_and_advanced_shifts_gate(): void
    {
        [$proTenant, $proOwner] = $this->makeTenant('professional', 'ws-pro');
        [$entTenant, $entOwner] = $this->makeTenant('enterprise', 'ws-ent');

        // Professional tenant blocked from creating Enterprise advanced/overnight factory shift
        $this->actingAs($proOwner)->post(route('app.attendance.shifts.store'), [
            'name' => 'Shift Malam Pabrik',
            'schedule_type' => 'factory',
            'start_time' => '22:00',
            'end_time' => '06:00',
            'late_tolerance_minutes' => 15,
        ])->assertForbidden();

        // Enterprise tenant allowed
        $this->actingAs($entOwner)->post(route('app.attendance.shifts.store'), [
            'name' => 'Shift Malam Pabrik',
            'schedule_type' => 'factory',
            'start_time' => '22:00',
            'end_time' => '06:00',
            'late_tolerance_minutes' => 15,
            'working_days' => [1, 2, 3, 4, 5],
        ])->assertRedirect();

        $shift = WorkShift::query()->where('tenant_id', $entTenant->id)->firstOrFail();

        // Overnight early-morning punch (01:30 on Dec 20) attributes to Dec 19 work date
        $punch = Carbon::parse('2026-12-20 01:30:00', 'Asia/Jakarta');
        $this->assertSame('2026-12-19', WorkScheduleService::resolveAttendanceDate($shift, $punch, 'Asia/Jakarta'));

        // Rest day (Sunday Dec 20) & company holiday detection
        $this->assertFalse(WorkScheduleService::isWorkingDay($shift, '2026-12-20', $entTenant->id)['is_working_day']);
        CompanyHoliday::query()->create([
            'tenant_id' => $entTenant->id,
            'name' => 'Cuti Bersama Natal',
            'holiday_date' => '2026-12-24',
            'is_national' => false,
            'holiday_type' => 'collective_leave',
        ]);
        $this->assertFalse(WorkScheduleService::isWorkingDay($shift, '2026-12-24', $entTenant->id)['is_working_day']);
        $this->assertTrue(WorkScheduleService::isWorkingDay($shift, '2026-12-23', $entTenant->id)['is_working_day']);
    }

    public function test_attendance_policy_runtime_enforcement_in_ess(): void
    {
        [$tenant, , $staff] = $this->makeTenant('enterprise', 'att-pol', [
            'attendance_policy' => [
                'allowed_methods' => ['gps', 'selfie'],
                'require_geofence' => true,
                'require_selfie' => true,
                'allow_correction' => true,
                'correction_max_days' => 3,
            ],
        ]);

        OfficeLocation::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Kantor Pusat',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'radius_meters' => 200,
            'is_active' => true,
        ]);

        // Manual clock-in without GPS/selfie rejected by server policy
        $this->actingAs($staff)->post(route('ess.clock'), ['mood' => 'fokus'])
            ->assertSessionHasErrors('attendance');

        // Attendance correction older than correction_max_days (3 days) rejected
        $this->actingAs($staff)->post(route('ess.requests.attendance-correction'), [
            'correction_date' => now()->subDays(10)->toDateString(),
            'requested_clock_in' => '08:00',
            'reason' => 'Lupa absen lama',
        ])->assertSessionHasErrors('correction_date');
    }

    public function test_leave_policy_engine_balance_deduction_guard_and_restoration(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenant('enterprise', 'lv-eng');

        // 2026-12-21 (Mon) to 2026-12-25 (Fri) = 5 weekdays, minus Dec 25 holiday = 4 working days
        CompanyHoliday::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Hari Natal',
            'holiday_date' => '2026-12-25',
            'is_national' => true,
        ]);
        $this->assertSame(4, LeavePolicyService::calculateWorkingLeaveDays($tenant->id, '2026-12-21', '2026-12-25'));

        // Eligibility & rollover check
        $policy = LeavePolicy::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Cuti Tahunan',
            'annual_quota' => 12,
            'accrual_type' => 'Tahunan',
            'carry_forward_limit' => 3,
            'eligibility_months' => 12,
            'approval_flow' => 'Manager -> HR',
            'is_active' => true,
        ]);
        $staff->update(['join_date' => now()->subMonths(3)->toDateString()]);
        $this->assertFalse(LeavePolicyService::checkEligibility($staff, $policy)['eligible']);

        $rollover = LeavePolicyService::computePeriodRollover(5, $policy);
        $this->assertSame(3, $rollover['carried_forward']);
        $this->assertSame(2, $rollover['expired_days']);
        $this->assertSame(15, $rollover['total_balance']);

        // Duplicate balance deduction guard + restoration on rejection
        $leave = LeaveRequest::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-22',
            'days_count' => 2,
            'reason' => 'Liburan',
            'status' => 'Menunggu HR',
            'balance_deducted' => false,
        ]);

        // Approve twice -> balance deducted ONLY ONCE (12 -> 10, NOT 8!)
        $this->actingAs($owner)->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(10, $staff->fresh()->annual_leave_quota);
        $this->actingAs($owner)->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(10, $staff->fresh()->annual_leave_quota);

        // Reject after deduction -> balance restored (10 -> 12)
        $this->actingAs($owner)->patch(route('app.approvals.leaves.review', $leave), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame(12, $staff->fresh()->annual_leave_quota);
    }

    public function test_payroll_cutoff_unpaid_leave_proration_snapshot_and_approval_version_binding(): void
    {
        [$tenant, $owner, $staff, $dept] = $this->makeTenant('enterprise', 'pay-2c');

        // Mid-period joiner (joined Dec 11 of cutoff window Nov 21..Dec 20 = 30 days, active 10 days)
        $staff->update(['join_date' => '2026-12-11', 'base_salary' => 3000000]);

        PayrollConfig::query()->create([
            'tenant_id' => $tenant->id,
            'allowance_rate_percent' => 0,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'bpjs_rate_percent' => 0,
            'tax_rate_percent' => 0,
            'tax_threshold' => 10000000,
            'late_penalty_per_day' => 0,
            'unpaid_leave_deduction_per_day' => 100000,
            'cutoff_mode' => 'cutoff_day',
            'cutoff_day' => 20,
            'proration_mode' => 'calendar_days',
            'rounding_unit' => 100,
        ]);

        // Approved unpaid leave inside Nov 21..Dec 20 cutoff window
        LeaveRequest::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'type' => 'Cuti Tanpa Gaji',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'days_count' => 1,
            'reason' => 'Urusan pribadi',
            'status' => 'Disetujui',
            'is_paid' => false,
        ]);

        $this->actingAs($owner)->post(route('app.payroll.generate'), ['period' => '2026-12'])->assertRedirect();

        $run = PayrollRun::query()->where('tenant_id', $tenant->id)->where('period', '2026-12')->firstOrFail();
        $this->assertSame('2026-11-21', $run->cutoff_start_date->toDateString());
        $this->assertSame('2026-12-20', $run->cutoff_end_date->toDateString());
        $this->assertSame(20, $run->config_snapshot['cutoff_day']);

        $staffItem = PayrollItem::query()->where('payroll_run_id', $run->id)->where('user_id', $staff->id)->firstOrFail();
        $this->assertSame(1000000, $staffItem->base_salary); // Prorated 10/30 of 3,000,000
        $this->assertSame(100000, $staffItem->other_deduction); // 1 unpaid leave day * 100,000
        $this->assertSame(900000, $staffItem->net_salary);

        // Approval workflow version-binding: v1 specific_user = approver1 -> update to v2 specific_user = approver2
        $approver1 = User::query()->create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'name' => 'Approver V1',
            'email' => 'app1@pay-2c.test', 'password' => Hash::make('secret123'), 'account_type' => 'company', 'is_active' => true,
        ]);
        $approver2 = User::query()->create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'name' => 'Approver V2',
            'email' => 'app2@pay-2c.test', 'password' => Hash::make('secret123'), 'account_type' => 'company', 'is_active' => true,
        ]);

        ApprovalAuthority::query()->create([
            'tenant_id' => $tenant->id, 'workflow_type' => 'leave', 'stage_order' => 1, 'stage_name' => 'V1',
            'approver_type' => 'specific_user', 'approver_role_slug' => 'hr_manager', 'approver_user_id' => $approver1->id, 'workflow_version' => 1, 'is_active' => true,
        ]);

        $v1Snapshot = ApprovalWorkflowService::captureSnapshot($tenant->id, 'leave', $staff);
        $this->assertSame(1, $v1Snapshot['workflow_version']);

        // Update live workflow to v2 (approver2)
        ApprovalAuthority::query()->where('tenant_id', $tenant->id)->where('workflow_type', 'leave')->update([
            'approver_user_id' => $approver2->id, 'workflow_version' => 2,
        ]);
        $v2Snapshot = ApprovalWorkflowService::captureSnapshot($tenant->id, 'leave', $staff);
        $this->assertSame(2, $v2Snapshot['workflow_version']);

        // Existing pending v1 request stays bound to approver1 (rejects approver2 & self-approval)
        $this->assertTrue(ApprovalWorkflowService::canApproveWithSnapshot($approver1, 'leave', $v1Snapshot, 1, $staff));
        $this->assertFalse(ApprovalWorkflowService::canApproveWithSnapshot($approver2, 'leave', $v1Snapshot, 1, $staff));
        $this->assertFalse(ApprovalWorkflowService::canApproveWithSnapshot($staff, 'leave', $v1Snapshot, 1, $staff));

        // New v2 request follows approver2
        $this->assertTrue(ApprovalWorkflowService::canApproveWithSnapshot($approver2, 'leave', $v2Snapshot, 1, $staff));
        $this->assertFalse(ApprovalWorkflowService::canApproveWithSnapshot($approver1, 'leave', $v2Snapshot, 1, $staff));
    }
}
