<?php

namespace App\Support;

use App\Models\Tenant;
use App\Services\EntitlementService;
use Carbon\Carbon;

/**
 * Centralized tenant-aware formatting, timezone conversion, currency display,
 * and entitlement-gated branding helper (Phase 2C.1).
 */
class TenantFormatting
{
    public const CURRENCY_SYMBOLS = [
        'IDR' => 'Rp',
        'USD' => '$',
        'SGD' => 'S$',
        'MYR' => 'RM',
    ];

    public static function timezone(?Tenant $tenant): string
    {
        $tz = (string) ($tenant?->timezone ?: 'Asia/Jakarta');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Jakarta';
    }

    public static function now(?Tenant $tenant): Carbon
    {
        return Carbon::now(self::timezone($tenant));
    }

    public static function formatDate(Carbon|string|null $date, ?Tenant $tenant): string
    {
        if (! $date) {
            return '-';
        }
        $c = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        $fmt = (string) ($tenant?->date_format ?: 'd/m/Y');

        return $c->setTimezone(self::timezone($tenant))->format($fmt);
    }

    public static function formatTime(Carbon|string|null $time, ?Tenant $tenant): string
    {
        if (! $time) {
            return '-';
        }
        $c = $time instanceof Carbon ? $time->copy() : Carbon::parse($time);
        $fmt = (string) ($tenant?->time_format ?: 'H:i');

        return $c->setTimezone(self::timezone($tenant))->format($fmt);
    }

    /**
     * Format integer monetary amount using tenant currency symbol without unauthorized conversion.
     */
    public static function formatMoney(int $amount, ?Tenant $tenant): string
    {
        $currency = strtoupper((string) ($tenant?->currency ?: 'IDR'));
        $symbol = self::CURRENCY_SYMBOLS[$currency] ?? $currency;
        $sep = $currency === 'IDR' ? '.' : ',';

        return $symbol.' '.number_format($amount, 0, ',', $sep);
    }

    /**
     * Return branding identity gated by the `branding` entitlement.
     *
     * @return array{display_name: string, primary_color: string, accent_color: string, has_logo: bool, document_header_note: ?string}
     */
    public static function branding(?Tenant $tenant): array
    {
        if (! $tenant || ! EntitlementService::isModuleEnabled($tenant, 'branding')) {
            return [
                'display_name' => $tenant?->name ?? 'AEROHR',
                'primary_color' => '#0066FF',
                'accent_color' => '#FFA000',
                'has_logo' => false,
                'document_header_note' => null,
            ];
        }

        return [
            'display_name' => $tenant->display_name ?: $tenant->name,
            'primary_color' => $tenant->brand_primary_color ?: '#0066FF',
            'accent_color' => $tenant->brand_accent_color ?: '#FFA000',
            'has_logo' => (bool) $tenant->logo_path,
            'document_header_note' => $tenant->document_header_note,
        ];
    }
}
