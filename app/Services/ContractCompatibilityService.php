<?php

namespace App\Services;

use App\Models\EmployeeContract;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative Contract Source-of-Truth Resolver & Legacy Compatibility Layer (Phase 7M-H H.01/H.02/H.05).
 *
 * Source-of-Truth Policy after Migration 0030:
 * 1. If an employee has an active (or latest non-draft/non-cancelled) record in `employee_contracts`,
 *    `employee_contracts` is the authoritative source of truth.
 * 2. When an `EmployeeContract` transitions to `active`, lightweight legacy summary columns
 *    (`users.contract_type` mapped to PKWT/PKWTT/Magang/Kontrak and `users.contract_end_date`)
 *    are synchronized one-way so all existing HRIS reports, filters, and biodata PDFs stay consistent.
 * 3. For pre-Phase-7M employees who do not yet have any `employee_contracts` record, legacy fields on
 *    `users` remain readable via transitional resolution and eligible for expiry reminders WITHOUT
 *    fabricating missing legal metadata (start dates, signed dates, original contract numbers, or approvals).
 */
class ContractCompatibilityService
{
    /** @var array<string, string> */
    public const AGREEMENT_TO_LEGACY = [
        'fixed_term' => 'PKWT',
        'permanent' => 'PKWTT',
        'internship' => 'Magang',
        'outsourcing' => 'Kontrak',
        'custom' => 'Kontrak',
    ];

    /** @var array<string, string> */
    public const LEGACY_TO_AGREEMENT = [
        'PKWT' => 'fixed_term',
        'PKWTT' => 'permanent',
        'Magang' => 'internship',
        'Kontrak' => 'outsourcing',
    ];

    /**
     * Contract statuses proving an employee has transitioned onto the authoritative Phase 7M
     * contract lifecycle (PM-D01). Non-effective statuses (draft, under_review, unactivated/future
     * approved, cancelled) MUST NEVER suppress an effective legacy agreement on `users`.
     *
     * @var list<string>
     */
    public const EFFECTIVE_LIFECYCLE_STATUSES = [
        EmployeeContract::STATUS_ACTIVE,
        EmployeeContract::STATUS_EXPIRED,
        EmployeeContract::STATUS_SUPERSEDED,
        EmployeeContract::STATUS_TERMINATED,
    ];

    /**
     * Employee IDs in a tenant who already have a genuinely effective or historically activated
     * Phase 7M contract (active, expired, superseded, terminated, or activated_at IS NOT NULL).
     * Employees with only draft/under_review/unactivated-approved/cancelled rows are NOT included,
     * preserving legacy visibility, dashboard counts, and expiration reminders until activation.
     *
     * @return Collection<int, int>
     */
    public static function userIdsWithAuthoritativeContracts(int $tenantId): Collection
    {
        if (! self::hasPhase7MSchema()) {
            return collect();
        }

        return EmployeeContract::forTenant($tenantId)
            ->where(function ($q): void {
                $q->whereIn('status', self::EFFECTIVE_LIFECYCLE_STATUSES)
                    ->orWhereNotNull('activated_at');
            })
            ->distinct()
            ->pluck('user_id');
    }

    public static function hasPhase7MSchema(): bool
    {
        return Schema::hasTable('employee_contracts');
    }

    public static function agreementTypeToLegacyCode(string $agreementType): string
    {
        return self::AGREEMENT_TO_LEGACY[$agreementType] ?? 'Kontrak';
    }

    public static function legacyCodeToAgreementType(?string $legacyCode): string
    {
        if (! $legacyCode) {
            return 'custom';
        }

        return self::LEGACY_TO_AGREEMENT[$legacyCode] ?? (array_key_exists($legacyCode, self::AGREEMENT_TO_LEGACY) ? $legacyCode : 'custom');
    }

