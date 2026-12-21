<?php

namespace App\Services;

use App\Models\PricingScenario;
use App\Models\PricingVersion;
use App\Models\SubscriptionPlan;
use App\Models\User;

/**
 * Superadmin-Only Pricing & Profit Simulator ("Simulasi Harga & Keuntungan") (Checkpoints 6.6–6.10).
 * Operates 100% independently from live billing, active subscriptions, and customer invoices.
 * Illustrative prices (e.g. 3,000 / 7,000 / 12,000 IDR) are simulation presets only, NEVER live prices.
 */
class PricingSimulationService
{
    public const CALCULATION_VERSION = 'v1.0';

    /**
     * Exact illustrative example preset from Owner Requirements (Section D & Checkpoint 6.6).
     * Expected: 15 companies, 1,500 employees, IDR 11,000,000 monthly rev, IDR 220,000 gateway fees,
     * IDR 2,220,000 total modeled expenses, IDR 8,780,000 estimated operating surplus.
     *
     * @return array<string, mixed>
     */
    public static function illustrativeExamplePreset(): array
    {
        return [
            'plans' => [
                ['name' => 'Basic (Contoh)', 'pricing_model' => 'per_employee', 'price_per_employee' => 3000, 'fixed_price' => 0, 'base_fee' => 0, 'minimum_charge' => 0, 'included_employees' => 0, 'companies' => 5, 'office_per_company' => 100, 'operators_per_company' => 0, 'office_price' => 3000, 'operator_price' => 3000, 'discount_bps' => 0],
                ['name' => 'Professional (Contoh)', 'pricing_model' => 'per_employee', 'price_per_employee' => 7000, 'fixed_price' => 0, 'base_fee' => 0, 'minimum_charge' => 0, 'included_employees' => 0, 'companies' => 5, 'office_per_company' => 100, 'operators_per_company' => 0, 'office_price' => 7000, 'operator_price' => 7000, 'discount_bps' => 0],
                ['name' => 'Enterprise (Contoh)', 'pricing_model' => 'per_employee', 'price_per_employee' => 12000, 'fixed_price' => 0, 'base_fee' => 0, 'minimum_charge' => 0, 'included_employees' => 0, 'companies' => 5, 'office_per_company' => 100, 'operators_per_company' => 0, 'office_price' => 12000, 'operator_price' => 12000, 'discount_bps' => 0],
            ],
            'expenses' => [
                ['category' => 'VPS & Cloud Infrastructure', 'cost_type' => 'fixed_monthly', 'amount' => 1000000],
                ['category' => 'Database, Backups & DR', 'cost_type' => 'fixed_monthly', 'amount' => 500000],
                ['category' => 'Domain, Email, Monitoring & Support', 'cost_type' => 'fixed_monthly', 'amount' => 500000],
            ],
            'assumptions' => [
                'collection_rate_bps' => 10000,      // 100%
                'gateway_fee_bps' => 200,            // 2.00%
                'gateway_fixed_fee_per_tx' => 0,
                'refund_rate_bps' => 0,
                'addon_monthly_revenue' => 0,
                'one_time_onboarding_revenue' => 0,
                'monthly_churn_bps' => 0,
            ],
            'projection' => [
                'months' => 12,
                'new_companies_per_month' => 2,
                'employee_growth_bps' => 200,        // 2% monthly
                'monthly_churn_bps' => 200,          // 2% monthly
                'infra_step_cost_per_10_companies' => 250000,
            ],
        ];
    }

