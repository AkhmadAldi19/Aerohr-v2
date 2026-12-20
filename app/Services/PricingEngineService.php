<?php

namespace App\Services;

use App\Models\PricingVersion;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Authoritative Integer-Arithmetic Dynamic Pricing & Versioning Engine (Checkpoints 6.3, 6.5 & 6.19).
 * Uses strictly integer minor units (IDR) and basis points (100 bps = 1%) — never binary floating point
 * for authoritative billing calculations. Tax defaults to 0 bps (never auto-enabling PPN).
 */
class PricingEngineService
{
    public const MODELS = [
        'fixed',
        'per_employee',
        'per_category',
        'base_plus_per_employee',
        'minimum_plus_per_employee',
        'volume_tier',
        'custom_contract',
    ];

    public const INTERVAL_MONTHS = [
        'monthly' => 1,
        'quarterly' => 3,
        'semiannual' => 6,
        'annual' => 12,
    ];

    /**
     * Exact integer basis-point calculation with half-up rounding: round(amount * bps / 10000).
     */
    public static function applyBps(int $amount, int $bps): int
    {
        if ($amount <= 0 || $bps <= 0) {
            return 0;
        }

        return intdiv(($amount * $bps) + 5000, 10000);
    }

    /**
     * Calculate authoritative monthly recurring charge (integer IDR) for a PricingVersion and billable quantities.
     *
     * @param  array{office?: int, operators?: int, total?: int}  $quantities
     * @return array{monthly_subtotal: int, interval_months: int, interval_subtotal: int, formula: string}
     */
    public static function calculateCharge(PricingVersion $version, array $quantities): array
    {
        $office = max(0, (int) ($quantities['office'] ?? 0));
        $operators = max(0, (int) ($quantities['operators'] ?? 0));
        $total = max(0, (int) ($quantities['total'] ?? ($office + $operators)));
        $billableOverIncluded = max(0, $total - max(0, (int) $version->included_employees));

        $monthly = match ($version->pricing_model) {
            'fixed' => max(0, (int) $version->fixed_price),
            'per_employee' => $billableOverIncluded * max(0, (int) $version->price_per_employee),
            'per_category' => ($office * max(0, (int) $version->office_employee_price))
                + ($operators * max(0, (int) $version->factory_operator_price)),
            'base_plus_per_employee' => max(0, (int) $version->base_fee)
                + ($billableOverIncluded * max(0, (int) $version->price_per_employee)),
            'minimum_plus_per_employee' => max(
                max(0, (int) $version->minimum_charge),
                $billableOverIncluded * max(0, (int) $version->price_per_employee)
            ),
            'volume_tier' => self::calculateVolumeTiers($total, (array) ($version->volume_tiers ?? []), max(0, (int) $version->price_per_employee)),
            'custom_contract' => max(
                max(0, (int) $version->minimum_charge),
                max(0, (int) $version->base_fee) + ($billableOverIncluded * max(0, (int) $version->price_per_employee))
            ),
            default => throw new RuntimeException("Model harga tidak dikenal: {$version->pricing_model}"),
        };

        $months = self::INTERVAL_MONTHS[$version->billing_interval] ?? 1;

        return [
            'monthly_subtotal' => $monthly,
            'interval_months' => $months,
            'interval_subtotal' => $monthly * $months,
            'formula' => $version->pricing_model,
        ];
    }

    /**
     * Calculate time-based proration delta (integer IDR) using exact day ratio.
     */
    public static function calculateProration(int $oldAmount, int $newAmount, int $remainingDays, int $totalDays): int
    {
        if ($totalDays <= 0 || $remainingDays <= 0) {
            return 0;
        }
        $clampedRemaining = min($remainingDays, $totalDays);
        $diff = $newAmount - $oldAmount;
        if ($diff === 0) {
            return 0;
        }
        $sign = $diff < 0 ? -1 : 1;

        return $sign * intdiv((abs($diff) * $clampedRemaining) + intdiv($totalDays, 2), $totalDays);
    }

