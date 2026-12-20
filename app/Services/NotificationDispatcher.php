<?php

namespace App\Services;

use App\Jobs\DispatchNotificationDeliveryJob;
use App\Models\AppNotification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\TenantCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Centralized transaction-safe, idempotent, tenant-aware Notification Dispatcher (Checkpoints 4.1–4.15).
 * Guarantees rolled-back transactions never leak notifications via DB::afterCommit().
 */
class NotificationDispatcher
{
    public const UNREAD_CACHE_TTL = 60;

    /**
     * Dispatch a notification after the current DB transaction commits (or immediately if not in a transaction).
     *
     * @param  array<string, mixed>  $options
     */
    public static function dispatchAfterCommit(
        User $recipient,
        string $title,
        string $message,
        string $category = 'hr',
        ?string $actionUrl = null,
        array $options = []
    ): ?AppNotification {
        if (! $recipient->is_active) {
            return null;
        }
        if ($recipient->tenant_id && $recipient->tenant && ! $recipient->tenant->is_active) {
            return null;
        }
        if (! empty($options['required_module']) && $recipient->tenant && ! EntitlementService::isModuleEnabled($recipient->tenant, (string) $options['required_module'])) {
            return null;
        }

        return self::persistAndDeliver($recipient, $title, $message, $category, $actionUrl, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private static function persistAndDeliver(
        User $recipient,
        string $title,
        string $message,
        string $category,
        ?string $actionUrl,
        array $options
    ): ?AppNotification {
        $priority = (string) ($options['priority'] ?? 'normal');
        $dedupKey = isset($options['dedup_key']) ? substr((string) $options['dedup_key'], 0, 120) : null;
        $correlationId = (string) ($options['correlation_id'] ?? Str::uuid()->toString());
        $hasPhase4Cols = Schema::hasColumn('app_notifications', 'dedup_key');

        // Idempotency guard via dedup_key per recipient/tenant
        if ($dedupKey && $hasPhase4Cols) {
            $existing = AppNotification::query()
                ->where('user_id', $recipient->id)
                ->where('dedup_key', $dedupKey)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $decision = NotificationPreferenceService::resolveDelivery($recipient, $category, $priority);
        if (! $decision['in_app'] && ! $decision['email'] && ! $decision['mandatory']) {
            return null;
        }

        $safeUrl = NotificationTemplateRegistry::sanitizeActionUrl($actionUrl);
        $payload = [
            'tenant_id' => $recipient->tenant_id,
            'user_id' => $recipient->id,
            'category' => $category,
            'title' => mb_substr($title, 0, 155),
            'message' => $message,
            'action_url' => $safeUrl,
        ];

        if ($hasPhase4Cols) {
            $payload['priority'] = in_array($priority, ['info', 'normal', 'important', 'urgent'], true) ? $priority : 'normal';
            $payload['event_type'] = $options['event_type'] ?? null;
            $payload['subject_type'] = $options['subject_type'] ?? null;
            $payload['subject_id'] = $options['subject_id'] ?? null;
            $payload['dedup_key'] = $dedupKey;
            $payload['correlation_id'] = $correlationId;
            $payload['meta'] = isset($options['meta']) && is_array($options['meta'])
                ? AuditRedactionService::redactArray($options['meta'])
                : null;
        }

        $notification = AppNotification::query()->create($payload);
        self::forgetUnreadCache($recipient);

        if (Schema::hasTable('notification_deliveries')) {
            NotificationDelivery::query()->create([
                'tenant_id' => $recipient->tenant_id,
                'app_notification_id' => $notification->id,
                'user_id' => $recipient->id,
                'channel' => 'in_app',
                'status' => $decision['in_app'] ? 'accepted' : 'suppressed',
                'attempts' => 1,
                'max_attempts' => 1,
                'correlation_id' => $correlationId,
                'processed_at' => now(),
            ]);

            if ($decision['email']) {
                $delivery = NotificationDelivery::query()->create([
                    'tenant_id' => $recipient->tenant_id,
                    'app_notification_id' => $notification->id,
                    'user_id' => $recipient->id,
                    'channel' => 'email',
                    'status' => 'queued',
                    'attempts' => 0,
                    'max_attempts' => 3,
                    'correlation_id' => $correlationId,
                ]);

                if (! empty($options['dispatch_email_job'])) {
                    $tId = $recipient->tenant_id;
                    $dId = $delivery->id;
                    DB::afterCommit(static fn () => DispatchNotificationDeliveryJob::dispatch($tId, $dId));
                }
            }
        }

        return $notification;
    }

    public static function unreadCountForUser(User $user): int
    {
        $hasArchived = Schema::hasColumn('app_notifications', 'archived_at');
        $compute = function () use ($user, $hasArchived): int {
            $q = AppNotification::query()->where('user_id', $user->id)->whereNull('read_at');
            if ($hasArchived) {
                $q->whereNull('archived_at');
            }

            return $q->count();
        };

        if ($user->tenant_id && (int) $user->tenant_id > 0) {
            return (int) TenantCache::remember((int) $user->tenant_id, 'notifications', 'unread_u' . $user->id, self::UNREAD_CACHE_TTL, $compute);
        }

        return (int) \Illuminate\Support\Facades\Cache::remember('platform:notifications:unread_u' . $user->id, self::UNREAD_CACHE_TTL, $compute);
    }

    public static function forgetUnreadCache(User $user): void
    {
        if ($user->tenant_id && (int) $user->tenant_id > 0) {
            TenantCache::forget((int) $user->tenant_id, 'notifications', 'unread_u' . $user->id);

            return;
        }

        \Illuminate\Support\Facades\Cache::forget('platform:notifications:unread_u' . $user->id);
    }
}
