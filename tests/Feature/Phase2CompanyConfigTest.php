<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\OfficeLocation;
use App\Models\PayrollConfig;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\ApprovalWorkflowService;
use App\Services\WorkScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase2CompanyConfigTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantWithOwner(string $slug): array
    {
        $tenant = Tenant::query()->create([
            'name' => "PT {$slug}",
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'industry_type' => 'factory',
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'permissions' => ['settings.manage', 'roles.manage', 'approvals.configure', 'schedule.manage', 'payroll.manage', 'payroll.approve_final'],
            'is_system' => true,
        ]);

        $staffRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Karyawan Kantor',
            'slug' => 'office_employee',
            'permissions' => ['projects.participate'],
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
            'is_active' => true,
        ]);

        $employee = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $staffRole->id,
            'department_id' => $dept->id,
            'name' => "Staff {$slug}",
            'email' => "staff@{$slug}.test",
            'password' => Hash::make('secret123'),
            'account_type' => 'company',
            'is_active' => true,
        ]);

        return [$tenant, $owner, $employee, $dept];
    }

    public function test_company_profile_branding_and_secure_logo_upload(): void
    {
        Storage::fake('local');
        [$tenantA, $ownerA, $staffA] = $this->makeTenantWithOwner('alpha');

        // Unauthorized employee cannot update company settings
        $this->actingAs($staffA)
            ->patch(route('app.settings.company'), ['name' => 'Hacked', 'email' => 'x@x.test', 'industry_type' => 'office'])
            ->assertForbidden();

        // Executable upload rejected
        $this->actingAs($ownerA)
            ->patch(route('app.settings.company'), [
                'name' => 'PT Alpha Updated',
                'email' => 'admin@alpha.test',
                'industry_type' => 'factory',
                'logo' => UploadedFile::fake()->create('shell.php', 10, 'application/x-httpd-php'),
            ])
            ->assertSessionHasErrors('logo');

        // Valid branding + PNG logo upload succeeds and redacts tax_id from audit log
        $this->actingAs($ownerA)
            ->patch(route('app.settings.company'), [
                'name' => 'PT Alpha Nusantara',
                'legal_name' => 'PT Alpha Nusantara Tbk',
                'tax_id' => '01.234.567.8-901.000',
                'email' => 'corp@alpha.test',
                'industry_type' => 'factory',
                'timezone' => 'Asia/Makassar',
                'default_locale' => 'en',
                'currency' => 'IDR',
                'brand_primary_color' => '#123456',
                'brand_accent_color' => '#FFA000',
                'logo' => UploadedFile::fake()->image('brand.png', 120, 120),
            ])
            ->assertRedirect();

        $tenantA->refresh();
        $this->assertSame('PT Alpha Nusantara Tbk', $tenantA->legal_name);
        $this->assertSame('Asia/Makassar', $tenantA->timezone);
        $this->assertNotNull($tenantA->logo_path);

        // Logo served with nosniff header to authenticated tenant user
        $this->actingAs($ownerA)
            ->get(route('app.settings.logo'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Audit log must not expose raw tax_id
        $audit = AuditLog::query()->where('tenant_id', $tenantA->id)->where('action', 'company.updated')->latest()->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('01.234.567.8-901.000', (string) $audit->details);
    }

    public function test_organization_hierarchy_cycle_prevention_and_cross_tenant_isolation(): void
    {
        [$tenantA, $ownerA, , $deptA] = $this->makeTenantWithOwner('org-a');
        [$tenantB, , $staffB, $deptB] = $this->makeTenantWithOwner('org-b');

        $locA = OfficeLocation::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Pabrik A',
            'location_type' => 'factory',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'radius_meters' => 200,
            'is_active' => true,
        ]);

        // Cross-tenant parent_id or manager_id rejected
        $this->actingAs($ownerA)
            ->post(route('app.settings.departments.store'), [
                'name' => 'Cross Div',
                'workspace_mode' => 'office',
                'parent_id' => $deptB->id,
            ])
            ->assertSessionHasErrors('parent_id');

        $this->actingAs($ownerA)
            ->post(route('app.settings.departments.store'), [
                'name' => 'Cross Mgr Div',
                'workspace_mode' => 'office',
                'manager_id' => $staffB->id,
            ])
            ->assertSessionHasErrors('manager_id');

        // Valid child department referencing locA
        $this->actingAs($ownerA)
            ->post(route('app.settings.departments.store'), [
                'name' => 'Produksi Line 1',
                'unit_type' => 'division',
                'workspace_mode' => 'field',
                'parent_id' => $deptA->id,
                'office_location_id' => $locA->id,
            ])
            ->assertRedirect();

        $child = Department::query()->where('tenant_id', $tenantA->id)->where('name', 'Produksi Line 1')->firstOrFail();

        // Circular hierarchy (setting parent of deptA to its own child) rejected
        $this->actingAs($ownerA)
            ->patch(route('app.settings.departments.update', $deptA), [
                'name' => $deptA->name,
                'workspace_mode' => 'office',
                'parent_id' => $child->id,
            ])
            ->assertSessionHasErrors('parent_id');

        // Cross-tenant department update rejected with 403
        $this->actingAs($ownerA)
            ->patch(route('app.settings.departments.update', $deptB), [
                'name' => 'Hijack',
                'workspace_mode' => 'office',
            ])
            ->assertForbidden();

        // Referenced location is safely deactivated instead of deleted
        $this->actingAs($ownerA)
            ->delete(route('app.settings.locations.destroy', $locA))
            ->assertRedirect();

        $locA->refresh();
        $this->assertFalse($locA->is_active);
    }

    public function test_overnight_shift_leave_payroll_and_approval_workflow_hardening(): void
    {
        [$tenantA, $ownerA, $staffA] = $this->makeTenantWithOwner('ops-a');
        [, , $staffB] = $this->makeTenantWithOwner('ops-b');

        // 2.3 Overnight shift (22:00 - 06:00) calculation
        $this->actingAs($ownerA)
            ->post(route('app.attendance.shifts.store'), [
                'name' => 'Shift Malam Pabrik',
                'schedule_type' => 'factory',
                'start_time' => '22:00',
                'end_time' => '06:00',
                'break_minutes' => 60,
                'late_tolerance_minutes' => 15,
                'early_leave_tolerance_minutes' => 10,
                'working_days' => [1, 2, 3, 4, 5, 6],
            ])
            ->assertRedirect();

        $shift = WorkShift::query()->where('tenant_id', $tenantA->id)->where('name', 'Shift Malam Pabrik')->firstOrFail();
        $this->assertTrue($shift->is_overnight);

        $window = WorkScheduleService::shiftWindow($shift, '2026-12-17', 'Asia/Jakarta');
        $this->assertSame(420, $window['net_work_minutes']); // 8h - 1h break = 420m
        $eval = WorkScheduleService::evaluateAttendance(
            $shift,
            '2026-12-17',
            Carbon::parse('2026-12-17 22:25:00', 'Asia/Jakarta'),
            Carbon::parse('2026-12-18 05:40:00', 'Asia/Jakarta'),
            'Asia/Jakarta'
        );
        $this->assertTrue($eval['is_late']);
        $this->assertSame(25, $eval['late_minutes']);
        $this->assertTrue($eval['is_early_leave']);
        $this->assertSame(20, $eval['early_leave_minutes']);

        // 2.5 Extended Leave Policy & Holiday
        $this->actingAs($ownerA)
            ->post(route('hris.leave-policies.store'), [
                'name' => 'Cuti Tahunan Reguler',
                'category' => 'annual',
                'annual_quota' => 12,
                'accrual_type' => 'Tahunan',
                'is_paid' => true,
                'carry_forward_limit' => 3,
                'eligibility_months' => 12,
                'approval_flow' => 'Manager -> HR',
            ])
            ->assertRedirect();

        // 2.6 Extended Payroll Config & locked run immutability
        $lockedRun = PayrollRun::query()->create([
            'tenant_id' => $tenantA->id,
            'period' => '2026-11',
            'status' => 'Dibayar',
            'is_locked' => true,
            'total_net' => 15000000,
            'created_by' => $ownerA->id,
        ]);

        $this->actingAs($ownerA)
            ->post(route('app.payroll.config.update'), [
                'allowance_rate_percent' => 12,
                'overtime_divisor_hours' => 173,
                'overtime_multiplier' => 1.5,
                'bpjs_rate_percent' => 3,
                'tax_rate_percent' => 5,
                'tax_threshold' => 6000000,
                'late_penalty_per_day' => 25000,
                'unpaid_leave_deduction_per_day' => 150000,
                'cutoff_day' => 20,
                'payment_day' => 25,
                'proration_mode' => 'working_days',
                'rounding_unit' => 500,
            ])
            ->assertRedirect();

        $cfg = PayrollConfig::forTenant($tenantA->id);
        $this->assertSame(20, $cfg->cutoff_day);
        $this->assertSame(500, $cfg->rounding_unit);
        $this->assertSame(15000000, $lockedRun->fresh()->total_net);

        // 2.7 Approval workflow: cross-tenant approver rejected & anti-self-approval enforced
        $this->actingAs($ownerA)
            ->post(route('app.roles.approval-authorities.store'), [
                'workflow_type' => 'leave',
                'stage_order' => 1,
                'stage_name' => 'Cross Tenant Approver',
                'approver_type' => 'specific_user',
                'approver_user_id' => $staffB->id,
            ])
            ->assertSessionHasErrors('approver_user_id');

        $this->assertFalse(ApprovalWorkflowService::canApprove($staffA, 'leave', 1, $staffA));
        $this->assertFalse(ApprovalWorkflowService::canApprove($ownerA, 'leave', 1, $ownerA));
    }
}