    /**
     * Resolve the single consistent current contract representation for an employee across
     * Contract Management, Employee Profile, ESS, Directory, HR Dashboard, and Reports.
     *
     * @return array{
     *   source: string,
     *   contract: EmployeeContract|null,
     *   agreement_type: string|null,
     *   legacy_code: string|null,
     *   agreement_label: string,
     *   start_date: string|null,
     *   end_date: string|null,
     *   days_remaining: int|null,
     *   status: string,
     *   requires_hr_confirmation: bool,
     *   metadata_incomplete: bool,
     *   is_missing_contract_info: bool
     * }
     */
    public function resolveCurrentForEmployee(User $employee, string $timezone = 'Asia/Jakarta', ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ? $referenceDate->copy()->timezone($timezone) : now($timezone))->startOfDay();

        if (self::hasPhase7MSchema() && $employee->tenant_id) {
            $active = EmployeeContract::forTenant((int) $employee->tenant_id)
                ->where('user_id', $employee->id)
                ->where('status', EmployeeContract::STATUS_ACTIVE)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->first();

            // If no currently active Phase 7M contract exists, only fall back to historically activated
            // authoritative lifecycle records (expired/terminated/superseded) so a genuinely closed
            // lifecycle does not resurrect an old legacy record — while draft/under_review/future-approved/
            // cancelled replacements NEVER hide an active legacy agreement (PM-D01).
            if (! $active) {
                $active = EmployeeContract::forTenant((int) $employee->tenant_id)
                    ->where('user_id', $employee->id)
                    ->where(function ($q): void {
                        $q->whereIn('status', [
                            EmployeeContract::STATUS_EXPIRED,
                            EmployeeContract::STATUS_TERMINATED,
                            EmployeeContract::STATUS_SUPERSEDED,
                        ])->orWhereNotNull('activated_at');
                    })
                    ->orderByDesc('start_date')
                    ->orderByDesc('id')
                    ->first();
            }

            if ($active) {
                $terms = is_array($active->employment_terms) ? $active->employment_terms : [];

                return [
                    'source' => 'employee_contracts',
                    'contract' => $active,
                    'agreement_type' => $active->agreement_type,
                    'legacy_code' => self::agreementTypeToLegacyCode($active->agreement_type),
                    'agreement_label' => $active->agreementTypeLabel(),
                    'start_date' => $active->start_date?->toDateString(),
                    'end_date' => $active->end_date?->toDateString(),
                    'days_remaining' => $active->daysRemaining($referenceDate, $timezone),
                    'status' => $active->status,
                    'requires_hr_confirmation' => ! empty($terms['requires_hr_confirmation']),
                    'metadata_incomplete' => ! empty($terms['metadata_incomplete']),
                    'is_missing_contract_info' => false,
                ];
            }
        }

        // Transitional legacy read from users.contract_type / users.contract_end_date (zero fabricated metadata)
        $legacyType = $employee->contract_type ? trim((string) $employee->contract_type) : null;
        $legacyEnd = $employee->contract_end_date;
        $missingAll = ($legacyType === null || $legacyType === '') && $legacyEnd === null;

        $daysRemaining = null;
        if ($legacyEnd !== null) {
            $endDay = Carbon::createFromFormat('Y-m-d', $legacyEnd->format('Y-m-d'), $timezone)->startOfDay();
            $daysRemaining = (int) $today->diffInDays($endDay, false);
        }

        $mappedType = $legacyType ? self::legacyCodeToAgreementType($legacyType) : null;
        $label = $mappedType
            ? (EmployeeContract::AGREEMENT_TYPES[$mappedType] ?? $legacyType)
            : 'Belum Dikonfigurasi (Memerlukan Konfirmasi HR)';

        $status = 'legacy_unreconciled';
        if ($missingAll) {
            $status = 'missing_info';
        } elseif ($daysRemaining !== null && $daysRemaining < 0) {
            $status = 'legacy_expired';
        }