    /**
     * Evaluate monthly unit economics, operating surplus, and break-even (strictly integer IDR arithmetic).
     *
     * @param  list<array<string, mixed>>  $plans
     * @param  list<array<string, mixed>>  $expenses
     * @param  array<string, mixed>  $assumptions
     * @return array<string, mixed>
     */
    public static function simulate(array $plans, array $expenses, array $assumptions = []): array
    {
        $totalCompanies = 0;
        $totalEmployees = 0;
        $grossRecurring = 0;
        $totalDiscounts = 0;
        $planBreakdown = [];

        foreach ($plans as $plan) {
            $companies = max(0, (int) ($plan['companies'] ?? 0));
            $office = max(0, (int) ($plan['office_per_company'] ?? 0));
            $operators = max(0, (int) ($plan['operators_per_company'] ?? 0));
            $empPerCo = $office + $operators;
            $model = (string) ($plan['pricing_model'] ?? 'per_employee');
            $included = max(0, (int) ($plan['included_employees'] ?? 0));
            $overIncluded = max(0, $empPerCo - $included);

            $perCompanyGross = match ($model) {
                'fixed' => max(0, (int) ($plan['fixed_price'] ?? 0)),
                'per_category' => ($office * max(0, (int) ($plan['office_price'] ?? 0))) + ($operators * max(0, (int) ($plan['operator_price'] ?? 0))),
                'base_plus_per_employee' => max(0, (int) ($plan['base_fee'] ?? 0)) + ($overIncluded * max(0, (int) ($plan['price_per_employee'] ?? 0))),
                'minimum_plus_per_employee' => max(max(0, (int) ($plan['minimum_charge'] ?? 0)), $overIncluded * max(0, (int) ($plan['price_per_employee'] ?? 0))),
                default => $overIncluded * max(0, (int) ($plan['price_per_employee'] ?? 0)),
            };

            $planGross = $perCompanyGross * $companies;
            $discBps = max(0, min(10000, (int) ($plan['discount_bps'] ?? 0)));
            $planDiscount = PricingEngineService::applyBps($planGross, $discBps);
            $planNet = max(0, $planGross - $planDiscount);

            $totalCompanies += $companies;
            $totalEmployees += ($empPerCo * $companies);
            $grossRecurring += $planGross;
            $totalDiscounts += $planDiscount;

            $planBreakdown[] = [
                'name' => (string) ($plan['name'] ?? 'Plan'),
                'companies' => $companies,
                'employees' => $empPerCo * $companies,
                'gross_revenue' => $planGross,
                'discount' => $planDiscount,
                'net_revenue' => $planNet,
            ];
        }

        $addonRevenue = max(0, (int) ($assumptions['addon_monthly_revenue'] ?? 0));
        $oneTimeRevenue = max(0, (int) ($assumptions['one_time_onboarding_revenue'] ?? 0));
        $netRecurring = max(0, $grossRecurring - $totalDiscounts) + $addonRevenue;
        $totalBilled = $netRecurring + $oneTimeRevenue;

        $collectionBps = max(0, min(10000, (int) ($assumptions['collection_rate_bps'] ?? 10000)));
        $expectedCollections = PricingEngineService::applyBps($totalBilled, $collectionBps);

        $gwBps = max(0, min(5000, (int) ($assumptions['gateway_fee_bps'] ?? 200)));
        $gwFixedPerTx = max(0, (int) ($assumptions['gateway_fixed_fee_per_tx'] ?? 0));
        $txCount = max(0, (int) ($assumptions['expected_tx_count'] ?? $totalCompanies));
        $gatewayFees = PricingEngineService::applyBps($expectedCollections, $gwBps) + ($gwFixedPerTx * $txCount);

        $refundBps = max(0, min(5000, (int) ($assumptions['refund_rate_bps'] ?? 0)));
        $refunds = PricingEngineService::applyBps($expectedCollections, $refundBps);

        $fixedExpenses = 0;
        $variableExpenses = 0;
        $pctExpenseBps = 0;
        foreach ($expenses as $exp) {
            $amt = max(0, (int) ($exp['amount'] ?? 0));
            $type = (string) ($exp['cost_type'] ?? 'fixed_monthly');
            if ($type === 'fixed_monthly') {
                $fixedExpenses += $amt;
            } elseif ($type === 'annual_normalized') {
                $fixedExpenses += intdiv($amt + 6, 12);
            } elseif ($type === 'one_time') {
                $fixedExpenses += $amt;
            } elseif ($type === 'per_company') {
                $variableExpenses += ($amt * $totalCompanies);
            } elseif ($type === 'per_employee') {
                $variableExpenses += ($amt * $totalEmployees);
            } elseif ($type === 'percent_revenue_bps') {
                $pctExpenseBps += min(10000, $amt);
                $variableExpenses += PricingEngineService::applyBps($expectedCollections, min(10000, $amt));
            }
        }

        $totalModeledExpenses = $fixedExpenses + $variableExpenses + $gatewayFees + $refunds;
        $operatingSurplus = $expectedCollections - $totalModeledExpenses;
        $operatingMarginPct = $expectedCollections > 0 ? round(($operatingSurplus / $expectedCollections) * 100, 2) : 0.0;

        // Break-even calculation (handles zero customers, zero revenue, negative contribution margin safely)
        $effectiveVarBps = $gwBps + $refundBps + $pctExpenseBps;
        $breakEvenRevenue = null;
        $breakEvenCompanies = null;
        $breakEvenEmployees = null;
        $breakEvenStatus = 'achievable';

        if ($fixedExpenses === 0) {
            $breakEvenRevenue = 0;
            $breakEvenCompanies = 0;
            $breakEvenEmployees = 0;
        } elseif ($effectiveVarBps >= 10000) {
            $breakEvenStatus = 'impossible_negative_margin';
        } else {
            $denomBps = 10000 - $effectiveVarBps;
            $breakEvenRevenue = (int) ceil(($fixedExpenses * 10000) / $denomBps);
            if ($totalCompanies > 0 && $expectedCollections > 0) {
                $contribPerCo = ($expectedCollections - $variableExpenses - $gatewayFees - $refunds) / $totalCompanies;
                if ($contribPerCo > 0) {
                    $breakEvenCompanies = (int) ceil($fixedExpenses / $contribPerCo);
                } else {
                    $breakEvenStatus = 'impossible_negative_margin';
                }
            }
            if ($totalEmployees > 0 && $expectedCollections > 0) {
                $contribPerEmp = ($expectedCollections - $variableExpenses - $gatewayFees - $refunds) / $totalEmployees;
                if ($contribPerEmp > 0) {
                    $breakEvenEmployees = (int) ceil($fixedExpenses / $contribPerEmp);
                }
            }
        }

        return [
            'calculation_version' => self::CALCULATION_VERSION,
            'companies' => $totalCompanies,
            'billable_employees' => $totalEmployees,
            'gross_recurring_revenue' => $grossRecurring,
            'discounts' => $totalDiscounts,
            'addon_revenue' => $addonRevenue,
            'net_recurring_revenue' => $netRecurring,
            'one_time_revenue' => $oneTimeRevenue,
            'mrr' => $netRecurring,
            'arr' => $netRecurring * 12,
            'expected_collections' => $expectedCollections,
            'gateway_fees' => $gatewayFees,
            'refund_assumptions' => $refunds,
            'fixed_expenses' => $fixedExpenses,
            'variable_expenses' => $variableExpenses,
            'total_modeled_expenses' => $totalModeledExpenses,
            'estimated_operating_surplus' => $operatingSurplus,
            'operating_margin_pct' => $operatingMarginPct,
            'revenue_per_company' => $totalCompanies > 0 ? intdiv($netRecurring, $totalCompanies) : 0,
            'revenue_per_employee' => $totalEmployees > 0 ? intdiv($netRecurring, $totalEmployees) : 0,
            'cost_per_company' => $totalCompanies > 0 ? intdiv($totalModeledExpenses, $totalCompanies) : 0,
            'cost_per_employee' => $totalEmployees > 0 ? intdiv($totalModeledExpenses, $totalEmployees) : 0,
            'break_even_status' => $breakEvenStatus,
            'break_even_revenue' => $breakEvenRevenue,
            'break_even_companies' => $breakEvenCompanies,
            'break_even_employees' => $breakEvenEmployees,
            'plan_breakdown' => $planBreakdown,
        ];
    }

