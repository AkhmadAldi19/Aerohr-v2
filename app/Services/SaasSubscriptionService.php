<?php

namespace App\Services;

use App\Models\PricingVersion;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Carbon\Carbon;
use RuntimeException;

/**
 * Tenant SaaS Subscription Lifecycle, Billing Periods, Legacy Compatibility & Plan Change Service
 * (Checkpoints 6.11–6.14, 6.17 & 6.25). Strictly separate from employee payroll scheduling.
 */
class SaasSubscriptionService
{
    public const STATUSES = [
        'trialing', 'active', 'past_due', 'grace_period', 'suspended', 'cancellation_scheduled', 'cancelled', 'expired',
    ];

    /**
     * Compute next billing period boundary preserving anchor_day across short months (e.g. Jan 31 -> Feb 28/29 -> Mar 31).
     *
     * @return array{start: Carbon, end: Carbon, next_renewal: Carbon}
     */
    public static function computePeriod(Carbon $startDate, string $interval, int $anchorDay): array
    {
        $months = PricingEngineService::INTERVAL_MONTHS[$interval] ?? 1;
        $targetMonth = $startDate->copy()->startOfMonth()->addMonthsNoOverflow($months);
        $effDay = min(max(1, $anchorDay), $targetMonth->daysInMonth);
        $nextRenewal = $targetMonth->copy()->day($effDay)->startOfDay();
        $end = $nextRenewal->copy()->subDay();

        return [
            'start' => $startDate->copy()->startOfDay(),
            'end' => $end,
            'next_renewal' => $nextRenewal,
        ];
    }

    /**
     * Preview safe commercial plan assignment for legacy tenants (null plan or GROWTH) without mutating anything.
     *
     * @return array<string, mixed>
     */
    public static function previewLegacyAssignment(Tenant $tenant, SubscriptionPlan $targetPlan, ?PricingVersion $pricing = null): array
    {
        $currentModules = EntitlementService::effectiveModules($tenant);
        $targetModules = (array) ($targetPlan->module_entitlements ?? []);
        $removed = array_values(array_diff($currentModules, $targetModules));
        $added = array_values(array_diff($targetModules, $currentModules));
        $billable = BillableEmployeeService::snapshot($tenant);

        $estimatedMonthly = $pricing
            ? PricingEngineService::calculateCharge($pricing, ['office' => $billable['office'], 'operators' => $billable['operators'], 'total' => $billable['billable_quantity']])['monthly_subtotal']
            : max((int) $targetPlan->minimum_monthly_charge, $billable['billable_quantity'] * (int) $targetPlan->price_per_employee);

        return [
            'tenant_id' => $tenant->id,
            'tenant_name' => $tenant->name,
            'current_plan_slug' => $tenant->plan_slug,
            'target_plan_code' => $targetPlan->code,
            'billable_employees' => $billable['billable_quantity'],
            'target_quota' => (int) $targetPlan->default_employee_quota,
            'over_target_quota' => $billable['billable_quantity'] > (int) $targetPlan->default_employee_quota,
            'modules_added' => $added,
            'modules_removed' => $removed,
            'estimated_monthly_charge' => $estimatedMonthly,
            'warning' => $removed !== [] ? 'Beberapa modul legacy tidak termasuk pada paket tujuan — konfirmasi eksplisit diperlukan.' : null,
        ];
    }

