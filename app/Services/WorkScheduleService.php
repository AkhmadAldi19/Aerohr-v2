<?php

namespace App\Services;

use App\Models\CompanyHoliday;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\Carbon;

/**
 * Timezone-aware work schedule engine supporting standard, flexible, and overnight shifts,
 * working days, location-scoped holidays, effective dates, and overnight attendance attribution.
 */
class WorkScheduleService
{
    /**
     * Resolve the active WorkShift applicable for an employee on a specific work date.
     * Precedence: assigned employee shift (if active and effective_date <= workDate) -> location shift -> tenant default active shift.
     */
    public static function resolveForEmployee(User $employee, string $workDate): ?WorkShift
    {
        $date = Carbon::parse($workDate)->startOfDay();

        $assigned = $employee->relationLoaded('workShift') ? $employee->workShift : $employee->workShift()->first();
        if ($assigned && $assigned->is_active && (! $assigned->effective_date || $assigned->effective_date->lessThanOrEqualTo($date))) {
            return $assigned;
        }

        if (! $employee->tenant_id) {
            return null;
        }

        $deptLocId = $employee->department?->office_location_id;

        return WorkShift::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('is_active', true)
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_date')->orWhereDate('effective_date', '<=', $date->toDateString());
            })
            ->orderByRaw($deptLocId ? 'CASE WHEN office_location_id = ? THEN 0 ELSE 1 END' : '1', $deptLocId ? [$deptLocId] : [])
            ->orderByDesc('effective_date')
            ->orderBy('id')
            ->first();
    }

    /**
     * Evaluate whether a given date is a working day considering shift working_days and location-scoped holidays.
     *
     * @return array{is_working_day: bool, reason: string}
     */
    public static function isWorkingDay(WorkShift $shift, string $workDate, ?int $tenantId = null, ?int $officeLocationId = null): array
    {
        $date = Carbon::parse($workDate)->startOfDay();
        $workingDays = is_array($shift->working_days) && ! empty($shift->working_days)
            ? array_map('intval', $shift->working_days)
            : [1, 2, 3, 4, 5];

        if (! in_array((int) $date->dayOfWeekIso, $workingDays, true)) {
            return ['is_working_day' => false, 'reason' => 'Hari libur mingguan (rest day)'];
        }

        $tid = $tenantId ?? $shift->tenant_id;
        if ($tid) {
            $locId = $officeLocationId ?? $shift->office_location_id;
            $holiday = CompanyHoliday::query()
                ->where('tenant_id', $tid)
                ->whereDate('holiday_date', $date->toDateString())
                ->where(function ($q) use ($locId): void {
                    $q->whereNull('office_location_id');
                    if ($locId) {
                        $q->orWhere('office_location_id', $locId);
                    }
                })
                ->first();

            if ($holiday) {
                return ['is_working_day' => false, 'reason' => "Hari libur: {$holiday->name}"];
            }
        }

        return ['is_working_day' => true, 'reason' => 'Hari kerja'];
    }

    /**
     * Attribute an overnight shift punch (e.g. 02:00 or 05:50 on a 22:00-06:00 shift)
     * to the previous calendar work date.
     */
    public static function resolveAttendanceDate(WorkShift $shift, Carbon $punchTime, string $timezone = 'Asia/Jakarta'): string
    {
        $tz = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Jakarta';
        $local = $punchTime->copy()->setTimezone($tz);
        $isOvernight = (bool) ($shift->is_overnight ?? false) || ($shift->end_time <= $shift->start_time);

        if ($isOvernight) {
            $endToday = Carbon::parse($local->toDateString().' '.$shift->end_time, $tz)->addHours(2);
            $startToday = Carbon::parse($local->toDateString().' '.$shift->start_time, $tz);
            if ($local->lessThanOrEqualTo($endToday) && $local->lessThan($startToday)) {
                return $local->copy()->subDay()->toDateString();
            }
        }

        return $local->toDateString();
    }

    /**
     * Compute shift start and end Carbon instances in the given timezone,
     * properly crossing midnight when shift is overnight or end_time <= start_time.
     *
     * @return array{start: Carbon, end: Carbon, net_work_minutes: int, is_overnight: bool}
     */
    public static function shiftWindow(WorkShift $shift, string $workDate, string $timezone = 'Asia/Jakarta'): array
    {
        $tz = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Asia/Jakarta';
        $start = Carbon::parse($workDate.' '.$shift->start_time, $tz);
        $end = Carbon::parse($workDate.' '.$shift->end_time, $tz);

        $isOvernight = (bool) ($shift->is_overnight ?? false) || $end->lessThanOrEqualTo($start);
        if ($isOvernight && $end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        $grossMinutes = (int) $start->diffInMinutes($end);
        $breakMinutes = max(0, (int) ($shift->break_minutes ?? 60));
        $netWorkMinutes = max(0, $grossMinutes - $breakMinutes);

        return [
            'start' => $start,
            'end' => $end,
            'net_work_minutes' => $netWorkMinutes,
            'is_overnight' => $isOvernight,
        ];
    }

    /**
     * Evaluate lateness and early departure minutes for a clock-in / clock-out pair.
     *
     * @return array{late_minutes: int, is_late: bool, early_leave_minutes: int, is_early_leave: bool}
     */
    public static function evaluateAttendance(
        WorkShift $shift,
        string $workDate,
        Carbon $clockIn,
        ?Carbon $clockOut = null,
        string $timezone = 'Asia/Jakarta'
    ): array {
        $window = self::shiftWindow($shift, $workDate, $timezone);
        $inTz = $clockIn->copy()->setTimezone($window['start']->getTimezone());
        $grace = max(0, (int) ($shift->late_tolerance_minutes ?? 15));
        $lateThreshold = $window['start']->copy()->addMinutes($grace);

        $lateMinutes = $inTz->greaterThan($lateThreshold)
            ? (int) $window['start']->diffInMinutes($inTz)
            : 0;

        $earlyLeaveMinutes = 0;
        if ($clockOut) {
            $outTz = $clockOut->copy()->setTimezone($window['end']->getTimezone());
            $earlyTolerance = max(0, (int) ($shift->early_leave_tolerance_minutes ?? 15));
            $earlyThreshold = $window['end']->copy()->subMinutes($earlyTolerance);
            if ($outTz->lessThan($earlyThreshold)) {
                $earlyLeaveMinutes = (int) $outTz->diffInMinutes($window['end']);
            }
        }

        return [
            'late_minutes' => $lateMinutes,
            'is_late' => $lateMinutes > 0,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'is_early_leave' => $earlyLeaveMinutes > 0,
        ];
    }
}