    /**
     * Multi-month business growth projection (12, 24, or 36 months) — projections are illustrative only.
     *
     * @param  array<string, mixed>  $baseSummary
     * @param  array<string, mixed>  $projInput
     * @return list<array<string, mixed>>
     */
    public static function projectGrowth(array $baseSummary, array $projInput): array
    {
        $months = in_array((int) ($projInput['months'] ?? 12), [12, 24, 36], true) ? (int) $projInput['months'] : 12;
        $newPerMonth = max(0, (int) ($projInput['new_companies_per_month'] ?? 2));
        $churnBps = max(0, min(5000, (int) ($projInput['monthly_churn_bps'] ?? 200)));
        $empGrowthBps = max(-2000, min(5000, (int) ($projInput['employee_growth_bps'] ?? 0)));
        $infraStep = max(0, (int) ($projInput['infra_step_cost_per_10_companies'] ?? 0));

        $companies = max(0, (int) ($baseSummary['companies'] ?? 0));
        $avgEmpPerCo = $companies > 0 ? max(1, intdiv((int) ($baseSummary['billable_employees'] ?? 0), $companies)) : 50;
        $arpuPerEmp = max(0, (int) ($baseSummary['revenue_per_employee'] ?? 0));
        $fixedBase = max(0, (int) ($baseSummary['fixed_expenses'] ?? 0));
        $oneTimePerNew = max(0, (int) ($projInput['onboarding_fee_per_new_company'] ?? 0));

        $cumulativeSurplus = 0;
        $series = [];
        for ($m = 1; $m <= $months; $m++) {
            $beginCo = $companies;
            $lostCo = PricingEngineService::applyBps($beginCo, $churnBps);
            $endCo = max(0, $beginCo + $newPerMonth - $lostCo);
            $avgEmpPerCo = max(1, $avgEmpPerCo + PricingEngineService::applyBps($avgEmpPerCo, $empGrowthBps));
            $billableEmps = $endCo * $avgEmpPerCo;
            $recRev = $billableEmps * $arpuPerEmp;
            $oneTimeRev = $newPerMonth * $oneTimePerNew;
            $gwFee = PricingEngineService::applyBps($recRev + $oneTimeRev, 200);
            $expenses = $fixedBase + (intdiv($endCo, 10) * $infraStep) + $gwFee;
            $surplus = ($recRev + $oneTimeRev) - $expenses;
            $cumulativeSurplus += $surplus;

            $series[] = [
                'month' => $m,
                'beginning_companies' => $beginCo,
                'new_companies' => $newPerMonth,
                'lost_companies' => $lostCo,
                'ending_companies' => $endCo,
                'billable_employees' => $billableEmps,
                'recurring_revenue' => $recRev,
                'one_time_revenue' => $oneTimeRev,
                'operating_expenses' => $expenses,
                'operating_surplus' => $surplus,
                'cumulative_surplus' => $cumulativeSurplus,
            ];
            $companies = $endCo;
        }

        return $series;
    }

