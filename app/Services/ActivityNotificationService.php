<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\User;

class ActivityNotificationService
{
    public static function notify(User $recipient, string $title, string $message, string $category = 'hr', ?string $actionUrl = null): void
    {
        AppNotification::query()->create([
            'tenant_id' => $recipient->tenant_id,
            'user_id' => $recipient->id,
            'category' => $category,
            'title' => substr($title, 0, 155),
            'message' => $message,
            'action_url' => $actionUrl,
        ]);
    }

    public static function notifyPermissionHolders(int $tenantId, string $permission, string $title, string $message, string $category = 'hr', ?string $actionUrl = null, ?int $excludeUserId = null): void
    {
        $users = User::query()
            ->with('companyRole')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (User $u) => $u->id !== $excludeUserId && $u->hasPermission($permission));

        foreach ($users as $u) {
            self::notify($u, $title, $message, $category, $actionUrl);
        }
    }

    public static function audit(?User $actor, string $action, ?string $targetLabel = null, ?string $details = null, ?string $entityType = null, ?int $entityId = null): void
    {
        AuditLog::query()->create([
            'tenant_id' => $actor?->tenant_id,
            'user_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'target_label' => $targetLabel,
            'details' => $details,
            'ip_address' => request()?->ip(),
        ]);
    }
}
