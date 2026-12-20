<?php

namespace App\Console\Commands;

use App\Jobs\DispatchNotificationDeliveryJob;
use App\Models\NotificationDelivery;
use Illuminate\Console\Command;

/**
 * Safely recovers stranded queued or stale processing email notification deliveries (Checkpoint 4G.3).
 * Uses atomic conditional updates to prevent duplicate concurrent claims, revalidates active tenant/user,
 * and strictly bounds batch size. Never runs automatically without explicit operator/scheduler invocation.
 */
class RecoverStrandedDeliveriesCommand extends Command
{
    protected $signature = 'aerohr:notifications:recover-deliveries
        {--older-than-minutes=5 : Minimum age in minutes before a queued/processing delivery is considered stranded}
        {--limit=50 : Maximum number of deliveries to process per run}
        {--dry-run : Inspect stranded deliveries without claiming or dispatching jobs}';

    protected $description = 'Safely recover stranded queued or stale processing notification deliveries';

    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('older-than-minutes'));
        $limit = max(1, min(200, (int) $this->option('limit')));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subMinutes($minutes);

        $candidates = NotificationDelivery::query()
            ->with(['user.tenant', 'notification'])
            ->where('channel', 'email')
            ->whereIn('status', ['queued', 'processing'])
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $recovered = 0;
        $cancelled = 0;
        $skipped = 0;

        foreach ($candidates as $delivery) {
            if ($dryRun) {
                $this->line("[dry-run] Would evaluate delivery #{$delivery->id} (status={$delivery->status}, attempts={$delivery->attempts})");
                $recovered++;
                continue;
            }

            // Atomic claim prevents duplicate concurrent recovery workers from double-dispatching the same row
            $claimed = NotificationDelivery::query()
                ->where('id', $delivery->id)
                ->whereIn('status', ['queued', 'processing'])
                ->where('updated_at', '<=', $cutoff)
                ->update([
                    'status' => 'queued',
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                $skipped++;
                continue;
            }

            $user = $delivery->user;
            $notif = $delivery->notification;
            if (! $user || ! $user->is_active || ! $notif || ($user->tenant && ! $user->tenant->is_active)) {
                NotificationDelivery::query()
                    ->where('id', $delivery->id)
                    ->update([
                        'status' => 'cancelled',
                        'last_error' => 'Cancelled during recovery: recipient/tenant inactive or notification missing',
                        'processed_at' => now(),
                    ]);
                $cancelled++;
                continue;
            }

            DispatchNotificationDeliveryJob::dispatch($delivery->tenant_id, $delivery->id);
            $recovered++;
        }

        $this->info("Delivery recovery complete: recovered={$recovered}, cancelled={$cancelled}, skipped={$skipped}, dry_run=" . ($dryRun ? 'yes' : 'no'));

        return self::SUCCESS;
    }
}
