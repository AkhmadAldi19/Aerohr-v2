<?php

namespace App\Services;

use App\Models\AutomationExecution;
use App\Models\CompanyHoliday;
use App\Models\ReminderRule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Deterministic recurring reminder & safe automation engine (Checkpoints 4.11 & 4.18).
 * Strictly allowlists non-mutating notification/reminder actions. NEVER executes payroll, approvals, or balance mutations.
 */
class ReminderRecurrenceService
{
    public const ALLOWED_RECURRENCES = ['once', 'daily', 'weekly', 'biweekly', 'semi_monthly', 'monthly'];

    public const ALLOWED_ACTIONS = [
        'in_app_notification',
        'email_notification',
        'reminder',
        'digest',
        'escalation_notify',
    ];

    /**
     * Compute the next scheduled execution timestamp (UTC Carbon) strictly after $after (or on/after $after if inclusive).
     */
    public static function computeNextRun(ReminderRule $rule, Carbon $after, bool $inclusive = false): ?Carbon
    {
        $tz = $rule->timezone ?: 'Asia/Jakarta';
        $afterLocal = $after->copy()->setTimezone($tz);
        $anchor = Carbon::parse($rule->anchor_date->toDateString(), $tz);
        $endDate = $rule->end_date ? Carbon::parse($rule->end_date->toDateString(), $tz)->endOfDay() : null;
        [$hh, $mm] = array_map('intval', explode(':', $rule->run_time ?: '09:00') + [9, 0]);

        $candidate = match ($rule->recurrence_type) {
            'once' => $anchor->copy()->setTime($hh, $mm, 0),
            'daily' => self::nextDaily($anchor, $afterLocal, $hh, $mm, $inclusive),
            'weekly' => self::nextFixedDays($anchor, $afterLocal, 7, $hh, $mm, $inclusive),
            'biweekly' => self::nextFixedDays($anchor, $afterLocal, 14, $hh, $mm, $inclusive),
            'semi_monthly' => self::nextSemiMonthly($rule, $anchor, $afterLocal, $hh, $mm, $inclusive),
            default => self::nextMonthly($rule, $anchor, $afterLocal, $hh, $mm, $inclusive),
        };

        if (! $candidate) {
            return null;
        }

        // For 'once', if already past and not inclusive (or past by >0s), return null
        if ($rule->recurrence_type === 'once') {
            $ok = $inclusive ? $candidate->greaterThanOrEqualTo($afterLocal) : $candidate->greaterThan($afterLocal);
            if (! $ok) {
                return null;
            }
        }

        // Apply weekend & holiday adjustments
        $adjusted = self::applyDayAdjustments(
            $candidate,
            $rule->tenant_id,
            $rule->weekend_adjustment ?: 'none',
            $rule->holiday_adjustment ?: 'none'
        );

        if ($endDate && $adjusted->greaterThan($endDate)) {
            return null;
        }

        return $adjusted->copy()->setTimezone('UTC');
    }

    private static function nextDaily(Carbon $anchor, Carbon $after, int $hh, int $mm, bool $inclusive): Carbon
    {
        $base = $after->greaterThan($anchor) ? $after->copy()->startOfDay() : $anchor->copy()->startOfDay();
        $cand = $base->copy()->setTime($hh, $mm, 0);
        if (($inclusive && $cand->lessThan($after)) || (! $inclusive && $cand->lessThanOrEqualTo($after))) {
            $cand->addDay();
        }

        return $cand;
    }

    /**
     * Continuous 7-day (weekly) or 14-day (biweekly) cycle from anchor — never resets on month boundaries.
     */
    private static function nextFixedDays(Carbon $anchor, Carbon $after, int $stepDays, int $hh, int $mm, bool $inclusive): Carbon
    {
        $cand = $anchor->copy()->setTime($hh, $mm, 0);
        if ($after->greaterThan($cand)) {
            $diffDays = (int) $cand->diffInDays($after);
            $steps = intdiv($diffDays, $stepDays);
            $cand->addDays($steps * $stepDays);
        }
        while (($inclusive && $cand->lessThan($after)) || (! $inclusive && $cand->lessThanOrEqualTo($after))) {
            $cand->addDays($stepDays);
        }

        return $cand;
    }

