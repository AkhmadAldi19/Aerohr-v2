<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\AutomationExecution;
use App\Models\PayrollGroup;
use App\Models\ReminderRule;
use App\Services\ActivityNotificationService;
use App\Services\NotificationDispatcher;
use App\Services\NotificationPreferenceService;
use App\Services\NotificationTemplateRegistry;
use App\Services\ReminderRecurrenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NotificationV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = (string) $request->query('status', 'all');
        $category = (string) $request->query('category', '');
        $priority = (string) $request->query('priority', '');
        $date = (string) $request->query('date', '');

        $hasPhase4 = Schema::hasColumn('app_notifications', 'archived_at');

        $query = AppNotification::query()
            ->where('user_id', $user->id)
            ->when($user->tenant_id, fn ($q) => $q->where('tenant_id', $user->tenant_id));

        if ($hasPhase4) {
            if ($status === 'archived') {
                $query->whereNotNull('archived_at');
            } else {
                $query->whereNull('archived_at');
            }
        }

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($category !== '') {
            $query->where('category', $category);
        }
        if ($priority !== '' && $hasPhase4) {
            $query->where('priority', $priority);
        }
        if ($date !== '') {
            $query->whereDate('created_at', $date);
        }

        $notifications = $query->latest()->paginate(20)->withQueryString();
        $preference = NotificationPreferenceService::forUser($user);
        $unreadCount = NotificationDispatcher::unreadCountForUser($user);

        return view('portals.notifications.index', [
            'user' => $user,
            'notifications' => $notifications,
            'preference' => $preference,
            'unreadCount' => $unreadCount,
            'filters' => compact('status', 'category', 'priority', 'date'),
        ]);
    }

    public function markRead(Request $request, AppNotification $notification): RedirectResponse
    {
        $user = $request->user();
        abort_if($notification->user_id !== $user->id, 403);
        abort_if($user->tenant_id && $notification->tenant_id && $notification->tenant_id !== $user->tenant_id, 403);

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
            NotificationDispatcher::forgetUnreadCache($user);
        }

        $safeUrl = NotificationTemplateRegistry::sanitizeActionUrl($notification->action_url);
        if ($safeUrl && ! $request->boolean('stay')) {
            return redirect($safeUrl);
        }

        return back();
    }

    public function markUnread(Request $request, AppNotification $notification): RedirectResponse
    {
        $user = $request->user();
        abort_if($notification->user_id !== $user->id, 403);
        abort_if($user->tenant_id && $notification->tenant_id && $notification->tenant_id !== $user->tenant_id, 403);

        $notification->update(['read_at' => null]);
        NotificationDispatcher::forgetUnreadCache($user);

        return back()->with('success', 'Notifikasi ditandai belum dibaca.');
    }

    public function archive(Request $request, AppNotification $notification): RedirectResponse
    {
        $user = $request->user();
        abort_if($notification->user_id !== $user->id, 403);
        abort_if($user->tenant_id && $notification->tenant_id && $notification->tenant_id !== $user->tenant_id, 403);

        if (Schema::hasColumn('app_notifications', 'archived_at')) {
            $notification->update(['archived_at' => now(), 'read_at' => $notification->read_at ?? now()]);
            NotificationDispatcher::forgetUnreadCache($user);
        }

        return back()->with('success', 'Notifikasi diarsipkan (rekaman bisnis & audit trail tetap utuh).');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $user = $request->user();
        $q = AppNotification::query()
            ->where('user_id', $user->id)
            ->when($user->tenant_id, fn ($sub) => $sub->where('tenant_id', $user->tenant_id))
            ->whereNull('read_at');

        if (Schema::hasColumn('app_notifications', 'archived_at')) {
            $q->whereNull('archived_at');
        }
        $q->update(['read_at' => now()]);
        NotificationDispatcher::forgetUnreadCache($user);

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'in_app_enabled' => ['nullable', 'boolean'],
            'email_enabled' => ['nullable', 'boolean'],
            'digest_mode' => ['required', Rule::in(['immediate', 'daily_digest'])],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
            'timezone' => ['nullable', 'timezone'],
            'locale' => ['nullable', Rule::in(['id', 'en'])],
            'reminder_offset_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
        ]);

        $pref = NotificationPreferenceService::forUser($user);
        $pref->update([
            'in_app_enabled' => $request->boolean('in_app_enabled', true),
            'email_enabled' => $request->boolean('email_enabled', false),
            'digest_mode' => $validated['digest_mode'],
            'quiet_hours_start' => $validated['quiet_hours_start'] ?? null,
            'quiet_hours_end' => $validated['quiet_hours_end'] ?? null,
            'timezone' => $validated['timezone'] ?? ($user->tenant?->timezone ?: 'Asia/Jakarta'),
            'locale' => $validated['locale'] ?? ($user->tenant?->default_locale ?: 'id'),
            'reminder_offset_minutes' => (int) $validated['reminder_offset_minutes'],
        ]);

        ActivityNotificationService::audit($user, 'notification.preferences_updated', $user->name, 'Preferensi notifikasi pribadi diperbarui', 'NotificationPreference', $pref->id);

        return back()->with('success', 'Preferensi notifikasi berhasil disimpan.');
    }

    public function activityLog(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['employees.view', 'employees.manage', 'attendance.view_team', 'attendance.view_all', 'settings.manage']), 403);

        return $this->renderLogView($request, 'activity');
    }

    public function auditTrail(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['settings.manage', 'roles.manage', 'payroll.approve_final']), 403);

        return $this->renderLogView($request, 'audit');
    }

    private function renderLogView(Request $request, string $channel): View
    {
        $user = $request->user();
        $action = trim((string) $request->query('action', ''));
        $date = (string) $request->query('date', '');

        $query = AuditLog::query()
            ->with('user:id,name,email')
            ->where('tenant_id', $user->tenant_id);

        if (Schema::hasColumn('audit_logs', 'log_channel')) {
            $query->where('log_channel', $channel);
        }
        if ($action !== '') {
            $query->where('action', 'like', "%{$action}%");
        }
        if ($date !== '') {
            $query->whereDate('created_at', $date);
        }

        return view('portals.app.activity.index', [
            'user' => $user,
            'channel' => $channel,
            'logs' => $query->latest()->paginate(25)->withQueryString(),
            'filters' => compact('action', 'date'),
        ]);
    }

    public function automationsIndex(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['settings.manage', 'payroll.manage', 'employees.manage']), 403);

        $rules = Schema::hasTable('reminder_rules')
            ? ReminderRule::query()->with('payrollGroup:id,name,payroll_frequency')->latest()->get()
            : collect();

        $executions = Schema::hasTable('automation_executions')
            ? AutomationExecution::query()->with('rule:id,name')->latest('executed_at')->take(20)->get()
            : collect();

        $payrollGroups = Schema::hasTable('payroll_groups')
            ? PayrollGroup::query()->where('tenant_id', $user->tenant_id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'payroll_frequency'])
            : collect();

        return view('portals.app.automations.index', [
            'user' => $user,
            'rules' => $rules,
            'executions' => $executions,
            'payrollGroups' => $payrollGroups,
        ]);
    }

    public function storeReminderRule(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['settings.manage', 'payroll.manage', 'employees.manage']), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:40'],
            'priority' => ['required', Rule::in(['info', 'normal', 'important', 'urgent'])],
            'recurrence_type' => ['required', Rule::in(ReminderRecurrenceService::ALLOWED_RECURRENCES)],
            'anchor_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:anchor_date'],
            'run_time' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'semi_monthly_second_day' => ['nullable', 'integer', 'min:16', 'max:31'],
            'short_month_policy' => ['required', Rule::in(['last_day', 'skip'])],
            'weekend_adjustment' => ['required', Rule::in(['none', 'previous_working_day', 'next_working_day'])],
            'holiday_adjustment' => ['required', Rule::in(['none', 'previous_working_day', 'next_working_day'])],
            'misfire_policy' => ['required', Rule::in(['run_once', 'skip'])],
            'action_type' => ['required', Rule::in(ReminderRecurrenceService::ALLOWED_ACTIONS)],
            'target_permission' => ['nullable', 'string', 'max:80'],
            'payroll_group_id' => ['nullable', 'integer'],
            'title_template' => ['required', 'string', 'max:155'],
            'message_template' => ['required', 'string', 'max:1000'],
        ]);

        $pgId = null;
        if (! empty($validated['payroll_group_id'])) {
            $pg = PayrollGroup::query()->where('tenant_id', $user->tenant_id)->findOrFail($validated['payroll_group_id']);
            $pgId = $pg->id;
        }

        $rule = new ReminderRule([
            ...$validated,
            'tenant_id' => $user->tenant_id,
            'created_by' => $user->id,
            'payroll_group_id' => $pgId,
            'is_active' => true,
        ]);
        $rule->next_run_at = ReminderRecurrenceService::computeNextRun($rule, now('UTC'), true);
        $rule->save();

        ActivityNotificationService::audit($user, 'automation.rule_created', $rule->name, "Recurrence: {$rule->recurrence_type} | Action: {$rule->action_type}", 'ReminderRule', $rule->id);

        return back()->with('success', "Aturan pengingat '{$rule->name}' berhasil disimpan (hanya aksi notifikasi aman, tanpa mutasi otomatis).");
    }

    public function toggleReminderRule(Request $request, ReminderRule $reminderRule): RedirectResponse
    {
        $user = $request->user();
        abort_if($reminderRule->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['settings.manage', 'payroll.manage', 'employees.manage']), 403);

        $nextActive = ! $reminderRule->is_active;
        $reminderRule->update([
            'is_active' => $nextActive,
            'next_run_at' => $nextActive ? ReminderRecurrenceService::computeNextRun($reminderRule, now('UTC'), true) : null,
        ]);

        ActivityNotificationService::audit($user, 'automation.rule_toggled', $reminderRule->name, 'Status: ' . ($nextActive ? 'Aktif' : 'Nonaktif'), 'ReminderRule', $reminderRule->id);

        return back()->with('success', "Status aturan '{$reminderRule->name}' diperbarui.");
    }
}
