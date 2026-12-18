<?php

namespace App\Services;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Support\ModuleRegistry;
use App\Support\TenantCache;

/**
 * Centralized 6-layer entitlement evaluator:
 * 1. Tenant account status (is_active)
 * 2. Subscription plan entitlement (or backward-compatible legacy full entitlement when subscription_plan_id is null)
 * 3. Tenant module activation (enabled_modules; null = backward-compatible all entitled modules active)
 * Layers 4-6 (User permission, AccessScope, Record authorization) are enforced by existing RBAC/Policy layers.
 */
class EntitlementService
{
    public static function isModuleEnabled(Tenant $tenant, string $moduleKey): bool
    {
        if (! $tenant->is_active) {
            return false;
        }

        $effective = self::effectiveModules($tenant);

        return in_array($moduleKey, $effective, true);
    }

    /**
     * @return list<string>
     */
    public static function entitledModules(Tenant $tenant): array
    {
        if (! $tenant->subscription_plan_id) {
            // Backward-compatible legacy compatibility: existing tenants without an assigned plan retain full access
            return ModuleRegistry::keys();
        }

        $plan = $tenant->relationLoaded('subscriptionPlan')
            ? $tenant->subscriptionPlan
            : SubscriptionPlan::query()->find($tenant->subscription_plan_id);

        if (! $plan || ! $plan->is_active) {
            return ModuleRegistry::coreKeys();
        }

        $modules = is_array($plan->module_entitlements) ? $plan->module_entitlements : [];

        return array_values(array_unique(array_merge(ModuleRegistry::coreKeys(), $modules)));
    }

    /**
     * @return list<string>
     */
    public static function effectiveModules(Tenant $tenant): array
    {
        return TenantCache::remember($tenant->id, 'entitlements', 'effective_modules', 300, function () use ($tenant): array {
            $entitled = self::entitledModules($tenant);

            if (! is_array($tenant->enabled_modules)) {
                return $entitled;
            }

            // Intersect tenant activation with subscription entitlements (tenant can never self-grant unentitled modules)
            $active = array_values(array_intersect($entitled, $tenant->enabled_modules));

            return array_values(array_unique(array_merge(ModuleRegistry::coreKeys(), $active)));
        });
    }

    public static function clearCache(int $tenantId): void
    {
        TenantCache::forget($tenantId, 'entitlements', 'effective_modules');
    }
}