    private static function nextSemiMonthly(ReminderRule $rule, Carbon $anchor, Carbon $after, int $hh, int $mm, bool $inclusive): Carbon
    {
        $d1 = max(1, min(15, (int) ($rule->day_of_month ?: 1)));
        $d2 = max(16, min(31, (int) ($rule->semi_monthly_second_day ?: 16)));
        $cursorMonth = ($after->greaterThan($anchor) ? $after : $anchor)->copy()->startOfMonth();

        for ($i = 0; $i < 24; $i++) {
            foreach ([$d1, $d2] as $day) {
                $effDay = min($day, $cursorMonth->daysInMonth);
                $cand = $cursorMonth->copy()->day($effDay)->setTime($hh, $mm, 0);
                if ($cand->lessThan($anchor->copy()->startOfDay())) {
                    continue;
                }
                $ok = $inclusive ? $cand->greaterThanOrEqualTo($after) : $cand->greaterThan($after);
                if ($ok) {
                    return $cand;
                }
            }
            $cursorMonth->addMonthNoOverflow();
        }

        return $cursorMonth->setTime($hh, $mm, 0);
    }

    private static function nextMonthly(ReminderRule $rule, Carbon $anchor, Carbon $after, int $hh, int $mm, bool $inclusive): ?Carbon
    {
        $targetDay = max(1, min(31, (int) ($rule->day_of_month ?: $anchor->day)));
        $shortPolicy = $rule->short_month_policy ?: 'last_day';
        $cursorMonth = ($after->greaterThan($anchor) ? $after : $anchor)->copy()->startOfMonth();

        for ($i = 0; $i < 48; $i++) {
            if ($targetDay > $cursorMonth->daysInMonth && $shortPolicy === 'skip') {
                $cursorMonth->addMonthNoOverflow();
                continue;
            }
            $effDay = min($targetDay, $cursorMonth->daysInMonth);
            $cand = $cursorMonth->copy()->day($effDay)->setTime($hh, $mm, 0);
            if ($cand->lessThan($anchor->copy()->startOfDay())) {
                $cursorMonth->addMonthNoOverflow();
                continue;
            }
            $ok = $inclusive ? $cand->greaterThanOrEqualTo($after) : $cand->greaterThan($after);
            if ($ok) {
                return $cand;
            }
            $cursorMonth->addMonthNoOverflow();
        }

        return null;
    }

    private static function applyDayAdjustments(Carbon $dt, int $tenantId, string $weekendAdj, string $holidayAdj): Carbon
    {
        $res = $dt->copy();
        for ($guard = 0; $guard < 14; $guard++) {
            $isWeekend = $res->isWeekend();
            $isHoliday = $holidayAdj !== 'none' && CompanyHoliday::query()
                ->where('tenant_id', $tenantId)
                ->whereDate('holiday_date', $res->toDateString())
                ->exists();

            if ($isWeekend && $weekendAdj !== 'none') {
                $res = $weekendAdj === 'previous_working_day' ? $res->subDay() : $res->addDay();
                continue;
            }
            if ($isHoliday && $holidayAdj !== 'none') {
                $res = $holidayAdj === 'previous_working_day' ? $res->subDay() : $res->addDay();
                continue;
            }
            break;
        }

        return $res;
    }

