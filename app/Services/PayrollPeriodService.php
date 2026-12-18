<?php

namespace App\Services;

use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Centralized deterministic payroll period generation engine (Checkpoint 2CG-R.4).
 * Supports weekly (7-day continuous), biweekly (14-day continuous), semi-monthly (2 splits/month),
 * and monthly (explicit calendar_month vs cutoff_day 1..31 clamped to month end).
 */
class PayrollPeriodService
{
    /**
     * Resolve a monthly payroll period using an EXPLICIT cutoff mode (never inferred from cutoff number).
     *
     * @return array{period_code: string, start: Carbon, end: Carbon, mode: string, frequency: string}
     */
    public static function resolveMonthlyPeriod(
        string $yearMonth,
        string $cutoffMode = 'calendar_month',
        int $cutoffDay = 31
    ): array {
        $baseMonth = Carbon::createFromFormat('Y-m', $yearMonth)->startOfMonth();

        if ($cutoffMode === 'cutoff_day') {
            $clampedDay = max(1, min(31, $cutoffDay));
            $endDay = min($clampedDay, $baseMonth->daysInMonth);
            $end = $baseMonth->copy()->day($endDay)->endOfDay();

            $prevMonth = $baseMonth->copy()->subMonthNoOverflow();
            $prevCutoffDay = min($clampedDay, $prevMonth->daysInMonth);
            $start = $prevMonth->copy()->day($prevCutoffDay)->addDay()->startOfDay();

            return [
                'period_code' => $yearMonth,
                'start' => $start,
                'end' => $end,
                'mode' => 'cutoff_day',
                'frequency' => 'monthly',
            ];
        }

        return [
            'period_code' => $yearMonth,
            'start' => $baseMonth->copy()->startOfMonth(),
            'end' => $baseMonth->copy()->endOfMonth(),
            'mode' => 'calendar_month',
            'frequency' => 'monthly',
        ];
    }

    /**
     * Generate the two non-empty semi-monthly periods covering an entire calendar month.
     *
     * @return array{0: array{period_code: string, start: Carbon, end: Carbon, frequency: string}, 1: array{period_code: string, start: Carbon, end: Carbon, frequency: string}}
     */
    public static function resolveSemiMonthlyPeriods(string $yearMonth, int $splitDay = 15): array
    {
        if ($splitDay < 1 || $splitDay > 27) {
            throw new InvalidArgumentException('Semi-monthly split day must be between 1 and 27.');
        }

        $monthStart = Carbon::createFromFormat('Y-m', $yearMonth)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $effectiveSplit = min($splitDay, $monthStart->daysInMonth - 1);

        $p1End = $monthStart->copy()->day($effectiveSplit)->endOfDay();
        $p2Start = $p1End->copy()->addSecond()->startOfDay();

        return [
            [
                'period_code' => "{$yearMonth}-P1",
                'start' => $monthStart->copy()->startOfDay(),
                'end' => $p1End,
                'frequency' => 'semi_monthly',
            ],
            [
                'period_code' => "{$yearMonth}-P2",
                'start' => $p2Start,
                'end' => $monthEnd,
                'frequency' => 'semi_monthly',
            ],
        ];
    }

    /**
     * Generate continuous 7-day (weekly) or 14-day (biweekly) periods from an explicit anchor date.
     * Cycles cross month and year boundaries seamlessly with zero gaps and zero overlaps.
     *
     * @return list<array{period_code: string, start: Carbon, end: Carbon, frequency: string}>
     */
    public static function generateCyclePeriods(
        string $frequency,
        string $anchorDate,
        string $rangeStart,
        string $rangeEnd
    ): array {
        if (! in_array($frequency, ['weekly', 'biweekly'], true)) {
            throw new InvalidArgumentException("Unsupported cycle frequency: {$frequency}");
        }

        $stepDays = $frequency === 'weekly' ? 7 : 14;
        $prefix = $frequency === 'weekly' ? 'W' : 'BW';

        $anchor = Carbon::parse($anchorDate)->startOfDay();
        $rStart = Carbon::parse($rangeStart)->startOfDay();
        $rEnd = Carbon::parse($rangeEnd)->endOfDay();

        // Advance or rewind cursor to the first cycle whose end >= rStart
        $diffDays = (int) $anchor->diffInDays($rStart, false);
        $offsetCycles = (int) floor($diffDays / $stepDays);
        $cursor = $anchor->copy()->addDays($offsetCycles * $stepDays);

        while ($cursor->copy()->addDays($stepDays - 1)->endOfDay()->lessThan($rStart)) {
            $cursor->addDays($stepDays);
        }

        $periods = [];
        while ($cursor->lessThanOrEqualTo($rEnd)) {
            $pStart = $cursor->copy()->startOfDay();
            $pEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay();
            $periods[] = [
                'period_code' => "{$prefix}-".$pStart->format('Ymd'),
                'start' => $pStart,
                'end' => $pEnd,
                'frequency' => $frequency,
            ];
            $cursor->addDays($stepDays);
        }

        return $periods;
    }
}
