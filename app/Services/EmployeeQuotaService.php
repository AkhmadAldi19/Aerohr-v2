<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;

/**
 * Read-only commercial employee quota evaluator (Phase 2 Foundation).
 * Never deletes records or auto-suspends tenants when a quota is exceeded.
 */
class EmployeeQuotaService
{
    /**
     * @return array{
     *   quota_limit: int,
     *   active_billable: int,
     *   office_employees: int,
     *   factory_operators: int,
     *   inactive_employees: int,
     *   applicants: int,
     *   remaining: int,
     *   is_over_quota: bool
     * }
     */
    public static function evaluate(Tenant $tenant): array
    {
        $baseQuery = User::query()->where('tenant_id', $tenant->id);

        $activeUsers = (clone $baseQuery)
            ->with('companyRole')
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->get();

        $factoryOperators = $activeUsers->filter(fn (User $u) => in_array($u->roleSlug(), ['factory_operator', 'factory_supervisor'], true))->count();
        $officeEmployees = $activeUsers->count() - $factoryOperators;

        $inactiveEmployees = (clone $baseQuery)
            ->where('account_type', 'company')
            ->where('is_active', false)
            ->count();

        $applicants = (clone $baseQuery)
            ->where('account_type', 'applicant')
            ->count();

        $planQuota = $tenant->subscriptionPlan?->default_employee_quota;
        $quotaLimit = (int) ($tenant->custom_employee_quota ?? $planQuota ?? $tenant->max_employees ?? 100);
        $activeBillable = $activeUsers->count();

        return [
            'quota_limit' => $quotaLimit,
            'active_billable' => $activeBillable,
            'office_employees' => $officeEmployees,
            'factory_operators' => $factoryOperators,
            'inactive_employees' => $inactiveEmployees,
            'applicants' => $applicants,
            'remaining' => max(0, $quotaLimit - $activeBillable),
            'is_over_quota' => $activeBillable > $quotaLimit,
        ];
    }
}
