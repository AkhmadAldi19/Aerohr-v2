<?php

namespace App\Services;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\TenantFormatting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-aware notification preference resolver with explicit precedence (Checkpoint 4.12):
 * Mandatory security/safety policy -> Tenant channel availability -> User preference -> Safe defaults.
 */
class NotificationPreferenceService
{
    public const MANDATORY_CATEGORIES = ['security', 'safety_k3'];

    public static function forUser(User $user): NotificationPreference
    {
        if (! Schema::hasTable('notification_preferences')) {
            return new NotificationPreference([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'scope' => 'user',
                'in_app_enabled' => true,
                'email_enabled' => false,
                'digest_mode' => 'immediate',
                'reminder_offset_minutes' => 60,
            ]);
        }

        return NotificationPreference::query()->firstOrCreate(
            ['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'scope' => 'user'],
            [
                'in_app_enabled' => true,
                'email_enabled' => false,
                'digest_mode' => 'immediate',
                'timezone' => $user->tenant?->timezone ?: 'Asia/Jakarta',
                'locale' => $user->tenant?->default_locale ?: 'id',
                'reminder_offset_minutes' => 60,
                'category_preferences' => [],
            ]
        );
    }

    public static function tenantPolicy(?int $tenantId): ?NotificationPreference
    {
        if (! $tenantId || ! Schema::hasTable('notification_preferences')) {
            return null;
        }

        return NotificationPreference::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('user_id')
            ->where('scope', 'tenant')
            ->first();
    }

    /**
     * Evaluate effective delivery decision respecting precedence & quiet hours.
     *
     * @return array{in_app: bool, email: bool, suppressed_reason: ?string, mandatory: bool}
     */
    public static function resolveDelivery(User $user, string $category, string $priority = 'normal', ?Carbon $now = null): array
    {
        $isMandatory = in_array($category, self::MANDATORY_CATEGORIES, true) || $priority === 'urgent';
        if ($isMandatory) {
            return ['in_app' => true, 'email' => false, 'suppressed_reason' => null, 'mandatory' => true];
        }

        $tenantPolicy = self::tenantPolicy($user->tenant_id);
        $userPref = self::forUser($user);

        // Tenant channel availability caps user choice (user cannot enable email if tenant disabled it)
        $inAppAllowed = ($tenantPolicy ? $tenantPolicy->in_app_enabled : true) && $userPref->in_app_enabled;
        $emailAllowed = ($tenantPolicy ? $tenantPolicy->email_enabled : false) && $userPref->email_enabled;

        // Category-level user toggle
        $catPrefs = is_array($userPref->category_preferences) ? $userPref->category_preferences : [];
        if (array_key_exists($category, $catPrefs) && $catPrefs[$category] === false) {
            return ['in_app' => false, 'email' => false, 'suppressed_reason' => 'category_disabled_by_user', 'mandatory' => false];
        }

        // Quiet hours check in recipient timezone (applies to non-urgent notifications)
        if ($userPref->quiet_hours_start && $userPref->quiet_hours_end) {
            $tz = $userPref->timezone ?: TenantFormatting::timezone($user->tenant);
            $localNow = ($now ? $now->copy() : now())->setTimezone($tz);
            if (self::isInQuietHours($localNow->format('H:i'), $userPref->quiet_hours_start, $userPref->quiet_hours_end)) {
                return ['in_app' => $inAppAllowed, 'email' => false, 'suppressed_reason' => 'quiet_hours_email_suppressed', 'mandatory' => false];
            }
        }

        return [
            'in_app' => $inAppAllowed,
            'email' => $emailAllowed,
            'suppressed_reason' => (! $inAppAllowed && ! $emailAllowed) ? 'channels_disabled' : null,
            'mandatory' => false,
        ];
    }

    public static function isInQuietHours(string $currentHm, string $startHm, string $endHm): bool
    {
        if ($startHm <= $endHm) {
            return $currentHm >= $startHm && $currentHm < $endHm;
        }

        // Overnight quiet window (e.g. 22:00 to 07:00)
        return $currentHm >= $startHm || $currentHm < $endHm;
    }
}