    /**
     * Execute one due ReminderRule idempotently for a controlled clock $now.
     *
     * @return array{executed: bool, status: string, recipients: int, slot: ?string}
     */
    public static function executeDueRule(ReminderRule $rule, Carbon $now, bool $dryRun = false): array
    {
        if (! $rule->is_active || ! $rule->next_run_at) {
            return ['executed' => false, 'status' => 'inactive', 'recipients' => 0, 'slot' => null];
        }

        if ($rule->next_run_at->greaterThan($now)) {
            return ['executed' => false, 'status' => 'not_due', 'recipients' => 0, 'slot' => null];
        }

        $slot = $rule->next_run_at->copy()->setTimezone('UTC')->format('Y-m-d\TH:i');
        $existingExec = AutomationExecution::query()
            ->where('reminder_rule_id', $rule->id)
            ->where('scheduled_for', $slot)
            ->first();

        $staleCutoff = $now->copy()->subMinutes(15);
        $recoveringStale = false;
        if ($existingExec) {
            if ($existingExec->status !== 'processing' || ($existingExec->updated_at && $existingExec->updated_at->greaterThan($staleCutoff))) {
                return ['executed' => false, 'status' => 'duplicate_skipped', 'recipients' => 0, 'slot' => $slot];
            }
            $recoveringStale = true;
        }

        // Misfire check: if overdue by >24 hours and misfire_policy === 'skip', advance without notifying
        $isMisfired = $rule->next_run_at->diffInHours($now) >= 24 && $rule->misfire_policy === 'skip';
        if ($dryRun) {
            return ['executed' => true, 'status' => $isMisfired ? 'would_skip_misfire' : 'would_execute', 'recipients' => 0, 'slot' => $slot];
        }

        $correlationId = Str::uuid()->toString();

        // Atomic idempotency claim via unique (reminder_rule_id, scheduled_for) or stale-claim takeover (Checkpoints 4F.11 & 4G.5)
        if ($recoveringStale && $existingExec) {
            $claimed = AutomationExecution::query()
                ->where('id', $existingExec->id)
                ->where('status', 'processing')
                ->where('updated_at', '<=', $staleCutoff)
                ->update([
                    'status' => $isMisfired ? 'skipped' : 'processing',
                    'correlation_id' => $correlationId,
                    'summary' => 'Recovered interrupted reminder claim',
                    'executed_at' => $now,
                    'updated_at' => $now,
                ]);
            if ($claimed !== 1) {
                return ['executed' => false, 'status' => 'duplicate_skipped', 'recipients' => 0, 'slot' => $slot];
            }
            $execution = $existingExec->fresh();
        } else {
            try {
                $execution = AutomationExecution::query()->create([
                    'tenant_id' => $rule->tenant_id,
                    'reminder_rule_id' => $rule->id,
                    'scheduled_for' => $slot,
                    'status' => $isMisfired ? 'skipped' : 'processing',
                    'recipients_notified' => 0,
                    'correlation_id' => $correlationId,
                    'summary' => $isMisfired ? 'Skipped due to misfire_policy=skip' : 'Processing due reminder rule',
                    'executed_at' => $now,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                $msg = strtolower($e->getMessage());
                $isDuplicateSlot = (string) $e->getCode() === '23000'
                    && (str_contains($msg, 'unique') || str_contains($msg, 'duplicate') || str_contains($msg, 'automation_exec_rule_slot_unique'))
                    && AutomationExecution::query()->where('reminder_rule_id', $rule->id)->where('scheduled_for', $slot)->exists();
                if ($isDuplicateSlot) {
                    return ['executed' => false, 'status' => 'duplicate_skipped', 'recipients' => 0, 'slot' => $slot];
                }
                throw $e;
            }
        }

        $notified = 0;

        if (! $isMisfired) {
            $recipients = User::query()
                ->with(['companyRole', 'tenant'])
                ->where('tenant_id', $rule->tenant_id)
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u) => ! $rule->target_permission || $u->hasPermission($rule->target_permission));

            $actionUrl = ($rule->action_route && \Illuminate\Support\Facades\Route::has($rule->action_route))
                ? route($rule->action_route, [], false)
                : '/notifications';

            foreach ($recipients as $recipient) {
                $sent = NotificationDispatcher::dispatchAfterCommit(
                    $recipient,
                    $rule->title_template,
                    $rule->message_template,
                    $rule->category ?: 'reminder',
                    $actionUrl,
                    [
                        'priority' => $rule->priority ?: 'normal',
                        'event_type' => 'reminder.scheduled',
                        'subject_type' => 'ReminderRule',
                        'subject_id' => $rule->id,
                        'dedup_key' => "rule:{$rule->id}:{$slot}:u{$recipient->id}",
                        'correlation_id' => $correlationId,
                        'dispatch_email_job' => $rule->action_type === 'email_notification',
                    ]
                );
                if ($sent) {
                    $notified++;
                }
            }

            $execution->update([
                'status' => 'completed',
                'recipients_notified' => $notified,
                'summary' => "Dispatched to {$notified} authorized recipients",
            ]);
        }

        $next = self::computeNextRun($rule, $now, false);
        $rule->update([
            'last_run_at' => $now,
            'next_run_at' => $next,
            'is_active' => $rule->recurrence_type === 'once' ? false : ($next !== null),
        ]);

        return [
            'executed' => true,
            'status' => $isMisfired ? 'skipped' : 'completed',
            'recipients' => $notified,
            'slot' => $slot,
        ];
    }
}
