<?php

namespace App\Services;

use App\Models\CompanyHoliday;
use App\Models\PayrollGroup;
use Carbon\Carbon;

/**
 * Centralized payroll payment date resolver independent of calculation period (Checkpoint 2CG-R.8).
 * Supports fixed_day, fixed_weekday, period_end, days_after_period_end, working_days_after_period_end
 * with explicit weekend & holiday adjustment rules. Never initiates bank transfers.
 */
class PayrollPaymentScheduleService
{
    public static function resolvePaymentDate(
        PayrollGroup $group,
        Carbon $periodStart,
        Carbon $periodEnd,
        ?int $officeLocationId = null
    ): Carbon {
        $type = $group->payment_schedule_type ?: 'fixed_day';
        $val = (int) ($group->payment_day_value ?? 28);
        $locId = $officeLocationId ?? $group->office_location_id;

        $candidate = match ($type) {
            'period_end' => $periodEnd->copy()->startOfDay(),
            'days_after_period_end' => $periodEnd->copy()->startOfDay()->addDays(max(0, $val)),
            'working_days_after_period_end' => self::addWorkingDays($periodEnd->copy()->startOfDay(), max(0, $val), $group->tenant_id, $locId),
            'fixed_weekday' => self::nextOrSameWeekday($periodEnd->copy()->startOfDay(), max(1, min(7, (int) ($group->payment_weekday ?? 5)))),
            default => $periodEnd->copy()->startOfMonth()->day(min(max(1, $val), $periodEnd->daysInMonth))->startOfDay(),
        };

        return self::applyAdjustments(
            $candidate,
            $group->tenant_id,
            $locId,
            $group->weekend_adjustment ?: 'previous_working_day',
            $group->holiday_adjustment ?: 'previous_working_day'
        );
    }

    private static function nextOrSameWeekday(Carbon $date, int $isoWeekday): Carbon
    {
        $c = $date->copy();
        for ($i = 0; $i < 7; $i++) {
            if ((int) $c->dayOfWeekIso === $isoWeekday) {
                return $c;
            }
            $c->addDay();
        }

        return $c;
    }

    private static function addWorkingDays(Carbon $start, int $days, int $tenantId, ?int $locId): Carbon
    {
        $c = $start->copy();
        $added = 0;
        while ($added < $days) {
            $c->addDay();
            if (! $c->isWeekend() && ! self::isHoliday($c, $tenantId, $locId)) {
                $added++;
            }
        }

        return $c;
    }

    private static function applyAdjustments(
        Carbon $date,
        int $tenantId,
        ?int $locId,
        string $weekendRule,
        string $holidayRule
    ): Carbon {
        $c = $date->copy();
        for ($guard = 0; $guard < 15; $guard++) {
            $isWknd = $c->isWeekend();
            $isHol = self::isHoliday($c, $tenantId, $locId);

            if ($isWknd && $weekendRule !== 'none') {
                $c = $weekendRule === 'next_working_day' ? $c->addDay() : $c->subDay();
                continue;
            }
            if ($isHol && $holidayRule !== 'none') {
                $c = $holidayRule === 'next_working_day' ? $c->addDay() : $c->subDay();
                continue;
            }
            break;
        }

        return $c;
    }

    private static function isHoliday(Carbon $date, int $tenantId, ?int $locId): bool
    {
        return CompanyHoliday::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('holiday_date', $date->toDateString())
            ->where(function ($q) use ($locId): void {
                $q->whereNull('office_location_id');
                if ($locId) {
                    $q->orWhere('office_location_id', $locId);
                }
            })
            ->exists();
    }
}
