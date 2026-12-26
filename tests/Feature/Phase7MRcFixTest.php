<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\CompanyRole;
use App\Models\ContractReminderDelivery;
use App\Models\Department;
use App\Models\EmployeeContract;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase7MRcFixTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenantActors(string $suffix = 'A'): array
    {
        $tenant = Tenant::create([
            'name' => "PT RC-FIX {$suffix}",
            'slug' => 'pt-rc-fix-' . strtolower($suffix) . '-' . uniqid(),
            'email' => 'admin_' . strtolower($suffix) . '_' . uniqid() . '@rcfix.test',
            'subscription_plan' => 'enterprise',
            'is_active' => true,
        ]);

        foreach (['employees.manage', 'employees.view', 'employees.create_edit', 'dashboard.hr', 'settings.manage', 'leave.approve_final', 'payroll.approve_final', 'performance.review_team', 'ess.access'] as $permKey) {
            Permission::firstOrCreate(['key' => $permKey], ['group_key' => 'hr', 'label' => $permKey]);
        }

        $dept = Department::create([
            'tenant_id' => $tenant->id,
            'name' => "Operasional {$suffix}",
        ]);

        $mkRole = fn (string $slug, string $name, string $scope, array $perms) => CompanyRole::create([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'slug' => $slug,
            'default_scope' => $scope,
            'permissions' => $perms,
            'is_system' => true,
        ]);

        $ownerRole = $mkRole('owner', 'Owner', 'tenant', ['employees.manage', 'employees.view', 'settings.manage', 'leave.approve_final', 'payroll.approve_final']);
        $hrRole = $mkRole('hr_manager', 'HR Manager', 'tenant', ['employees.manage', 'employees.view', 'employees.create_edit', 'dashboard.hr', 'settings.manage', 'performance.review_team']);
        $hrStaffRole = $mkRole('hr_staff', 'HR Staff', 'tenant', ['employees.create_edit', 'employees.view', 'dashboard.hr']);
        $mgrRole = $mkRole('office_manager', 'Manager', 'department', ['employees.view', 'performance.review_team']);
        $empRole = $mkRole('office_employee', 'Karyawan', 'self', ['ess.access']);

        $mkUser = fn (string $name, string $email, CompanyRole $role, ?int $managerId = null, bool $active = true) => User::create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $role->id,
            'department_id' => $dept->id,
            'manager_id' => $managerId,
            'account_type' => 'company',
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'employee_code' => 'EMP-' . strtoupper($suffix) . '-' . random_int(100, 999),
            'position_title' => $role->name,
            'contract_type' => 'PKWT',
            'is_active' => $active,
        ]);

        $owner = $mkUser("Owner {$suffix}", "owner_{$suffix}@rcfix.test", $ownerRole);
        $hr = $mkUser("HR Manager {$suffix}", "hr_{$suffix}@rcfix.test", $hrRole);
        $hrStaff = $mkUser("HR Staff {$suffix}", "hrstaff_{$suffix}@rcfix.test", $hrStaffRole);
        $mgr = $mkUser("Manager {$suffix}", "mgr_{$suffix}@rcfix.test", $mgrRole);
        $emp = $mkUser("Employee {$suffix}", "emp_{$suffix}@rcfix.test", $empRole, $mgr->id);
        $otherEmp = $mkUser("Other Employee {$suffix}", "other_{$suffix}@rcfix.test", $empRole, $mgr->id);

        return compact('tenant', 'dept', 'owner', 'hr', 'hrStaff', 'mgr', 'emp', 'otherEmp', 'empRole', 'hrStaffRole');
    }

    private function makeValidPdfUpload(string $name = 'contract.pdf'): UploadedFile
    {
        $bytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_rc_d01_employee_self_service_privacy_allowlist_and_direct_route_enforcement(): void
    {
        Storage::fake('local');
        $clock = Carbon::create(2026, 12, 26, 9, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($clock);

        $a = $this->seedTenantActors('A');
        $b = $this->seedTenantActors('B');

        $lifecycle = app(ContractLifecycleService::class);
        $evalSvc = app(ContractEvaluationService::class);
        $renewSvc = app(ContractRenewalService::class);

        // 1. Create ALL 4 employee-visible historical/current statuses: superseded, expired, terminated, active
        $cSuperseded = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-SUP-001',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(18)->toDateString(),
            'end_date' => $clock->copy()->subMonths(6)->toDateString(),
        ]);
        $cSuperseded->update(['status' => EmployeeContract::STATUS_SUPERSEDED, 'activated_at' => $clock->copy()->subMonths(18)]);

        $cExpired = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-EXP-002',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(12)->toDateString(),
            'end_date' => $clock->copy()->subMonths(1)->toDateString(),
        ]);
        $cExpired->update(['status' => EmployeeContract::STATUS_EXPIRED, 'activated_at' => $clock->copy()->subMonths(12)]);

        $cTerminated = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-TRM-003',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(9)->toDateString(),
            'end_date' => $clock->copy()->subMonths(3)->toDateString(),
        ]);
        $cTerminated->update(['status' => EmployeeContract::STATUS_TERMINATED, 'activated_at' => $clock->copy()->subMonths(9)]);

        $cActive = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-ACT-004',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(3)->toDateString(),
            'end_date' => $clock->copy()->addDays(30)->toDateString(),
            'internal_notes' => 'CANARY_INTERNAL_NOTE_ACTIVE_901',
            'employee_visible_notes' => 'AUTHORIZED_EMP_NOTE_VISIBLE',
            'previous_contract_id' => $cSuperseded->id,
        ], $this->makeValidPdfUpload('active-doc.pdf'));
        $lifecycle->transitionStatus($a['owner'], $cActive, EmployeeContract::STATUS_APPROVED, 'CANARY_INTERNAL_APPROVE_REASON_902');
        $cActive = $lifecycle->transitionStatus($a['owner'], $cActive, EmployeeContract::STATUS_ACTIVE, 'CANARY_INTERNAL_ACTIVATE_REASON_903', null, $clock);

        // 2. Create ALL 4 unpublished / denied statuses: draft, under_review, cancelled, unactivated future approved
        $cDraft = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-DRF-901',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->addDays(35)->toDateString(),
            'end_date' => $clock->copy()->addMonths(12)->toDateString(),
            'internal_notes' => 'CANARY_DRAFT_INTERNAL_NOTE_904',
        ], $this->makeValidPdfUpload('secret-draft.pdf'));

        $cUnderReview = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-REV-902',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->addDays(40)->toDateString(),
            'end_date' => $clock->copy()->addMonths(12)->toDateString(),
            'internal_notes' => 'CANARY_UNDERREV_INTERNAL_NOTE_905',
        ], $this->makeValidPdfUpload('secret-review.pdf'));
        $cUnderReview = $lifecycle->transitionStatus($a['hr'], $cUnderReview, EmployeeContract::STATUS_UNDER_REVIEW, 'CANARY_UNDERREV_REASON_906');

        $cCancelled = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-CAN-903',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->addDays(45)->toDateString(),
            'end_date' => $clock->copy()->addMonths(12)->toDateString(),
        ], $this->makeValidPdfUpload('secret-cancelled.pdf'));
        $cCancelled = $lifecycle->transitionStatus($a['hr'], $cCancelled, EmployeeContract::STATUS_CANCELLED, 'CANARY_CANCEL_REASON_907');

        $cFutureApproved = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'contract_number' => 'CTR-A-FAP-904',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->addDays(50)->toDateString(),
            'end_date' => $clock->copy()->addMonths(12)->toDateString(),
        ], $this->makeValidPdfUpload('secret-future-approved.pdf'));
        $cFutureApproved = $lifecycle->transitionStatus($a['owner'], $cFutureApproved, EmployeeContract::STATUS_APPROVED, 'CANARY_FUTURE_APPROVE_REASON_908');

        // 3. Other employee (same tenant) & other tenant contracts
        $cOtherEmp = $lifecycle->createDraft($a['hr'], $a['otherEmp'], [
            'contract_number' => 'CTR-A-OTH-001',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(2)->toDateString(),
            'end_date' => $clock->copy()->addMonths(6)->toDateString(),
        ], $this->makeValidPdfUpload('other-emp.pdf'));
        $lifecycle->transitionStatus($a['owner'], $cOtherEmp, EmployeeContract::STATUS_APPROVED);
        $cOtherEmp = $lifecycle->transitionStatus($a['owner'], $cOtherEmp, EmployeeContract::STATUS_ACTIVE, 'Act', null, $clock);

        $cOtherTenant = $lifecycle->createDraft($b['hr'], $b['emp'], [
            'contract_number' => 'CTR-B-ACT-001',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(2)->toDateString(),
            'end_date' => $clock->copy()->addMonths(6)->toDateString(),
        ], $this->makeValidPdfUpload('tenant-b.pdf'));
        $lifecycle->transitionStatus($b['owner'], $cOtherTenant, EmployeeContract::STATUS_APPROVED);
        $cOtherTenant = $lifecycle->transitionStatus($b['owner'], $cOtherTenant, EmployeeContract::STATUS_ACTIVE, 'Act', null, $clock);

        // 4. Confidential evaluations, training notes, and renewal recommendation
        $evalSvc->saveEvaluation($a['hr'], $a['emp'], [
            'employee_contract_id' => $cActive->id,
            'evaluation_type' => 'contract_review',
            'period_label' => 'CANARY_HIDDEN_EVAL_909',
            'missing_data_policy' => 'exclude_missing',
            'criteria' => [['label' => 'Kinerja', 'weight' => 100, 'score' => 60]],
            'confidential_comments' => 'CANARY_CONFIDENTIAL_COMMENT_910',
            'employee_visible_summary' => 'CANARY_HIDDEN_SUMMARY_911',
            'is_visible_to_employee' => false,
            'finalize' => true,
        ]);
        $evalSvc->saveEvaluation($a['hr'], $a['emp'], [
            'employee_contract_id' => $cActive->id,
            'evaluation_type' => 'contract_review',
            'period_label' => 'CANARY_DRAFT_EVAL_912',
            'missing_data_policy' => 'exclude_missing',
            'criteria' => [['label' => 'Kinerja', 'weight' => 100, 'score' => 70]],
            'confidential_comments' => 'CANARY_DRAFT_EVAL_COMMENT_913',
            'is_visible_to_employee' => true,
            'finalize' => false,
        ]);
        $evalSvc->saveEvaluation($a['hr'], $a['emp'], [
            'employee_contract_id' => $cActive->id,
            'evaluation_type' => 'contract_review',
            'period_label' => 'AUTHORIZED_VISIBLE_EVAL',
            'missing_data_policy' => 'exclude_missing',
            'criteria' => [['label' => 'Kinerja', 'weight' => 100, 'score' => 91]],
            'confidential_comments' => 'CANARY_VISIBLE_EVAL_CONFIDENTIAL_914',
            'employee_visible_summary' => 'AUTHORIZED_VISIBLE_SUMMARY',
            'is_visible_to_employee' => true,
            'finalize' => true,
        ]);
        $lifecycle->createLifecyclePeriod($a['hr'], $a['emp'], [
            'employee_contract_id' => $cActive->id,
            'period_type' => 'training',
            'title' => 'Training Induksi Authorized',
            'start_date' => $clock->copy()->subDays(10)->toDateString(),
            'planned_end_date' => $clock->copy()->addDays(20)->toDateString(),
            'evaluation_notes' => 'CANARY_TRAINING_INTERNAL_NOTE_915',
            'employee_visible_summary' => 'AUTHORIZED_TRAINING_SUMMARY',
        ]);
        $renewSvc->createRequest($a['hr'], $cActive, [
            'decision_type' => 'defer',
            'hr_recommendation' => 'CANARY_RENEWAL_RECOMMENDATION_916',
            'follow_up_date' => $clock->copy()->addDays(5)->toDateString(),
        ]);

        $canaries = [
            'CANARY_INTERNAL_NOTE_ACTIVE_901',
            'CANARY_INTERNAL_APPROVE_REASON_902',
            'CANARY_INTERNAL_ACTIVATE_REASON_903',
            'CANARY_DRAFT_INTERNAL_NOTE_904',
            'CANARY_UNDERREV_INTERNAL_NOTE_905',
            'CANARY_UNDERREV_REASON_906',
            'CANARY_CANCEL_REASON_907',
            'CANARY_FUTURE_APPROVE_REASON_908',
            'CANARY_HIDDEN_EVAL_909',
            'CANARY_CONFIDENTIAL_COMMENT_910',
            'CANARY_HIDDEN_SUMMARY_911',
            'CANARY_DRAFT_EVAL_912',
            'CANARY_DRAFT_EVAL_COMMENT_913',
            'CANARY_VISIBLE_EVAL_CONFIDENTIAL_914',
            'CANARY_TRAINING_INTERNAL_NOTE_915',
            'CANARY_RENEWAL_RECOMMENDATION_916',
            'CTR-A-DRF-901',
            'CTR-A-REV-902',
            'CTR-A-CAN-903',
            'CTR-A-FAP-904',
            'CTR-A-OTH-001',
            'CTR-B-ACT-001',
        ];

        // A. Employee profile (/profile): shows ONLY the 4 employee-visible statuses, ZERO canaries
        $profRes = $this->actingAs($a['emp'])->get('/profile');
        $profRes->assertOk();
        $profRes->assertSee('CTR-A-ACT-004');
        $profRes->assertSee('CTR-A-SUP-001');
        $profRes->assertSee('CTR-A-EXP-002');
        $profRes->assertSee('CTR-A-TRM-003');
        $profRes->assertSee('AUTHORIZED_EMP_NOTE_VISIBLE');
        $profRes->assertSee('AUTHORIZED_VISIBLE_EVAL');
        $profRes->assertSee('Training Induksi Authorized');
        foreach ($canaries as $canary) {
            $profRes->assertDontSee($canary);
        }

        // B. Direct routes on ALL 4 employee-visible own contracts MUST succeed (200)
        foreach ([$cActive, $cExpired, $cSuperseded, $cTerminated] as $allowedContract) {
            $showRes = $this->actingAs($a['emp'])->get(route('app.contracts.show', $allowedContract));
            $showRes->assertOk();
            $showRes->assertSee('Seluruh Riwayat Kontrak Karyawan (4)'); // Exact employee-visible count only (never 8!)
            foreach ($canaries as $canary) {
                $showRes->assertDontSee($canary);
            }
        }
        $this->actingAs($a['emp'])->get(route('app.contracts.document', $cActive))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $pdfSummaryRes = $this->actingAs($a['emp'])->get(route('app.contracts.pdf', ['contract' => $cActive->id, 'type' => 'summary']));
        $pdfSummaryRes->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfSummaryRes->getContent());
        foreach ($canaries as $canary) {
            $this->assertStringNotContainsString($canary, (string) $pdfSummaryRes->getContent());
        }

        // C. Direct routes on ALL 4 unpublished own contracts MUST be denied (403) across show, document, AND pdf
        foreach ([$cDraft, $cUnderReview, $cCancelled, $cFutureApproved] as $deniedContract) {
            $this->actingAs($a['emp'])->get(route('app.contracts.show', $deniedContract))->assertForbidden();
            $this->actingAs($a['emp'])->get(route('app.contracts.document', $deniedContract))->assertForbidden();
            $this->actingAs($a['emp'])->get(route('app.contracts.pdf', ['contract' => $deniedContract->id, 'type' => 'summary']))->assertForbidden();
        }

        // D. Internal & unknown PDF templates MUST be denied (403) for self-only employee
        foreach (['review_report', 'draft_renewal', 'unknown_template'] as $badTpl) {
            $this->actingAs($a['emp'])->get(route('app.contracts.pdf', ['contract' => $cActive->id, 'type' => $badTpl]))->assertForbidden();
        }

        // E. Cross-employee & cross-tenant contracts MUST be denied (403)
        foreach ([$cOtherEmp, $cOtherTenant] as $foreignContract) {
            $this->actingAs($a['emp'])->get(route('app.contracts.show', $foreignContract))->assertForbidden();
            $this->actingAs($a['emp'])->get(route('app.contracts.document', $foreignContract))->assertForbidden();
            $this->actingAs($a['emp'])->get(route('app.contracts.pdf', ['contract' => $foreignContract->id, 'type' => 'summary']))->assertForbidden();
        }

        // F. Authorized HR Manager & Direct Manager scope MUST remain intact
        $this->actingAs($a['hr'])->get(route('app.contracts.show', $cDraft))->assertOk()->assertSee('CANARY_DRAFT_INTERNAL_NOTE_904');
        $this->actingAs($a['hr'])->get(route('app.contracts.document', $cDraft))->assertOk();
        $this->actingAs($a['hr'])->get(route('app.contracts.pdf', ['contract' => $cActive->id, 'type' => 'review_report']))->assertOk();
        $this->actingAs($a['hr'])->get(route('app.contracts.pdf', ['contract' => $cActive->id, 'type' => 'draft_renewal']))->assertOk();
        $this->actingAs($a['mgr'])->get(route('app.contracts.show', $cDraft))->assertOk();
        // Cross-tenant HR denied
        $this->actingAs($b['hr'])->get(route('app.contracts.show', $cActive))->assertForbidden();
    }

    public function test_rc_d02_notification_recipient_privacy_and_employee_safe_copy(): void
    {
        $clock = Carbon::create(2026, 12, 26, 9, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($clock);

        $a = $this->seedTenantActors('A');
        $b = $this->seedTenantActors('B');

        $lifecycle = app(ContractLifecycleService::class);
        $reminder = app(ContractReminderService::class);
        $renewSvc = app(ContractRenewalService::class);

        // Non-employee & inactive accounts with due dates
        $applicant = User::create([
            'tenant_id' => null, 'account_type' => 'applicant', 'name' => 'Applicant Test',
            'email' => 'app_rcd02@rcfix.test', 'password' => Hash::make('Password123!'),
            'contract_type' => 'PKWT', 'contract_end_date' => $clock->copy()->addDays(30)->toDateString(), 'is_active' => true,
        ]);
        $inactiveEmp = User::create([
            'tenant_id' => $a['tenant']->id, 'company_role_id' => $a['empRole']->id, 'department_id' => $a['dept']->id,
            'manager_id' => $a['mgr']->id, 'account_type' => 'company', 'name' => 'Inactive Emp',
            'email' => 'inact_rcd02@rcfix.test', 'password' => Hash::make('Password123!'),
            'employee_code' => 'EMP-INACT-01', 'contract_type' => 'PKWT', 'is_active' => false,
        ]);

        // Active contracts: H-30 (emp), H-0 (otherEmp), inactive (inactiveEmp), HR Staff own contract (role overlap test)
        $mkActive = function (User $emp, Carbon $end) use ($a, $lifecycle, $clock) {
            $c = $lifecycle->createDraft($a['hr'], $emp, [
                'agreement_type' => 'fixed_term',
                'start_date' => $clock->copy()->subMonths(6)->toDateString(),
                'end_date' => $end->toDateString(),
            ]);
            $lifecycle->transitionStatus($a['owner'], $c, EmployeeContract::STATUS_APPROVED);

            return $lifecycle->transitionStatus($a['owner'], $c, EmployeeContract::STATUS_ACTIVE, 'Act', null, $clock);
        };

        $cDue30 = $mkActive($a['emp'], $clock->copy()->addDays(30));
        // Future approved renewal for emp while current contract remains effective
        $cFutureRenew = $lifecycle->createDraft($a['hr'], $a['emp'], [
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->addDays(31)->toDateString(),
            'end_date' => $clock->copy()->addDays(31)->addMonths(12)->toDateString(),
            'previous_contract_id' => $cDue30->id,
        ]);
        $lifecycle->transitionStatus($a['owner'], $cFutureRenew, EmployeeContract::STATUS_APPROVED);

        $cDue0 = $mkActive($a['otherEmp'], $clock->copy());
        $cInactive = $mkActive($inactiveEmp, $clock->copy()->addDays(30));
        $cHrStaffOwn = $mkActive($a['hrStaff'], $clock->copy()->addDays(30));

        // Internal lifecycle period (training review due H-7) & Deferred renewal follow-up (due today) for emp & hrStaff
        $lifecycle->createLifecyclePeriod($a['hr'], $a['emp'], [
            'employee_contract_id' => $cDue30->id,
            'period_type' => 'training',
            'title' => 'Training Internal Review',
            'start_date' => $clock->copy()->subDays(10)->toDateString(),
            'planned_end_date' => $clock->copy()->addDays(7)->toDateString(),
            'review_deadline' => $clock->copy()->addDays(7)->toDateString(),
        ]);
        $deferredEmp = $renewSvc->createRequest($a['hr'], $cDue30, [
            'decision_type' => 'defer',
            'hr_recommendation' => 'INTERNAL_DEFER_ONLY',
            'follow_up_date' => $clock->toDateString(),
        ]);
        $renewSvc->decide($a['owner'], $deferredEmp, 'deferred', 'Defer review', null, $clock->toDateString());

        // Role overlap: hrStaff creates & is subject of a deferred renewal (or hr requests for hrStaff)
        $deferredHrStaff = $renewSvc->createRequest($a['hr'], $cHrStaffOwn, [
            'decision_type' => 'defer',
            'hr_recommendation' => 'INTERNAL_HRSTAFF_DEFER',
            'follow_up_date' => $clock->toDateString(),
        ]);
        $renewSvc->decide($a['owner'], $deferredHrStaff, 'deferred', 'Defer hrStaff', null, $clock->toDateString());

        // 1. notify_employee = FALSE: zero self-notifications (even for hrStaff role overlap!), HR & Manager receive alerts
        $reminder->updateSetting($a['hr'], [
            'is_enabled' => true,
            'contract_offsets' => '30,0',
            'training_offsets' => '7,0',
            'probation_offsets' => '14,7,0',
            'catch_up_window_days' => 2,
            'recipient_roles' => ['hr_manager', 'hr_staff', 'manager'],
            'notify_employee' => false,
            'email_enabled' => false,
            'timezone' => 'Asia/Jakarta',
        ]);
        $reminder->processTenant($a['tenant']->id, $clock, 'test_disabled', false, 500);

        $this->assertSame(0, AppNotification::where('user_id', $a['emp']->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $a['otherEmp']->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $inactiveEmp->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $applicant->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $b['hr']->id)->count());
        // Role overlap guard: hrStaff must NOT receive own expiry or own deferred renewal when notify_employee=false!
        $this->assertSame(0, AppNotification::where('user_id', $a['hrStaff']->id)->where('subject_id', $cHrStaffOwn->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $a['hrStaff']->id)->where('event_type', 'contract.renewal_followup')->where('subject_id', $deferredHrStaff->id)->count());
        // Independent HR & Manager reminders fired properly
        $this->assertGreaterThanOrEqual(1, AppNotification::where('user_id', $a['hr']->id)->where('event_type', 'contract.renewal_followup')->where('subject_id', $deferredEmp->id)->count());
        $this->assertGreaterThanOrEqual(1, AppNotification::where('user_id', $a['mgr']->id)->where('event_type', 'contract.contract_expiry')->where('subject_id', $cDue30->id)->count());

        // 2. notify_employee = TRUE (with simulated SMTP failure to test email resilience too!)
        $reminder->updateSetting($a['hr'], [
            'is_enabled' => true,
            'contract_offsets' => '30,0',
            'training_offsets' => '7,0',
            'probation_offsets' => '14,7,0',
            'catch_up_window_days' => 2,
            'recipient_roles' => ['hr_manager', 'hr_staff', 'manager'],
            'notify_employee' => true,
            'email_enabled' => true,
            'timezone' => 'Asia/Jakarta',
        ]);
        ContractReminderService::$testEmailSender = static function (): void {
            throw new \RuntimeException('Simulated SMTP error');
        };
        try {
            $stats1 = $reminder->processTenant($a['tenant']->id, $clock, 'test_enabled_1', false, 500);
            $stats2 = $reminder->processTenant($a['tenant']->id, $clock, 'test_enabled_2', false, 500);
        } finally {
            ContractReminderService::$testEmailSender = null;
        }

        // Exact 1 safe employee expiry notification for emp (H-30), ZERO internal alerts (renewal_followup / training_review)
        $empNotifs = AppNotification::where('user_id', $a['emp']->id)->get();
        $this->assertCount(1, $empNotifs);
        $empNotif = $empNotifs->first();
        $this->assertSame('contract.contract_expiry', $empNotif->event_type);
        $this->assertSame('Pengingat Masa Berlaku Kontrak', $empNotif->title);
        $this->assertStringContainsString('30 hari', $empNotif->message);
        $this->assertStringContainsString('profil karyawan', $empNotif->message);
        $this->assertStringNotContainsString('evaluasi dan keputusan', $empNotif->message);
        $this->assertStringNotContainsString($cFutureRenew->contract_number, $empNotif->message);
        $this->assertSame('/profile', $empNotif->action_url);
        $this->actingAs($a['emp'])->get($empNotif->action_url)->assertOk();

        // Exact 1 expiration-day notification for otherEmp (H-0)
        $otherNotifs = AppNotification::where('user_id', $a['otherEmp']->id)->get();
        $this->assertCount(1, $otherNotifs);
        $this->assertSame('Kontrak Berakhir Hari Ini', $otherNotifs->first()->title);

        // Role overlap guard even when notify_employee=true: hrStaff receives ONLY own safe expiry, NEVER own internal renewal_followup!
        $this->assertSame(1, AppNotification::where('user_id', $a['hrStaff']->id)->where('event_type', 'contract.contract_expiry')->where('subject_id', $cHrStaffOwn->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $a['hrStaff']->id)->where('event_type', 'contract.renewal_followup')->where('subject_id', $deferredHrStaff->id)->count());

        // Inactive, applicant, cross-tenant still 0
        $this->assertSame(0, AppNotification::where('user_id', $inactiveEmp->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $applicant->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $b['hr']->id)->count());

        // Deduplication on repeated run + SMTP failure preserved in-app notification
        $this->assertSame(0, $stats2['sent']);
        $this->assertGreaterThan(0, $stats1['email_failed']);
        $empDeliv = ContractReminderDelivery::where('recipient_user_id', $a['emp']->id)->first();
        $this->assertNotNull($empDeliv);
        $this->assertSame('sent_email_failed', $empDeliv->status);
        $this->assertSame($empNotif->id, $empDeliv->app_notification_id);
    }

    public function test_rc_d03_contract_csv_report_export_and_formula_injection_protection(): void
    {
        $clock = Carbon::create(2026, 12, 26, 9, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($clock);

        $a = $this->seedTenantActors('A');
        $b = $this->seedTenantActors('B');
        $lifecycle = app(ContractLifecycleService::class);

        // 1. Empty CSV export (HTTP 200, valid headers, 0 data rows)
        $emptyRes = $this->actingAs($a['hr'])->get('/app/contracts/reports?format=csv');
        $emptyRes->assertOk();
        $emptyRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('text/csv', (string) $emptyRes->headers->get('Content-Type'));
        $emptyCsv = ltrim($emptyRes->streamedContent(), "\xEF\xBB\xBF");
        $emptyLines = array_values(array_filter(preg_split("/\r\n|\n/", trim($emptyCsv))));
        $this->assertCount(1, $emptyLines);
        $this->assertSame(['Nomor Kontrak', 'Kode Karyawan', 'Nama Karyawan', 'Divisi', 'Jenis Perjanjian', 'Mulai', 'Berakhir', 'Sisa Hari', 'Status'], str_getcsv($emptyLines[0]));

        // 2. Populate rows with formula-injection payloads (=, +, -, @, tab, CR, newline+formula, space+formula, commas, quotes, UTF-8)
        $payloadCases = [
            ['name' => '=CMD("calc")', 'code' => '+1+1', 'num' => 'CTR-CSV-01'],
            ['name' => '-2+3', 'code' => '@SUM(A1:A2)', 'num' => 'CTR-CSV-02'],
            ['name' => "\t=HYPERLINK(\"http://evil\")", 'code' => "\r+evil", 'num' => 'CTR-CSV-03'],
            ['name' => "\n=1+1", 'code' => '  =SUM(B1:B5)', 'num' => 'CTR-CSV-04'],
            ['name' => 'Budi "Senior", Divisi K3 — Tunjangan', 'code' => 'EMP-UTF8-05', 'num' => 'CTR-CSV-05'],
        ];

        foreach ($payloadCases as $idx => $case) {
            $u = User::create([
                'tenant_id' => $a['tenant']->id,
                'company_role_id' => $a['empRole']->id,
                'department_id' => $a['dept']->id,
                'account_type' => 'company',
                'name' => $case['name'],
                'email' => "csv_{$idx}@rcfix.test",
                'password' => Hash::make('Password123!'),
                'employee_code' => $case['code'],
                'contract_type' => 'PKWT',
                'is_active' => true,
            ]);
            $c = $lifecycle->createDraft($a['hr'], $u, [
                'contract_number' => $case['num'],
                'agreement_type' => 'fixed_term',
                'start_date' => $clock->copy()->subMonths(2)->toDateString(),
                'end_date' => $clock->copy()->addDays(20 + $idx)->toDateString(),
            ]);
            $lifecycle->transitionStatus($a['owner'], $c, EmployeeContract::STATUS_APPROVED);
            $lifecycle->transitionStatus($a['owner'], $c, EmployeeContract::STATUS_ACTIVE, 'Act', null, $clock);
        }

        // Tenant B active contract must NOT appear in Tenant A CSV
        $cB = $lifecycle->createDraft($b['hr'], $b['emp'], [
            'contract_number' => 'CTR-TENANT-B-LEAK',
            'agreement_type' => 'fixed_term',
            'start_date' => $clock->copy()->subMonths(1)->toDateString(),
            'end_date' => $clock->copy()->addDays(15)->toDateString(),
        ]);
        $lifecycle->transitionStatus($b['owner'], $cB, EmployeeContract::STATUS_APPROVED);
        $lifecycle->transitionStatus($b['owner'], $cB, EmployeeContract::STATUS_ACTIVE, 'Act', null, $clock);

        // 3. Populated CSV export
        $csvRes = $this->actingAs($a['hr'])->get('/app/contracts/reports?format=csv&report=expiring_30d');
        $csvRes->assertOk();
        $csvRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $csvRes->headers->get('Cache-Control'));
        $rawBody = $csvRes->streamedContent();
        $this->assertNotEmpty($rawBody);
        $this->assertStringNotContainsString('CTR-TENANT-B-LEAK', $rawBody);

        // Parse actual streamed RFC 4180 CSV (handles embedded newlines inside quoted fields cleanly)
        $cleanBody = preg_replace('/^\xEF\xBB\xBF/', '', $rawBody);
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $cleanBody);
        rewind($stream);
        $parsed = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $parsed[] = $row;
        }
        fclose($stream);

        $this->assertCount(6, $parsed); // 1 header + 5 active contracts
        $byNum = [];
        foreach (array_slice($parsed, 1) as $row) {
            $byNum[$row[0]] = $row;
        }

        // Verify formula-injection neutralization on untrusted text cells
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-01'][2]); // =CMD
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-01'][1]); // +1+1
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-02'][2]); // -2+3
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-02'][1]); // @SUM
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-03'][2]); // \t=HYPERLINK
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-03'][1]); // \r+evil
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-04'][2]); // \n=1+1
        $this->assertStringStartsWith("'", $byNum['CTR-CSV-04'][1]); // leading space =SUM

        // Verify UTF-8, quotes, commas, valid ISO dates, and numeric Sisa Hari preserved
        $this->assertSame('Budi "Senior", Divisi K3 — Tunjangan', $byNum['CTR-CSV-05'][2]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $byNum['CTR-CSV-05'][5]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $byNum['CTR-CSV-05'][6]);
        $this->assertSame('24', $byNum['CTR-CSV-05'][7]);

        // 4. Unauthorized regular employee denied CSV export (403)
        $this->actingAs($a['emp'])->get('/app/contracts/reports?format=csv')->assertForbidden();
    }
}