    /**
     * Create a new draft PricingVersion (never mutates published historical pricing in place).
     *
     * @param  array<string, mixed>  $data
     */
    public static function createDraft(User $actor, SubscriptionPlan $plan, array $data): PricingVersion
    {
        abort_unless($actor->isSuperadmin(), 403);
        $nextVer = ((int) PricingVersion::query()->where('subscription_plan_id', $plan->id)->max('version_number')) + 1;

        foreach (['fixed_price', 'base_fee', 'price_per_employee', 'office_employee_price', 'factory_operator_price', 'minimum_charge'] as $field) {
            if (isset($data[$field]) && (int) $data[$field] < 0) {
                throw new RuntimeException("Harga {$field} tidak boleh negatif.");
            }
        }

        $version = PricingVersion::query()->create([
            'subscription_plan_id' => $plan->id,
            'tenant_id' => $data['tenant_id'] ?? null,
            'version_number' => $nextVer,
            'status' => 'draft',
            'pricing_model' => in_array($data['pricing_model'] ?? 'per_employee', self::MODELS, true) ? (string) ($data['pricing_model'] ?? 'per_employee') : 'per_employee',
            'currency' => (string) ($data['currency'] ?? 'IDR'),
            'billing_interval' => array_key_exists($data['billing_interval'] ?? 'monthly', self::INTERVAL_MONTHS) ? (string) ($data['billing_interval'] ?? 'monthly') : 'monthly',
            'fixed_price' => max(0, (int) ($data['fixed_price'] ?? 0)),
            'base_fee' => max(0, (int) ($data['base_fee'] ?? 0)),
            'price_per_employee' => max(0, (int) ($data['price_per_employee'] ?? 0)),
            'office_employee_price' => max(0, (int) ($data['office_employee_price'] ?? 0)),
            'factory_operator_price' => max(0, (int) ($data['factory_operator_price'] ?? 0)),
            'minimum_charge' => max(0, (int) ($data['minimum_charge'] ?? 0)),
            'included_employees' => max(0, (int) ($data['included_employees'] ?? 0)),
            'volume_tiers' => $data['volume_tiers'] ?? null,
            'transition_policy' => in_array($data['transition_policy'] ?? 'new_only', ['new_only', 'next_renewal', 'selected_tenants'], true) ? (string) ($data['transition_policy'] ?? 'new_only') : 'new_only',
            'effective_date' => $data['effective_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        ActivityNotificationService::audit($actor, 'billing.pricing_draft_created', "{$plan->code} v{$nextVer}", "Model={$version->pricing_model}, unit={$version->price_per_employee}", 'PricingVersion', $version->id);

        return $version;
    }

    /**
     * Explicitly publish a draft/scheduled PricingVersion, retiring prior published version for the same plan/interval.
     */
    public static function publishVersion(User $actor, PricingVersion $version): PricingVersion
    {
        abort_unless($actor->isSuperadmin(), 403);
        if (! in_array($version->status, ['draft', 'scheduled'], true)) {
            throw new RuntimeException('Hanya versi harga draft atau scheduled yang dapat dipublikasikan.');
        }

        return DB::transaction(function () use ($actor, $version): PricingVersion {
            PricingVersion::query()
                ->where('subscription_plan_id', $version->subscription_plan_id)
                ->where('billing_interval', $version->billing_interval)
                ->where('tenant_id', $version->tenant_id)
                ->where('status', 'published')
                ->where('id', '!=', $version->id)
                ->update([
                    'status' => 'retired',
                    'retired_at' => now(),
                ]);

            $version->update([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $actor->id,
                'effective_date' => $version->effective_date ?? now()->toDateString(),
            ]);

            ActivityNotificationService::audit($actor, 'billing.pricing_published', "PricingVersion #{$version->id}", "Plan #{$version->subscription_plan_id} v{$version->version_number} dipublikasikan (policy={$version->transition_policy})", 'PricingVersion', $version->id);

            return $version->fresh();
        });
    }

    /**
     * @param  list<array{up_to?: ?int, unit_price: int}>  $tiers
     */
    private static function calculateVolumeTiers(int $total, array $tiers, int $fallbackRate): int
    {
        if ($tiers === [] || $total <= 0) {
            return $total * $fallbackRate;
        }

        $remaining = $total;
        $prevCap = 0;
        $sum = 0;
        foreach ($tiers as $tier) {
            if ($remaining <= 0) {
                break;
            }
            $upTo = isset($tier['up_to']) && $tier['up_to'] !== null ? (int) $tier['up_to'] : null;
            $rate = max(0, (int) ($tier['unit_price'] ?? $fallbackRate));
            $slice = $upTo === null ? $remaining : min($remaining, max(0, $upTo - $prevCap));
            $sum += $slice * $rate;
            $remaining -= $slice;
            if ($upTo !== null) {
                $prevCap = $upTo;
            }
        }
        if ($remaining > 0) {
            $sum += $remaining * $fallbackRate;
        }

        return $sum;
    }
}
