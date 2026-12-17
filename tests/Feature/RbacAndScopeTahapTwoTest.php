<?php

namespace Tests\Feature;

use App\Models\ApprovalAuthority;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Position;
use App\Models\User;
use App\Support\AccessScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAndScopeTahapTwoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_database_rbac_positions_permissions_and_approval_authorities_seeded_and_guarded(): void
    {
        $owner = User::where('email', 'owner@nusantara.id')->firstOrFail();
        $hrStaff = User::where('email', 'hrstaff@nusantara.id')->firstOrFail();

        // Master permissions, positions & approval authorities exist in DB
        $this->assertTrue(Permission::where('key', 'employees.view_salary')->where('is_sensitive', true)->exists());
        $this->assertTrue(Position::where('code', 'HRM-01')->exists());
        $this->assertTrue(ApprovalAuthority::where('workflow_type', 'payroll')->where('stage_order', 2)->exists());

        // Positive: Owner can create new Position & update Approval Authority (+ AuditLog)
        $this->actingAs($owner)->post(route('app.roles.positions.store'), [
            'code' => 'QA-01',
            'name' => 'Quality Assurance Engineer',
            'level' => 4,
        ])->assertRedirect();
        $this->assertDatabaseHas('positions', ['code' => 'QA-01', 'name' => 'Quality Assurance Engineer']);
        $this->assertTrue(AuditLog::where('action', 'position.created')->where('target_label', 'Quality Assurance Engineer')->exists());

        $this->actingAs($owner)->post(route('app.roles.approval-authorities.store'), [
            'workflow_type' => 'claim',
            'stage_order' => 3,
            'stage_name' => 'Approval Owner (> 5 Juta)',
            'approver_role_slug' => 'owner',
            'min_amount' => 5000001,
        ])->assertRedirect();
        $this->assertDatabaseHas('approval_authorities', ['workflow_type' => 'claim', 'stage_order' => 3]);

        // Negative: HR Staff is DENIED creating Position or configuring Approval Authority -> 403
        $this->actingAs($hrStaff)->post(route('app.roles.positions.store'), [
            'code' => 'HACK-01',
            'name' => 'Unauthorized',
            'level' => 1,
        ])->assertForbidden();

        $this->actingAs($hrStaff)->post(route('app.roles.approval-authorities.store'), [
            'workflow_type' => 'leave',
            'stage_order' => 2,
            'stage_name' => 'Bypass',
            'approver_role_slug' => 'hr_staff',
        ])->assertForbidden();
    }

    public function test_hr_staff_cannot_view_or_tamper_sensitive_salary_and_bank_fields(): void
    {
        $hrMgr = User::where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $staff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $originalSalary = $staff->base_salary;
        $originalBank = $staff->bank_account;

        // Negative UI: HR Staff sees locked notice, NOT raw salary input
        $this->actingAs($hrStaff)
            ->get(route('app.employees.show', $staff))
            ->assertOk()
            ->assertSee('dilindungi RBAC')
            ->assertDontSee('name="base_salary"', false);

        // Negative API tampering: HR Staff tries to modify base_salary & bank_account via PATCH -> backend ignores sensitive fields
        $this->actingAs($hrStaff)
            ->patch(route('app.employees.update', $staff), [
                'name' => $staff->name,
                'position_title' => 'Senior UI/UX Designer',
                'department_id' => $staff->department_id,
                'work_shift_id' => $staff->work_shift_id,
                'annual_leave_quota' => $staff->annual_leave_quota,
                'base_salary' => 99999999,
                'bank_name' => 'HACKBANK',
                'bank_account' => '0000000000',
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertSame('Senior UI/UX Designer', $staff->position_title);
        $this->assertSame($originalSalary, $staff->base_salary);
        $this->assertSame($originalBank, $staff->bank_account);

        // Positive: HR Manager CAN update base_salary and AuditLog records it
        $this->actingAs($hrMgr)
            ->patch(route('app.employees.update', $staff), [
                'name' => $staff->name,
                'position_title' => $staff->position_title,
                'department_id' => $staff->department_id,
                'work_shift_id' => $staff->work_shift_id,
                'annual_leave_quota' => $staff->annual_leave_quota,
                'base_salary' => 10500000,
            ])
            ->assertRedirect();

        $this->assertSame(10500000, $staff->fresh()->base_salary);
        $this->assertTrue(AuditLog::where('action', 'employee.salary_updated')->where('target_label', $staff->name)->exists());
    }

    public function test_negative_direct_url_tampering_scope_and_suspended_tenant_login_block(): void
    {
        $superadmin = User::where('email', 'superadmin@aerohr.id')->firstOrFail();
        $finance = User::where('email', 'finance@nusantara.id')->firstOrFail();
        $mgrOffice = User::where('email', 'manager@nusantara.id')->firstOrFail();
        $mandor = User::where('email', 'mandor@nusantara.id')->firstOrFail();
        $officeStaff = User::where('email', 'staff@nusantara.id')->firstOrFail();
        $operator = User::where('email', 'operator@nusantara.id')->firstOrFail();
        $applicant = User::where('email', 'pelamar@email.com')->firstOrFail();

        // Direct URL tampering negative tests
        $this->actingAs($applicant)->get('/app')->assertForbidden();
        $this->actingAs($applicant)->get('/ess')->assertForbidden();
        $this->actingAs($applicant)->get('/tasks')->assertForbidden();
        $this->actingAs($applicant)->get('/work-requests')->assertForbidden();

        $this->actingAs($operator)->get('/app/employees')->assertForbidden();
        $this->actingAs($operator)->get('/app/payroll')->assertForbidden();
        $this->actingAs($operator)->get('/app/roles')->assertForbidden();
        $this->actingAs($operator)->get('/hr-workspace')->assertForbidden();

        $this->actingAs($finance)->get('/app/roles')->assertForbidden();
        $this->actingAs($finance)->get('/app/settings')->assertForbidden();
        $this->actingAs($finance)->get('/app/offboarding')->assertForbidden();
        $this->actingAs($finance)->get('/factory/instructions')->assertForbidden();

        $this->actingAs($superadmin)->get('/app')->assertForbidden();
        $this->actingAs($superadmin)->get('/hris/suite')->assertForbidden();

        // Department & manager-subordinate scope verification
        $this->assertTrue(AccessScope::canAccessUser($mgrOffice, $officeStaff));
        $this->assertFalse(AccessScope::canAccessUser($mgrOffice, $operator));
        $this->assertTrue(AccessScope::canAccessUser($mandor, $operator));
        $this->assertFalse(AccessScope::canAccessUser($mandor, $officeStaff));

        // Suspended tenant is blocked immediately on POST /login
        auth()->logout();
        $officeStaff->tenant->update(['is_active' => false]);

        $this->post('/login', [
            'email' => 'staff@nusantara.id',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
