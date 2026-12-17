<?php

namespace App\Support;

/**
 * Centralized, request-scoped Tenant Context for AEROHR Multi-Tenant Isolation.
 * Never trusts client-supplied tenant_id; only populated from validated auth or integration config.
 */
final class TenantContext
{
    private static ?int $tenantId = null;

    public static function set(?int $tenantId): void
    {
        self::$tenantId = ($tenantId && $tenantId > 0) ? $tenantId : null;
    }

    public static function id(): ?int
    {
        return self::$tenantId;
    }

    public static function hasTenant(): bool
    {
        return self::$tenantId !== null;
    }

    public static function clear(): void
    {
        self::$tenantId = null;
    }

    /**
     * Execute a callback within an explicit tenant context and guarantee cleanup.
     *
     * @template TReturn
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function runAs(?int $tenantId, callable $callback): mixed
    {
        $previous = self::$tenantId;
        self::set($tenantId);

        try {
            return $callback();
        } finally {
            self::$tenantId = $previous;
        }
    }
}
