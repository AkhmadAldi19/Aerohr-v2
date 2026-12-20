<?php

namespace App\Console\Commands;

use App\Models\ReminderRule;
use App\Models\Tenant;
use App\Services\ReminderRecurrenceService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Manual / isolated scheduler command for processing due tenant reminder rules (Checkpoints 4.15 & 4.18).
 * Not activated in production cron during Phase 4; supports --at="YYYY-MM-DD HH:MM" controlled clock & --dry-run.
 */
class ProcessDueRemindersCommand extends Command
{
    protected $signature = 'aerohr:reminders:process {--at= : Controlled UTC timestamp for deterministic testing} {--dry-run : Evaluate due rules without persisting notifications}';

    protected $description = 'Process due tenant-aware reminder rules idempotently (safe non-mutating notification actions only).';

    public function handle(): int
    {
        $now = $this->option('at')
            ? Carbon::parse((string) $this->option('at'), 'UTC')
            : now('UTC');
        $dryRun = (bool) $this->option('dry-run');

        $activeTenants = Tenant::query()->where('is_active', true)->pluck('id');
        $processed = 0;
        $notifiedTotal = 0;

        foreach ($activeTenants as $tenantId) {
            TenantContext::runAs((int) $tenantId, function () use ($now, $dryRun, &$processed, &$notifiedTotal): void {
                $dueRules = ReminderRule::query()
                    ->where('is_active', true)
                    ->whereNotNull('next_run_at')
                    ->where('next_run_at', '<=', $now)
                    ->orderBy('next_run_at')
                    ->get();

                foreach ($dueRules as $rule) {
                    $res = ReminderRecurrenceService::executeDueRule($rule, $now, $dryRun);
                    if ($res['executed']) {
                        $processed++;
                        $notifiedTotal += $res['recipients'];
                    }
                }
            });
        }

        $this->info("Processed {$processed} due reminder rules (notified={$notifiedTotal}, dry_run=" . ($dryRun ? 'true' : 'false') . ').');

        return self::SUCCESS;
    }
}
