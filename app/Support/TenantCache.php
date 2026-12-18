<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Preventive tenant-aware cache namespace helper.
 * Format: tenant:{tenant_id}:{resource}:{identifier} (with optional user/scope suffix).
 */
final class TenantCache
{
    public static function key(int $tenantId, string $resource, string $identifier = 'default', ?int $userId = null): string
    {
        if ($tenantId <= 0) {
            throw new InvalidArgumentException('Tenant ID tidak valid untuk cache key.');
        }

        $cleanResource = preg_replace('/[^a-zA-Z0-9._-]/', '_', trim($resource)) ?: 'resource';
        $cleanId = preg_replace('/[^a-zA-Z0-9._-]/', '_', trim($identifier)) ?: 'default';
        $base = "tenant:{$tenantId}:{$cleanResource}:{$cleanId}";

        return $userId !== null ? "{$base}:u{$userId}" : $base;
    }

    public static function put(int $tenantId, string $resource, string $identifier, mixed $value, int $ttlSeconds = 300, ?int $userId = null): bool
    {
        return Cache::put(self::key($tenantId, $resource, $identifier, $userId), $value, $ttlSeconds);
    }

    public static function get(int $tenantId, string $resource, string $identifier = 'default', mixed $default = null, ?int $userId = null): mixed
    {
        return Cache::get(self::key($tenantId, $resource, $identifier, $userId), $default);
    }

    public static function remember(int $tenantId, string $resource, string $identifier, int $ttlSeconds, \Closure $callback, ?int $userId = null): mixed
    {
        return Cache::remember(self::key($tenantId, $resource, $identifier, $userId), $ttlSeconds, $callback);
    }

    public static function forget(int $tenantId, string $resource, string $identifier = 'default', ?int $userId = null): bool
    {
        return Cache::forget(self::key($tenantId, $resource, $identifier, $userId));
    }
}
