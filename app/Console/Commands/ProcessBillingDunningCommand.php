<?php

namespace App\Console\Commands;

use App\Models\SaasInvoice;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Dry-run safe, idempotent SaaS Billing Renewal & Overdue Reminder Foundation (Checkpoint 6.24).
 * Integrates Phase 4 NotificationDispatcher. NEVER auto-suspends tenants or activates prod cron.
 */
class ProcessBillingDunningCommand extends Command
{
    protected $signature = 'aerohr:billing:evaluate
        {--at= : Controlled UTC evaluation timestamp}
        {--dry-run : Evaluate without persisting overdue transitions or sending notifications}';

    protected $description = 'Safely evaluate upcoming subscription renewals and overdue SaaS invoices';

    public function handle(): int
    {
        if (! Schema::hasTable('tenant_subscriptions')) {
            $this->warn('Phase 6 billing tables not yet migrated.');

            return self::SUCCESS;
        }

        $now = $this->option('at') ? Carbon::parse((string) $this->option('at'), 'UTC') : now()->utc();
        $dryRun = (bool) $this->option('dry-run');

        $overdueInvoices = SaasInvoice::query()
            ->with('tenant')
            ->whereIn('status', ['Issued', 'Partially Paid', 'Belum Bayar'])
            ->whereDate('due_date', '<', $now->toDateString())
            ->limit(100)
            ->get();

        $renewalsDue = TenantSubscription::query()
            ->with('tenant')
            ->where('status', 'active')
            ->whereNotNull('next_renewal_at')
            ->whereBetween('next_renewal_at', [$now, $now->copy()->addDays(7)])
            ->limit(100)
            ->get();

        $notified = 0;
        if (! $dryRun) {
            foreach ($overdueInvoices as $inv) {
                $inv->update(['status' => 'Overdue']);
                $owner = User::query()->where('tenant_id', $inv->tenant_id)->where('is_active', true)->whereHas('companyRole', fn ($q) => $q->where('slug', 'owner'))->first();
                if ($owner) {
                    NotificationDispatcher::dispatchAfterCommit($owner, "Invoice Jatuh Tempo: {$inv->invoice_number}", "Tagihan sebesar IDR ".number_format($inv->outstanding_balance)." telah melewati jatuh tempo.", 'billing', '/app/billing-portal', ['priority' => 'important', 'event_type' => 'billing.invoice_overdue', 'dedup_key' => "inv:overdue:{$inv->id}"]);
                    $notified++;
                }
            }
        }

        $this->info("Billing evaluation complete: overdue={$overdueInvoices->count()}, renewals_7d={$renewalsDue->count()}, notified={$notified}, dry_run=".($dryRun ? 'yes' : 'no'));

        return self::SUCCESS;
    }
}
