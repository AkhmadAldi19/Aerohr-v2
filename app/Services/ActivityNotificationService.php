<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Centralized backward-compatible facade for Notifications, Operational Activity Log, and Security Audit Trail.
 * Delegates notification delivery to NotificationDispatcher (DB::afterCommit, idempotent, tenant-aware)
 * and redacts sensitive fields on Audit/Activity logs via AuditRedactionService.
 */
class ActivityNotificationService
{
    /**
     * @param  array<string, mixed>  $options
     */
    public static function notify(User $recipient, string $title, string $message, string $category = 'hr', ?string $actionUrl = null, array $options = []): ?AppNotification
    {
        return NotificationDispatcher::dispatchAfterCommit($recipient, $title, $message, $category, $actionUrl, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function notifyPermissionHolders(int $tenantId, string $permission, string $title, string $message, string $category = 'hr', ?string $actionUrl = null, ?int $excludeUserId = null, array $options = []): void
    {
        $users = User::query()
            ->with(['companyRole', 'tenant'])
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u) => $u->id !== $excludeUserId && $u->hasPermission($permission));

        foreach ($users as $u) {
            self::notify($u, $title, $message, $category, $actionUrl, $options);
        }
    }

    /**
     * Record an append-only Security Audit Trail entry with automatic sensitive-field redaction.
     *
     * @param  array<string, mixed>|null  $safeChanges
     */
    public static function audit(
        ?User $actor,
        string $action,
        ?string $targetLabel = null,
        ?string $details = null,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $safeChanges = null,
        string $outcome = 'success',
        ?string $correlationId = null
    ): void {
        self::writeLog('audit', $actor, $action, $targetLabel, $details, $entityType, $entityId, $safeChanges, $outcome, $correlationId);
    }

    /**
     * Record an Operational Activity Log entry (strictly separated from user notifications and security audit trail).
     *
     * @param  array<string, mixed>|null  $safeChanges
     */
    public static function activity(
        ?User $actor,
        string $action,
        ?string $targetLabel = null,
        ?string $details = null,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $safeChanges = null,
        ?string $correlationId = null
    ): void {
        self::writeLog('activity', $actor, $action, $targetLabel, $details, $entityType, $entityId, $safeChanges, 'success', $correlationId);
    }

    /**
     * @param  array<string, mixed>|null  $safeChanges
     */
    private static function writeLog(
        string $channel,
        ?User $actor,
        string $action,
        ?string $targetLabel,
        ?string $details,
        ?string $entityType,
        ?int $entityId,
        ?array $safeChanges,
        string $outcome,
        ?string $correlationId
    ): void {
        $payload = [
            'tenant_id' => $actor?->tenant_id,
            'user_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'target_label' => AuditRedactionService::redactText($targetLabel),
            'details' => AuditRedactionService::redactText($details),
            'ip_address' => request()?->ip(),
        ];

        if (Schema::hasColumn('audit_logs', 'log_channel')) {
            $payload['log_channel'] = $channel;
            $payload['correlation_id'] = $correlationId ?: Str::uuid()->toString();
            $payload['outcome'] = $outcome;
            $payload['safe_changes'] = AuditRedactionService::redactArray($safeChanges);
        }

        AuditLog::query()->create($payload);
    }
}
