<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantSubscription;

/**
 * Authoritative Billable Employee Classification Service (Checkpoint 6.4).
 * Extends EmployeeQuotaService so quota & billing share one single source of truth.
 * Strictly excludes inactive employees, applicants, and platform superadmins.
 */
class BillableEmployeeService
{
    /**
     * @return array{
     *   office: int,
     *   operators: int,
     *   total_active_billable: int,
     *   billable_quantity: int,
     *   excluded_inactive: int,
     *   excluded_applicants: int,
     *   quantity_policy: string,
     *   quota_limit: int,
     *   is_over_quota: bool,
     *   captured_at: string
     * }
     */
    public static function snapshot(Tenant $tenant, ?TenantSubscription $subscription = null): array
    {
        $eval = EmployeeQuotaService::evaluate($tenant);
        $policy = $subscription?->quantity_policy ?: 'period_end';
        $activeBillable = (int) $eval['active_billable'];
        $contracted = (int) ($subscription?->contracted_seats ?? 0);

        $billableQty = $policy === 'contracted_seats' && $contracted > 0
            ? $contracted
            : $activeBillable;

        return [
            'office' => (int) $eval['office_employees'],
            'operators' => (int) $eval['factory_operators'],
            'total_active_billable' => $activeBillable,
            'billable_quantity' => $billableQty,
            'excluded_inactive' => (int) $eval['inactive_employees'],
            'excluded_applicants' => (int) $eval['applicants'],
            'quantity_policy' => $policy,
            'quota_limit' => (int) $eval['quota_limit'],
            'is_over_quota' => (bool) $eval['is_over_quota'],
            'captured_at' => now()->toIso8601String(),
        ];
    }
}