        return [
            'source' => 'legacy_user_record',
            'contract' => null,
            'agreement_type' => $mappedType,
            'legacy_code' => $legacyType,
            'agreement_label' => $label,
            'start_date' => null, // Never fabricated from unknown legacy record
            'end_date' => $legacyEnd?->toDateString(),
            'days_remaining' => $daysRemaining,
            'status' => $status,
            'requires_hr_confirmation' => true,
            'metadata_incomplete' => true,
            'is_missing_contract_info' => $missingAll,
        ];
    }

    /**
     * Active company employees in a tenant who have no row in `employee_contracts` yet.
     *
     * @param  Collection<int, int>|null  $scopedEmployeeIds
     * @return Collection<int, User>
     */
    public function unreconciledLegacyEmployees(int $tenantId, ?Collection $scopedEmployeeIds = null): Collection
    {
        $query = User::query()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'company')
            ->where('is_active', true);

        if ($scopedEmployeeIds !== null) {
            $query->whereIn('id', $scopedEmployeeIds);
        }

        if (self::hasPhase7MSchema()) {
            $withAuthoritative = self::userIdsWithAuthoritativeContracts($tenantId);
            if ($withAuthoritative->isNotEmpty()) {
                $query->whereNotIn('id', $withAuthoritative);
            }
        }

        return $query->orderBy('name')->get();
    }

    /**
     * Unified expiring contracts count (active Phase 7M contracts + unreconciled legacy employees)
     * without double-counting any employee.
     *
     * @param  Collection<int, int>|null  $scopedEmployeeIds
     */
    public function countExpiringContracts(int $tenantId, Carbon $today, int $withinDays = 30, ?Collection $scopedEmployeeIds = null): int
    {
        $until = $today->copy()->addDays($withinDays)->toDateString();

        if (! self::hasPhase7MSchema()) {
            $q = User::query()
                ->where('tenant_id', $tenantId)
                ->where('account_type', 'company')
                ->where('is_active', true)
                ->whereNotNull('contract_end_date')
                ->whereDate('contract_end_date', '>=', $today->toDateString())
                ->whereDate('contract_end_date', '<=', $until);
            if ($scopedEmployeeIds !== null) {
                $q->whereIn('id', $scopedEmployeeIds);
            }

            return $q->count();
        }

        $contractQ = EmployeeContract::forTenant($tenantId)
            ->where('status', EmployeeContract::STATUS_ACTIVE)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $today->toDateString())
            ->whereDate('end_date', '<=', $until);
        if ($scopedEmployeeIds !== null) {
            $contractQ->whereIn('user_id', $scopedEmployeeIds);
        }
        $modernCount = $contractQ->count();

        $usersWithAuthoritative = self::userIdsWithAuthoritativeContracts($tenantId);
        $legacyQ = User::query()
            ->where('tenant_id', $tenantId)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->whereNotNull('contract_end_date')
            ->whereDate('contract_end_date', '>=', $today->toDateString())
            ->whereDate('contract_end_date', '<=', $until);
        if ($scopedEmployeeIds !== null) {
            $legacyQ->whereIn('id', $scopedEmployeeIds);
        }
        if ($usersWithAuthoritative->isNotEmpty()) {
            $legacyQ->whereNotIn('id', $usersWithAuthoritative);
        }

        return $modernCount + $legacyQ->count();
    }

    /**
     * Explicit, idempotent, non-fabricating reconciliation of a legacy employee into a Draft
     * EmployeeContract requiring HR review & authorized approval/activation.
     *
     * Never fabricates unknown start_date, signed_date, legal original contract_number, or approvals.
     *
     * @param  array<string, mixed>  $confirmedData
     * @return array{contract: EmployeeContract, created: bool}
     */
    public function reconcileLegacyEmployee(User $actor, User $employee, array $confirmedData = []): array
    {
        if (! self::hasPhase7MSchema()) {
            throw ValidationException::withMessages(['schema' => 'Skema manajemen kontrak Phase 7M belum tersedia.']);
        }
        if (! $actor->tenant_id || (int) $actor->tenant_id !== (int) $employee->tenant_id || $employee->account_type !== 'company') {
            abort(403, 'Akses lintas perusahaan ditolak.');
        }

        $lifecycle = app(ContractLifecycleService::class);
        if (! $lifecycle->canManageContracts($actor)) {
            abort(403, 'Anda tidak memiliki izin melakukan rekonsiliasi kontrak karyawan.');
        }

        // Strict idempotency: if any non-cancelled contract already exists for this employee, return it without duplicating
        $existing = EmployeeContract::forTenant((int) $actor->tenant_id)
            ->where('user_id', $employee->id)
            ->where('status', '!=', EmployeeContract::STATUS_CANCELLED)
            ->orderByDesc('id')
            ->first();
        if ($existing) {
            return ['contract' => $existing, 'created' => false];
        }

        $legacyCode = $employee->contract_type ? trim((string) $employee->contract_type) : null;
        $agreementType = ! empty($confirmedData['agreement_type'])
            ? (string) $confirmedData['agreement_type']
            : self::legacyCodeToAgreementType($legacyCode);

        // Never fabricate start_date: must come from explicit HR confirmation or existing employee join_date
        $startDate = ! empty($confirmedData['start_date'])
            ? Carbon::parse((string) $confirmedData['start_date'])->toDateString()
            : ($employee->join_date ? $employee->join_date->toDateString() : null);
        $startDateSource = ! empty($confirmedData['start_date'])
            ? 'hr_confirmed'
            : ($employee->join_date ? 'legacy_join_date_requires_confirmation' : null);

        if ($startDate === null) {
            throw ValidationException::withMessages([
                'start_date' => 'Tanggal mulai kontrak legacy tidak tersedia pada profil karyawan. HR wajib memasukkan tanggal mulai resmi secara eksplisit.',
            ]);
        }

        $endDate = array_key_exists('end_date', $confirmedData) && $confirmedData['end_date'] !== ''
            ? ($confirmedData['end_date'] ? Carbon::parse((string) $confirmedData['end_date'])->toDateString() : null)
            : ($employee->contract_end_date?->toDateString());

        // If fixed_term without end_date, require explicit HR confirmation rather than fabricating a duration
        if ($agreementType === 'fixed_term' && $endDate === null) {
            throw ValidationException::withMessages([
                'end_date' => 'Kontrak legacy PKWT tidak memiliki tanggal berakhir. HR wajib mengonfirmasi tanggal berakhir sebelum rekonsiliasi.',
            ]);
        }

        $contractNumber = ! empty($confirmedData['contract_number'])
            ? trim((string) $confirmedData['contract_number'])
            : sprintf('LEGACY-REC-%d-%d', (int) $actor->tenant_id, (int) $employee->id);

        $contract = $lifecycle->createDraft($actor, $employee, [
            'contract_number' => $contractNumber,
            'agreement_type' => $agreementType,
            'agreement_label' => ! empty($confirmedData['agreement_label']) ? trim((string) $confirmedData['agreement_label']) : null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'employment_terms' => [
                'legacy_reconciled' => true,
                'legacy_contract_type' => $legacyCode,
                'legacy_contract_end_date' => $employee->contract_end_date?->toDateString(),
                'start_date_source' => $startDateSource,
                'contract_number_is_placeholder' => empty($confirmedData['contract_number']),
                'signed_date_verified' => false,
                'metadata_incomplete' => $startDateSource !== 'hr_confirmed' || empty($confirmedData['contract_number']),
                'requires_hr_confirmation' => true,
            ],
            'internal_notes' => 'Draft rekonsiliasi data kontrak legacy (users.contract_type=' . ($legacyCode ?? 'kosong') . '). Nomor referensi dan tanggal belum diverifikasi sebagai salinan kontrak legal asli hingga dikonfirmasi & disetujui HR.',
            'employee_visible_notes' => null,
        ]);

        return ['contract' => $contract, 'created' => true];
    }
}