    /**
     * Explicit action: convert a saved simulator plan row into a DRAFT PricingVersion (NEVER auto-published!).
     */
    public static function createDraftFromScenario(User $actor, PricingScenario $scenario, SubscriptionPlan $plan, int $planIndex = 0): PricingVersion
    {
        abort_unless($actor->isSuperadmin(), 403);
        $plans = (array) $scenario->plans_input;
        $row = $plans[$planIndex] ?? $plans[0] ?? [];

        return PricingEngineService::createDraft($actor, $plan, [
            'pricing_model' => (string) ($row['pricing_model'] ?? 'per_employee'),
            'price_per_employee' => (int) ($row['price_per_employee'] ?? 0),
            'fixed_price' => (int) ($row['fixed_price'] ?? 0),
            'base_fee' => (int) ($row['base_fee'] ?? 0),
            'minimum_charge' => (int) ($row['minimum_charge'] ?? 0),
            'office_employee_price' => (int) ($row['office_price'] ?? 0),
            'factory_operator_price' => (int) ($row['operator_price'] ?? 0),
            'included_employees' => (int) ($row['included_employees'] ?? 0),
            'notes' => "Draft dihasilkan dari skenario simulator #{$scenario->id} ({$scenario->name}) — belum dipublikasikan.",
        ]);
    }

    /**
     * Simulate optional hardware procurement, installation, configuration & maintenance services (Checkpoint 7H.17).
     * Strictly isolated from active billing; never hardcodes mandatory hardware purchases or commercial prices.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, int|string>
     */
    public static function simulateOptionalHardwareServices(array $items): array
    {
        $recurringAddonRev = 0;
        $oneTimeHardwareRev = 0;
        $oneTimeInstallRev = 0;
        $hardwareCost = 0;
        $installCost = 0;
        $maintenanceCost = 0;

        foreach ($items as $item) {
            $qty = max(0, (int) ($item['quantity'] ?? 0));
            $chargeType = (string) ($item['charge_type'] ?? 'one_time_hardware');
            $unitPrice = max(0, (int) ($item['unit_price_idr'] ?? 0));
            $unitCost = max(0, (int) ($item['unit_cost_idr'] ?? 0));

            if ($chargeType === 'monthly_addon' || $chargeType === 'annual_maintenance') {
                $monthlyPrice = $chargeType === 'annual_maintenance' ? intdiv($unitPrice, 12) : $unitPrice;
                $monthlyCost = $chargeType === 'annual_maintenance' ? intdiv($unitCost, 12) : $unitCost;
                $recurringAddonRev += $qty * $monthlyPrice;
                $maintenanceCost += $qty * $monthlyCost;
            } elseif ($chargeType === 'one_time_installation') {
                $oneTimeInstallRev += $qty * $unitPrice;
                $installCost += $qty * $unitCost;
            } elseif ($chargeType === 'one_time_hardware') {
                $oneTimeHardwareRev += $qty * $unitPrice;
                $hardwareCost += $qty * $unitCost;
            }
        }

        $totalRev = $recurringAddonRev + $oneTimeHardwareRev + $oneTimeInstallRev;
        $totalCost = $hardwareCost + $installCost + $maintenanceCost;

        return [
            'recurring_addon_revenue' => $recurringAddonRev,
            'one_time_hardware_revenue' => $oneTimeHardwareRev,
            'one_time_installation_revenue' => $oneTimeInstallRev,
            'hardware_procurement_cost' => $hardwareCost,
            'installation_cost' => $installCost,
            'maintenance_cost' => $maintenanceCost,
            'total_service_revenue' => $totalRev,
            'total_service_cost' => $totalCost,
            'estimated_gross_profit' => $totalRev - $totalCost,
        ];
    }
}
