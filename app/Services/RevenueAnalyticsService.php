<?php

namespace App\Services;

use App\Models\SaasInvoice;
use App\Models\SaasPayment;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\Schema;

/**
 * Authoritative SaaS Revenue Analytics Service (Checkpoints 6.26 & 6.28).
 * Normalizes recurring contract values to monthly MRR (excluding one-time onboarding revenue),
 * and strictly uses persisted records without fabricating commercial metrics.
 */
class RevenueAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public static function overview(): array
    {
        if (! Schema::hasTable('tenant_subscriptions')) {
            return [
                'active_subscriptions' => 0, 'trial_subscriptions' => 0, 'past_due_subscriptions' => 0,
                'cancelled_subscriptions' => 0, 'mrr' => 0, 'arr' => 0, 'invoiced_total' => 0,
                'collected_total' => 0, 'outstanding_receivables' => 0, 'collection_rate_pct' => 0.0,
                'revenue_by_plan' => [],
            ];
        }

        $subs = TenantSubscription::query()->with(['tenant', 'plan', 'pricingVersion'])->get();
        $active = $subs->where('status', 'active');
        $mrr = 0;
        $byPlan = [];

        foreach ($active as $sub) {
            if (! $sub->tenant) {
                continue;
            }
            $billable = BillableEmployeeService::snapshot($sub->tenant, $sub);
            $qty = ['office' => $billable['office'], 'operators' => $billable['operators'], 'total' => $billable['billable_quantity']];
            $monthly = $sub->pricingVersion
                ? PricingEngineService::calculateCharge($sub->pricingVersion, $qty)['monthly_subtotal']
                : (int) ($sub->agreed_pricing_snapshot['minimum_charge'] ?? 0);
            $mrr += $monthly;
            $code = $sub->plan?->code ?? 'custom';
            $byPlan[$code] = ($byPlan[$code] ?? 0) + $monthly;
        }

        $invoiced = (int) SaasInvoice::query()->whereNotIn('status', ['Void', 'Draft'])->sum('amount');
        $collected = Schema::hasTable('saas_payments')
            ? (int) SaasPayment::query()->whereIn('status', ['verified', 'settled'])->sum('amount')
            : (int) SaasInvoice::query()->whereIn('status', ['Paid', 'Lunas'])->sum('amount');
        $outstanding = (int) SaasInvoice::query()->whereNotIn('status', ['Void', 'Paid', 'Lunas'])->sum('outstanding_balance');

        return [
            'active_subscriptions' => $active->count(),
            'trial_subscriptions' => $subs->where('status', 'trialing')->count(),
            'past_due_subscriptions' => $subs->whereIn('status', ['past_due', 'grace_period'])->count(),
            'cancelled_subscriptions' => $subs->whereIn('status', ['cancelled', 'expired'])->count(),
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'invoiced_total' => $invoiced,
            'collected_total' => $collected,
            'outstanding_receivables' => $outstanding,
            'collection_rate_pct' => $invoiced > 0 ? round(($collected / $invoiced) * 100, 2) : 0.0,
            'revenue_by_plan' => $byPlan,
        ];
    }
}
