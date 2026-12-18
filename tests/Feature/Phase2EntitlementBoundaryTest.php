<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\IntegrationConfig;
use App\Models\LeaveRequest;
use App\Models\ProjectTask;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase2EntitlementBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantForPlan(?string $planCode, string $slug): array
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
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => [
                'settings.manage', 'roles.manage', 'approvals.configure',
                'employees.manage', 'employees.view', 'attendance.view_all', 'schedule.manage',
                'leave.approve_final', 'claim.approve_final',
                'payroll.view', 'payroll.manage', 'payroll.approve_final',
                'factory.instructions', 'projects.manage', 'workspace.view_all',
            ],
            'is_system' => true,
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => "Dept {$slug}",
            'workspace_mode' => 'office',
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'department_id' => $dept->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'employee_code' => "EMP-{$slug}-01",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        return [$tenant, $owner, $dept];
    }

    public function test_four_commercial_module_bypasses_are_blocked_for_basic_and_professional(): void
    {
        [$basicTenant, $basicOwner, $basicDept] = $this->createTenantForPlan('basic', 'bound-basic');
        [$proTenant, $proOwner] = $this->createTenantForPlan('professional', 'bound-pro');

        // 1. Attendance Integration (Enterprise-only): Basic & Pro blocked on management UI + webhook
        $this->actingAs($basicOwner)->get(route('app.integrations.index'))->assertForbidden();
        $this->actingAs($proOwner)->get(route('app.integrations.index'))->assertForbidden();
        $this->actingAs($proOwner)->post(route('app.integrations.store'), [
            'provider' => 'fingerprint_machine',
            'label' => 'Blocked Machine',
        ])->assertForbidden();

        // Authenticated webhook for Basic or Pro tenant MUST return 403 and NOT mutate attendance_logs
        $proKey = 'aero_pro_blocked_webhook_key';
        IntegrationConfig::query()->create([
            'tenant_id' => $proTenant->id,
            'provider' => 'fingerprint_machine',
            'label' => 'Pro Legacy Machine',
            'api_key' => 'hmac:'.hash_hmac('sha256', $proKey, (string) config('app.key')),
            'is_enabled' => true,
            'rate_limit_per_minute' => 60,
        ]);

        $this->withHeaders(['X-Aero-Integration-Key' => $proKey])
            ->postJson(route('integrations.attendance-push'), [
                'employee_code' => 'EMP-bound-pro-01',
                'attendance_date' => '2026-12-19',
                'clock_in' => '08:00',
            ])
            ->assertForbidden();

        $this->assertSame(0, AttendanceLog::query()->where('tenant_id', $proTenant->id)->count());

        // 2. Division Reporting (/hub/*): Basic blocked, Pro allowed
        $this->actingAs($basicOwner)->get(route('hub.index'))->assertForbidden();
        $this->actingAs($proOwner)->get(route('hub.index'))->assertOk();

        // 3. Claims (/ess/requests/claim & /app/approvals/claims/{claim}): Basic blocked, DB unchanged
        $this->actingAs($basicOwner)->post(route('ess.requests.claim'), [
            'category' => 'Transport',
            'claim_date' => '2026-12-19',
            'amount' => 50000,
            'description' => 'Unauthorized Basic claim',
        ])->assertForbidden();
        $this->assertSame(0, ClaimRequest::query()->where('tenant_id', $basicTenant->id)->count());

        $historicalClaim = ClaimRequest::query()->create([
            'tenant_id' => $basicTenant->id,
            'user_id' => $basicOwner->id,
            'category' => 'Transport',
            'claim_date' => '2026-12-10',
            'amount' => 75000,
            'description' => 'Historical claim',
            'status' => 'Menunggu',
        ]);
        $this->actingAs($basicOwner)->patch(route('app.approvals.claims.review', $historicalClaim), [
            'status' => 'Disetujui',
        ])->assertForbidden();
        $this->assertSame('Menunggu', $historicalClaim->fresh()->status);

        // 4. Configurable Approval Workflows: Basic blocked, Pro allowed, Basic standard leave approval still works
        $this->actingAs($basicOwner)->post(route('app.roles.approval-authorities.store'), [
            'workflow_type' => 'leave',
            'stage_order' => 1,
            'stage_name' => 'Custom Stage',
            'approver_type' => 'role',
            'approver_role_slug' => 'hr_manager',
        ])->assertForbidden();

        $this->actingAs($proOwner)->post(route('app.roles.approval-authorities.store'), [
            'workflow_type' => 'leave',
            'stage_order' => 1,
            'stage_name' => 'Pro Custom Stage',
            'approver_type' => 'role',
            'approver_role_slug' => 'hr_manager',
        ])->assertRedirect();

        // Basic standard leave approval remains functional (non-self-approval: owner approves staff's leave)
        $basicStaff = User::query()->create([
            'tenant_id' => $basicTenant->id,
            'department_id' => $basicDept->id,
            'name' => 'Basic Staff',
            'email' => 'staff-basic@bound-basic.test',
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);
        $leave = LeaveRequest::query()->create([
            'tenant_id' => $basicTenant->id,
            'user_id' => $basicStaff->id,
            'type' => 'Cuti Tahunan',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-23',
            'days_count' => 2,
            'reason' => 'Cuti biasa',
            'status' => 'Menunggu HR',
        ]);
        $this->actingAs($basicOwner)->patch(route('app.approvals.leaves.review', $leave), [
            'decision' => 'approve',
            'note' => 'Disetujui',
        ])->assertRedirect();
    }

    public function test_enterprise_positive_access_toggleable_modules_search_and_reports(): void
    {
        [$entTenant, $entOwner] = $this->createTenantForPlan('enterprise', 'bound-ent');
        [$basicTenant, $basicOwner, $basicDept] = $this->createTenantForPlan('basic', 'bound-basic-2');
        [$legacyTenant, $legacyOwner] = $this->createTenantForPlan(null, 'bound-legacy');

        // Positive Enterprise: integrations UI + webhook ingestion succeed
        $this->actingAs($entOwner)->get(route('app.integrations.index'))->assertOk();
        $entKey = 'aero_ent_allowed_webhook_key';
        IntegrationConfig::query()->create([
            'tenant_id' => $entTenant->id,
            'provider' => 'fingerprint_machine',
            'label' => 'Mesin Enterprise',
            'api_key' => 'hmac:'.hash_hmac('sha256', $entKey, (string) config('app.key')),
            'is_enabled' => true,
            'rate_limit_per_minute' => 60,
        ]);

        $this->withHeaders(['X-Aero-Integration-Key' => $entKey])
            ->postJson(route('integrations.attendance-push'), [
                'employee_code' => 'EMP-bound-ent-01',
                'attendance_date' => '2026-12-19',
                'clock_in' => '08:05',
            ])
            ->assertOk();
        $this->assertSame(1, AttendanceLog::query()->where('tenant_id', $entTenant->id)->count());

        // Legacy tenant retains full access
        $this->actingAs($legacyOwner)->get(route('app.integrations.index'))->assertOk();
        $this->actingAs($legacyOwner)->get(route('hub.index'))->assertOk();

        // Reporting & Export protection: Basic can export employees/attendance, blocked from payroll & production CSV
        $this->actingAs($basicOwner)->get(route('app.reports.export', 'employees'))->assertOk();
        $this->actingAs($basicOwner)->get(route('app.reports.export', 'payroll'))->assertForbidden();
        $this->actingAs($basicOwner)->get(route('app.reports.export', 'production'))->assertForbidden();

        // Search protection: Basic tenant cannot see ProjectTask records or Payroll/Hub menus in quickSearch
        ProjectTask::query()->create([
            'tenant_id' => $basicTenant->id,
            'department_id' => $basicDept->id,
            'title' => 'SecretHiddenTaskXYZ',
            'status' => 'todo',
            'priority' => 'medium',
            'task_kind' => 'daily',
            'created_by' => $basicOwner->id,
            'assigned_to' => $basicOwner->id,
        ]);

        $this->actingAs($basicOwner)
            ->getJson(route('search.quick', ['q' => 'SecretHiddenTaskXYZ']))
            ->assertOk()
            ->assertDontSee('SecretHiddenTaskXYZ');

        // Toggleable module enforcement: disabling calendar blocks direct /calendar access
        $basicTenant->update(['enabled_modules' => ['employees', 'attendance', 'leave', 'overtime', 'ess', 'reports_basic']]);
        EntitlementService::clearCache($basicTenant->id);

        $this->actingAs($basicOwner->fresh())->get(route('calendar.index'))->assertForbidden();
        $this->actingAs($basicOwner->fresh())->get(route('app.attendance.index'))->assertOk();
    }
}
