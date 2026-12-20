<?php

namespace App\Services;

use App\Models\IntegrationConfig;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * API Credential Lifecycle & Controlled Legacy Plaintext Retirement Service (Checkpoint 5.22).
 * Never stores newly generated credentials in plaintext; supports one-time display, rotation,
 * revocation, expiration, last-used tracking, and fail-closed production legacy fallback control.
 */
class ApiCredentialLifecycleService
{
    public static function allowLegacyPlaintextFallback(): bool
    {
        if (app()->environment('production')) {
            return (bool) config('aerohr.allow_legacy_plaintext_webhook_keys', false);
        }

        return (bool) config('aerohr.allow_legacy_plaintext_webhook_keys', true);
    }

    public static function hashKey(string $plainKey): string
    {
        return 'hmac:'.hash_hmac('sha256', $plainKey, (string) config('app.key'));
    }

    /**
     * @return array{plain_key: string, hashed_key: string, key_identifier: string}
     */
    public static function generateCredential(): array
    {
        $plain = 'aero_live_'.Str::random(32);

        return [
            'plain_key' => $plain,
            'hashed_key' => self::hashKey($plain),
            'key_identifier' => substr($plain, 0, 14).'…'.substr($plain, -4),
        ];
    }

    public static function rotate(User $actor, IntegrationConfig $config, ?int $expiresInDays = null): string
    {
        abort_if((int) $config->tenant_id !== (int) $actor->tenant_id, 403);
        $cred = self::generateCredential();

        $updates = [
            'api_key' => $cred['hashed_key'],
            'is_enabled' => true,
        ];
        if (Schema::hasColumn('integration_configs', 'key_identifier')) {
            $updates['key_identifier'] = $cred['key_identifier'];
            $updates['rotated_at'] = now();
            $updates['revoked_at'] = null;
            $updates['expires_at'] = $expiresInDays ? now()->addDays($expiresInDays) : null;
        }
        $config->update($updates);

        ActivityNotificationService::audit($actor, 'api_credential.rotated', $config->provider, "Kredensial API dirotasi (ID: {$cred['key_identifier']})", 'IntegrationConfig', $config->id);

        return $cred['plain_key'];
    }

    public static function revoke(User $actor, IntegrationConfig $config): void
    {
        abort_if((int) $config->tenant_id !== (int) $actor->tenant_id, 403);
        $updates = ['is_enabled' => false];
        if (Schema::hasColumn('integration_configs', 'revoked_at')) {
            $updates['revoked_at'] = now();
        }
        $config->update($updates);

        ActivityNotificationService::audit($actor, 'api_credential.revoked', $config->provider, 'Kredensial API dicabut secara permanen', 'IntegrationConfig', $config->id);
    }

    public static function isCredentialValid(IntegrationConfig $config, string $presentedKey): bool
    {
        if (! $config->is_enabled) {
            return false;
        }
        if (Schema::hasColumn('integration_configs', 'revoked_at') && $config->revoked_at !== null) {
            return false;
        }
        if (Schema::hasColumn('integration_configs', 'expires_at') && $config->expires_at !== null && $config->expires_at->isPast()) {
            return false;
        }

        $stored = (string) ($config->api_key ?? '');
        if ($stored === '') {
            return false;
        }

        if (str_starts_with($stored, 'hmac:')) {
            return hash_equals($stored, self::hashKey($presentedKey));
        }

        if (! self::allowLegacyPlaintextFallback()) {
            return false;
        }

        return hash_equals($stored, $presentedKey);
    }

    /**
     * Inventory count of legacy plaintext credentials for a tenant without exposing secret values.
     */
    public static function legacyPlaintextCount(int $tenantId): int
    {
        return IntegrationConfig::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('api_key')
            ->where('api_key', '!=', '')
            ->where('api_key', 'not like', 'hmac:%')
            ->count();
    }
}
