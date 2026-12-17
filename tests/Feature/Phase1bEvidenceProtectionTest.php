<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionRegistry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase1bEvidenceProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $employeeA;
    private User $employeeB;
    private User $operatorA;
    private User $authorizedManager;
    private User $unauthorizedManager;
    private User $hrManager;
    private User $hrStaff;
    private User $finance;
    private User $owner;
    private User $superadmin;
    private User $applicant;
    private User $employeeC;

    private LeaveRequest $leaveA;
    private ClaimRequest $claimA;
    private AttendanceLog $selfieA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');

        $this->owner = User::query()->where('email', 'owner@nusantara.id')->firstOrFail();
        $this->hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $this->hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $this->finance = User::query()->where('email', 'finance@nusantara.id')->firstOrFail();
        $this->authorizedManager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $this->unauthorizedManager = User::query()->where('email', 'mandor@nusantara.id')->firstOrFail();
        $this->employeeA = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $this->operatorA = User::query()->where('email', 'operator@nusantara.id')->firstOrFail();
        $this->superadmin = User::query()->where('email', 'superadmin@aerohr.id')->firstOrFail();
        $this->applicant = User::query()->where('email', 'pelamar@email.com')->firstOrFail();

        // Ensure Employee A reports directly to authorizedManager (not unauthorizedManager)
        $this->employeeA->update(['manager_id' => $this->authorizedManager->id]);

        // Employee B in same Tenant A (same department as Employee A to prove same-dept alone grants no access)
        $this->employeeB = User::query()->create([
            'tenant_id' => $this->employeeA->tenant_id,
            'company_role_id' => $this->employeeA->company_role_id,
            'department_id' => $this->employeeA->department_id,
            'manager_id' => $this->authorizedManager->id,
            'name' => 'Rekan Kerja B',
            'email' => 'coworker.b@nusantara.id',
            'password' => 'password',
            'account_type' => 'company',
            'access_scope' => 'self',
            'employee_code' => 'EMP-902',
            'position_title' => 'Staff Kantor',
            'is_active' => true,
        ]);

        // Tenant B + Employee C
        $tenantB = Tenant::query()->create([
            'name' => 'PT Tenant B',
            'slug' => 'pt-tenant-b',
            'email' => 'admin@tenantb.id',
            'industry_type' => 'office',
            'plan_slug' => 'growth',
            'max_employees' => 50,
            'is_active' => true,
        ]);
        $roleB = CompanyRole::query()->create([
            'tenant_id' => $tenantB->id,
            'slug' => 'owner',
            'name' => 'Owner B',
            'portal_access' => 'management',
            'default_scope' => 'tenant',
            'workspace_type' => 'office',
            'permissions' => PermissionRegistry::allKeys(),
            'is_system' => true,
        ]);
        $deptB = Department::query()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Divisi B',
            'workspace_mode' => 'full',
        ]);
        $this->employeeC = User::query()->create([
            'tenant_id' => $tenantB->id,
            'company_role_id' => $roleB->id,
            'department_id' => $deptB->id,
            'name' => 'Owner Tenant B',
            'email' => 'owner@tenantb.id',
            'password' => 'password',
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'employee_code' => 'EMP-B01',
            'is_active' => true,
        ]);

        // Synthetic private files on faked local disk
        $tid = $this->employeeA->tenant_id;
        $leavePath = "leave-attachments/{$tid}/surat-sakit-a.pdf";
        $claimPath = "claim-receipts/{$tid}/struk-klaim-a.pdf";
        $selfiePath = "attendance-selfies/{$tid}/selfie-a.jpg";

        Storage::disk('local')->put($leavePath, 'SYNTHETIC-LEAVE-PDF-CONTENT');
        Storage::disk('local')->put($claimPath, 'SYNTHETIC-CLAIM-PDF-CONTENT');
        Storage::disk('local')->put($selfiePath, 'SYNTHETIC-SELFIE-JPG-CONTENT');

        $this->leaveA = LeaveRequest::query()->create([
            'tenant_id' => $tid,
            'user_id' => $this->employeeA->id,
            'manager_id' => $this->authorizedManager->id,
            'type' => 'Sakit',
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'days_count' => 1,
            'reason' => 'Sakit demam',
            'attachment_path' => $leavePath,
            'status' => 'Menunggu Manager',
        ]);

        $this->claimA = ClaimRequest::query()->create([
            'tenant_id' => $tid,
            'user_id' => $this->employeeA->id,
            'manager_id' => $this->authorizedManager->id,
            'category' => 'Transportasi',
            'amount' => 120000,
            'claim_date' => now()->toDateString(),
            'description' => 'Transport klien',
            'receipt_path' => $claimPath,
            'status' => 'Menunggu Manager',
        ]);

        $this->selfieA = AttendanceLog::query()->create([
            'tenant_id' => $tid,
            'user_id' => $this->employeeA->id,
            'attendance_date' => now()->subDays(5)->toDateString(),
            'clock_in_at' => now()->subDays(5)->setTime(8, 0),
            'status' => 'Hadir',
            'mood' => 'semangat',
            'selfie_path' => $selfiePath,
        ]);
    }

    public function test_authorized_actors_can_access_legitimate_evidence(): void
    {
        // Employee A accesses own leave, claim, and selfie
        $this->actingAs($this->employeeA)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertOk();
        $this->actingAs($this->employeeA)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertOk();
        $this->actingAs($this->employeeA)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertOk();

        // Authorized direct manager accesses subordinate's leave, claim, and selfie
        $this->actingAs($this->authorizedManager)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertOk();
        $this->actingAs($this->authorizedManager)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertOk();
        $this->actingAs($this->authorizedManager)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertOk();

        // Authorized HR Manager accesses leave & selfie
        $this->actingAs($this->hrManager)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertOk();
        $this->actingAs($this->hrManager)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertOk();

        // Authorized HR Staff (has leave.review_hr & attendance.view_all) accesses leave & selfie
        $this->actingAs($this->hrStaff)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertOk();
        $this->actingAs($this->hrStaff)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertOk();

        // Authorized Finance accesses claim receipt
        $this->actingAs($this->finance)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertOk();

        // Owner retains legitimate evidence access
        $this->actingAs($this->owner)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertOk();
        $this->actingAs($this->owner)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertOk();
        $this->actingAs($this->owner)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertOk();
    }

    public function test_intra_tenant_idor_and_unauthorized_roles_are_blocked(): void
    {
        // Coworker Employee B in SAME tenant & SAME department MUST be blocked 403
        $this->actingAs($this->employeeB)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->employeeB)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();
        $this->actingAs($this->employeeB)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // Operator in SAME tenant MUST be blocked 403
        $this->actingAs($this->operatorA)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->operatorA)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();
        $this->actingAs($this->operatorA)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // Unauthorized Manager (Mandor of unrelated team) MUST be blocked 403
        $this->actingAs($this->unauthorizedManager)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->unauthorizedManager)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();
        $this->actingAs($this->unauthorizedManager)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // Finance MUST NOT access unrelated sensitive medical leave or attendance selfie
        $this->actingAs($this->finance)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->finance)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // HR Staff without claim approval permission MUST NOT access claim receipt
        $this->actingAs($this->hrStaff)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();

        // Superadmin MUST NOT access tenant employee evidence
        $this->actingAs($this->superadmin)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->superadmin)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();
        $this->actingAs($this->superadmin)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // Applicant MUST NOT access internal employee evidence
        $this->actingAs($this->applicant)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();

        // Cross-Tenant: Tenant B Owner MUST NOT access Tenant A evidence
        $this->actingAs($this->employeeC)->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertForbidden();
        $this->actingAs($this->employeeC)->get(route('evidence.show', ['claim', $this->claimA->id]))->assertForbidden();
        $this->actingAs($this->employeeC)->get(route('evidence.show', ['selfie', $this->selfieA->id]))->assertForbidden();

        // Guest MUST be redirected to login
        auth()->logout();
        $this->get(route('evidence.show', ['leave', $this->leaveA->id]))->assertRedirect(route('login'));
    }

    public function test_inactive_user_and_suspended_tenant_cannot_access_evidence(): void
    {
        // Inactive user cannot access even own evidence
        $this->employeeA->update(['is_active' => false]);
        $this->actingAs($this->employeeA->fresh())
            ->get(route('evidence.show', ['leave', $this->leaveA->id]))
            ->assertForbidden();

        // Reactivate user, then suspend Tenant A -> blocked 403
        $this->employeeA->update(['is_active' => true]);
        $this->employeeA->tenant->update(['is_active' => false]);

        $this->actingAs($this->employeeA->fresh())
            ->get(route('evidence.show', ['leave', $this->leaveA->id]))
            ->assertForbidden();
    }

    public function test_resource_validation_and_authorization_before_file_existence_check(): void
    {
        // Unsupported evidence type rejected
        $this->actingAs($this->owner)
            ->get(route('evidence.show', ['unknown_type', $this->leaveA->id]))
            ->assertNotFound();

        // Invalid resource ID handled safely
        $this->actingAs($this->owner)
            ->get(route('evidence.show', ['leave', 999999]))
            ->assertNotFound();

        // Missing file: unauthorized user gets 403 (authorization runs BEFORE file check), owner gets 404
        $missingLeave = LeaveRequest::query()->create([
            'tenant_id' => $this->employeeA->tenant_id,
            'user_id' => $this->employeeA->id,
            'manager_id' => $this->authorizedManager->id,
            'type' => 'Sakit',
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'days_count' => 1,
            'reason' => 'Tanpa file',
            'attachment_path' => 'leave-attachments/1/does-not-exist.pdf',
            'status' => 'Menunggu Manager',
        ]);

        $this->actingAs($this->employeeB)
            ->get(route('evidence.show', ['leave', $missingLeave->id]))
            ->assertForbidden();

        $this->actingAs($this->employeeA)
            ->get(route('evidence.show', ['leave', $missingLeave->id]))
            ->assertNotFound();
    }
}
