<?php

namespace Tests\Feature;

use App\Models\AppNotification;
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
use App\Services\ContractCompatibilityService;
use App\Services\ContractEvaluationService;
use App\Services\ContractLifecycleService;
use App\Services\ContractReminderService;
use App\Services\ContractRenewalService;
use App\Services\DocumentLifecycleService;
use App\Support\NavigationRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Phase7MHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedTenantFixture(string $suffix = 'A'): array
    {
        $tenant = Tenant::create([
            'name' => "PT Hardening {$suffix}",
            'slug' => 'pt-hardening-' . strtolower($suffix) . '-' . uniqid(),
            'email' => "admin-{$suffix}-" . uniqid() . '@aerohr.test',
            'is_active' => true,
            'subscription_plan' => 'enterprise',
        ]);

        foreach (['employees.manage', 'employees.view', 'employees.create_edit', 'leave.approve_final', 'performance.review_team', 'dashboard.hr'] as $permKey) {
            Permission::firstOrCreate(['key' => $permKey], ['group_key' => 'hr', 'label' => $permKey]);
        }

        $ownerRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'owner', 'name' => 'Owner', 'is_system' => true, 'permissions' => ['employees.manage', 'employees.view', 'employees.create_edit', 'leave.approve_final', 'performance.review_team']]);
        $hrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'hr_manager', 'name' => 'HR Manager', 'is_system' => true, 'permissions' => ['employees.manage', 'employees.view', 'employees.create_edit', 'leave.approve_final', 'performance.review_team']]);
        $mgrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'office_manager', 'name' => 'Manager', 'is_system' => true, 'permissions' => ['employees.view', 'performance.review_team']]);
        $empRole = CompanyRole::create(['tenant_id' => $tenant->id, 'slug' => 'office_employee', 'name' => 'Employee', 'is_system' => true, 'permissions' => []]);

        $deptA = Department::create(['tenant_id' => $tenant->id, 'name' => "Operasional {$suffix}"]);
        $deptB = Department::create(['tenant_id' => $tenant->id, 'name' => "Keuangan {$suffix}"]);

        $owner = User::create([
            'tenant_id' => $tenant->id, 'company_role_id' => $ownerRole->id, 'department_id' => $deptA->id,
            'name' => "Owner {$suffix}", 'email' => "owner-{$suffix}-" . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'tenant',
            'employee_code' => "OWN-{$suffix}",
        ]);
        $hr = User::create([
            'tenant_id' => $tenant->id, 'company_role_id' => $hrRole->id, 'department_id' => $deptA->id,
            'name' => "HR {$suffix}", 'email' => "hr-{$suffix}-" . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'tenant',
            'employee_code' => "HR-{$suffix}",
        ]);
        $mgrA = User::create([
            'tenant_id' => $tenant->id, 'company_role_id' => $mgrRole->id, 'department_id' => $deptA->id,
            'name' => "Manager A {$suffix}", 'email' => "mgra-{$suffix}-" . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'department',
            'employee_code' => "MGR-A-{$suffix}",
        ]);
        $mgrB = User::create([
            'tenant_id' => $tenant->id, 'company_role_id' => $mgrRole->id, 'department_id' => $deptB->id,
            'name' => "Manager B {$suffix}", 'email' => "mgrb-{$suffix}-" . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'department',
            'employee_code' => "MGR-B-{$suffix}",
        ]);
        $emp = User::create([
            'tenant_id' => $tenant->id, 'company_role_id' => $empRole->id, 'department_id' => $deptA->id, 'manager_id' => $mgrA->id,
            'name' => "Employee {$suffix}", 'email' => "emp-{$suffix}-" . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'self',
            'employee_code' => "EMP-{$suffix}", 'contract_type' => 'PKWT', 'contract_end_date' => now('Asia/Jakarta')->addDays(14)->toDateString(),
            'join_date' => now('Asia/Jakarta')->subMonths(6)->toDateString(),
        ]);

        return compact('tenant', 'owner', 'hr', 'mgrA', 'mgrB', 'emp', 'deptA', 'deptB', 'empRole');
    }

    public function test_legacy_contract_compatibility_scenarios_and_idempotent_reconciliation(): void
    {
        $f = $this->seedTenantFixture('L');
        $compat = app(ContractCompatibilityService::class);
        $lifecycle = app(ContractLifecycleService::class);
        $reminder = app(ContractReminderService::class);

        // A. Legacy fixed-term employee with end_date -> transitional read preserves data, NEVER fabricates start_date
        $resolvedA = $compat->resolveCurrentForEmployee($f['emp'], 'Asia/Jakarta');
        $this->assertSame('legacy_user_record', $resolvedA['source']);
        $this->assertSame('PKWT', $resolvedA['legacy_code']);
        $this->assertSame('fixed_term', $resolvedA['agreement_type']);
        $this->assertNull($resolvedA['start_date']);
        $this->assertTrue($resolvedA['requires_hr_confirmation']);
        $this->assertTrue($resolvedA['metadata_incomplete']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, now('Asia/Jakarta')->startOfDay(), 30));

        // Legacy employee receives reminder before reconciliation
        $remStats = $reminder->processTenant((int) $f['tenant']->id, now('Asia/Jakarta'), 'scheduler', false);
        $this->assertGreaterThanOrEqual(1, $remStats['sent']);
        $this->assertSame(1, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->where('event_type', 'contract_expiry_legacy')->where('recipient_user_id', $f['hr']->id)->count());

        // B. Permanent legacy employee with null end_date
        $empPerm = User::create([
            'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
            'name' => 'Legacy Permanent', 'email' => 'perm-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true,
            'contract_type' => 'PKWTT', 'contract_end_date' => null,
        ]);
        $resolvedB = $compat->resolveCurrentForEmployee($empPerm);
        $this->assertSame('permanent', $resolvedB['agreement_type']);
        $this->assertNull($resolvedB['end_date']);
        $this->assertNull($resolvedB['days_remaining']);

        // C & E. Incomplete legacy employee (no join_date, no contract_end_date for PKWT) -> rejects fabrication!
        $empIncomplete = User::create([
            'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
            'name' => 'Legacy Incomplete', 'email' => 'inc-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true,
            'contract_type' => 'PKWT', 'contract_end_date' => null, 'join_date' => null,
        ]);
        try {
            $compat->reconcileLegacyEmployee($f['hr'], $empIncomplete);
            $this->fail('Reconciliation without start_date should be rejected rather than fabricated.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_date', $e->errors());
        }

        // D. Expired legacy contract -> status legacy_expired, account remains active
        $empExp = User::create([
            'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
            'name' => 'Legacy Expired', 'email' => 'exp-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true,
            'contract_type' => 'PKWT', 'contract_end_date' => now('Asia/Jakarta')->subDays(5)->toDateString(),
        ]);
        $resolvedD = $compat->resolveCurrentForEmployee($empExp);
        $this->assertSame('legacy_expired', $resolvedD['status']);
        $this->assertLessThan(0, $resolvedD['days_remaining']);
        $this->assertTrue((bool) $empExp->fresh()->is_active);

        // I. Repeated legacy reconciliation is strictly idempotent (no duplicates!)
        $rec1 = $compat->reconcileLegacyEmployee($f['hr'], $f['emp']);
        $rec2 = $compat->reconcileLegacyEmployee($f['hr'], $f['emp']);
        $this->assertTrue($rec1['created']);
        $this->assertFalse($rec2['created']);
        $this->assertSame($rec1['contract']->id, $rec2['contract']->id);
        $this->assertSame(EmployeeContract::STATUS_DRAFT, $rec1['contract']->status);
        $this->assertTrue((bool) ($rec1['contract']->employment_terms['legacy_reconciled'] ?? false));
        $this->assertTrue((bool) ($rec1['contract']->employment_terms['contract_number_is_placeholder'] ?? false));

        // H. Activating reconciled/new contract syncs legacy users.contract_type to valid Indonesian code (PKWT, NOT fixed_term!)
        $lifecycle->transitionStatus($f['owner'], $rec1['contract'], EmployeeContract::STATUS_APPROVED);
        $activeContract = $lifecycle->transitionStatus($f['owner'], $rec1['contract']->fresh(), EmployeeContract::STATUS_ACTIVE);
        $this->assertSame('PKWT', $f['emp']->fresh()->contract_type);
        $this->assertSame($activeContract->end_date->toDateString(), $f['emp']->fresh()->contract_end_date->toDateString());

        // J. Legacy HrisSuiteV3Controller::updateLifecycle does NOT silently overwrite active Phase 7M contract
        $resp = $this->actingAs($f['hr'])->patch(route('hris.lifecycle.update', $f['emp']), [
            'contract_type' => 'Magang',
            'contract_end_date' => now()->addYear()->toDateString(),
            'onboarding_stage' => 'Probation',
        ]);
        $resp->assertRedirect();
        $this->assertSame('Probation', $f['emp']->fresh()->onboarding_stage);
        $this->assertSame('PKWT', $f['emp']->fresh()->contract_type); // Preserved authoritative active contract!
    }

    public function test_contract_state_machine_future_effective_date_and_optimistic_lock(): void
    {
        $f = $this->seedTenantFixture('S');
        $lifecycle = app(ContractLifecycleService::class);

        // Future-dated contract approved today MUST NOT activate prematurely
        $future = $lifecycle->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'fixed_term',
            'start_date' => now('Asia/Jakarta')->addDays(15)->toDateString(),
            'end_date' => now('Asia/Jakarta')->addMonths(6)->toDateString(),
        ]);
        $future = $lifecycle->transitionStatus($f['owner'], $future, EmployeeContract::STATUS_APPROVED);
        $this->assertSame(EmployeeContract::STATUS_APPROVED, $future->status);

        try {
            $lifecycle->transitionStatus($f['owner'], $future, EmployeeContract::STATUS_ACTIVE);
            $this->fail('Future-dated contract must not activate prematurely.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_date', $e->errors());
        }
        $this->assertSame(EmployeeContract::STATUS_APPROVED, $future->fresh()->status);

        // Approved contract cannot be silently edited via updateDraft
        try {
            $lifecycle->updateDraft($f['hr'], $future->fresh(), [
                'start_date' => now('Asia/Jakarta')->toDateString(),
                'end_date' => now('Asia/Jakarta')->addMonths(6)->toDateString(),
            ]);
            $this->fail('Approved contract must not be editable via updateDraft.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Once effective date arrives (via controlled effectiveClock), activation succeeds
        $activated = $lifecycle->transitionStatus(
            $f['owner'],
            $future->fresh(),
            EmployeeContract::STATUS_ACTIVE,
            'Aktivasi tepat tanggal efektif.',
            (int) $future->fresh()->version,
            now('Asia/Jakarta')->addDays(15)
        );
        $this->assertSame(EmployeeContract::STATUS_ACTIVE, $activated->status);

        // Stale optimistic lock version is rejected with HTTP 409
        try {
            $lifecycle->transitionStatus($f['owner'], $activated, EmployeeContract::STATUS_EXPIRED, 'Stale check', 1);
            $this->fail('Stale version must throw ConflictHttpException.');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        // Cancelled contract CANNOT transition to active
        $cancelled = $lifecycle->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'permanent',
            'start_date' => now('Asia/Jakarta')->toDateString(),
        ]);
        $cancelled = $lifecycle->transitionStatus($f['hr'], $cancelled, EmployeeContract::STATUS_CANCELLED, 'Batal');
        try {
            $lifecycle->transitionStatus($f['owner'], $cancelled->fresh(), EmployeeContract::STATUS_ACTIVE);
            $this->fail('Cancelled contract must not transition to active.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Training completion does NOT mutate employment contract status or employee account status
        $period = $lifecycle->createLifecyclePeriod($f['hr'], $f['emp'], [
            'employee_contract_id' => $activated->id,
            'period_type' => 'training',
            'title' => 'Training Mesin',
            'start_date' => now()->subDays(10)->toDateString(),
            'planned_end_date' => now()->addDays(5)->toDateString(),
        ]);
        $lifecycle->updateLifecyclePeriod($f['hr'], $period, ['status' => EmployeeLifecyclePeriod::STATUS_COMPLETED]);
        $this->assertSame(EmployeeContract::STATUS_ACTIVE, $activated->fresh()->status);
        $this->assertTrue((bool) $f['emp']->fresh()->is_active);
    }

    public function test_reminder_validation_scope_atomicity_smtp_isolation_and_date_edge_cases(): void
    {
        $f = $this->seedTenantFixture('R');
        $otherTenant = $this->seedTenantFixture('Z');
        $lifecycle = app(ContractLifecycleService::class);
        $reminder = app(ContractReminderService::class);

        // H.06: Reject negative, duplicate, abusive offsets, invalid timezone, invalid recipient role
        foreach ([
            ['contract_offsets' => '-5,30', 'field' => 'contract_offsets'],
            ['contract_offsets' => '30,30,7', 'field' => 'contract_offsets'],
            ['contract_offsets' => '1,2,3,4,5,6,7,8,9,10,11,12,13', 'field' => 'contract_offsets'],
            ['timezone' => 'Mars/Olympus', 'field' => 'timezone'],
            ['recipient_roles' => ['hr_manager', 'superadmin'], 'field' => 'recipient_roles'],
            ['catch_up_window_days' => 45, 'field' => 'catch_up_window_days'],
        ] as $bad) {
            try {
                $reminder->updateSetting($f['hr'], array_merge([
                    'is_enabled' => true,
                    'contract_offsets' => '90,60,30,14,7,1,0',
                    'training_offsets' => '14,7,3,1,0',
                    'probation_offsets' => '30,14,7,1,0',
                    'catch_up_window_days' => 7,
                    'recipient_roles' => ['hr_manager', 'manager'],
                    'timezone' => 'Asia/Jakarta',
                ], $bad));
                $this->fail('Expected validation error for ' . $bad['field']);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($bad['field'], $e->errors());
            }
        }

        // Configure valid settings with notify_employee=true, email_enabled=true
        $reminder->updateSetting($f['hr'], [
            'is_enabled' => true,
            'contract_offsets' => '90,60,30,14,7,1,0',
            'training_offsets' => '14,7,3,1,0',
            'probation_offsets' => '30,14,7,1,0',
            'catch_up_window_days' => 7,
            'recipient_roles' => ['hr_manager', 'manager', 'reviewer'],
            'notify_employee' => true,
            'email_enabled' => true,
            'timezone' => 'Asia/Jakarta',
        ]);

        // Create active contract expiring on leap year date 2028-02-29
        $contract = $lifecycle->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2028-02-29',
            'reviewer_id' => $f['mgrA']->id,
        ]);
        $lifecycle->transitionStatus($f['owner'], $contract, EmployeeContract::STATUS_APPROVED);
        $contract = $lifecycle->transitionStatus($f['owner'], $contract->fresh(), EmployeeContract::STATUS_ACTIVE, null, null, Carbon::parse('2026-01-01', 'Asia/Jakarta'));

        // H.07: Verify recipient scope excludes unrelated department manager (mgrB) and other tenant users
        $recipients = $reminder->resolveRecipients((int) $f['tenant']->id, $reminder->getOrDefaultSetting((int) $f['tenant']->id), $f['emp'], $f['mgrA'], $f['mgrA']);
        $recipientIds = $recipients->pluck('id')->all();
        $this->assertContains($f['hr']->id, $recipientIds);
        $this->assertContains($f['mgrA']->id, $recipientIds);
        $this->assertContains($f['emp']->id, $recipientIds);
        $this->assertNotContains($f['mgrB']->id, $recipientIds); // Unrelated department manager excluded!
        $this->assertNotContains($otherTenant['hr']->id, $recipientIds);

        // H.09: Dry-run produces ZERO persistent writes
        $exitDry = Artisan::call('aerohr:contracts:process-reminders', [
            '--at' => '2028-02-22 08:00:00', // H-7 before 2028-02-29
            '--tenant' => $f['tenant']->id,
            '--dry-run' => true,
        ]);
        $this->assertSame(0, $exitDry);
        $this->assertSame(0, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->count());
        $this->assertSame(0, AppNotification::where('tenant_id', $f['tenant']->id)->count());

        // Invalid CLI options fail cleanly
        $this->assertSame(1, Artisan::call('aerohr:contracts:process-reminders', ['--at' => 'not-a-date']));
        $this->assertSame(1, Artisan::call('aerohr:contracts:process-reminders', ['--tenant' => 'abc']));

        // H.08: Failure injection AFTER delivery insert rolls back BOTH delivery & notification (0 orphans!)
        ContractReminderService::$testFailureHook = static function (string $stage): void {
            if ($stage === 'after_delivery_insert') {
                throw new \RuntimeException('Simulated failure between delivery insert and notification create');
            }
        };
        try {
            $reminder->processTenant((int) $f['tenant']->id, Carbon::parse('2028-02-22 08:00:00', 'Asia/Jakarta'), 'scheduler', false);
            $this->fail('Expected simulated failure exception.');
        } catch (\RuntimeException) {
            $this->assertSame(0, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->count());
            $this->assertSame(0, AppNotification::where('tenant_id', $f['tenant']->id)->count());
        } finally {
            ContractReminderService::$testFailureHook = null;
        }

        // H.08: Optional SMTP failure after commit does NOT roll back in-app notification!
        // Note: on 2028-02-22 (H-7) with catch_up_window=7, BOTH H-7 (exact) and H-14 (missed by 7 days <= window) fire (2 offsets x 3 recipients = 6),
        // while H-30 (missed by 23 days > window) is strictly suppressed (no stale flood)!
        ContractReminderService::$testEmailSender = static function (): void {
            throw new \RuntimeException('Simulated SMTP timeout');
        };
        try {
            $res = $reminder->processTenant((int) $f['tenant']->id, Carbon::parse('2028-02-22 08:00:00', 'Asia/Jakarta'), 'scheduler', false);
            $this->assertSame(6, $res['sent']); // 2 due offsets (H-7 + H-14 catch-up) x 3 recipients (hr + mgrA + emp)
            $this->assertSame(6, $res['email_failed']);
            $this->assertSame(6, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->where('status', 'sent_email_failed')->count());
            $this->assertSame(0, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->where('offset_days', 30)->count());
            $this->assertSame(6, AppNotification::where('tenant_id', $f['tenant']->id)->count());

            // Verify employee self-recipient notification points to /profile (NOT /app/contracts/{id}!)
            $empNotif = AppNotification::where('tenant_id', $f['tenant']->id)->where('user_id', $f['emp']->id)->firstOrFail();
            $this->assertSame('/profile', $empNotif->action_url);
        } finally {
            ContractReminderService::$testEmailSender = null;
        }

        // H.10: Catch-up window prevents flood for stale overdue events beyond catch-up window (8+ days past H-0)
        $this->assertTrue($reminder->isOffsetDueWithinCatchUp(5, 7, 7));   // Missed H-7 by 2 days -> catch up
        $this->assertFalse($reminder->isOffsetDueWithinCatchUp(-8, 0, 7)); // Overdue by 8 days > window 7 -> suppressed
    }

    public function test_evaluation_integrity_renewal_self_approval_guard_and_lms_boundary(): void
    {
        $f = $this->seedTenantFixture('E');
        $lifecycle = app(ContractLifecycleService::class);
        $evalSvc = app(ContractEvaluationService::class);
        $renSvc = app(ContractRenewalService::class);

        $contract = $lifecycle->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'fixed_term',
            'start_date' => now()->subMonths(5)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
        ]);
        $lifecycle->transitionStatus($f['owner'], $contract, EmployeeContract::STATUS_APPROVED);
        $contract = $lifecycle->transitionStatus($f['owner'], $contract->fresh(), EmployeeContract::STATUS_ACTIVE);

        // Duplicate criteria rejected
        try {
            $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
                'period_label' => 'Dup Test',
                'missing_data_policy' => 'exclude_missing',
                'criteria' => [
                    ['key' => 'kpi', 'label' => 'Kinerja', 'weight' => 50, 'score' => 80],
                    ['key' => 'kpi', 'label' => 'Kinerja 2', 'weight' => 50, 'score' => 90],
                ],
            ]);
            $this->fail('Duplicate criteria keys must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('criteria.1', $e->errors());
        }

        // All-missing criteria under zero_if_missing must NOT produce misleading completed 0.00 score
        try {
            $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
                'period_label' => 'All Missing Final',
                'missing_data_policy' => 'zero_if_missing',
                'finalize' => true,
                'criteria' => [
                    ['key' => 'a', 'label' => 'A', 'weight' => 50, 'score' => null],
                    ['key' => 'b', 'label' => 'B', 'weight' => 50, 'score' => null],
                ],
            ]);
            $this->fail('All-missing finalization must be rejected even under zero_if_missing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('criteria', $e->errors());
        }

        // Server-side recalculation ignores client-tampered weighted_score=99.99 & supports optimistic revision lock
        $draftEval = $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
            'employee_contract_id' => $contract->id,
            'period_label' => 'Review Q4',
            'missing_data_policy' => 'exclude_missing',
            'weighted_score' => 99.99,
            'criteria' => [
                ['key' => 'a', 'label' => 'Disiplin', 'weight' => 50, 'score' => 80],
                ['key' => 'b', 'label' => 'Kualitas', 'weight' => 50, 'score' => null],
            ],
        ]);
        $this->assertSame('80.00', number_format((float) $draftEval->weighted_score, 2));

        // Stale draft revision throws 409
        try {
            $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
                'period_label' => 'Stale Edit',
                'missing_data_policy' => 'exclude_missing',
                'criteria' => [
                    ['key' => 'a', 'label' => 'Disiplin', 'weight' => 50, 'score' => 85],
                    ['key' => 'b', 'label' => 'Kualitas', 'weight' => 50, 'score' => 95],
                ],
            ], $draftEval, 99);
            $this->fail('Stale evaluation revision must throw ConflictHttpException.');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        // Finalize with valid scores + valid LMS boundary metadata
        $finalEval = $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
            'employee_contract_id' => $contract->id,
            'period_label' => 'Review Q4 Final',
            'missing_data_policy' => 'require_all',
            'finalize' => true,
            'lms_payload_snapshot' => [
                'source_module' => 'phase_7o_lms',
                'tenant_id' => $f['tenant']->id,
                'employee_id' => $f['emp']->id,
                'verification_status' => 'unavailable',
            ],
            'criteria' => [
                ['key' => 'a', 'label' => 'Disiplin', 'weight' => 50, 'score' => 80],
                ['key' => 'b', 'label' => 'Kualitas', 'weight' => 50, 'score' => 90],
            ],
        ], $draftEval, 1);
        $this->assertSame('85.00', number_format((float) $finalEval->weighted_score, 2));

        // H.12: HR cannot self-approve own requested renewal; owner cannot approve own personal contract!
        $req = $renSvc->createRequest($f['hr'], $contract, [
            'evaluation_id' => $finalEval->id,
            'decision_type' => 'renew',
            'proposed_start_date' => $contract->end_date->copy()->addDay()->toDateString(),
            'proposed_end_date' => $contract->end_date->copy()->addMonths(12)->toDateString(),
        ]);

        try {
            $renSvc->decide($f['hr'], $req, 'approved', 'Self approval attempt');
            $this->fail('Non-owner requester self-approval must be rejected.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Stale expectedVersion rejected with 409
        try {
            $renSvc->decide($f['owner'], $req, 'approved', 'Stale version', 99);
            $this->fail('Stale renewal version must throw 409.');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        // Owner approves -> prepares APPROVED future contract WITHOUT prematurely superseding active contract!
        $decided = $renSvc->decide($f['owner'], $req, 'approved', 'Disetujui Owner', 1);
        $this->assertSame(ContractRenewalRequest::STATUS_APPROVED, $decided->status);
        $this->assertSame(EmployeeContract::STATUS_ACTIVE, $contract->fresh()->status); // Current active untouched!
        $this->assertNotNull($decided->resulting_contract_id);
        $this->assertSame(EmployeeContract::STATUS_APPROVED, $decided->resultingContract->status);
        $this->assertSame('require_all', $decided->evaluation_snapshot['missing_data_policy'] ?? null);
    }

    public function test_document_security_file_consistency_pdf_template_integration_and_pre_migration_fallback(): void
    {
        Storage::fake('local');
        $f = $this->seedTenantFixture('D');
        $lifecycle = app(ContractLifecycleService::class);

        // H.13: Reject extension-vs-content mismatch & truncated PDF & JS-embedded PDF
        $mismatchFile = UploadedFile::fake()->createWithContent('spoof.pdf', "\x89PNG\r\n\x1A\nfake");
        try {
            $lifecycle->createDraft($f['hr'], $f['emp'], [
                'agreement_type' => 'permanent',
                'start_date' => now()->toDateString(),
            ], $mismatchFile);
            $this->fail('Mismatched extension/content must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }

        $jsPdf = UploadedFile::fake()->createWithContent('malicious.pdf', "%PDF-1.4\n1 0 obj << /JavaScript (alert(1)) >> endobj\n%%EOF");
        try {
            $lifecycle->createDraft($f['hr'], $f['emp'], [
                'agreement_type' => 'permanent',
                'start_date' => now()->toDateString(),
            ], $jsPdf);
            $this->fail('PDF with embedded JavaScript must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }

        // Valid PDF upload & replacement & safe failure rollback preserving old valid file
        $validPdf1 = UploadedFile::fake()->createWithContent('contract-v1.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        $contract = $lifecycle->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'permanent',
            'start_date' => now()->toDateString(),
        ], $validPdf1);
        $oldPath = $contract->document_path;
        Storage::disk('local')->assertExists($oldPath);

        // Failed replacement (stale expected_version=99) cleans up new staged file AND preserves old valid document!
        $validPdf2 = UploadedFile::fake()->createWithContent('contract-v2.pdf', "%PDF-1.4\n2 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        try {
            $lifecycle->updateDraft($f['hr'], $contract, [
                'contract_number' => $contract->contract_number,
                'agreement_type' => 'permanent',
                'start_date' => now()->toDateString(),
            ], $validPdf2, 99);
            $this->fail('Stale replacement should fail with 409.');
        } catch (ConflictHttpException) {
            Storage::disk('local')->assertExists($oldPath);
            $this->assertCount(1, Storage::disk('local')->allFiles("private/tenants/{$f['tenant']->id}/contracts"));
        }

        // Valid replacement commits DB and removes old file post-commit
        $validPdf3 = UploadedFile::fake()->createWithContent('contract-v3.pdf', "%PDF-1.4\n3 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        $updated = $lifecycle->updateDraft($f['hr'], $contract->fresh(), [
            'contract_number' => $contract->contract_number,
            'agreement_type' => 'permanent',
            'start_date' => now()->toDateString(),
        ], $validPdf3, (int) $contract->version);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($updated->document_path);

        // Download headers enforce attachment + nosniff + CSP none + no-store
        $dl = $this->actingAs($f['hr'])->get(route('app.contracts.document', $updated));
        $dl->assertOk();
        $this->assertStringStartsWith('attachment;', (string) $dl->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $dl->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'", $dl->headers->get('Content-Security-Policy'));

        // H.15: Phase 7I DocumentLifecycleService templates include Phase 7M contract templates & PDF renders cleanly
        $templates = DocumentLifecycleService::documentTemplates();
        $this->assertArrayHasKey('contract_summary', $templates);
        $this->assertArrayHasKey('contract_draft_renewal', $templates);
        $this->assertArrayHasKey('contract_review_report', $templates);

        $pdfResp = $this->actingAs($f['hr'])->get(route('app.contracts.pdf', ['contract' => $updated->id, 'type' => 'draft_renewal']));
        $pdfResp->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        // Authorized deleteDocument clears DB & removes file
        $delResp = $this->actingAs($f['hr'])->delete(route('app.contracts.document.delete', $updated), ['expected_version' => $updated->version]);
        $delResp->assertRedirect();
        $this->assertNull($updated->fresh()->document_path);

        // H.05: Pre-migration fallback: dropping Phase 7M table hides nav item & keeps /profile and /app/employees/{member} HTTP 200!
        Schema::dropIfExists('contract_reminder_deliveries');
        Schema::dropIfExists('contract_reminder_settings');
        Schema::dropIfExists('contract_renewal_requests');
        Schema::dropIfExists('contract_evaluations');
        Schema::dropIfExists('employee_lifecycle_periods');
        Schema::dropIfExists('contract_status_histories');
        Schema::dropIfExists('employee_contracts');

        $nav = NavigationRegistry::forUser($f['hr']);
        $allUrls = collect($nav)->flatMap(fn ($g) => collect($g['items'])->pluck('url'))->all();
        $this->assertNotContains(route('app.contracts.overview'), $allUrls);
        $this->actingAs($f['emp'])->get(route('profile.show'))->assertOk();
        $this->actingAs($f['hr'])->get(route('app.employees.show', $f['emp']))->assertOk();
    }

    public function test_pm_d01_legacy_contract_continuity_across_non_effective_and_effective_replacements(): void
    {
        $f = $this->seedTenantFixture('C1');
        $compat = app(ContractCompatibilityService::class);
        $life = app(ContractLifecycleService::class);
        $rem = app(ContractReminderService::class);

        $rem->updateSetting($f['hr'], [
            'is_enabled' => true,
            'contract_offsets' => '30,14,7,0',
            'training_offsets' => '7,0',
            'probation_offsets' => '14,0',
            'catch_up_window_days' => 2,
            'recipient_roles' => ['hr_manager'],
            'notify_employee' => false,
            'email_enabled' => false,
            'timezone' => 'Asia/Jakarta',
        ]);

        // Legacy employee expiring 2027-05-20; evaluated on 2027-05-06 (H-14)
        $f['emp']->update(['contract_type' => 'PKWT', 'contract_end_date' => '2027-05-20', 'join_date' => '2026-01-01']);
        $evalDate = Carbon::parse('2027-05-06 08:00:00', 'Asia/Jakarta');

        // A. No new contract record
        $this->assertSame('legacy_user_record', $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate)['source']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, $evalDate->copy()->startOfDay(), 30));
        $this->assertSame(1, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);

        // B. Reconciled DRAFT replacement preserves legacy visibility, count, and reminder eligibility
        $rec = $compat->reconcileLegacyEmployee($f['hr'], $f['emp']->fresh())['contract'];
        $this->assertSame('legacy_user_record', $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate)['source']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, $evalDate->copy()->startOfDay(), 30));
        $this->assertSame(1, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);

        // K. Repeated reconciliation is idempotent (no duplicate draft)
        $recRepeat = $compat->reconcileLegacyEmployee($f['hr'], $f['emp']->fresh());
        $this->assertFalse($recRepeat['created']);
        $this->assertSame($rec->id, $recRepeat['contract']->id);

        // C. UNDER_REVIEW replacement preserves legacy visibility, count, and reminder eligibility
        $rec = $life->transitionStatus($f['hr'], $rec->fresh(), EmployeeContract::STATUS_UNDER_REVIEW);
        $this->assertSame('legacy_user_record', $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate)['source']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, $evalDate->copy()->startOfDay(), 30));
        $this->assertSame(1, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);

        // D & F. APPROVED future replacement (not yet activated) preserves current effective legacy record & reminders
        $future = $life->createDraft($f['hr'], $f['emp']->fresh(), [
            'contract_number' => 'PMD01-FUTURE',
            'agreement_type' => 'fixed_term',
            'start_date' => '2027-05-21',
            'end_date' => '2028-05-20',
        ]);
        $future = $life->transitionStatus($f['owner'], $future, EmployeeContract::STATUS_APPROVED);
        $resolvedFuture = $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate);
        $this->assertSame('legacy_user_record', $resolvedFuture['source']);
        $this->assertSame('2027-05-20', $resolvedFuture['end_date']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, $evalDate->copy()->startOfDay(), 30));
        $this->assertSame(1, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);

        // E. CANCELLED replacements preserve legacy visibility, count, and reminder eligibility
        $life->transitionStatus($f['hr'], $rec->fresh(), EmployeeContract::STATUS_CANCELLED);
        $life->transitionStatus($f['owner'], $future->fresh(), EmployeeContract::STATUS_CANCELLED);
        $this->assertSame('legacy_user_record', $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate)['source']);
        $this->assertSame(1, $compat->countExpiringContracts((int) $f['tenant']->id, $evalDate->copy()->startOfDay(), 30));
        $this->assertSame(1, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);

        // G. Authorized ACTIVE replacement transitions authoritative source, syncs legacy fields, suppresses legacy reminders
        $activeRep = $life->createDraft($f['hr'], $f['emp']->fresh(), [
            'contract_number' => 'PMD01-ACTIVE',
            'agreement_type' => 'fixed_term',
            'start_date' => '2027-05-01',
            'end_date' => '2028-05-01',
        ]);
        $life->transitionStatus($f['owner'], $activeRep, EmployeeContract::STATUS_APPROVED);
        $activeRep = $life->transitionStatus($f['owner'], $activeRep->fresh(), EmployeeContract::STATUS_ACTIVE, null, null, Carbon::parse('2027-05-01', 'Asia/Jakarta'));
        $this->assertSame('employee_contracts', $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate)['source']);
        $this->assertSame('PKWT', $f['emp']->fresh()->contract_type);
        $this->assertSame('2028-05-01', $f['emp']->fresh()->contract_end_date?->toDateString());
        $this->assertSame(0, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']); // Old 2027-05-20 legacy alert suppressed!

        // H, I, J. Terminated / expired authoritative contract does NOT resurrect old legacy record
        $life->transitionStatus($f['owner'], $activeRep->fresh(), EmployeeContract::STATUS_TERMINATED, 'Berakhir kesepakatan');
        $resolvedTerm = $compat->resolveCurrentForEmployee($f['emp']->fresh(), 'Asia/Jakarta', $evalDate);
        $this->assertSame('employee_contracts', $resolvedTerm['source']);
        $this->assertSame(EmployeeContract::STATUS_TERMINATED, $resolvedTerm['status']);
        $this->assertSame(0, $rem->processTenant((int) $f['tenant']->id, $evalDate, 'scheduler', true)['sent']);
    }

    public function test_pm_d02_activation_date_boundaries_reject_past_end_date_and_preserve_inclusive_today(): void
    {
        $f = $this->seedTenantFixture('C2');
        $life = app(ContractLifecycleService::class);
        $today = Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta');

        // Past end_date (2026-12-20 < 2026-12-26) MUST be rejected with ValidationException and zero side effects
        $f['emp']->update(['contract_type' => 'PKWTT', 'contract_end_date' => null]);
        $past = $life->createDraft($f['hr'], $f['emp'], [
            'contract_number' => 'PMD02-PAST',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-20',
        ]);
        $past = $life->transitionStatus($f['owner'], $past, EmployeeContract::STATUS_APPROVED);
        $histBefore = $past->histories()->count();

        try {
            $life->transitionStatus($f['owner'], $past->fresh(), EmployeeContract::STATUS_ACTIVE, 'Invalid past activation', (int) $past->version, $today);
            $this->fail('Expired contract activation must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('end_date', $e->errors());
        }

        $this->assertSame(EmployeeContract::STATUS_APPROVED, $past->fresh()->status);
        $this->assertSame($histBefore, $past->fresh()->histories()->count());
        $this->assertSame('PKWTT', $f['emp']->fresh()->contract_type);
        $this->assertNull($f['emp']->fresh()->contract_end_date);
        $this->assertTrue((bool) $f['emp']->fresh()->is_active);

        // Inclusive end_date == today (2026-12-26) IS valid and allowed
        $sameDay = $life->createDraft($f['hr'], $f['emp'], [
            'contract_number' => 'PMD02-TODAY',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-12-26',
            'end_date' => '2026-12-26',
        ]);
        $sameDay = $life->transitionStatus($f['owner'], $sameDay, EmployeeContract::STATUS_APPROVED);
        $activatedSameDay = $life->transitionStatus($f['owner'], $sameDay->fresh(), EmployeeContract::STATUS_ACTIVE, 'Inclusive H-0', (int) $sameDay->version, $today);
        $this->assertSame(EmployeeContract::STATUS_ACTIVE, $activatedSameDay->status);
        $this->assertSame(0, $activatedSameDay->daysRemaining($today, 'Asia/Jakarta'));
        $this->assertFalse($activatedSameDay->isDerivedExpired($today, 'Asia/Jakarta'));

        // Tenant timezone midnight boundary: 2026-12-26 17:30 UTC == 2026-12-27 00:30 Asia/Jakarta -> 2026-12-26 end_date is now in the past!
        $utcPastJakarta = Carbon::parse('2026-12-26 17:30:00', 'UTC');
        $tzContract = $life->createDraft($f['hr'], $f['mgrB'], [
            'contract_number' => 'PMD02-TZ-MIDNIGHT',
            'agreement_type' => 'fixed_term',
            'start_date' => '2026-06-01',
            'end_date' => '2026-12-26',
        ]);
        $tzContract = $life->transitionStatus($f['owner'], $tzContract, EmployeeContract::STATUS_APPROVED);
        try {
            $life->transitionStatus($f['owner'], $tzContract->fresh(), EmployeeContract::STATUS_ACTIVE, null, null, $utcPastJakarta);
            $this->fail('Past end_date in company timezone Asia/Jakarta must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('end_date', $e->errors());
        }
    }

    public function test_pm_d03_reminder_batch_completeness_eliminates_starvation_across_categories_and_tenants(): void
    {
        $f = $this->seedTenantFixture('C3');
        $other = $this->seedTenantFixture('C3B');
        $life = app(ContractLifecycleService::class);
        $rem = app(ContractReminderService::class);

        $rem->updateSetting($f['hr'], [
            'is_enabled' => true,
            'contract_offsets' => '30,14,7,0',
            'training_offsets' => '7,0',
            'probation_offsets' => '14,0',
            'catch_up_window_days' => 2,
            'recipient_roles' => ['hr_manager'],
            'notify_employee' => false,
            'email_enabled' => false,
            'timezone' => 'Asia/Jakarta',
        ]);

        // Seed 3 irrelevant older active contracts (expiring 2026/2027) that previously starved 2029 due contracts!
        foreach (['2026-12-26', '2027-03-01', '2027-06-01'] as $idx => $oldEnd) {
            $uOld = User::create([
                'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
                'name' => "Old Emp {$idx}", 'email' => "old{$idx}-" . uniqid() . '@aerohr.test',
                'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'self',
            ]);
            $cOld = $life->createDraft($f['hr'], $uOld, ['contract_number' => "OLD-{$idx}", 'agreement_type' => 'fixed_term', 'start_date' => '2026-01-01', 'end_date' => $oldEnd]);
            $life->transitionStatus($f['owner'], $cOld, EmployeeContract::STATUS_APPROVED);
            $life->transitionStatus($f['owner'], $cOld->fresh(), EmployeeContract::STATUS_ACTIVE, null, null, Carbon::parse('2026-01-01', 'Asia/Jakarta'));
        }

        // Seed 6 due active contracts expiring 2029-07-08 (H-7 on 2029-07-01)
        for ($i = 1; $i <= 6; $i++) {
            $uDue = User::create([
                'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
                'name' => "Due Emp {$i}", 'email' => "due{$i}-" . uniqid() . '@aerohr.test',
                'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'self',
            ]);
            $cDue = $life->createDraft($f['hr'], $uDue, ['contract_number' => "DUE-0{$i}", 'agreement_type' => 'fixed_term', 'start_date' => '2029-01-01', 'end_date' => '2029-07-08']);
            $life->transitionStatus($f['owner'], $cDue, EmployeeContract::STATUS_APPROVED);
            $life->transitionStatus($f['owner'], $cDue->fresh(), EmployeeContract::STATUS_ACTIVE, null, null, Carbon::parse('2029-01-01', 'Asia/Jakarta'));
        }

        // Plus 1 due legacy employee + 1 due training period + 1 due probation period on same date!
        $uLeg = User::create([
            'tenant_id' => $f['tenant']->id, 'company_role_id' => $f['empRole']->id, 'department_id' => $f['deptA']->id,
            'name' => 'Due Legacy', 'email' => 'dueleg-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret!123'), 'account_type' => 'company', 'is_active' => true, 'access_scope' => 'self',
            'contract_type' => 'PKWT', 'contract_end_date' => '2029-07-08',
        ]);
        $life->createLifecyclePeriod($f['hr'], $uLeg, ['period_type' => 'training', 'title' => 'Batch Training', 'start_date' => '2029-06-01', 'planned_end_date' => '2029-07-15', 'review_deadline' => '2029-07-08']);
        $life->createLifecyclePeriod($f['hr'], $uLeg, ['period_type' => 'probation', 'title' => 'Batch Probation', 'start_date' => '2029-05-01', 'planned_end_date' => '2029-07-20', 'review_deadline' => '2029-07-15']);

        // Plus 1 due legacy employee in Tenant B (multi-tenant isolation check)
        $other['emp']->update(['contract_type' => 'PKWT', 'contract_end_date' => '2029-07-08']);

        $clock = Carbon::parse('2029-07-01 08:00:00', 'Asia/Jakarta');

        // Dry-run causes ZERO writes
        $dryExit = Artisan::call('aerohr:contracts:process-reminders', ['--at' => '2029-07-01 08:00:00', '--tenant' => $f['tenant']->id, '--limit' => 2, '--dry-run' => true]);
        $this->assertSame(0, $dryExit);
        $this->assertSame(0, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->count());

        // Total eligible in Tenant A: 6 contracts (H-7) + 1 legacy (H-7) + 1 training (H-7) + 1 probation (H-14) = 9 deliveries!
        // Run with --limit=2 five times -> [2, 2, 2, 2, 1] = 9/9 delivered with ZERO starvation & ZERO duplicates!
        $sentSeq = [];
        for ($r = 1; $r <= 6; $r++) {
            $res = $rem->processTenant((int) $f['tenant']->id, $clock, 'scheduler', false, 2);
            $sentSeq[] = $res['sent'];
        }
        $this->assertSame([2, 2, 2, 2, 1, 0], $sentSeq);
        $this->assertSame(9, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->count());
        $this->assertSame(9, AppNotification::where('tenant_id', $f['tenant']->id)->count());

        // All-tenant run processes Tenant B independently without cross-tenant leakage
        $exitAll = Artisan::call('aerohr:contracts:process-reminders', ['--at' => '2029-07-01 08:00:00', '--limit' => 2]);
        $this->assertSame(0, $exitAll);
        $this->assertGreaterThanOrEqual(1, ContractReminderDelivery::forTenant((int) $other['tenant']->id)->count());
        $this->assertSame(9, ContractReminderDelivery::forTenant((int) $f['tenant']->id)->count());
    }

    public function test_pm_d04_lms_provenance_fail_closed_strips_spoofed_verification_and_scores(): void
    {
        $f = $this->seedTenantFixture('C4');
        $life = app(ContractLifecycleService::class);
        $evalSvc = app(ContractEvaluationService::class);
        $renSvc = app(ContractRenewalService::class);

        $contract = $life->createDraft($f['hr'], $f['emp'], [
            'agreement_type' => 'fixed_term',
            'start_date' => now()->subMonths(4)->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
        ]);
        $life->transitionStatus($f['owner'], $contract, EmployeeContract::STATUS_APPROVED);
        $contract = $life->transitionStatus($f['owner'], $contract->fresh(), EmployeeContract::STATUS_ACTIVE);

        // Wrong tenant / wrong employee LMS metadata rejected outright
        try {
            $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
                'period_label' => 'Cross Tenant LMS',
                'missing_data_policy' => 'require_all',
                'lms_payload_snapshot' => ['tenant_id' => 99999, 'employee_id' => $f['emp']->id, 'verification_status' => 'verified'],
                'criteria' => [['key' => 'a', 'label' => 'Kinerja', 'weight' => 100, 'score' => 80]],
            ]);
            $this->fail('Wrong tenant LMS metadata must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lms_payload_snapshot', $e->errors());
        }

        // Spoofed client payload attempting verification_status=verified, source_record_id, quiz_score=100, learning_progress=100, criterion source=phase_7o_lms
        $ev = $evalSvc->saveEvaluation($f['hr'], $f['emp'], [
            'employee_contract_id' => $contract->id,
            'period_label' => 'Spoof Attempt Final',
            'missing_data_policy' => 'require_all',
            'finalize' => true,
            'lms_payload_snapshot' => [
                'source_module' => 'fake_external_lms',
                'source_record_id' => 'SPOOFED-LMS-999',
                'tenant_id' => $f['tenant']->id,
                'employee_id' => $f['emp']->id,
                'assessment_date' => '2026-12-26',
                'result_version' => 'v99',
                'verification_status' => 'verified',
                'quiz_score' => 100,
                'learning_progress' => 100,
            ],
            'criteria' => [
                ['key' => 'k1', 'label' => 'Kinerja Manual', 'weight' => 50, 'score' => 75, 'source' => 'phase_7o_lms'],
                ['key' => 'k2', 'label' => 'Disiplin Manual', 'weight' => 50, 'score' => 85, 'source' => 'phase_7o_lms'],
            ],
        ]);

        // Fail-closed assertions: NO spoofed verification_status, NO source_record_id, NO fake scores, criteria forced to manual!
        $snap = $ev->lms_payload_snapshot;
        $this->assertSame('unavailable', $snap['verification_status']);
        $this->assertFalse($snap['server_verified']);
        $this->assertNull($snap['source_record_id']);
        $this->assertNull($snap['assessment_date']);
        $this->assertNull($snap['result_version']);
        $this->assertArrayNotHasKey('quiz_score', $snap);
        $this->assertArrayNotHasKey('learning_progress', $snap);
        $this->assertSame('manual', $ev->criteria_snapshot[0]['source']);
        $this->assertSame('manual', $ev->criteria_snapshot[1]['source']);
        $this->assertSame('80.00', number_format((float) $ev->weighted_score, 2)); // Manual HR scoring still works!

        // Renewal snapshot stays clean & immutable
        $req = $renSvc->createRequest($f['hr'], $contract, [
            'evaluation_id' => $ev->id,
            'decision_type' => 'renew',
            'proposed_start_date' => $contract->end_date->copy()->addDay()->toDateString(),
            'proposed_end_date' => $contract->end_date->copy()->addMonths(12)->toDateString(),
        ]);
        $decided = $renSvc->decide($f['owner'], $req, 'approved', 'Disetujui berbasis evaluasi manual');
        $this->assertSame('80.00', number_format((float) $decided->evaluation_snapshot['weighted_score'], 2));
    }
}