    /**
     * Create or assign an explicit TenantSubscription with agreed pricing snapshot.
     */
    public static function assignSubscription(
        User $actor,
        Tenant $tenant,
        SubscriptionPlan $plan,
        ?PricingVersion $pricing = null,
        string $interval = 'monthly',
        string $status = 'active',
        string $quotaPolicy = 'monitor_only'
    ): TenantSubscription {
        abort_unless($actor->isSuperadmin(), 403);
        if (! in_array($status, self::STATUSES, true)) {
            throw new RuntimeException("Status langganan tidak valid: {$status}");
        }

        $start = now()->startOfDay();
        $anchorDay = $start->day;
        $period = self::computePeriod($start, $interval, $anchorDay);

        $snapshot = $pricing ? [
            'pricing_version_id' => $pricing->id,
            'pricing_model' => $pricing->pricing_model,
            'price_per_employee' => $pricing->price_per_employee,
            'base_fee' => $pricing->base_fee,
            'minimum_charge' => $pricing->minimum_charge,
            'fixed_price' => $pricing->fixed_price,
            'currency' => $pricing->currency,
        ] : [
            'pricing_model' => 'minimum_plus_per_employee',
            'price_per_employee' => (int) $plan->price_per_employee,
            'minimum_charge' => (int) $plan->minimum_monthly_charge,
            'currency' => $plan->currency ?: 'IDR',
        ];

        $sub = TenantSubscription::query()->create([
            'tenant_id' => $tenant->id,
            'subscription_plan_id' => $plan->id,
            'pricing_version_id' => $pricing?->id,
            'status' => $status,
            'billing_interval' => $interval,
            'quantity_policy' => 'period_end',
            'quota_policy' => in_array($quotaPolicy, ['monitor_only', 'warning_only', 'enforced'], true) ? $quotaPolicy : 'monitor_only',
            'anchor_day' => $anchorDay,
            'current_period_start' => $period['start'],
            'current_period_end' => $period['end'],
            'next_renewal_at' => $period['next_renewal'],
            'agreed_pricing_snapshot' => $snapshot,
        ]);

        $tenant->update([
            'subscription_plan_id' => $plan->id,
            'plan_slug' => $plan->code,
        ]);

        ActivityNotificationService::audit($actor, 'billing.subscription_assigned', $tenant->name, "Paket={$plan->code}, status={$status}, interval={$interval}", 'TenantSubscription', $sub->id);

        return $sub;
    }

    /**
     * Preview upgrade/downgrade impact including optional time-based proration & quota warning.
     *
     * @return array<string, mixed>
     */
    public static function previewPlanChange(
        TenantSubscription $subscription,
        SubscriptionPlan $newPlan,
        PricingVersion $newPricing,
        bool $applyProration = false
    ): array {
        $tenant = $subscription->tenant;
        $billable = BillableEmployeeService::snapshot($tenant, $subscription);
        $qty = ['office' => $billable['office'], 'operators' => $billable['operators'], 'total' => $billable['billable_quantity']];

        $oldMonthly = $subscription->pricingVersion
            ? PricingEngineService::calculateCharge($subscription->pricingVersion, $qty)['monthly_subtotal']
            : (int) ($subscription->agreed_pricing_snapshot['minimum_charge'] ?? 0);
        $newCalc = PricingEngineService::calculateCharge($newPricing, $qty);
        $newMonthly = $newCalc['monthly_subtotal'];

        $totalDays = max(1, (int) ($subscription->current_period_start?->diffInDays($subscription->current_period_end) ?? 30) + 1);
        $remainingDays = max(0, (int) now()->startOfDay()->diffInDays($subscription->current_period_end ?? now(), false) + 1);
        $prorationDelta = $applyProration
            ? PricingEngineService::calculateProration($oldMonthly, $newMonthly, $remainingDays, $totalDays)
            : 0;

        return [
            'old_plan' => $subscription->plan?->code,
            'new_plan' => $newPlan->code,
            'direction' => $newMonthly >= $oldMonthly ? 'upgrade' : 'downgrade',
            'old_monthly' => $oldMonthly,
            'new_monthly' => $newMonthly,
            'proration_applied' => $applyProration,
            'proration_delta' => $prorationDelta,
            'remaining_days' => $remainingDays,
            'total_days' => $totalDays,
            'over_new_quota' => $billable['billable_quantity'] > (int) $newPlan->default_employee_quota,
            'data_preserved' => true,
        ];
    }
}
