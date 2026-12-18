<?php

namespace App\Services;

use App\Models\CompanyHoliday;
use App\Models\LeavePolicy;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Runtime leave & holiday engine (Phase 2C.4).
 * Evaluates working-day duration excluding shift rest days and location-scoped holidays,
 * checks service eligibility, and computes idempotent accrual/carry-forward.
 */
class LeavePolicyService
{
    /**
     * Count leave days within [startDate, endDate] excluding shift rest days and applicable company holidays.
     */
    public static function calculateWorkingLeaveDays(
        int $tenantId,
        string $startDate,
        string $endDate,
        ?WorkShift $shift = null,
        ?int $officeLocationId = null
    ): int {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();
        if ($end->lessThan($start)) {
            return 0;
        }

        $workingDays = is_array($shift?->working_days) && ! empty($shift->working_days)
            ? array_map('intval', $shift->working_days)
            : [1, 2, 3, 4, 5];

        $holidayDates = CompanyHoliday::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('holiday_date', '>=', $start->toDateString())
            ->whereDate('holiday_date', '<=', $end->toDateString())
            ->where(function ($q) use ($officeLocationId): void {
                $q->whereNull('office_location_id');
                if ($officeLocationId) {
                    $q->orWhere('office_location_id', $officeLocationId);
                }
            })
            ->pluck('holiday_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->all();

        $holidaySet = array_flip($holidayDates);
        $count = 0;

        foreach (CarbonPeriod::create($start, $end) as $day) {
            if (! in_array((int) $day->dayOfWeekIso, $workingDays, true)) {
                continue;
            }
            if (isset($holidaySet[$day->toDateString()])) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * Evaluate employee eligibility for a given leave policy based on effective_date and service months.
     *
     * @return array{eligible: bool, reason: ?string}
     */
    public static function checkEligibility(User $employee, LeavePolicy $policy, ?string $asOfDate = null): array
    {
        if (! $policy->is_active) {
            return ['eligible' => false, 'reason' => 'Kebijakan cuti sedang tidak aktif.'];
        }

        $asOf = $asOfDate ? Carbon::parse($asOfDate)->startOfDay() : now()->startOfDay();
        if ($policy->effective_date && $asOf->lessThan($policy->effective_date->copy()->startOfDay())) {
            return ['eligible' => false, 'reason' => "Kebijakan cuti baru berlaku efektif mulai {$policy->effective_date->format('Y-m-d')}."];
        }

        $requiredMonths = max(0, (int) ($policy->eligibility_months ?? 0));
        if ($requiredMonths > 0) {
            $joinRef = $employee->join_date ? Carbon::parse($employee->join_date) : ($employee->created_at ?? now());
            $servedMonths = (int) floor($joinRef->diffInMonths($asOf));
            if ($servedMonths < $requiredMonths) {
                return ['eligible' => false, 'reason' => "Masa kerja minimal {$requiredMonths} bulan (masa kerja saat ini: {$servedMonths} bulan)."];
            }
        }

        return ['eligible' => true, 'reason' => null];
    }

    /**
     * Compute year-end carry-forward and new period allocation deterministically (idempotent).
     *
     * @return array{carried_forward: int, expired_days: int, new_allocation: int, total_balance: int}
     */
    public static function computePeriodRollover(int $remainingBalance, LeavePolicy $policy): array
    {
        $remaining = max(0, $remainingBalance);
        $maxCarry = max(0, (int) ($policy->carry_forward_limit ?? 0));
        $carried = min($remaining, $maxCarry);
        $expired = max(0, $remaining - $carried);
        $newAlloc = $policy->accrual_type === 'Bulanan'
            ? (int) floor($policy->annual_quota / 12)
            : (int) $policy->annual_quota;

        return [
            'carried_forward' => $carried,
            'expired_days' => $expired,
            'new_allocation' => $newAlloc,
            'total_balance' => $carried + $newAlloc,
        ];
    }
}
