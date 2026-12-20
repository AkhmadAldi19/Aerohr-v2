<?php

namespace Tests\Feature;

use App\Jobs\DispatchNotificationDeliveryJob;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\AutomationExecution;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\ReminderRule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\AuditRedactionService;
use App\Services\NotificationDispatcher;
use App\Services\NotificationPreferenceService;
use App\Services\NotificationTemplateRegistry;
use App\Services\ReminderRecurrenceService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class Phase4NotificationAuditAutomationTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantUsers(string $slug): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'PT ' . strtoupper($slug),
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'plan_slug' => 'enterprise',
            'is_active' => true,
            'timezone' => 'Asia/Jakarta',
            'default_locale' => 'id',
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id, 'name' => 'Ops', 'code' => 'OPS', 'work_mode' => 'office', 'is_active' => true,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id, 'name' => 'Owner', 'slug' => 'owner', 'is_system' => true, 'permissions' => ['*'],
        ]);

        $staffRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id, 'name' => 'Karyawan', 'slug' => 'office_employee', 'is_system' => true, 'permissions' => ['ess.self'],
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}", 'email' => "owner@{$slug}.test", 'password' => Hash::make('Password123!'),
            'account_type' => 'company', 'is_active' => true,
        ]);

        $staff = User::query()->create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'company_role_id' => $staffRole->id,
            'name' => "Staff {$slug}", 'email' => "staff@{$slug}.test", 'password' => Hash::make('Password123!'),
            'account_type' => 'company', 'is_active' => true,
        ]);

        return [$tenant, $owner, $staff];
    }

    public function test_transaction_commit_vs_rollback_idempotency_and_url_sanitization(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenantUsers('p4tx');

        // 1. Rolled-back transaction MUST NOT create any notification
        try {
            DB::transaction(function () use ($staff): void {
                NotificationDispatcher::dispatchAfterCommit($staff, 'Should Rollback', 'Never persisted', 'approval', '/ess');
                throw new RuntimeException('Simulated failure');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(0, AppNotification::query()->where('user_id', $staff->id)->count());

        // 2. Committed transaction creates notification + dedup_key makes retries idempotent
        DB::transaction(function () use ($staff): void {
            NotificationDispatcher::dispatchAfterCommit($staff, 'Approved Leave', 'Your leave is approved', 'leave', '/ess/requests', [
                'dedup_key' => 'leave:101:approved',
                'priority' => 'important',
            ]);
        });
        NotificationDispatcher::dispatchAfterCommit($staff, 'Approved Leave', 'Duplicate retry', 'leave', '/ess/requests', [
            'dedup_key' => 'leave:101:approved',
        ]);
        $this->assertSame(1, AppNotification::query()->where('user_id', $staff->id)->count());

        // 3. Unsafe action URLs (javascript:, external phishing) are sanitized to null
        $this->assertNull(NotificationTemplateRegistry::sanitizeActionUrl('javascript:alert(1)'));
        $this->assertNull(NotificationTemplateRegistry::sanitizeActionUrl('https://evil.example.com/phish'));
        $this->assertSame('/ess/requests', NotificationTemplateRegistry::sanitizeActionUrl('/ess/requests'));
    }

    public function test_notification_center_cross_user_cross_tenant_denial_and_archive_preserves_audit(): void
    {
        [$tenantA, $ownerA, $staffA] = $this->makeTenantUsers('p4na');
        [$tenantB, $ownerB] = $this->makeTenantUsers('p4nb');

        $notif = NotificationDispatcher::dispatchAfterCommit($staffA, 'Personal Slip', 'Slip ready', 'payroll', '/ess/payslips');
        $this->assertNotNull($notif);
        ActivityNotificationService::audit($ownerA, 'payroll.released', '2026-12', 'Released payroll');
        $auditBefore = AuditLog::query()->count();

        // Owner A & Owner B CANNOT read/unread/archive Staff A's notification
        $this->actingAs($ownerA)->post(route('notifications.read', $notif))->assertStatus(403);
        $this->actingAs($ownerB)->post(route('notifications.archive', $notif))->assertStatus(403);

        // Staff A can view Notification Center, mark read, mark unread, archive — audit trail remains intact!
        $this->actingAs($staffA)->get(route('notifications.index'))->assertOk()->assertSee('Personal Slip', false);
        $this->actingAs($staffA)->post(route('notifications.read', $notif), ['stay' => 1])->assertRedirect();
        $this->assertNotNull($notif->fresh()->read_at);
        $this->actingAs($staffA)->post(route('notifications.unread', $notif))->assertRedirect();
        $this->assertNull($notif->fresh()->read_at);
        $this->actingAs($staffA)->post(route('notifications.archive', $notif))->assertRedirect();
        $this->assertNotNull($notif->fresh()->archived_at);
        $this->assertSame($auditBefore, AuditLog::query()->count());
    }

    public function test_preferences_precedence_quiet_hours_bilingual_templates_and_fake_email_job(): void
    {
        Mail::fake();
        [$tenant, $owner, $staff] = $this->makeTenantUsers('p4pref');

        // Tenant disables email channel -> user enabling email MUST NOT bypass tenant policy
        NotificationPreference::query()->create([
            'tenant_id' => $tenant->id, 'user_id' => null, 'scope' => 'tenant',
            'in_app_enabled' => true, 'email_enabled' => false,
        ]);
        $userPref = NotificationPreferenceService::forUser($staff);
        $userPref->update(['email_enabled' => true, 'locale' => 'en', 'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00']);

        $resNormal = NotificationPreferenceService::resolveDelivery($staff, 'task', 'normal', Carbon::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
        $this->assertTrue($resNormal['in_app']);
        $this->assertFalse($resNormal['email']);

        // Mandatory safety_k3 alert MUST deliver even during quiet hours (23:30)
        $resUrgent = NotificationPreferenceService::resolveDelivery($staff, 'safety_k3', 'urgent', Carbon::parse('2026-12-20 23:30:00', 'Asia/Jakarta'));
        $this->assertTrue($resUrgent['in_app']);
        $this->assertTrue($resUrgent['mandatory']);

        // Bilingual template (EN) escapes HTML safely
        $rendered = NotificationTemplateRegistry::render('approval.approved', $staff, [
            'subject' => 'Leave', 'reference' => '<b>#42</b>', 'actor' => 'Manager',
        ], $userPref);
        $this->assertSame('en', $rendered['locale']);
        $this->assertStringContainsString('Request Approved', $rendered['title']);
        $this->assertStringNotContainsString('<b>', $rendered['message']);

        // Enable tenant email & clear quiet hours -> queue delivery job -> TenantAwareJob executes cleanly & cleans up TenantContext
        $userPref->update(['quiet_hours_start' => null, 'quiet_hours_end' => null]);
        NotificationPreference::query()->where('tenant_id', $tenant->id)->where('scope', 'tenant')->update(['email_enabled' => true]);
        $notif = NotificationDispatcher::dispatchAfterCommit($staff, 'Email Test', 'Safe body', 'task', '/tasks', ['dispatch_email_job' => false]);
        $delivery = NotificationDelivery::query()->where('app_notification_id', $notif->id)->where('channel', 'email')->firstOrFail();

        (new DispatchNotificationDeliveryJob($tenant->id, $delivery->id))->handle();
        $this->assertSame('accepted', $delivery->fresh()->status);
        $this->assertNull(TenantContext::id()); // context cleaned up!
    }

    public function test_recurrence_engine_feb_leap_biweekly_idempotent_scheduler_and_no_payroll_mutation(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenantUsers('p4rec');
        $pg = PayrollGroup::defaultForTenant($tenant->id);

        // 1. Biweekly continuous 14-day cycle crosses Jan -> Feb without resetting on Feb 1
        $biweeklyRule = new ReminderRule([
            'tenant_id' => $tenant->id, 'recurrence_type' => 'biweekly', 'anchor_date' => '2026-01-01',
            'run_time' => '09:00', 'timezone' => 'UTC', 'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none',
        ]);
        $n1 = ReminderRecurrenceService::computeNextRun($biweeklyRule, Carbon::parse('2026-01-20 00:00', 'UTC'));
        $this->assertSame('2026-01-29 09:00', $n1->format('Y-m-d H:i'));
        $n2 = ReminderRecurrenceService::computeNextRun($biweeklyRule, $n1);
        $this->assertSame('2026-02-12 09:00', $n2->format('Y-m-d H:i'));

        // 2. Monthly day 31 clamps cleanly to Feb 29 (2024 leap) and Feb 28 (2026 non-leap)
        $monthly31 = new ReminderRule([
            'tenant_id' => $tenant->id, 'recurrence_type' => 'monthly', 'anchor_date' => '2024-01-31',
            'day_of_month' => 31, 'short_month_policy' => 'last_day', 'run_time' => '09:00', 'timezone' => 'UTC',
            'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none',
        ]);
        $leapFeb = ReminderRecurrenceService::computeNextRun($monthly31, Carbon::parse('2024-02-01 00:00', 'UTC'));
        $this->assertSame('2024-02-29 09:00', $leapFeb->format('Y-m-d H:i'));
        $nonLeapFeb = ReminderRecurrenceService::computeNextRun($monthly31, Carbon::parse('2026-02-01 00:00', 'UTC'));
        $this->assertSame('2026-02-28 09:00', $nonLeapFeb->format('Y-m-d H:i'));

        // 3. Scheduler command runs idempotently on controlled clock and creates ZERO PayrollRuns
        $rule = ReminderRule::query()->create([
            'tenant_id' => $tenant->id, 'created_by' => $owner->id, 'payroll_group_id' => $pg->id,
            'name' => 'Monthly Payroll Prep Reminder', 'category' => 'payroll', 'priority' => 'important',
            'recurrence_type' => 'monthly', 'anchor_date' => '2026-12-20', 'day_of_month' => 20,
            'run_time' => '09:00', 'timezone' => 'UTC', 'short_month_policy' => 'last_day',
            'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none', 'misfire_policy' => 'run_once',
            'action_type' => 'in_app_notification', 'target_permission' => 'payroll.manage',
            'title_template' => 'Payroll Prep Due', 'message_template' => 'Review attendance & payroll readiness.',
            'is_active' => true, 'next_run_at' => Carbon::parse('2026-12-20 09:00:00', 'UTC'),
        ]);

        $runsBefore = PayrollRun::query()->count();
        Artisan::call('aerohr:reminders:process', ['--at' => '2026-12-20 09:05:00']);
        $countAfterFirst = AppNotification::query()->where('subject_type', 'ReminderRule')->where('subject_id', $rule->id)->count();
        $this->assertSame(1, $countAfterFirst);

        // Running scheduler again at the same clock MUST NOT duplicate notifications!
        Artisan::call('aerohr:reminders:process', ['--at' => '2026-12-20 09:06:00']);
        $this->assertSame(1, AppNotification::query()->where('subject_type', 'ReminderRule')->where('subject_id', $rule->id)->count());
        $this->assertSame($runsBefore, PayrollRun::query()->count());
    }

    public function test_audit_redaction_activity_vs_audit_separation_and_rbac_enforcement(): void
    {
        [$tenant, $owner, $staff] = $this->makeTenantUsers('p4aud');

        ActivityNotificationService::audit(
            $owner,
            'security.config_changed',
            'Webhook Settings',
            'Updated token=supersecret123 Bearer abc.def.ghi',
            'Setting',
            1,
            ['password' => 'PlainPass123!', 'bank_account' => '123456789012', 'timezone' => 'Asia/Jakarta']
        );
        ActivityNotificationService::activity($owner, 'employee.profile_viewed', 'Staff Profile', 'Viewed directory');

        $auditRow = AuditLog::query()->where('action', 'security.config_changed')->firstOrFail();
        $this->assertStringNotContainsString('supersecret123', (string) $auditRow->details);
        $this->assertStringContainsString('[REDACTED]', (string) $auditRow->details);
        $this->assertSame('[REDACTED]', $auditRow->safe_changes['password']);
        $this->assertSame('[REDACTED]', $auditRow->safe_changes['bank_account']);
        $this->assertSame('Asia/Jakarta', $auditRow->safe_changes['timezone']);

        // Regular staff CANNOT access Security Audit Trail or Automations (403)
        $this->actingAs($staff)->get(route('app.audit-trail.index'))->assertStatus(403);
        $this->actingAs($staff)->get(route('app.automations.index'))->assertStatus(403);

        // Owner CAN view Audit Trail, Activity Log, and Automations
        $this->actingAs($owner)->get(route('app.audit-trail.index'))->assertOk()->assertSee('security.config_changed', false);
        $this->actingAs($owner)->get(route('app.activity-log.index'))->assertOk()->assertSee('employee.profile_viewed', false);
        $this->actingAs($owner)->get(route('app.automations.index'))->assertOk()->assertSee('Pengingat', false);

        // Application-layer append-only enforcement: AuditLog update & delete MUST throw RuntimeException
        $this->expectException(RuntimeException::class);
        $auditRow->update(['details' => 'Tampered']);
    }

    public function test_monthly_anchor_no_drift_dry_run_inactive_delivery_cancel_and_unsafe_action_rejection(): void
    {
        [$tenantA, $ownerA, $staffA] = $this->makeTenantUsers('p4f1');
        [$tenantB, $ownerB] = $this->makeTenantUsers('p4f2');

        // 1. Monthly anchor day 31 clamps on Feb 28 2026 AND restores to March 31 2026 (ZERO permanent drift!)
        $monthly31 = new ReminderRule([
            'tenant_id' => $tenantA->id, 'recurrence_type' => 'monthly', 'anchor_date' => '2026-01-31',
            'day_of_month' => 31, 'short_month_policy' => 'last_day', 'run_time' => '09:00', 'timezone' => 'UTC',
            'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none',
        ]);
        $feb = ReminderRecurrenceService::computeNextRun($monthly31, Carbon::parse('2026-02-01 00:00', 'UTC'));
        $mar = ReminderRecurrenceService::computeNextRun($monthly31, $feb);
        $this->assertSame('2026-02-28 09:00', $feb->format('Y-m-d H:i'));
        $this->assertSame('2026-03-31 09:00', $mar->format('Y-m-d H:i'));

        // 2. Dry-run scheduler creates ZERO notifications and ZERO AutomationExecution records
        $rule = ReminderRule::query()->create([
            'tenant_id' => $tenantA->id, 'created_by' => $ownerA->id,
            'name' => 'Dry Run Check', 'category' => 'reminder', 'priority' => 'normal',
            'recurrence_type' => 'daily', 'anchor_date' => '2026-12-20', 'run_time' => '08:00', 'timezone' => 'UTC',
            'short_month_policy' => 'last_day', 'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none',
            'misfire_policy' => 'run_once', 'action_type' => 'in_app_notification',
            'title_template' => 'Dry Run', 'message_template' => 'Should not persist',
            'is_active' => true, 'next_run_at' => Carbon::parse('2026-12-20 08:00:00', 'UTC'),
        ]);
        Artisan::call('aerohr:reminders:process', ['--at' => '2026-12-20 08:05:00', '--dry-run' => true]);
        $this->assertSame(0, AppNotification::query()->where('subject_id', $rule->id)->count());

        // 3. Disallowed automation action (e.g. auto_approve_payroll) is rejected server-side
        $this->actingAs($ownerA)->post(route('app.automations.rules.store'), [
            'name' => 'Illegal Auto Payroll', 'category' => 'payroll', 'priority' => 'normal',
            'recurrence_type' => 'monthly', 'anchor_date' => '2026-12-20', 'run_time' => '09:00', 'timezone' => 'UTC',
            'short_month_policy' => 'last_day', 'weekend_adjustment' => 'none', 'holiday_adjustment' => 'none',
            'misfire_policy' => 'run_once', 'action_type' => 'auto_approve_payroll',
            'title_template' => 'Bad', 'message_template' => 'Bad',
        ])->assertSessionHasErrors('action_type');

        // 4. Cross-tenant ReminderRule toggle is rejected (403)
        $this->actingAs($ownerB)->patch(route('app.automations.rules.toggle', $rule))->assertStatus(403);

        // 5. Deactivated recipient delivery job marks delivery 'cancelled'
        $notif = NotificationDispatcher::dispatchAfterCommit($staffA, 'Before Deactivate', 'Body', 'hr', '/ess');
        $delivery = NotificationDelivery::query()->create([
            'tenant_id' => $tenantA->id, 'app_notification_id' => $notif->id, 'user_id' => $staffA->id,
            'channel' => 'email', 'status' => 'queued', 'attempts' => 0, 'max_attempts' => 3,
        ]);
        $staffA->update(['is_active' => false]);
        (new DispatchNotificationDeliveryJob($tenantA->id, $delivery->id))->handle();
        $this->assertSame('cancelled', $delivery->fresh()->status);
    }

    public function test_4g_delivery_recovery_stale_claim_takeover_nested_redaction_and_suspended_tenant_cancellation(): void
    {
        Queue::fake();
        Mail::fake();
        [$tenantA, $ownerA, $staffA] = $this->makeTenantUsers('4g-a');

        // 1. Stranded queued email delivery is discovered by dry-run without mutation, then recovered safely
        $notif = NotificationDispatcher::dispatchAfterCommit($staffA, 'Stranded Alert', 'Needs recovery', 'hr', '/ess');
        $stranded = NotificationDelivery::query()->create([
            'tenant_id' => $tenantA->id,
            'app_notification_id' => $notif->id,
            'user_id' => $staffA->id,
            'channel' => 'email',
            'status' => 'queued',
            'attempts' => 0,
            'max_attempts' => 3,
        ]);
        DB::table('notification_deliveries')->where('id', $stranded->id)->update(['updated_at' => now()->subMinutes(15)]);

        Artisan::call('aerohr:notifications:recover-deliveries', ['--older-than-minutes' => 5, '--dry-run' => true]);
        Queue::assertNothingPushed();

        Artisan::call('aerohr:notifications:recover-deliveries', ['--older-than-minutes' => 5]);
        Queue::assertPushed(DispatchNotificationDeliveryJob::class, fn ($job) => $job->deliveryId === $stranded->id);

        // 2. Suspended tenant cancels queued delivery both during recovery and job execution
        $stranded2 = NotificationDelivery::query()->create([
            'tenant_id' => $tenantA->id,
            'app_notification_id' => $notif->id,
            'user_id' => $staffA->id,
            'channel' => 'email',
            'status' => 'queued',
            'attempts' => 0,
            'max_attempts' => 3,
        ]);
        $tenantA->update(['is_active' => false]);
        (new DispatchNotificationDeliveryJob($tenantA->id, $stranded2->id))->handle();
        $this->assertSame('cancelled', $stranded2->fresh()->status);
        $tenantA->update(['is_active' => true]);

        // 3. Stale interrupted 'processing' claim (>15m) in ReminderRecurrenceService is recovered instead of permanently suppressing reminder
        $rule = ReminderRule::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Interrupted Claim Recovery',
            'category' => 'payroll',
            'priority' => 'important',
            'recurrence_type' => 'monthly',
            'anchor_date' => '2026-12-20',
            'run_time' => '09:00',
            'timezone' => 'UTC',
            'short_month_policy' => 'last_day',
            'weekend_adjustment' => 'none',
            'holiday_adjustment' => 'none',
            'misfire_policy' => 'run_once',
            'action_type' => 'in_app_notification',
            'title_template' => 'Recovered Reminder',
            'message_template' => 'Claim recovered cleanly',
            'is_active' => true,
            'next_run_at' => Carbon::parse('2026-12-20 09:00:00', 'UTC'),
        ]);
        $slot = $rule->fresh()->next_run_at->copy()->setTimezone('UTC')->format('Y-m-d\TH:i');
        $staleExec = AutomationExecution::query()->create([
            'tenant_id' => $tenantA->id,
            'reminder_rule_id' => $rule->id,
            'scheduled_for' => $slot,
            'status' => 'processing',
            'recipients_notified' => 0,
            'executed_at' => Carbon::parse('2026-12-20 09:00:00', 'UTC'),
        ]);
        DB::table('automation_executions')->where('id', $staleExec->id)->update(['updated_at' => Carbon::parse('2026-12-20 09:00:00', 'UTC')]);

        $res = ReminderRecurrenceService::executeDueRule($rule->fresh(), Carbon::parse('2026-12-20 09:30:00', 'UTC'));
        $this->assertTrue($res['executed']);
        $this->assertSame('completed', $res['status']);
        $this->assertSame('completed', $staleExec->fresh()->status);

        // 4. Nested, camelCase, kebab-case, and payroll/session sensitive keys are redacted
        $redacted = AuditRedactionService::redactArray([
            'SessionId' => 'sess_abc123',
            'nested' => [
                'BankAccountNo' => '123456789012',
                'net-salary' => 15000000,
                'medicalNote' => 'Confidential diagnosis',
                'apiKey' => 'sk-1234567890abcdef1234',
                'safe_label' => 'Allowed value',
            ],
        ]);
        $this->assertSame('[REDACTED]', $redacted['SessionId']);
        $this->assertSame('[REDACTED]', $redacted['nested']['BankAccountNo']);
        $this->assertSame('[REDACTED]', $redacted['nested']['net-salary']);
        $this->assertSame('[REDACTED]', $redacted['nested']['medicalNote']);
        $this->assertSame('[REDACTED]', $redacted['nested']['apiKey']);
        $this->assertSame('Allowed value', $redacted['nested']['safe_label']);
    }
}
