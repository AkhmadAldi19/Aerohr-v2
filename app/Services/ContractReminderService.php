<?php

namespace App\Services;

use App\Models\ContractEvaluation;
use App\Models\ContractReminderDelivery;
use App\Models\ContractReminderSetting;
use App\Models\ContractRenewalRequest;
use App\Models\EmployeeContract;
use App\Models\EmployeeLifecyclePeriod;
use App\Models\Tenant;
use App\Models\User;
use App\Support\AccessScope;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ContractReminderService
{
    public const MAX_OFFSETS_PER_CATEGORY = 12;

    /** @var list<string> */
    public const ALLOWED_RECIPIENT_ROLES = ['owner', 'hr_manager', 'hr_staff', 'manager', 'reviewer'];

    /**
     * Optional test-only failure injection hooks (null in normal runtime).
     *
     * @var (callable(string, int): void)|null
     */
    public static $testFailureHook = null;

    /**
     * Optional test-only email transport override (null uses Laravel Mailer).
     *
     * @var (callable(User, string, string): void)|null
     */
    public static $testEmailSender = null;

    public function getOrDefaultSetting(int $tenantId): ContractReminderSetting
    {
        $existing = ContractReminderSetting::forTenant($tenantId)->first();
        if ($existing) {
            return $existing;
        }

        // Unsaved default instance on GET so ordinary dashboard reads NEVER write to DB.
        return new ContractReminderSetting([
            'tenant_id' => $tenantId,
            'is_enabled' => true,
            'contract_offsets' => ContractReminderSetting::DEFAULT_CONTRACT_OFFSETS,
            'training_offsets' => ContractReminderSetting::DEFAULT_TRAINING_OFFSETS,
            'probation_offsets' => ContractReminderSetting::DEFAULT_PROBATION_OFFSETS,
            'catch_up_window_days' => 7,
            'recipient_roles' => ['hr_manager', 'hr_staff', 'manager'],
            'notify_employee' => false,
            'email_enabled' => false,
            'timezone' => 'Asia/Jakarta',
            'default_evaluation_criteria' => ContractReminderSetting::DEFAULT_EVALUATION_CRITERIA,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSetting(User $actor, array $data): ContractReminderSetting
    {
        $contractOffsets = $this->parseOffsets($data['contract_offsets'] ?? ContractReminderSetting::DEFAULT_CONTRACT_OFFSETS, 'contract_offsets');
        $trainingOffsets = $this->parseOffsets($data['training_offsets'] ?? ContractReminderSetting::DEFAULT_TRAINING_OFFSETS, 'training_offsets');
        $probationOffsets = $this->parseOffsets($data['probation_offsets'] ?? ContractReminderSetting::DEFAULT_PROBATION_OFFSETS, 'probation_offsets');

        $tz = trim((string) ($data['timezone'] ?? 'Asia/Jakarta'));
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            throw ValidationException::withMessages(['timezone' => 'Zona waktu perusahaan tidak valid.']);
        }

        $catchUpRaw = $data['catch_up_window_days'] ?? 7;
        if (! is_numeric($catchUpRaw) || (int) $catchUpRaw < 0 || (int) $catchUpRaw > 30 || (string) (int) $catchUpRaw !== trim((string) $catchUpRaw)) {
            throw ValidationException::withMessages(['catch_up_window_days' => 'Batas catch-up pengingat harus angka bulat antara 0 hingga 30 hari.']);
        }
        $catchUp = (int) $catchUpRaw;

        $rawRoles = $data['recipient_roles'] ?? ['hr_manager', 'hr_staff', 'manager'];
        if (! is_array($rawRoles)) {
            throw ValidationException::withMessages(['recipient_roles' => 'Daftar peran penerima tidak valid.']);
        }
        $roles = [];
        foreach ($rawRoles as $r) {
            $slug = trim((string) $r);
            if (! in_array($slug, self::ALLOWED_RECIPIENT_ROLES, true)) {
                throw ValidationException::withMessages(['recipient_roles' => "Peran penerima '{$slug}' tidak diizinkan."]);
            }
            $roles[] = $slug;
        }
        $roles = array_values(array_unique($roles));
        if ($roles === [] && empty($data['notify_employee'])) {
            throw ValidationException::withMessages(['recipient_roles' => 'Pilih minimal satu peran penerima pengingat yang valid.']);
        }

        $criteria = $data['default_evaluation_criteria'] ?? ContractReminderSetting::DEFAULT_EVALUATION_CRITERIA;
        if (is_array($criteria) && $criteria !== []) {
            $sum = array_sum(array_map(fn ($c) => (float) ($c['weight'] ?? 0), $criteria));
            if (abs($sum - 100.0) > 0.05) {
                throw ValidationException::withMessages(['default_evaluation_criteria' => 'Total bobot kriteria default wajib 100%.']);
            }
        }

        $setting = ContractReminderSetting::forTenant((int) $actor->tenant_id)->first();
        $attrs = [
            'tenant_id' => $actor->tenant_id,
            'is_enabled' => (bool) ($data['is_enabled'] ?? true),
            'contract_offsets' => $contractOffsets,
            'training_offsets' => $trainingOffsets,
            'probation_offsets' => $probationOffsets,
            'catch_up_window_days' => $catchUp,
            'recipient_roles' => $roles,
            'notify_employee' => (bool) ($data['notify_employee'] ?? false),
            'email_enabled' => (bool) ($data['email_enabled'] ?? false),
            'timezone' => $tz,
            'default_evaluation_criteria' => $criteria,
            'updated_by' => $actor->id,
        ];

        if ($setting) {
            $setting->update($attrs);
            $setting = $setting->fresh();
        } else {
            $setting = ContractReminderSetting::create($attrs);
        }

        app(ContractLifecycleService::class)->recordAudit($actor, 'reminder_settings.updated', 'contract_reminder_setting', $setting->id, 'Tenant #' . $actor->tenant_id, [
            'is_enabled' => $setting->is_enabled,
            'contract_offsets' => $setting->contract_offsets,
            'training_offsets' => $setting->training_offsets,
            'probation_offsets' => $setting->probation_offsets,
            'catch_up_window_days' => $setting->catch_up_window_days,
            'recipient_roles' => $setting->recipient_roles,
            'notify_employee' => $setting->notify_employee,
            'timezone' => $setting->timezone,
        ]);

        return $setting;
    }

    /**
     * Process due reminders for a single active tenant using company timezone date-only math,
     * due-date window SQL pre-filtering, stable ID chunking (PM-D03 starvation-safe),
     * atomic delivery+notification persistence, and post-commit optional email.
     *
     * Exact `--limit` semantics:
     * - `$batchLimit` bounds the maximum number of NEW due reminder deliveries (or dry-run eligible
     *   deliveries) processed per tenant in a single invocation (1..2000).
     * - Already-delivered `(dedup_hash)` pairs are skipped as `skipped_duplicate` and NEVER consume
     *   the delivery budget, preventing starvation across repeated runs.
     * - Candidate queries are pre-filtered to each category's active due date window
     *   `[today - catchUpWindow, today + maxOffset]` and scanned in deterministic `chunkById(200)`
     *   batches (bounded scan cap = 5000 rows/category) outside write transactions.
     *
     * @return array{tenant_id: int, evaluated: int, sent: int, skipped_duplicate: int, skipped_disabled: bool, email_failed: int, batch_limit_reached: bool}
     */
    public function processTenant(
        int $tenantId,
        ?Carbon $clock = null,
        string $triggeredBy = 'scheduler',
        bool $dryRun = false,
        int $batchLimit = 500
    ): array {
        $stats = [
            'tenant_id' => $tenantId,
            'evaluated' => 0,
            'sent' => 0,
            'skipped_duplicate' => 0,
            'skipped_disabled' => false,
            'email_failed' => 0,
            'batch_limit_reached' => false,
        ];
        $batchLimit = max(1, min(2000, $batchLimit));
        $maxScanPerCategory = 5000;

        $tenant = Tenant::query()->find($tenantId);
        if (! $tenant || ! $tenant->is_active) {
            $stats['skipped_disabled'] = true;

            return $stats;
        }

        TenantContext::runAs($tenantId, function () use ($tenantId, $clock, $triggeredBy, $dryRun, $batchLimit, $maxScanPerCategory, &$stats): void {
            $setting = $this->getOrDefaultSetting($tenantId);
            if (! $setting->is_enabled) {
                $stats['skipped_disabled'] = true;

                return;
            }

            $tz = $setting->timezone ?: 'Asia/Jakarta';
            $today = ($clock ? $clock->copy()->timezone($tz) : now($tz))->startOfDay();
            $catchUp = max(0, (int) $setting->catch_up_window_days);
            $budgetRemaining = $batchLimit;

            $contractOffsets = $setting->resolvedContractOffsets();
            $maxContractOffset = $contractOffsets !== [] ? max($contractOffsets) : 0;
            $contractWinStart = $today->copy()->subDays($catchUp)->toDateString();
            $contractWinEnd = $today->copy()->addDays($maxContractOffset)->toDateString();

            // 1. Active Contracts within due date window (stable ID chunking, starvation-safe)
            $scanned = 0;
            EmployeeContract::forTenant($tenantId)
                ->with(['employee.manager', 'reviewer'])
                ->where('status', EmployeeContract::STATUS_ACTIVE)
                ->whereNotNull('end_date')
                ->whereDate('end_date', '>=', $contractWinStart)
                ->whereDate('end_date', '<=', $contractWinEnd)
                ->chunkById(200, function (Collection $contracts) use ($tenantId, $setting, $tz, $today, $catchUp, $contractOffsets, $triggeredBy, $dryRun, $maxScanPerCategory, &$scanned, &$budgetRemaining, &$stats): bool {
                    foreach ($contracts as $contract) {
                        if ($budgetRemaining <= 0 || $scanned >= $maxScanPerCategory) {
                            if ($budgetRemaining <= 0) {
                                $stats['batch_limit_reached'] = true;
                            }

                            return false;
                        }
                        $scanned++;
                        if (! $contract->employee || ! $contract->employee->is_active || $contract->employee->account_type !== 'company') {
                            continue;
                        }
                        $effectiveDate = Carbon::createFromFormat('Y-m-d', $contract->end_date->format('Y-m-d'), $tz)->startOfDay();
                        $daysLeft = (int) $today->diffInDays($effectiveDate, false);

                        foreach ($contractOffsets as $offset) {
                            if ($budgetRemaining <= 0) {
                                $stats['batch_limit_reached'] = true;

                                return false;
                            }
                            if (! $this->isOffsetDueWithinCatchUp($daysLeft, $offset, $catchUp)) {
                                continue;
                            }
                            $stats['evaluated']++;
                            $recipients = $this->resolveRecipients($tenantId, $setting, $contract->employee, $contract->reviewer, null, true);
                            $priority = $offset <= 7 ? 'urgent' : ($offset <= 30 ? 'important' : 'normal');
                            $title = $daysLeft < 0
                                ? "Kontrak Lewat Masa Berlaku: {$contract->employee->name}"
                                : ($offset === 0
                                    ? "Kontrak Berakhir Hari Ini: {$contract->employee->name}"
                                    : "Pengingat Kontrak H-{$offset}: {$contract->employee->name}");
                            $statusText = $daysLeft < 0
                                ? ('telah melewati tanggal berakhir ' . abs($daysLeft) . ' hari lalu')
                                : ($daysLeft === 0 ? 'berakhir hari ini' : "berakhir dalam {$daysLeft} hari");
                            $msg = "Perjanjian kerja {$contract->contract_number} atas nama {$contract->employee->name} ({$effectiveDate->format('d M Y')}) {$statusText}. Silakan tinjau evaluasi dan keputusan kontrak.";
                            $url = route('app.contracts.show', $contract, false);
                            $empCopy = $this->buildEmployeeExpiryCopy($contract->contract_number, $effectiveDate->format('d M Y'), $daysLeft);

                            $this->deliverIdempotent($tenantId, 'contract_expiry', 'employee_contract', $contract->id, $contract->employee->id, $effectiveDate->toDateString(), $offset, $recipients, $title, $msg, $url, $priority, $setting->email_enabled, $triggeredBy, $dryRun, $stats, $budgetRemaining, $empCopy['title'], $empCopy['message']);
                        }
                    }

                    return $budgetRemaining > 0 && $scanned < $maxScanPerCategory;
                });

            // 1B. Legacy Compatibility (PM-D01): Active company employees with NO authoritative Phase 7M contract
            // (draft/under_review/future-approved/cancelled replacements do NOT suppress legacy reminders!)
            if ($budgetRemaining > 0) {
                $usersWithAuthoritative = ContractCompatibilityService::userIdsWithAuthoritativeContracts($tenantId);
                $scannedLegacy = 0;
                $legacyQuery = User::query()
                    ->with('manager')
                    ->where('tenant_id', $tenantId)
                    ->where('account_type', 'company')
                    ->where('is_active', true)
                    ->whereNotNull('contract_end_date')
                    ->whereDate('contract_end_date', '>=', $contractWinStart)
                    ->whereDate('contract_end_date', '<=', $contractWinEnd);
                if ($usersWithAuthoritative->isNotEmpty()) {
                    $legacyQuery->whereNotIn('id', $usersWithAuthoritative);
                }

                $legacyQuery->chunkById(200, function (Collection $legacyEmps) use ($tenantId, $setting, $tz, $today, $catchUp, $contractOffsets, $triggeredBy, $dryRun, $maxScanPerCategory, &$scannedLegacy, &$budgetRemaining, &$stats): bool {
                    foreach ($legacyEmps as $legacyEmp) {
                        if ($budgetRemaining <= 0 || $scannedLegacy >= $maxScanPerCategory) {
                            if ($budgetRemaining <= 0) {
                                $stats['batch_limit_reached'] = true;
                            }

                            return false;
                        }
                        $scannedLegacy++;
                        $effectiveDate = Carbon::createFromFormat('Y-m-d', $legacyEmp->contract_end_date->format('Y-m-d'), $tz)->startOfDay();
                        $daysLeft = (int) $today->diffInDays($effectiveDate, false);
                        foreach ($contractOffsets as $offset) {
                            if ($budgetRemaining <= 0) {
                                $stats['batch_limit_reached'] = true;

                                return false;
                            }
                            if (! $this->isOffsetDueWithinCatchUp($daysLeft, $offset, $catchUp)) {
                                continue;
                            }
                            $stats['evaluated']++;
                            $recipients = $this->resolveRecipients($tenantId, $setting, $legacyEmp, null, null, true);
                            $priority = $offset <= 7 ? 'urgent' : ($offset <= 30 ? 'important' : 'normal');
                            $typeLabel = $legacyEmp->contract_type ?: 'Kontrak Legacy';
                            $title = $daysLeft < 0
                                ? "Kontrak Legacy Lewat Batas: {$legacyEmp->name}"
                                : "Pengingat Kontrak Legacy H-{$offset}: {$legacyEmp->name}";
                            $msg = "Data kontrak legacy ({$typeLabel}) atas nama {$legacyEmp->name} berakhir pada {$effectiveDate->format('d M Y')} (memerlukan rekonsiliasi & keputusan HR).";
                            $url = route('app.contracts.create', ['user_id' => $legacyEmp->id], false);
                            $empCopy = $this->buildEmployeeExpiryCopy($typeLabel, $effectiveDate->format('d M Y'), $daysLeft);

                            $this->deliverIdempotent($tenantId, 'contract_expiry_legacy', 'user_legacy_contract', $legacyEmp->id, $legacyEmp->id, $effectiveDate->toDateString(), $offset, $recipients, $title, $msg, $url, $priority, $setting->email_enabled, $triggeredBy, $dryRun, $stats, $budgetRemaining, $empCopy['title'], $empCopy['message']);
                        }
                    }

                    return $budgetRemaining > 0 && $scannedLegacy < $maxScanPerCategory;
                });
            }

            // 2. Active Training & Probation Lifecycle Periods within due window (completed/closed & finalized-evaluation suppressed)
            if ($budgetRemaining > 0) {
                $completedEvalPeriodIds = ContractEvaluation::forTenant($tenantId)
                    ->where('status', ContractEvaluation::STATUS_FINALIZED)
                    ->whereNotNull('lifecycle_period_id')
                    ->pluck('lifecycle_period_id')
                    ->unique();

                $trainOffsets = $setting->resolvedTrainingOffsets();
                $probOffsets = $setting->resolvedProbationOffsets();
                $maxPeriodOffset = max(array_merge([0], $trainOffsets, $probOffsets));
                $periodWinStart = $today->copy()->subDays($catchUp)->toDateString();
                $periodWinEnd = $today->copy()->addDays($maxPeriodOffset)->toDateString();
                $scannedPeriods = 0;

                EmployeeLifecyclePeriod::forTenant($tenantId)
                    ->with(['employee.manager', 'hrReviewer', 'manager'])
                    ->whereIn('status', [
                        EmployeeLifecyclePeriod::STATUS_IN_PROGRESS,
                        EmployeeLifecyclePeriod::STATUS_REVIEW_REQUIRED,
                        EmployeeLifecyclePeriod::STATUS_ADDITIONAL_EVAL,
                    ])
                    ->when($completedEvalPeriodIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $completedEvalPeriodIds))
                    ->where(function ($q) use ($periodWinStart, $periodWinEnd): void {
                        $q->where(function ($q1) use ($periodWinStart, $periodWinEnd): void {
                            $q1->whereNotNull('review_deadline')
                                ->whereDate('review_deadline', '>=', $periodWinStart)
                                ->whereDate('review_deadline', '<=', $periodWinEnd);
                        })->orWhere(function ($q2) use ($periodWinStart, $periodWinEnd): void {
                            $q2->whereNull('review_deadline')
                                ->whereNotNull('planned_end_date')
                                ->whereDate('planned_end_date', '>=', $periodWinStart)
                                ->whereDate('planned_end_date', '<=', $periodWinEnd);
                        });
                    })
                    ->chunkById(200, function (Collection $periods) use ($tenantId, $setting, $tz, $today, $catchUp, $trainOffsets, $probOffsets, $triggeredBy, $dryRun, $maxScanPerCategory, &$scannedPeriods, &$budgetRemaining, &$stats): bool {
                        foreach ($periods as $period) {
                            if ($budgetRemaining <= 0 || $scannedPeriods >= $maxScanPerCategory) {
                                if ($budgetRemaining <= 0) {
                                    $stats['batch_limit_reached'] = true;
                                }

                                return false;
                            }
                            $scannedPeriods++;
                            if (! $period->employee || ! $period->employee->is_active || $period->employee->account_type !== 'company') {
                                continue;
                            }
                            $targetDate = $period->review_deadline ?? $period->planned_end_date;
                            if (! $targetDate) {
                                continue;
                            }
                            $effectiveDate = Carbon::createFromFormat('Y-m-d', $targetDate->format('Y-m-d'), $tz)->startOfDay();
                            $daysLeft = (int) $today->diffInDays($effectiveDate, false);
                            $offsets = $period->period_type === EmployeeLifecyclePeriod::TYPE_TRAINING ? $trainOffsets : $probOffsets;
                            $eventType = $period->period_type === EmployeeLifecyclePeriod::TYPE_TRAINING ? 'training_review' : 'probation_review';

                            foreach ($offsets as $offset) {
                                if ($budgetRemaining <= 0) {
                                    $stats['batch_limit_reached'] = true;

                                    return false;
                                }
                                if (! $this->isOffsetDueWithinCatchUp($daysLeft, $offset, $catchUp)) {
                                    continue;
                                }
                                $stats['evaluated']++;
                                // Internal HR/manager training & probation review alert: NEVER deliver to the evaluated employee (RC-D02)
                                $recipients = $this->resolveRecipients($tenantId, $setting, $period->employee, $period->hrReviewer, $period->manager, false);
                                $label = $period->period_type === 'training' ? 'Training' : 'Probation';
                                $priority = $offset <= 3 ? 'urgent' : 'important';
                                $title = "Evaluasi {$label} H-{$offset}: {$period->employee->name}";
                                $msg = "Periode {$label} \"{$period->title}\" atas nama {$period->employee->name} memiliki batas evaluasi {$effectiveDate->format('d M Y')} (sisa {$daysLeft} hari).";
                                $url = route('app.contracts.lifecycle', ['type' => $period->period_type], false);

                                $this->deliverIdempotent($tenantId, $eventType, 'employee_lifecycle_period', $period->id, $period->employee->id, $effectiveDate->toDateString(), $offset, $recipients, $title, $msg, $url, $priority, $setting->email_enabled, $triggeredBy, $dryRun, $stats, $budgetRemaining);
                            }
                        }

                        return $budgetRemaining > 0 && $scannedPeriods < $maxScanPerCategory;
                    });
            }

            // 3. Deferred Renewal Follow-Ups within due window
            if ($budgetRemaining > 0) {
                $deferWinStart = $today->copy()->subDays($catchUp)->toDateString();
                $deferWinEnd = $today->toDateString();
                $scannedDeferred = 0;

                ContractRenewalRequest::forTenant($tenantId)
                    ->with(['employee.manager', 'contract', 'requester'])
                    ->where('status', ContractRenewalRequest::STATUS_DEFERRED)
                    ->whereNotNull('follow_up_date')
                    ->whereDate('follow_up_date', '>=', $deferWinStart)
                    ->whereDate('follow_up_date', '<=', $deferWinEnd)
                    ->chunkById(200, function (Collection $deferred) use ($tenantId, $setting, $tz, $today, $catchUp, $triggeredBy, $dryRun, $maxScanPerCategory, &$scannedDeferred, &$budgetRemaining, &$stats): bool {
                        foreach ($deferred as $req) {
                            if ($budgetRemaining <= 0 || $scannedDeferred >= $maxScanPerCategory) {
                                if ($budgetRemaining <= 0) {
                                    $stats['batch_limit_reached'] = true;
                                }

                                return false;
                            }
                            $scannedDeferred++;
                            if (! $req->employee || ! $req->employee->is_active || ! $req->contract) {
                                continue;
                            }
                            $effectiveDate = Carbon::createFromFormat('Y-m-d', $req->follow_up_date->format('Y-m-d'), $tz)->startOfDay();
                            $daysLeft = (int) $today->diffInDays($effectiveDate, false);
                            if (! $this->isOffsetDueWithinCatchUp($daysLeft, 0, $catchUp)) {
                                continue;
                            }
                            $stats['evaluated']++;
                            // Internal deferred renewal follow-up: NEVER deliver to the employee under review (RC-D02)
                            $recipients = $this->resolveRecipients($tenantId, $setting, $req->employee, $req->requester, null, false);
                            $title = "Follow-Up Keputusan Kontrak: {$req->employee->name}";
                            $msg = "Tindak lanjut keputusan kontrak {$req->contract->contract_number} jatuh tempo pada {$effectiveDate->format('d M Y')}.";
                            $url = route('app.contracts.renewals', [], false);

                            $this->deliverIdempotent($tenantId, 'renewal_followup', 'contract_renewal_request', $req->id, $req->employee->id, $effectiveDate->toDateString(), 0, $recipients, $title, $msg, $url, 'important', $setting->email_enabled, $triggeredBy, $dryRun, $stats, $budgetRemaining);
                        }

                        return $budgetRemaining > 0 && $scannedDeferred < $maxScanPerCategory;
                    });
            }
        });

        return $stats;
    }

    /**
     * Explicit bounded missed-reminder catch-up policy (H.10):
     * - Trigger when today matches offset exactly (daysLeft == offset)
     * - OR when an offset was missed while scheduler was down within catchUpWindowDays
     *   (0 < (offset - daysLeft) <= catchUpWindowDays) AND event is not older than -catchUpWindowDays
     *   (prevents uncontrolled flood of stale historical alerts).
     */
    public function isOffsetDueWithinCatchUp(int $daysLeft, int $offset, int $catchUpWindowDays): bool
    {
        if ($daysLeft === $offset) {
            return true;
        }

        if ($catchUpWindowDays <= 0) {
            return false;
        }

        $missedByDays = $offset - $daysLeft;

        return $missedByDays > 0 && $missedByDays <= $catchUpWindowDays && $daysLeft >= -$catchUpWindowDays;
    }

    /**
     * Atomic reminder persistence (H.08):
     * Inside ONE SQLite BEGIN IMMEDIATE transaction:
     *   1. Insert unique deduplication record in `contract_reminder_deliveries`.
     *   2. Create in-app `AppNotification` via `NotificationDispatcher::dispatchAfterCommit(..., dispatch_email_job=false)`.
     *   3. Link `app_notification_id` on `contract_reminder_deliveries`.
     * Any exception before commit rolls back BOTH records so neither orphan deliveries nor orphan notifications can exist.
     * Optional SMTP/email runs strictly AFTER commit (never holding SQLite locks during network calls).
     *
     * @param  Collection<int, User>  $recipients
     * @param  array{tenant_id: int, evaluated: int, sent: int, skipped_duplicate: int, skipped_disabled: bool, email_failed: int}  $stats
     */
    private function deliverIdempotent(
        int $tenantId,
        string $eventType,
        string $subjectType,
        int $subjectId,
        int $employeeId,
        string $effectiveDate,
        int $offsetDays,
        Collection $recipients,
        string $title,
        string $message,
        string $actionUrl,
        string $priority,
        bool $emailEnabled,
        string $triggeredBy,
        bool $dryRun,
        array &$stats,
        int &$budgetRemaining,
        ?string $employeeTitle = null,
        ?string $employeeMessage = null
    ): void {
        $lifecycle = app(ContractLifecycleService::class);

        foreach ($recipients as $recipient) {
            if ($budgetRemaining <= 0) {
                $stats['batch_limit_reached'] = true;
                break;
            }
            if (! $recipient->is_active || $recipient->account_type !== 'company' || (int) $recipient->tenant_id !== $tenantId) {
                continue;
            }

            $dedupHash = hash('sha256', implode('|', [
                $tenantId,
                $eventType,
                $subjectType,
                $subjectId,
                $effectiveDate,
                $offsetDays,
                $recipient->id,
            ]));

            if (ContractReminderDelivery::forTenant($tenantId)->where('dedup_hash', $dedupHash)->exists()) {
                $stats['skipped_duplicate']++;
                continue;
            }

            if ($dryRun) {
                $stats['sent']++;
                $budgetRemaining--;
                continue;
            }

            // Permission-aware destination URL & employee-safe copy (RC-D02):
            $isSelfRecipient = (int) $recipient->id === $employeeId;
            $recipientUrl = $isSelfRecipient
                ? route('profile.show', [], false)
                : $actionUrl;
            $recipientTitle = ($isSelfRecipient && $employeeTitle !== null) ? $employeeTitle : $title;
            $recipientMessage = ($isSelfRecipient && $employeeMessage !== null) ? $employeeMessage : $message;

            $delivery = null;
            try {
                $delivery = $lifecycle->runSqliteSafeWrite(function () use (
                    $tenantId,
                    $dedupHash,
                    $eventType,
                    $subjectType,
                    $subjectId,
                    $effectiveDate,
                    $offsetDays,
                    $recipient,
                    $recipientTitle,
                    $recipientMessage,
                    $recipientUrl,
                    $priority,
                    $emailEnabled,
                    $triggeredBy
                ): ?ContractReminderDelivery {
                    $row = ContractReminderDelivery::create([
                        'tenant_id' => $tenantId,
                        'dedup_hash' => $dedupHash,
                        'event_type' => $eventType,
                        'subject_type' => $subjectType,
                        'subject_id' => $subjectId,
                        'effective_date' => $effectiveDate,
                        'offset_days' => $offsetDays,
                        'recipient_user_id' => $recipient->id,
                        'channel' => $emailEnabled ? 'in_app+email' : 'in_app',
                        'status' => 'pending_commit',
                        'triggered_by' => $triggeredBy,
                        'sent_at' => now(),
                    ]);

                    if (is_callable(self::$testFailureHook)) {
                        (self::$testFailureHook)('after_delivery_insert', $recipient->id);
                    }

                    $notif = NotificationDispatcher::dispatchAfterCommit(
                        $recipient,
                        $recipientTitle,
                        $recipientMessage,
                        'contract_lifecycle',
                        $recipientUrl,
                        [
                            'priority' => $priority,
                            'event_type' => 'contract.' . $eventType,
                            'subject_type' => $subjectType,
                            'subject_id' => $subjectId,
                            'dedup_key' => 'ctr_' . substr($dedupHash, 0, 48),
                            'dispatch_email_job' => false,
                        ]
                    );

                    if (! $notif) {
                        throw new \RuntimeException('In-app notification persistence returned null.');
                    }

                    if (is_callable(self::$testFailureHook)) {
                        (self::$testFailureHook)('after_notification_insert', $recipient->id);
                    }

                    $row->update([
                        'app_notification_id' => $notif->id,
                        'status' => 'sent',
                    ]);

                    return $row->fresh();
                });
            } catch (QueryException $e) {
                $msg = strtolower($e->getMessage());
                if (str_contains($msg, 'unique') || str_contains($msg, 'duplicate')) {
                    $stats['skipped_duplicate']++;
                    continue;
                }
                throw $e;
            }

            if (! $delivery) {
                continue;
            }

            $stats['sent']++;
            $budgetRemaining--;

            // Optional email dispatch strictly AFTER SQLite transaction commits (never holds DB lock during SMTP!)
            // External email delivery is best-effort at-most-once per dedup record; SMTP errors NEVER roll back in-app notification.
            if ($emailEnabled && ! empty($recipient->email)) {
                try {
                    if (is_callable(self::$testEmailSender)) {
                        (self::$testEmailSender)($recipient, $recipientTitle, $recipientMessage);
                    } else {
                        Mail::raw($recipientMessage, static function ($mail) use ($recipient, $recipientTitle): void {
                            $mail->to($recipient->email, $recipient->name)->subject('[AEROHR] ' . $recipientTitle);
                        });
                    }
                } catch (\Throwable) {
                    $stats['email_failed']++;
                    try {
                        $delivery->update(['status' => 'sent_email_failed']);
                    } catch (\Throwable) {
                    }
                }
            }
        }
    }

    /**
     * Build safe, employee-facing Indonesian contract expiry notification copy (RC-D02).
     * Never exposes internal HR evaluations, renewal recommendations, or implies auto-termination.
     *
     * @return array{title: string, message: string}
     */
    private function buildEmployeeExpiryCopy(string $contractRef, string $formattedEndDate, int $daysLeft): array
    {
        if ($daysLeft === 0) {
            return [
                'title' => 'Kontrak Berakhir Hari Ini',
                'message' => "Kontrak kerja Anda ({$contractRef}) berakhir pada hari ini ({$formattedEndDate}). Silakan periksa informasi kontrak Anda pada profil karyawan dan hubungi tim HR bila diperlukan.",
            ];
        }

        if ($daysLeft < 0) {
            return [
                'title' => 'Pengingat Masa Berlaku Kontrak',
                'message' => "Masa berlaku kontrak kerja Anda ({$contractRef}) telah melewati tanggal {$formattedEndDate}. Akun Anda tetap aktif; silakan periksa informasi kontrak Anda pada profil karyawan.",
            ];
        }

        return [
            'title' => 'Pengingat Masa Berlaku Kontrak',
            'message' => "Kontrak kerja Anda ({$contractRef}) akan berakhir dalam {$daysLeft} hari ({$formattedEndDate}). Silakan periksa informasi kontrak Anda pada profil karyawan.",
        ];
    }

    /**
     * Strict tenant + AccessScope + purpose-aware recipient resolver (H.07 / RC-D02).
     * Never notifies superadmin, applicant, inactive users, other-tenant users, or unrelated managers.
     * Explicitly excludes the target employee from HR/manager/requester role resolution so internal
     * confidential alerts (deferred renewal follow-up, internal training/probation review) never leak
     * via incidental role overlap; employee self-delivery is permitted ONLY when `$allowEmployee` is true
     * AND `$setting->notify_employee` is enabled.
     *
     * @return Collection<int, User>
     */
    public function resolveRecipients(
        int $tenantId,
        ContractReminderSetting $setting,
        User $employee,
        ?User $reviewer = null,
        ?User $manager = null,
        bool $allowEmployee = true
    ): Collection {
        $roles = is_array($setting->recipient_roles) ? $setting->recipient_roles : ['hr_manager', 'hr_staff', 'manager'];
        $users = collect();

        $companyRoleSlugs = array_values(array_intersect($roles, ['owner', 'hr_manager', 'hr_staff']));
        if ($companyRoleSlugs !== []) {
            $roleUsers = User::query()
                ->with('companyRole')
                ->where('tenant_id', $tenantId)
                ->where('account_type', 'company')
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->whereHas('companyRole', fn ($q) => $q->whereIn('slug', $companyRoleSlugs))
                ->get()
                ->filter(fn (User $candidate): bool => AccessScope::canAccessUser($candidate, $employee));
            $users = $users->merge($roleUsers);
        }

        if (in_array('manager', $roles, true)) {
            $mgr = $manager ?? $employee->manager;
            if (
                $mgr
                && $mgr->is_active
                && $mgr->account_type === 'company'
                && (int) $mgr->tenant_id === $tenantId
                && (int) $mgr->id !== (int) $employee->id
            ) {
                $users->push($mgr);
            }
        }

        if (in_array('reviewer', $roles, true) && $reviewer) {
            if (
                $reviewer->is_active
                && $reviewer->account_type === 'company'
                && (int) $reviewer->tenant_id === $tenantId
                && (int) $reviewer->id !== (int) $employee->id
            ) {
                $users->push($reviewer);
            }
        }

        if ($allowEmployee && $setting->notify_employee && $employee->is_active && $employee->account_type === 'company' && (int) $employee->tenant_id === $tenantId) {
            $users->push($employee);
        }

        return $users->unique('id')->values();
    }

    /**
     * Strictly validate reminder offsets: integer 0..365, non-empty, no negatives, no duplicates, bounded max 12 items.
     *
     * @return list<int>
     */
    private function parseOffsets(mixed $raw, string $field): array
    {
        $arr = is_string($raw)
            ? array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== ''))
            : (is_array($raw) ? array_values($raw) : []);

        if ($arr === []) {
            throw ValidationException::withMessages([$field => 'Minimal satu offset hari pengingat diperlukan.']);
        }
        if (count($arr) > self::MAX_OFFSETS_PER_CATEGORY) {
            throw ValidationException::withMessages([$field => 'Jumlah offset pengingat maksimal ' . self::MAX_OFFSETS_PER_CATEGORY . ' nilai.']);
        }

        $ints = [];
        $seen = [];
        foreach ($arr as $v) {
            $str = trim((string) $v);
            if (! preg_match('/^-?\d+$/', $str)) {
                throw ValidationException::withMessages([$field => 'Offset hari pengingat harus berupa angka bulat (0–365).']);
            }
            $n = (int) $str;
            if ($n < 0 || $n > 365) {
                throw ValidationException::withMessages([$field => 'Offset hari pengingat harus antara 0 hingga 365 hari (tidak boleh negatif atau melampaui 365).']);
            }
            if (isset($seen[$n])) {
                throw ValidationException::withMessages([$field => "Offset hari pengingat duplikat ({$n}) tidak diizinkan."]);
            }
            $seen[$n] = true;
            $ints[] = $n;
        }

        rsort($ints);

        return $ints;
    }
}
