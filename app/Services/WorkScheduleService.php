<?php

namespace App\Services;

use App\Models\WorkShift;
use Carbon\Carbon;

/**
 * Timezone-aware work schedule evaluator supporting standard, flexible, and overnight shifts.
 */
class WorkScheduleService
{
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
