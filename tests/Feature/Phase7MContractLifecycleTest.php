<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\CompanyRole;
use App\Models\ContractEvaluation;
use App\Models\ContractReminderDelivery;
use App\Models\ContractRenewalRequest;
use App\Models\Department;
use App\Models\EmployeeContract;
use App\Models\EmployeeLifecyclePeriod;
use App\Models\Permission;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ContractEvaluationService;
use App\Services\ContractLifecycleService;
use App\Services\ContractReminderService;
use App\Services\ContractRenewalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class Phase7MContractLifecycleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{tenant: Tenant, otherTenant: Tenant, owner: User, hrManager: User, hrStaff: User, manager: User, employee: User, otherEmployee: User, otherHr: User, applicant: User, superadmin: User} */
    private function seedActors(): array
    {
        $tenant = Tenant::create(['name' => 'PT Aero Maju', 'slug' => 'aero-maju', 'email' => 'admin@aero-maju.test', 'is_active' => true]);
        $otherTenant = Tenant::create(['name' => 'PT Kompetitor Lain', 'slug' => 'kompetitor-lain', 'email' => 'admin@kompetitor.test', 'is_active' => true]);

        $dept = Department::create(['tenant_id' => $tenant->id, 'name' => 'Operasional']);
        $otherDept = Department::create(['tenant_id' => $otherTenant->id, 'name' => 'Produksi']);

        $perms = [];
        foreach (['employees.view', 'employees.create_edit', 'employees.manage', 'leave.approve_final', 'performance.review_team', 'attendance.view_team'] as $code) {
            $perms[$code] = Permission::firstOrCreate(['key' => $code], ['group_key' => 'hr', 'label' => $code, 'is_sensitive' => false]);
        }

        $allPermKeys = ['employees.view', 'employees.create_edit', 'employees.manage', 'leave.approve_final', 'performance.review_team', 'attendance.view_team'];
        $ownerRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'owner', 'name' => 'Owner', 'portal_access' => 'management', 'default_scope' => 'tenant', 'is_system' => true, 'permissions' => $allPermKeys]);
        $hrMgrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'hr_manager', 'name' => 'HR Manager', 'portal_access' => 'management', 'default_scope' => 'tenant', 'is_system' => true, 'permissions' => $allPermKeys]);
        $hrStaffRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'hr_staff', 'name' => 'HR Staff', 'portal_access' => 'management', 'default_scope' => 'tenant', 'is_system' => true, 'permissions' => ['employees.view', 'employees.create_edit']]);
        $mgrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'office_manager', 'name' => 'Manager Kantor', 'portal_access' => 'management', 'default_scope' => 'direct_reports', 'is_system' => true, 'permissions' => ['performance.review_team', 'attendance.view_team']]);
        $empRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'office_employee', 'name' => 'Karyawan', 'portal_access' => 'ess', 'default_scope' => 'self', 'is_system' => true, 'permissions' => []]);
        $otherHrRole = CompanyRole::create(['tenant_id' => $otherTenant->id, 'slug' => 'hr_manager', 'name' => 'HR Manager', 'portal_access' => 'management', 'default_scope' => 'tenant', 'is_system' => true, 'permissions' => $allPermKeys]);

        $mkUser = fn (array $a) => User::create(array_merge([
            'password' => bcrypt('Secret!2026'),
            'is_active' => true,
        ], $a));

        $owner = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $ownerRole->id, 'department_id' => $dept->id, 'name' => 'Owner Aero', 'email' => 'owner@aero.test', 'account_type' => 'company', 'employee_code' => 'OWN-01', 'position_title' => 'Director']);
        $hrManager = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $hrMgrRole->id, 'department_id' => $dept->id, 'name' => 'HR Manager', 'email' => 'hrm@aero.test', 'account_type' => 'company', 'employee_code' => 'HRM-01', 'position_title' => 'HR Manager']);
        $hrStaff = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $hrStaffRole->id, 'department_id' => $dept->id, 'name' => 'HR Staff', 'email' => 'hrs@aero.test', 'account_type' => 'company', 'employee_code' => 'HRS-01', 'position_title' => 'HR Admin']);
        $manager = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $mgrRole->id, 'department_id' => $dept->id, 'name' => 'Manager Ops', 'email' => 'mgr@aero.test', 'account_type' => 'company', 'employee_code' => 'MGR-01', 'position_title' => 'Operations Manager']);
        $employee = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $empRole->id, 'department_id' => $dept->id, 'manager_id' => $manager->id, 'name' => 'Budi Santoso', 'email' => 'budi@aero.test', 'account_type' => 'company', 'employee_code' => 'EMP-01', 'position_title' => 'Staff Ops']);
        $otherEmployee = $mkUser(['tenant_id' => $tenant->id, 'company_role_id' => $empRole->id, 'department_id' => $dept->id, 'name' => 'Siti Rahayu', 'email' => 'siti@aero.test', 'account_type' => 'company', 'employee_code' => 'EMP-02', 'position_title' => 'Staff Finance']);
        $otherHr = $mkUser(['tenant_id' => $otherTenant->id, 'company_role_id' => $otherHrRole->id, 'department_id' => $otherDept->id, 'name' => 'Other HR', 'email' => 'hr@other.test', 'account_type' => 'company', 'employee_code' => 'OHR-01', 'position_title' => 'HR Manager']);
        $applicant = $mkUser(['tenant_id' => null, 'name' => 'Pelamar Umum', 'email' => 'pelamar@ext.test', 'account_type' => 'applicant']);
        $superadmin = $mkUser(['tenant_id' => null, 'name' => 'Superadmin', 'email' => 'sa@aero.test', 'account_type' => 'superadmin']);

        return compact('tenant', 'otherTenant', 'owner', 'hrManager', 'hrStaff', 'manager', 'employee', 'otherEmployee', 'otherHr', 'applicant', 'superadmin');
    }

    public function test_contract_crud_validation_activation_history_and_independent_training_probation(): void
    {
        Storage::fake('local');
        $a = $this->seedActors();
        $svc = app(ContractLifecycleService::class);

        // Fixed-term without end_date must fail validation
        try {
            $svc->createDraft($a['hrStaff'], $a['employee'], [
                'agreement_type' => 'fixed_term',
                'start_date' => '2026-01-01',
                'end_date' => null,
            ]);
            $this->fail('Fixed-term without end_date should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('end_date', $e->errors());
        }

        // Valid draft with private PDF upload
        $pdfUpload = UploadedFile::fake()->createWithContent('kontrak.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        $contract = $svc->createDraft($a['hrStaff'], $a['employee'], [
            'contract_number' => 'PKWT-2026-001',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'internal_notes' => 'CONFIDENTIAL_HR_ONLY_NOTE_XYZ',
            'employee_visible_notes' => 'Selamat bergabung di divisi Operasional.',
        ], $pdfUpload);

        $this->assertSame('draft', $contract->status);
        $this->assertStringStartsWith("private/tenants/{$a['tenant']->id}/contracts/", $contract->document_path);
        Storage::disk('local')->assertExists($contract->document_path);

        // Approve & activate
        $svc->transitionStatus($a['hrManager'], $contract, 'approved', 'Disetujui HR Manager');
        $active = $svc->transitionStatus($a['hrManager'], $contract->fresh(), 'active', 'Diaktifkan efektif 1 Jan 2026');
        $this->assertSame('active', $active->status);
        $this->assertSame(3, $active->histories()->count());

        // Independent training & probation periods coexist with active contract
        $training = $svc->createLifecyclePeriod($a['hrManager'], $a['employee'], [
            'period_type' => 'training',
            'employee_contract_id' => $active->id,
            'title' => 'Training Operasional Dasar',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-02-28',
            'review_deadline' => '2026-02-20',
            'status' => 'in_progress',
            'evaluation_notes' => 'CONFIDENTIAL_TRAINING_NOTE',
        ]);
        $probation = $svc->createLifecyclePeriod($a['hrManager'], $a['employee'], [
            'period_type' => 'probation',
            'employee_contract_id' => $active->id,
            'title' => 'Masa Percobaan 3 Bulan',
            'start_date' => '2026-01-01',
            'planned_end_date' => '2026-03-31',
            'status' => 'in_progress',
        ]);

        $this->assertSame('active', $active->fresh()->status);
        $this->assertSame('training', $training->period_type);
        $this->assertSame('probation', $probation->period_type);

        // Derived expiration does NOT automatically deactivate employee account or mutate status
        $this->assertTrue($active->isDerivedExpired(Carbon::parse('2027-01-02', 'Asia/Jakarta')));
        $this->assertTrue((bool) $a['employee']->fresh()->is_active);
        $this->assertSame('active', $active->fresh()->status);
    }

    public function test_evaluation_weights_missing_data_policy_and_manual_evaluation_without_lms(): void
    {
        $a = $this->seedActors();
        $evalSvc = app(ContractEvaluationService::class);

        // Invalid weight sum (!= 100%) must fail
        try {
            $evalSvc->saveEvaluation($a['manager'], $a['employee'], [
                'evaluation_type' => 'training',
                'period_label' => 'Evaluasi Training Invalid',
                'missing_data_policy' => 'exclude_missing',
                'criteria' => [
                    ['label' => 'Kehadiran', 'weight' => 40, 'score' => 90],
                    ['label' => 'Kinerja', 'weight' => 40, 'score' => 85],
                ],
            ]);
            $this->fail('Weights totaling 80% should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('criteria', $e->errors());
        }

        // require_all policy rejects finalization when any criterion score is missing
        try {
            $evalSvc->saveEvaluation($a['manager'], $a['employee'], [
                'evaluation_type' => 'probation',
                'period_label' => 'Evaluasi Probation Incomplete',
                'missing_data_policy' => 'require_all',
                'finalize' => true,
                'criteria' => [
                    ['label' => 'Kehadiran', 'weight' => 50, 'score' => 90],
                    ['label' => 'Keterampilan', 'weight' => 50, 'score' => null],
                ],
            ]);
            $this->fail('require_all should reject missing score on finalize.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('criteria', $e->errors());
        }

        // exclude_missing normalizes remaining weights without implicitly treating missing LMS score as zero
        $eval = $evalSvc->saveEvaluation($a['manager'], $a['employee'], [
            'evaluation_type' => 'training',
            'period_label' => 'Evaluasi Training Manual',
            'missing_data_policy' => 'exclude_missing',
            'finalize' => true,
            'confidential_comments' => 'SECRET_MANAGER_REMARK_999',
            'employee_visible_summary' => 'Performa baik selama pelatihan.',
            'is_visible_to_employee' => true,
            'criteria' => [
                ['label' => 'Kehadiran', 'weight' => 40, 'score' => 90, 'source' => 'manual'],
                ['label' => 'Kinerja', 'weight' => 40, 'score' => 80, 'source' => 'manual'],
                ['label' => 'LMS (belum tersedia)', 'weight' => 20, 'score' => null, 'source' => 'phase_7o_lms'],
            ],
        ]);

        $this->assertSame('finalized', $eval->status);
        $this->assertEquals(85.00, (float) $eval->weighted_score); // (90*40 + 80*40) / 80 = 85.00 (NOT 68.00!)
    }

    public function test_renewal_workflow_anti_self_approval_duplicate_prevention_and_history_preservation(): void
    {
        $a = $this->seedActors();
        $lifeSvc = app(ContractLifecycleService::class);
        $evalSvc = app(ContractEvaluationService::class);
        $renSvc = app(ContractRenewalService::class);

        $oldContract = $lifeSvc->createDraft($a['hrStaff'], $a['employee'], [
            'contract_number' => 'PKWT-OLD-001',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]);
        $lifeSvc->transitionStatus($a['hrManager'], $oldContract, 'approved');
        $oldContract = $lifeSvc->transitionStatus($a['hrManager'], $oldContract->fresh(), 'active', 'Aktivasi efektif 1 Jan 2026', null, Carbon::parse('2026-01-01', 'Asia/Jakarta'));

        $eval = $evalSvc->saveEvaluation($a['manager'], $a['employee'], [
            'employee_contract_id' => $oldContract->id,
            'evaluation_type' => 'contract_review',
            'period_label' => 'Review Semester 1',
            'missing_data_policy' => 'exclude_missing',
            'finalize' => true,
            'criteria' => [
                ['label' => 'Kinerja', 'weight' => 100, 'score' => 92],
            ],
        ]);

        // HR Staff requests transition to permanent
        $req = $renSvc->createRequest($a['hrStaff'], $oldContract, [
            'evaluation_id' => $eval->id,
            'decision_type' => 'transition_permanent',
            'proposed_start_date' => '2026-07-01',
            'hr_recommendation' => 'Rekomendasi pengangkatan PKWTT berdasarkan skor 92.',
        ]);

        // Duplicate open renewal request rejected
        try {
            $renSvc->createRequest($a['hrStaff'], $oldContract, ['decision_type' => 'renew']);
            $this->fail('Duplicate open renewal request should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee_contract_id', $e->errors());
        }

        // Anti-self-approval: HR Manager cannot approve own request
        $reqByHrMgrContract = $lifeSvc->createDraft($a['hrStaff'], $a['otherEmployee'], [
            'contract_number' => 'PKWT-OTHER-001',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]);
        $reqByHrMgr = $renSvc->createRequest($a['hrManager'], $reqByHrMgrContract, ['decision_type' => 'renew']);
        try {
            $renSvc->decide($a['hrManager'], $reqByHrMgr, 'approved', 'Self approve attempt');
            $this->fail('Self-approval by HR Manager should be forbidden.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // HR Manager approves HR Staff's request -> creates APPROVED new permanent contract without overwriting or silently activating!
        $approved = $renSvc->decide($a['hrManager'], $req, 'approved', 'Disetujui pengangkatan PKWTT', (int) $req->version);
        $this->assertSame('approved', $approved->status);
        $this->assertNotNull($approved->resulting_contract_id);
        $this->assertSame(92.0, (float) ($approved->evaluation_snapshot['weighted_score'] ?? 0));

        // Previous contract still active and preserved until explicit activation of new contract
        $this->assertSame('active', $oldContract->fresh()->status);
        $newContract = EmployeeContract::findOrFail($approved->resulting_contract_id);
        $this->assertSame('approved', $newContract->status);
        $this->assertSame('permanent', $newContract->agreement_type);
        $this->assertNull($newContract->end_date);
        $this->assertSame($oldContract->id, $newContract->previous_contract_id);

        // Duplicate approval rejected with 409 Conflict
        try {
            $renSvc->decide($a['owner'], $approved, 'approved', 'Second approval attempt');
            $this->fail('Duplicate approval should throw 409 Conflict.');
        } catch (ConflictHttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        // Explicit authorized activation transitions new -> active and old -> superseded (non-destructive!)
        $lifeSvc->transitionStatus($a['owner'], $newContract, 'active', 'Aktivasi resmi PKWTT');
        $this->assertSame('active', $newContract->fresh()->status);
        $this->assertSame('superseded', $oldContract->fresh()->status);
    }

    public function test_smart_alert_scheduler_timezone_leap_year_catch_up_and_idempotency(): void
    {
        $a = $this->seedActors();
        $lifeSvc = app(ContractLifecycleService::class);
        $remSvc = app(ContractReminderService::class);

        // Contract expiring on leap-year date 2028-02-29
        $contract = $lifeSvc->createDraft($a['hrStaff'], $a['employee'], [
            'contract_number' => 'PKWT-LEAP-2028',
            'agreement_type' => 'fixed_term',
            'start_date' => '2027-03-01',
            'end_date' => '2028-02-29',
        ]);
        $lifeSvc->transitionStatus($a['hrManager'], $contract, 'approved');
        $contract = $lifeSvc->transitionStatus($a['hrManager'], $contract->fresh(), 'active', 'Aktivasi efektif 1 Mar 2027', null, Carbon::parse('2027-03-01', 'Asia/Jakarta'));

        $remSvc->updateSetting($a['hrManager'], [
            'is_enabled' => true,
            'contract_offsets' => '30,7,0',
            'training_offsets' => '7,0',
            'probation_offsets' => '14,0',
            'catch_up_window_days' => 3,
            'recipient_roles' => ['hr_manager', 'manager'],
            'notify_employee' => false,
            'email_enabled' => false,
            'timezone' => 'Asia/Jakarta',
        ]);

        // Run H-30 exactly (2028-01-30 Asia/Jakarta -> 30 days before 2028-02-29)
        $r1 = $remSvc->processTenant($a['tenant']->id, Carbon::parse('2028-01-30 08:00:00', 'Asia/Jakarta'), 'scheduler', false);
        $this->assertSame(2, $r1['sent']); // hrManager + manager
        $this->assertSame(0, $r1['skipped_duplicate']);

        // Re-running same command on same day must skip 100% as duplicates (idempotent!)
        $r2 = $remSvc->processTenant($a['tenant']->id, Carbon::parse('2028-01-30 14:00:00', 'Asia/Jakarta'), 'scheduler', false);
        $this->assertSame(0, $r2['sent']);
        $this->assertSame(2, $r2['skipped_duplicate']);

        // Missed H-7 run (2028-02-22 missed, scheduler runs on 2028-02-24 -> 2 days late <= catch_up_window 3)
        $r3 = $remSvc->processTenant($a['tenant']->id, Carbon::parse('2028-02-24 09:00:00', 'Asia/Jakarta'), 'scheduler', false);
        $this->assertSame(2, $r3['sent']);

        // Artisan command works deterministically
        $exit = Artisan::call('aerohr:contracts:process-reminders', [
            '--at' => '2028-02-29 09:00:00',
            '--tenant' => $a['tenant']->id,
        ]);
        $this->assertSame(0, $exit);
        $this->assertGreaterThanOrEqual(6, ContractReminderDelivery::forTenant($a['tenant']->id)->count());
        $this->assertGreaterThanOrEqual(6, AppNotification::query()->where('tenant_id', $a['tenant']->id)->count());

        // Dashboard GET NEVER creates reminder rows as a side effect
        $beforeCount = ContractReminderDelivery::forTenant($a['tenant']->id)->count();
        $this->actingAs($a['hrManager'])->get(route('app.contracts.overview'))->assertOk();
        $this->assertSame($beforeCount, ContractReminderDelivery::forTenant($a['tenant']->id)->count());
    }

    public function test_rbac_tenant_isolation_document_protection_pdf_and_self_service_privacy(): void
    {
        Storage::fake('local');
        $a = $this->seedActors();
        $lifeSvc = app(ContractLifecycleService::class);
        $evalSvc = app(ContractEvaluationService::class);

        $pdfUpload = UploadedFile::fake()->createWithContent('pkwt-budi.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        $contract = $lifeSvc->createDraft($a['hrStaff'], $a['employee'], [
            'contract_number' => 'PKWT-PRIV-01',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'internal_notes' => 'SUPER_SECRET_HR_NOTE_DO_NOT_LEAK',
            'employee_visible_notes' => 'Informasi umum kontrak untuk Budi.',
        ], $pdfUpload);
        $lifeSvc->transitionStatus($a['hrManager'], $contract, 'approved');
        $contract = $lifeSvc->transitionStatus($a['hrManager'], $contract->fresh(), 'active', 'Aktivasi efektif 1 Jan 2026', null, Carbon::parse('2026-01-01', 'Asia/Jakarta'));

        $evalSvc->saveEvaluation($a['manager'], $a['employee'], [
            'employee_contract_id' => $contract->id,
            'evaluation_type' => 'contract_review',
            'period_label' => 'Evaluasi Rahasia Q2',
            'missing_data_policy' => 'exclude_missing',
            'finalize' => true,
            'confidential_comments' => 'CONFIDENTIAL_EVAL_COMMENT_DO_NOT_LEAK',
            'employee_visible_summary' => 'Ringkasan resmi untuk karyawan.',
            'is_visible_to_employee' => true,
            'criteria' => [['label' => 'Kinerja', 'weight' => 100, 'score' => 88]],
        ]);

        // Guest, Applicant, Superadmin, Cross-tenant HR, and unrelated Employee are ALL denied
        $this->get(route('app.contracts.overview'))->assertRedirect();
        $this->actingAs($a['applicant'])->get(route('app.contracts.overview'))->assertStatus(403);
        $this->actingAs($a['superadmin'])->get(route('app.contracts.overview'))->assertStatus(403);
        $this->actingAs($a['otherHr'])->get(route('app.contracts.show', $contract))->assertStatus(403);
        $this->actingAs($a['otherHr'])->get(route('app.contracts.document', $contract))->assertStatus(403);
        $this->actingAs($a['otherEmployee'])->get(route('app.contracts.show', $contract))->assertStatus(403);
        $this->actingAs($a['otherEmployee'])->get(route('app.contracts.document', $contract))->assertStatus(403);

        // Employee self-service can see own contract & summary, NEVER private HR notes or confidential comments!
        $selfProfile = $this->actingAs($a['employee'])->get(route('profile.show'));
        $selfProfile->assertOk();
        $selfProfile->assertSee('PKWT-PRIV-01');
        $selfProfile->assertSee('Informasi umum kontrak untuk Budi.');
        $selfProfile->assertSee('Ringkasan resmi untuk karyawan.');
        $selfProfile->assertDontSee('SUPER_SECRET_HR_NOTE_DO_NOT_LEAK');
        $selfProfile->assertDontSee('CONFIDENTIAL_EVAL_COMMENT_DO_NOT_LEAK');

        $selfDetail = $this->actingAs($a['employee'])->get(route('app.contracts.show', $contract));
        $selfDetail->assertOk();
        $selfDetail->assertDontSee('SUPER_SECRET_HR_NOTE_DO_NOT_LEAK');
        $selfDetail->assertDontSee('CONFIDENTIAL_EVAL_COMMENT_DO_NOT_LEAK');

        // Employee can download own document & generated PDF
        $this->actingAs($a['employee'])->get(route('app.contracts.document', $contract))->assertOk();
        $pdfResp = $this->actingAs($a['employee'])->get(route('app.contracts.pdf', $contract));
        $pdfResp->assertOk();
        $this->assertSame('application/pdf', $pdfResp->headers->get('Content-Type'));

        // HR Manager can view reports (HTML, CSV, PDF) and audit logs exist
        $this->actingAs($a['hrManager'])->get(route('app.contracts.reports'))->assertOk();
        $this->actingAs($a['hrManager'])->get(route('app.contracts.reports', ['format' => 'csv']))->assertOk();
        $this->actingAs($a['hrManager'])->get(route('app.contracts.reports', ['format' => 'pdf']))->assertOk();
        $this->assertGreaterThan(0, AuditLog::query()->where('log_channel', 'contract_lifecycle')->count());
    }
}
