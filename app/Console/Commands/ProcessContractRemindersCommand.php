<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\ContractCompatibilityService;
use App\Services\ContractReminderService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Shared-hosting compatible, multi-process idempotent scheduler command for Phase 7M
 * Employee Contract, Training & Probation Smart Alert Engine.
 * Supports --at="YYYY-MM-DD HH:MM" deterministic clock (without mutating system clock),
 * --tenant=<id>, --dry-run (zero persistent writes), and bounded --limit=<n> batch size.
 */
class ProcessContractRemindersCommand extends Command
{
    protected $signature = 'aerohr:contracts:process-reminders
        {--at= : Controlled timestamp (ISO-8601 or YYYY-MM-DD HH:MM) for deterministic verification}
        {--tenant= : Optional single positive tenant ID to process}
        {--limit=500 : Bounded batch limit per tenant (1..2000)}
        {--dry-run : Evaluate due reminders without persisting deliveries or notifications}';

    protected $description = 'Process due employee contract expiration, legacy contract expiry, training/probation evaluation, and renewal follow-up alerts idempotently.';

    public function handle(ContractReminderService $reminderService): int
    {
        if (! ContractCompatibilityService::hasPhase7MSchema()) {
            $this->error('Skema Phase 7M belum dimigrasikan pada database ini.');

            return self::FAILURE;
        }

        $clock = null;
        $atOpt = $this->option('at');
        if ($atOpt !== null && $atOpt !== '') {
            try {
                $clock = Carbon::parse((string) $atOpt);
            } catch (\Throwable) {
                $this->error('Opsi --at tidak valid. Gunakan format tanggal ISO-8601 atau YYYY-MM-DD HH:MM.');

                return self::FAILURE;
            }
        }

        $tenantOpt = $this->option('tenant');
        if ($tenantOpt !== null && $tenantOpt !== '') {
            if (! ctype_digit((string) $tenantOpt) || (int) $tenantOpt <= 0) {
                $this->error('Opsi --tenant harus berupa ID perusahaan numerik positif.');

                return self::FAILURE;
            }
        }

        $limitOpt = $this->option('limit');
        if (! ctype_digit((string) $limitOpt) || (int) $limitOpt < 1 || (int) $limitOpt > 2000) {
            $this->error('Opsi --limit harus berada antara 1 sampai 2000.');

            return self::FAILURE;
        }
        $batchLimit = (int) $limitOpt;

        $dryRun = (bool) $this->option('dry-run');

        $query = Tenant::query()->where('is_active', true);
        if ($tenantOpt !== null && $tenantOpt !== '') {
            $query->where('id', (int) $tenantOpt);
        }

        $tenantIds = $query->pluck('id');
        $totalEvaluated = 0;
        $totalSent = 0;
        $totalDup = 0;
        $totalErrors = 0;

        foreach ($tenantIds as $tid) {
            try {
                $res = $reminderService->processTenant((int) $tid, $clock, 'scheduler', $dryRun, $batchLimit);
                $totalEvaluated += $res['evaluated'];
                $totalSent += $res['sent'];
                $totalDup += $res['skipped_duplicate'];
            } catch (\Throwable) {
                $totalErrors++;
                $this->warn('Gagal memproses pengingat kontrak untuk tenant #' . (int) $tid . ' (kontensi atau error sementara).');
            }
        }

        $this->info(sprintf(
            'Contract reminders processed: tenants=%d evaluated=%d sent=%d skipped_duplicate=%d errors=%d dry_run=%s',
            $tenantIds->count(),
            $totalEvaluated,
            $totalSent,
            $totalDup,
            $totalErrors,
            $dryRun ? 'true' : 'false'
        ));

        return $totalErrors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
