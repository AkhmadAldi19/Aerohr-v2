<?php

namespace Tests\Feature;

use App\Models\ApprovalAuthority;
use App\Models\AttendanceLog;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\IntegrationConfig;
use App\Models\LeaveRequest;
use App\Models\PayrollConfig;
use App\Models\PayrollItem;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Phase2FinalAuditSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_random_invalid_webhook_keys_cannot_bypass_ip_rate_limit(): void
    {
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MIN, 2);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_DEFAULT, 2);
        PlatformSetting::setValue(PlatformSetting::KEY_WEBHOOK_RATE_MAX, 100);

        $payload = ['employee_code' => 'EMP-001', 'attendance_date' => '2026-12-19', 'clock_in' => '08:00'];

        // Two requests with DIFFERENT random invalid API keys share the IP bucket
        $this->withHeaders(['X-Aero-Integration-Key' => 'random_invalid_key_1'])
            ->postJson(route('integrations.attendance-push'), $payload)
            ->assertStatus(401);

        $this->withHeaders(['X-Aero-Integration-Key' => 'random_invalid_key_2'])
            ->postJson(route('integrations.attendance-push'), $payload)
            ->assertStatus(401);

        // Third request with ANOTHER random invalid key hits 429 on the shared IP bucket
        $this->withHeaders(['X-Aero-Integration-Key' => 'random_invalid_key_3'])
            ->postJson(route('integrations.attendance-push'), $payload)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        RateLimiter::clear('attendance-webhook');
    }

    public function test_duplicate_attendance_webhook_is_idempotent(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'PT Idempotent',
            'slug' => 'pt-idempotent',
            'email' => 'admin@idempotent.test',
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $emp = User::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Operator 1',
            'email' => 'op1@idempotent.test',
            'employee_code' => 'OP-101',
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        $rawKey = 'aero_idempotent_secret_key';
        IntegrationConfig::query()->create([
            'tenant_id' => $tenant->id,
            'provider' => 'fingerprint_machine',
            'label' => 'Mesin Line 1',
            'api_key' => 'hmac:'.hash_hmac('sha256', $rawKey, (string) config('app.key')),
            'is_enabled' => true,
            'rate_limit_per_minute' => 60,
        ]);

        $payload = ['employee_code' => 'OP-101', 'attendance_date' => '2026-12-19', 'clock_in' => '07:55'];
        $this->withHeaders(['X-Aero-Integration-Key' => $rawKey])->postJson(route('integrations.attendance-push'), $payload)->assertOk();
        $this->withHeaders(['X-Aero-Integration-Key' => $rawKey])->postJson(route('integrations.attendance-push'), $payload)->assertOk();

        $this->assertSame(1, AttendanceLog::query()->where('tenant_id', $tenant->id)->where('user_id', $emp->id)->count());
    }

    public function test_newly_registered_company_receives_basic_plan_not_unrestricted_legacy(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();

        $this->post(route('register.attempt'), [
            'company_name' => 'PT Baru Registrasi',
            'industry_type' => 'office',
            'name' => 'Budi Owner',
            'email' => 'budi@barureg.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('app.dashboard'));

        $tenant = Tenant::query()->where('email', 'budi@barureg.test')->firstOrFail();
        $basicPlan = SubscriptionPlan::query()->where('code', 'basic')->firstOrFail();

        $this->assertSame($basicPlan->id, $tenant->subscription_plan_id);
        $this->assertSame('basic', $tenant->plan_slug);
        $this->assertFalse(EntitlementService::isModuleEnabled($tenant, 'factory_operations'));
        $this->assertFalse(EntitlementService::isModuleEnabled($tenant, 'payroll'));
        $this->assertTrue(EntitlementService::isModuleEnabled($tenant, 'employees'));
    }

    public function test_payroll_rounding_unit_and_approval_workflow_version_safety(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'PT Payroll Approval',
            'slug' => 'pt-pay-app',
            'email' => 'admin@payapp.test',
            'industry_type' => 'office',
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => ['payroll.manage', 'payroll.view', 'payroll.approve_final', 'approvals.configure'],
            'is_system' => true,
        ]);
        $hrRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'HR Manager',
            'slug' => 'hr_manager',
            'permissions' => ['leave.approve_final'],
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
            'name' => 'Finance Dept',
            'workspace_mode' => 'office',
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'department_id' => $dept->id,
            'name' => 'Owner Pay',
            'email' => 'owner@payapp.test',
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 5000123,
            'is_active' => true,
        ]);
        $hr = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $hrRole->id,
            'department_id' => $dept->id,
            'name' => 'HR Mgr',
            'email' => 'hr@payapp.test',
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 4000000,
            'is_active' => true,
        ]);
        $staff = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $staffRole->id,
            'department_id' => $dept->id,
            'name' => 'Staff A',
            'email' => 'staff@payapp.test',
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'base_salary' => 3000000,
            'is_active' => true,
        ]);

        // Set payroll rounding_unit = 1000 and generate Draft payroll
        PayrollConfig::query()->create([
            'tenant_id' => $tenant->id,
            'allowance_rate_percent' => 10,
            'overtime_divisor_hours' => 173,
            'overtime_multiplier' => 1.5,
            'bpjs_rate_percent' => 3,
            'tax_rate_percent' => 0,
            'tax_threshold' => 10000000,
            'late_penalty_per_day' => 0,
            'unpaid_leave_deduction_per_day' => 0,
            'rounding_unit' => 1000,
        ]);

        $this->actingAs($owner)
            ->post(route('app.payroll.generate'), ['period' => '2026-12'])
            ->assertRedirect();

        $ownerItem = PayrollItem::query()->where('tenant_id', $tenant->id)->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame(0, $ownerItem->net_salary % 1000);

        // Approval workflow v1 -> pending request -> updated to v2 (specific_user = hr) -> staff still cannot self-approve
        ApprovalAuthority::query()->create([
            'tenant_id' => $tenant->id,
            'workflow_type' => 'leave',
            'stage_order' => 1,
            'stage_name' => 'Stage 1 v1',
            'approver_type' => 'role',
            'approver_role_slug' => 'hr_manager',
            'workflow_version' => 1,
            'is_active' => true,
        ]);

        $pendingLeave = LeaveRequest::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-23',
            'days_count' => 2,
            'reason' => 'Keperluan keluarga',
            'status' => 'Menunggu',
        ]);

        // Update workflow to v2 using specific_user = hr
        $this->actingAs($owner)
            ->post(route('app.roles.approval-authorities.store'), [
                'workflow_type' => 'leave',
                'stage_order' => 1,
                'stage_name' => 'Stage 1 v2',
                'approver_type' => 'specific_user',
                'approver_user_id' => $hr->id,
            ])
            ->assertRedirect();

        $this->assertSame('Menunggu', $pendingLeave->fresh()->status);
        $this->assertTrue(ApprovalWorkflowService::canApprove($hr, 'leave', 1, $staff));
        $this->assertFalse(ApprovalWorkflowService::canApprove($staff, 'leave', 1, $staff));
    }
}
