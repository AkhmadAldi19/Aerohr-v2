<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ContractStatusHistory;
use App\Models\EmployeeContract;
use App\Models\EmployeeLifecyclePeriod;
use App\Models\User;
use App\Support\AccessScope;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContractLifecycleService
{
    private int $sqliteImmediateDepth = 0;

    public const MAX_DOCUMENT_BYTES = 5_242_880; // 5 MB

    /** @var array<string, string> */
    public const ALLOWED_DOC_MIMES = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(User $actor, User $employee, array $data, ?UploadedFile $document = null): EmployeeContract
    {
        if (! $this->canManageContracts($actor) && ! $this->canApproveContracts($actor)) {
            abort(403, 'Anda tidak memiliki izin membuat draft kontrak.');
        }

        $this->assertSameTenantEmployee($actor, $employee);
        $this->validateDatesAndTerms($data);

        $contractNumber = trim((string) ($data['contract_number'] ?? ''));
        if ($contractNumber === '') {
            $contractNumber = $this->generateContractNumber((int) $actor->tenant_id);
        }

        if (EmployeeContract::forTenant((int) $actor->tenant_id)->where('contract_number', $contractNumber)->exists()) {
            throw ValidationException::withMessages([
                'contract_number' => 'Nomor kontrak sudah digunakan pada perusahaan ini.',
            ]);
        }

        $docMeta = $document ? $this->storePrivateDocument((int) $actor->tenant_id, $document) : null;

        try {
            return $this->runSqliteSafeWrite(function () use ($actor, $employee, $data, $contractNumber, $docMeta): EmployeeContract {
                $startDate = Carbon::parse((string) $data['start_date'])->toDateString();
                $endDate = ! empty($data['end_date']) ? Carbon::parse((string) $data['end_date'])->toDateString() : null;
                $duration = $data['duration_months'] ?? ($endDate ? max(1, (int) round(Carbon::parse($startDate)->floatDiffInMonths(Carbon::parse($endDate)))) : null);

                $contract = EmployeeContract::create([
                    'tenant_id' => $actor->tenant_id,
                    'user_id' => $employee->id,
                    'contract_number' => $contractNumber,
                    'agreement_type' => (string) ($data['agreement_type'] ?? 'fixed_term'),
                    'agreement_label' => ! empty($data['agreement_label']) ? trim((string) $data['agreement_label']) : null,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'duration_months' => $duration,
                    'department_id' => $data['department_id'] ?? $employee->department_id,
                    'position_id' => $data['position_id'] ?? $employee->position_id,
                    'office_location_id' => $data['office_location_id'] ?? $employee->office_location_id,
                    'reviewer_id' => $data['reviewer_id'] ?? $employee->manager_id,
                    'previous_contract_id' => $data['previous_contract_id'] ?? null,
                    'status' => EmployeeContract::STATUS_DRAFT,
                    'employment_terms' => $this->normalizeTerms($data['employment_terms'] ?? null),
                    'document_path' => $docMeta['path'] ?? null,
                    'document_original_name' => $docMeta['original_name'] ?? null,
                    'document_mime' => $docMeta['mime'] ?? null,
                    'document_size' => $docMeta['size'] ?? null,
                    'internal_notes' => $data['internal_notes'] ?? null,
                    'employee_visible_notes' => $data['employee_visible_notes'] ?? null,
                    'version' => 1,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                $this->recordHistory($contract, null, EmployeeContract::STATUS_DRAFT, $actor, 'Draft perjanjian kerja dibuat.');
                $this->recordAudit($actor, 'contract.created', 'employee_contract', $contract->id, $contract->contract_number, [
                    'employee_id' => $employee->id,
                    'agreement_type' => $contract->agreement_type,
                    'status' => $contract->status,
                ]);

                return $contract;
            });
        } catch (\Throwable $e) {
            if ($docMeta !== null && ! empty($docMeta['path'])) {
                $this->cleanupOrphanedFile($actor, $docMeta['path'], 'create_draft_rollback');
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(User $actor, EmployeeContract $contract, array $data, ?UploadedFile $document = null, ?int $expectedVersion = null): EmployeeContract
    {
        if (! $this->canManageContracts($actor) && ! $this->canApproveContracts($actor)) {
            abort(403, 'Anda tidak memiliki izin mengubah draft kontrak.');
        }

        $this->assertContractInTenant($actor, $contract);

        if (! in_array($contract->status, [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_UNDER_REVIEW], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya kontrak berstatus Draft atau Dalam Review yang dapat diubah. Kontrak yang sudah disetujui/aktif bersifat tidak dapat diubah diam-diam.',
            ]);
        }

        $this->validateDatesAndTerms($data);

        $contractNumber = trim((string) ($data['contract_number'] ?? $contract->contract_number));
        if (
            $contractNumber !== $contract->contract_number
            && EmployeeContract::forTenant((int) $actor->tenant_id)
                ->where('contract_number', $contractNumber)
                ->where('id', '!=', $contract->id)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'contract_number' => 'Nomor kontrak sudah digunakan pada perusahaan ini.',
            ]);
        }

        $docMeta = $document ? $this->storePrivateDocument((int) $actor->tenant_id, $document) : null;
        $oldDocPath = $contract->document_path;

        try {
            $fresh = $this->runSqliteSafeWrite(function () use ($actor, $contract, $data, $contractNumber, $docMeta, $expectedVersion): EmployeeContract {
                $current = EmployeeContract::forTenant((int) $actor->tenant_id)->findOrFail($contract->id);
                if (! in_array($current->status, [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_UNDER_REVIEW], true)) {
                    throw new ConflictHttpException('Status kontrak telah berubah dan tidak lagi dapat diedit.');
                }
                $targetVersion = $expectedVersion ?? (int) $current->version;
                $startDate = Carbon::parse((string) $data['start_date'])->toDateString();
                $endDate = ! empty($data['end_date']) ? Carbon::parse((string) $data['end_date'])->toDateString() : null;
                $duration = $data['duration_months'] ?? ($endDate ? max(1, (int) round(Carbon::parse($startDate)->floatDiffInMonths(Carbon::parse($endDate)))) : null);

                $update = [
                    'contract_number' => $contractNumber,
                    'agreement_type' => (string) ($data['agreement_type'] ?? $current->agreement_type),
                    'agreement_label' => array_key_exists('agreement_label', $data) ? ($data['agreement_label'] ?: null) : $current->agreement_label,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'duration_months' => $duration,
                    'department_id' => $data['department_id'] ?? $current->department_id,
                    'position_id' => $data['position_id'] ?? $current->position_id,
                    'office_location_id' => $data['office_location_id'] ?? $current->office_location_id,
                    'reviewer_id' => $data['reviewer_id'] ?? $current->reviewer_id,
                    'employment_terms' => array_key_exists('employment_terms', $data) ? json_encode($this->normalizeTerms($data['employment_terms'])) : ($current->employment_terms !== null ? json_encode($current->employment_terms) : null),
                    'internal_notes' => array_key_exists('internal_notes', $data) ? $data['internal_notes'] : $current->internal_notes,
                    'employee_visible_notes' => array_key_exists('employee_visible_notes', $data) ? $data['employee_visible_notes'] : $current->employee_visible_notes,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actor->id,
                    'updated_at' => now(),
                ];

                if ($docMeta !== null) {
                    $update['document_path'] = $docMeta['path'];
                    $update['document_original_name'] = $docMeta['original_name'];
                    $update['document_mime'] = $docMeta['mime'];
                    $update['document_size'] = $docMeta['size'];
                }

                $affected = EmployeeContract::forTenant((int) $actor->tenant_id)
                    ->where('id', $current->id)
                    ->where('version', $targetVersion)
                    ->whereIn('status', [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_UNDER_REVIEW])
                    ->update($update);

                if ($affected !== 1) {
                    throw new ConflictHttpException('Konflik versi terdeteksi: draft kontrak telah diperbarui oleh pengguna lain.');
                }

                $updated = EmployeeContract::forTenant((int) $actor->tenant_id)->findOrFail($current->id);
                $this->recordHistory($updated, $current->status, $updated->status, $actor, 'Draft perjanjian kerja diperbarui.');
                $this->recordAudit($actor, 'contract.draft_updated', 'employee_contract', $updated->id, $updated->contract_number, [
                    'version' => $updated->version,
                    'end_date' => $updated->end_date?->toDateString(),
                    'document_replaced' => $docMeta !== null,
                ]);

                return $updated;
            });
        } catch (\Throwable $e) {
            if ($docMeta !== null && ! empty($docMeta['path'])) {
                $this->cleanupOrphanedFile($actor, $docMeta['path'], 'update_draft_rollback');
            }
            throw $e;
        }

        // Delete replaced file strictly AFTER DB commit so a failed replacement NEVER loses the last valid document
        if ($docMeta !== null && ! empty($oldDocPath) && $oldDocPath !== $docMeta['path']) {
            $this->deletePrivateFilePostCommit($actor, $oldDocPath, $fresh->id, $fresh->contract_number);
        }

        return $fresh;
    }

    /**
     * Authorized deletion of an attached private contract document (clears DB atomically, deletes file post-commit).
     */
    public function deleteDocument(User $actor, EmployeeContract $contract, ?int $expectedVersion = null): EmployeeContract
    {
        if (! $this->canManageContracts($actor) && ! $this->canApproveContracts($actor)) {
            abort(403, 'Anda tidak memiliki izin menghapus lampiran kontrak.');
        }

        $this->assertContractInTenant($actor, $contract);
        if (! in_array($contract->status, [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_UNDER_REVIEW], true)) {
            throw ValidationException::withMessages([
                'document' => 'Lampiran hanya dapat dihapus pada kontrak berstatus Draft atau Dalam Review.',
            ]);
        }

        $oldPath = $contract->document_path;
        if (empty($oldPath)) {
            return $contract;
        }

        $fresh = $this->runSqliteSafeWrite(function () use ($actor, $contract, $expectedVersion): EmployeeContract {
            $current = EmployeeContract::forTenant((int) $actor->tenant_id)->findOrFail($contract->id);
            $targetVersion = $expectedVersion ?? (int) $current->version;
            $affected = EmployeeContract::forTenant((int) $actor->tenant_id)
                ->where('id', $current->id)
                ->where('version', $targetVersion)
                ->whereIn('status', [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_UNDER_REVIEW])
                ->update([
                    'document_path' => null,
                    'document_original_name' => null,
                    'document_mime' => null,
                    'document_size' => null,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actor->id,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                throw new ConflictHttpException('Konflik versi saat menghapus lampiran kontrak.');
            }

            $updated = EmployeeContract::forTenant((int) $actor->tenant_id)->findOrFail($current->id);
            $this->recordAudit($actor, 'contract.document_deleted', 'employee_contract', $updated->id, $updated->contract_number, [
                'version' => $updated->version,
            ]);

            return $updated;
        });

        $this->deletePrivateFilePostCommit($actor, $oldPath, $fresh->id, $fresh->contract_number);

        return $fresh;
    }

    public function transitionStatus(
        User $actor,
        EmployeeContract $contract,
        string $targetStatus,
        ?string $reason = null,
        ?int $expectedVersion = null,
        ?Carbon $effectiveClock = null
    ): EmployeeContract {
        $this->assertContractInTenant($actor, $contract);

        // Enforce service-level RBAC (not only UI or controller!)
        if (in_array($targetStatus, [EmployeeContract::STATUS_APPROVED, EmployeeContract::STATUS_ACTIVE, EmployeeContract::STATUS_TERMINATED], true)) {
            if (! $this->canApproveContracts($actor)) {
                abort(403, 'Hanya approver berwenang yang dapat menyetujui, mengaktifkan, atau menghentikan kontrak.');
            }
        } elseif (! $this->canManageContracts($actor) && ! $this->canApproveContracts($actor)) {
            abort(403, 'Anda tidak memiliki izin mengubah status kontrak.');
        }

        $allowed = [
            EmployeeContract::STATUS_DRAFT => [EmployeeContract::STATUS_UNDER_REVIEW, EmployeeContract::STATUS_APPROVED, EmployeeContract::STATUS_CANCELLED],
            EmployeeContract::STATUS_UNDER_REVIEW => [EmployeeContract::STATUS_DRAFT, EmployeeContract::STATUS_APPROVED, EmployeeContract::STATUS_CANCELLED],
            EmployeeContract::STATUS_APPROVED => [EmployeeContract::STATUS_ACTIVE, EmployeeContract::STATUS_CANCELLED],
            EmployeeContract::STATUS_ACTIVE => [EmployeeContract::STATUS_SUPERSEDED, EmployeeContract::STATUS_EXPIRED, EmployeeContract::STATUS_TERMINATED],
            EmployeeContract::STATUS_SUPERSEDED => [],
            EmployeeContract::STATUS_EXPIRED => [],
            EmployeeContract::STATUS_TERMINATED => [],
            EmployeeContract::STATUS_CANCELLED => [],
        ];

        return $this->runSqliteSafeWrite(function () use ($actor, $contract, $allowed, $targetStatus, $reason, $expectedVersion, $effectiveClock): EmployeeContract {
            $current = EmployeeContract::forTenant((int) $actor->tenant_id)->findOrFail($contract->id);
            $fromStatus = $current->status;

            if ($expectedVersion !== null && (int) $current->version !== $expectedVersion) {
                throw new ConflictHttpException('Konflik versi kontrak: data telah berubah oleh proses lain.');
            }

            if ($fromStatus === $targetStatus) {
                throw new ConflictHttpException("Kontrak sudah berada pada status '{$targetStatus}'.");
            }

            if (! in_array($targetStatus, $allowed[$fromStatus] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => "Transisi status kontrak dari '{$fromStatus}' ke '{$targetStatus}' tidak diizinkan.",
                ]);
            }

            if ($targetStatus === EmployeeContract::STATUS_ACTIVE) {
                // H.03 / H.04 / PM-D02: Enforce company-timezone effective date boundaries on activation:
                // 1. Future-dated contracts (start_date > today) MUST NOT activate prematurely.
                // 2. Expired contracts (end_date < today) MUST NOT be activated as current active agreements.
                // 3. Inclusive end-date semantics: end_date == today IS valid and allowed.
                $setting = app(ContractReminderService::class)->getOrDefaultSetting((int) $current->tenant_id);
                $tz = $setting->timezone ?: 'Asia/Jakarta';
                $today = ($effectiveClock ? $effectiveClock->copy()->timezone($tz) : now($tz))->startOfDay();
                $startDay = Carbon::createFromFormat('Y-m-d', $current->start_date->format('Y-m-d'), $tz)->startOfDay();
                if ($startDay->gt($today)) {
                    throw ValidationException::withMessages([
                        'start_date' => 'Kontrak bertanggal mulai masa depan (' . $startDay->format('d M Y') . ') belum dapat diaktifkan sebelum tanggal efektif berlaku. Kontrak tetap berstatus Disetujui.',
                    ]);
                }

                if ($current->end_date !== null) {
                    $endDay = Carbon::createFromFormat('Y-m-d', $current->end_date->format('Y-m-d'), $tz)->startOfDay();
                    if ($endDay->lt($today)) {
                        throw ValidationException::withMessages([
                            'end_date' => 'Kontrak dengan tanggal berakhir yang sudah lewat (' . $endDay->format('d M Y') . ') tidak dapat diaktifkan sebagai perjanjian kerja aktif saat ini.',
                        ]);
                    }
                }

                $this->assertNoOverlappingActiveContract($current);
            }

            $targetVersion = $expectedVersion ?? (int) $current->version;
            $update = [
                'status' => $targetStatus,
                'version' => DB::raw('version + 1'),
                'updated_by' => $actor->id,
                'updated_at' => now(),
            ];

            if ($targetStatus === EmployeeContract::STATUS_APPROVED) {
                $update['approved_by'] = $actor->id;
                $update['approved_at'] = now();
            }

            if ($targetStatus === EmployeeContract::STATUS_ACTIVE) {
                $update['activated_by'] = $actor->id;
                $update['activated_at'] = now();

                // Non-destructive supersession of linked previous contract ONLY
                if ($current->previous_contract_id) {
                    $prev = EmployeeContract::forTenant((int) $current->tenant_id)->find($current->previous_contract_id);
                    if ($prev && $prev->status === EmployeeContract::STATUS_ACTIVE) {
                        $prev->update([
                            'status' => EmployeeContract::STATUS_SUPERSEDED,
                            'version' => ((int) $prev->version) + 1,
                            'updated_by' => $actor->id,
                        ]);
                        $this->recordHistory($prev, EmployeeContract::STATUS_ACTIVE, EmployeeContract::STATUS_SUPERSEDED, $actor, 'Digantikan oleh kontrak ' . $current->contract_number);
                    }
                }
            }

            $affected = EmployeeContract::forTenant((int) $current->tenant_id)
                ->where('id', $current->id)
                ->where('status', $fromStatus)
                ->where('version', $targetVersion)
                ->update($update);

            if ($affected !== 1) {
                throw new ConflictHttpException('Konflik transisi status kontrak: kontrak telah diproses secara bersamaan oleh pengguna lain.');
            }

            $fresh = EmployeeContract::forTenant((int) $current->tenant_id)->findOrFail($current->id);

            // Sync lightweight legacy summary columns on User ONLY on explicit authorized activation
            // Mapped to Indonesian legacy enum codes (PKWT/PKWTT/Magang/Kontrak). NEVER auto-deactivates account!
            if ($targetStatus === EmployeeContract::STATUS_ACTIVE && $fresh->employee) {
                $fresh->employee->update([
                    'contract_type' => ContractCompatibilityService::agreementTypeToLegacyCode($fresh->agreement_type),
                    'contract_end_date' => $fresh->end_date,
                ]);
            }

            $this->recordHistory($fresh, $fromStatus, $targetStatus, $actor, $reason ?: "Status berubah dari {$fromStatus} ke {$targetStatus}.");
            $this->recordAudit($actor, 'contract.status_' . $targetStatus, 'employee_contract', $fresh->id, $fresh->contract_number, [
                'from' => $fromStatus,
                'to' => $targetStatus,
                'reason' => $reason,
            ]);

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLifecyclePeriod(User $actor, User $employee, array $data): EmployeeLifecyclePeriod
    {
        $this->assertSameTenantEmployee($actor, $employee);

        $start = Carbon::parse((string) $data['start_date'])->startOfDay();
        $plannedEnd = Carbon::parse((string) $data['planned_end_date'])->startOfDay();
        if ($plannedEnd->lt($start)) {
            throw ValidationException::withMessages([
                'planned_end_date' => 'Tanggal selesai rencana harus sama atau setelah tanggal mulai.',
            ]);
        }

        $contractId = ! empty($data['employee_contract_id']) ? (int) $data['employee_contract_id'] : null;
        if ($contractId !== null) {
            $contract = EmployeeContract::forTenant((int) $actor->tenant_id)
                ->where('id', $contractId)
                ->where('user_id', $employee->id)
                ->first();
            if (! $contract) {
                throw ValidationException::withMessages([
                    'employee_contract_id' => 'Kontrak yang dipilih tidak valid untuk karyawan ini.',
                ]);
            }
        }

        return $this->runSqliteSafeWrite(function () use ($actor, $employee, $data, $start, $plannedEnd, $contractId): EmployeeLifecyclePeriod {
            $period = EmployeeLifecyclePeriod::create([
                'tenant_id' => $actor->tenant_id,
                'user_id' => $employee->id,
                'employee_contract_id' => $contractId,
                'period_type' => in_array($data['period_type'] ?? '', ['training', 'probation'], true) ? $data['period_type'] : 'probation',
                'title' => trim((string) $data['title']),
                'start_date' => $start->toDateString(),
                'planned_end_date' => $plannedEnd->toDateString(),
                'review_deadline' => ! empty($data['review_deadline']) ? Carbon::parse((string) $data['review_deadline'])->toDateString() : $plannedEnd->copy()->subDays(7)->max($start)->toDateString(),
                'hr_reviewer_id' => $data['hr_reviewer_id'] ?? $actor->id,
                'manager_id' => $data['manager_id'] ?? $employee->manager_id,
                'status' => (string) ($data['status'] ?? EmployeeLifecyclePeriod::STATUS_IN_PROGRESS),
                'evaluation_notes' => $data['evaluation_notes'] ?? null,
                'employee_visible_summary' => $data['employee_visible_summary'] ?? null,
                'lms_source_type' => 'manual',
                'lms_external_ref' => ! empty($data['lms_external_ref']) ? trim((string) $data['lms_external_ref']) : null,
                'lms_metadata' => is_array($data['lms_metadata'] ?? null) ? $data['lms_metadata'] : null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->recordAudit($actor, 'lifecycle_period.created', 'employee_lifecycle_period', $period->id, $period->title, [
                'employee_id' => $employee->id,
                'period_type' => $period->period_type,
                'status' => $period->status,
            ]);

            return $period;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLifecyclePeriod(User $actor, EmployeeLifecyclePeriod $period, array $data): EmployeeLifecyclePeriod
    {
        if ((int) $period->tenant_id !== (int) $actor->tenant_id) {
            abort(403, 'Akses lintas perusahaan ditolak.');
        }

        return $this->runSqliteSafeWrite(function () use ($actor, $period, $data): EmployeeLifecyclePeriod {
            $oldStatus = $period->status;
            $newStatus = (string) ($data['status'] ?? $period->status);
            $completionDate = $period->completion_date?->toDateString();
            if ($newStatus === EmployeeLifecyclePeriod::STATUS_COMPLETED && empty($completionDate)) {
                $completionDate = now()->toDateString();
            }

            $period->update([
                'status' => $newStatus,
                'planned_end_date' => ! empty($data['planned_end_date']) ? Carbon::parse((string) $data['planned_end_date'])->toDateString() : $period->planned_end_date,
                'review_deadline' => ! empty($data['review_deadline']) ? Carbon::parse((string) $data['review_deadline'])->toDateString() : $period->review_deadline,
                'completion_date' => ! empty($data['completion_date']) ? Carbon::parse((string) $data['completion_date'])->toDateString() : $completionDate,
                'evaluation_notes' => array_key_exists('evaluation_notes', $data) ? $data['evaluation_notes'] : $period->evaluation_notes,
                'employee_visible_summary' => array_key_exists('employee_visible_summary', $data) ? $data['employee_visible_summary'] : $period->employee_visible_summary,
                'final_decision' => array_key_exists('final_decision', $data) ? $data['final_decision'] : $period->final_decision,
                'updated_by' => $actor->id,
            ]);

            $this->recordAudit($actor, 'lifecycle_period.updated', 'employee_lifecycle_period', $period->id, $period->title, [
                'from' => $oldStatus,
                'to' => $newStatus,
                'final_decision' => $period->final_decision,
            ]);

            return $period->fresh();
        });
    }

    /**
     * Strictly tenant-scoped private file storage for contract documents (NEVER under public/storage).
     * Verifies size, extension-vs-content consistency, structural integrity (PDF %%EOF / valid image dimensions),
     * and explicit storage write confirmation. Note: no antivirus scanning is performed locally.
     *
     * @return array{path: string, original_name: string, mime: string, size: int}
     */
    public function storePrivateDocument(int $tenantId, UploadedFile $file): array
    {
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_DOCUMENT_BYTES) {
            throw ValidationException::withMessages([
                'document' => 'Ukuran dokumen kontrak harus antara 1 byte hingga 5 MB.',
            ]);
        }

        $clientName = basename((string) $file->getClientOriginalName());
        $clientExt = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        $extMap = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ];
        if (! isset($extMap[$clientExt])) {
            throw ValidationException::withMessages([
                'document' => 'Ekstensi dokumen tidak diizinkan. Hanya .pdf, .png, atau .jpg/.jpeg.',
            ]);
        }

        $realPath = $file->getRealPath();
        $raw = is_string($realPath) && is_file($realPath) ? (string) file_get_contents($realPath) : '';
        $detectedMime = $this->detectAndValidateDocumentStructure($raw);
        if ($detectedMime === null || ! isset(self::ALLOWED_DOC_MIMES[$detectedMime])) {
            throw ValidationException::withMessages([
                'document' => 'Konten dokumen kontrak rusak atau tidak valid. Hanya PDF, PNG, atau JPG valid yang diizinkan.',
            ]);
        }

        if ($extMap[$clientExt] !== $detectedMime) {
            throw ValidationException::withMessages([
                'document' => 'Ekstensi file tidak cocok dengan isi dokumen sebenarnya.',
            ]);
        }

        $ext = self::ALLOWED_DOC_MIMES[$detectedMime];
        $path = "private/tenants/{$tenantId}/contracts/" . now()->format('Y/m') . '/' . Str::uuid()->toString() . '.' . $ext;
        $written = Storage::disk('local')->put($path, $raw);
        if ($written !== true) {
            throw new \RuntimeException('Gagal menyimpan lampiran dokumen kontrak ke penyimpanan privat.');
        }

        $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $clientName) ?: ('contract.' . $ext);

        return [
            'path' => $path,
            'original_name' => Str::limit($safeName, 240, ''),
            'mime' => $detectedMime,
            'size' => strlen($raw),
        ];
    }

    private function cleanupOrphanedFile(User $actor, string $path, string $context): void
    {
        try {
            $deleted = Storage::disk('local')->delete($path);
            if (! $deleted && Storage::disk('local')->exists($path)) {
                $this->recordAudit($actor, 'contract.document_orphan_cleanup_pending', 'employee_contract', 0, basename($path), [
                    'context' => $context,
                    'path_basename' => basename($path),
                ]);
            }
        } catch (\Throwable) {
            // Bounded best-effort cleanup; never mask original DB failure
        }
    }

    private function deletePrivateFilePostCommit(User $actor, string $path, int $contractId, string $contractNumber): void
    {
        if (! str_starts_with($path, "private/tenants/{$actor->tenant_id}/contracts/") || str_contains($path, '..')) {
            return;
        }
        try {
            $deleted = Storage::disk('local')->delete($path);
            if (! $deleted && Storage::disk('local')->exists($path)) {
                $this->recordAudit($actor, 'contract.document_orphan_cleanup_pending', 'employee_contract', $contractId, $contractNumber, [
                    'path_basename' => basename($path),
                    'reason' => 'post_commit_unlink_returned_false',
                ]);
            }
        } catch (\Throwable) {
            $this->recordAudit($actor, 'contract.document_orphan_cleanup_pending', 'employee_contract', $contractId, $contractNumber, [
                'path_basename' => basename($path),
                'reason' => 'post_commit_unlink_exception',
            ]);
        }
    }

    /**
     * Explicit allowlist of contract statuses authorized for self-service employee visibility (RC-D01).
     * Denies draft, under_review, unactivated approved, cancelled, and any unknown internal status.
     *
     * @var list<string>
     */
    public const EMPLOYEE_VISIBLE_STATUSES = [
        EmployeeContract::STATUS_ACTIVE,
        EmployeeContract::STATUS_EXPIRED,
        EmployeeContract::STATUS_SUPERSEDED,
        EmployeeContract::STATUS_TERMINATED,
    ];

    public function isEmployeeVisibleContract(EmployeeContract $contract): bool
    {
        return in_array($contract->status, self::EMPLOYEE_VISIBLE_STATUSES, true);
    }

    /**
     * Whether the actor has organizational (HR / approver / direct manager / assigned reviewer)
     * authority over this contract beyond mere self-ownership.
     */
    public function hasOrganizationalContractAccess(User $actor, EmployeeContract $contract): bool
    {
        if ($actor->isSuperadmin() || $actor->isApplicant() || ! $actor->tenant_id) {
            return false;
        }
        if ((int) $actor->tenant_id !== (int) $contract->tenant_id) {
            return false;
        }
        if ((int) $actor->id === (int) $contract->user_id) {
            return $this->canManageContracts($actor) || $this->canApproveContracts($actor);
        }
        if ($this->canManageContracts($actor) || $this->canApproveContracts($actor) || $actor->hasPermission('employees.view')) {
            return $contract->employee !== null && AccessScope::canAccessUser($actor, $contract->employee);
        }
        if ((int) $contract->reviewer_id === (int) $actor->id || (int) $contract->employee?->manager_id === (int) $actor->id) {
            return true;
        }

        return false;
    }

    public function canViewContract(User $actor, EmployeeContract $contract): bool
    {
        if ($actor->isSuperadmin() || $actor->isApplicant() || ! $actor->tenant_id) {
            return false;
        }
        if ((int) $actor->tenant_id !== (int) $contract->tenant_id) {
            return false;
        }
        if ($this->hasOrganizationalContractAccess($actor, $contract)) {
            return true;
        }
        if ((int) $actor->id === (int) $contract->user_id) {
            return $this->isEmployeeVisibleContract($contract);
        }

        return false;
    }

    public function canManageContracts(User $actor): bool
    {
        if ($actor->isSuperadmin() || $actor->isApplicant() || ! $actor->tenant_id) {
            return false;
        }

        return $actor->hasAnyPermission(['employees.manage', 'employees.create_edit']);
    }

    public function canApproveContracts(User $actor): bool
    {
        if ($actor->isSuperadmin() || $actor->isApplicant() || ! $actor->tenant_id) {
            return false;
        }

        return $actor->hasAnyPermission(['employees.manage', 'leave.approve_final', 'payroll.approve_final'])
            || in_array($actor->roleSlug(), ['owner', 'hr_manager'], true);
    }

    private function assertSameTenantEmployee(User $actor, User $employee): void
    {
        if (! $actor->tenant_id || (int) $actor->tenant_id !== (int) $employee->tenant_id || $employee->account_type !== 'company') {
            throw ValidationException::withMessages([
                'user_id' => 'Karyawan tidak ditemukan pada perusahaan Anda.',
            ]);
        }
    }

    private function assertContractInTenant(User $actor, EmployeeContract $contract): void
    {
        if (! $actor->tenant_id || (int) $actor->tenant_id !== (int) $contract->tenant_id) {
            abort(403, 'Akses kontrak lintas perusahaan ditolak.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateDatesAndTerms(array $data): void
    {
        if (empty($data['start_date'])) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai kontrak wajib diisi.']);
        }
        $start = Carbon::parse((string) $data['start_date'])->startOfDay();
        $agreementType = (string) ($data['agreement_type'] ?? 'fixed_term');
        $endRaw = $data['end_date'] ?? null;

        if (! empty($endRaw)) {
            $end = Carbon::parse((string) $endRaw)->startOfDay();
            if ($end->lt($start)) {
                throw ValidationException::withMessages([
                    'end_date' => 'Tanggal berakhir kontrak tidak boleh lebih awal dari tanggal mulai.',
                ]);
            }
        } elseif ($agreementType === 'fixed_term') {
            throw ValidationException::withMessages([
                'end_date' => 'Perjanjian kerja waktu tertentu (PKWT) wajib memiliki tanggal berakhir.',
            ]);
        }
    }

    private function assertNoOverlappingActiveContract(EmployeeContract $contract): void
    {
        $query = EmployeeContract::forTenant((int) $contract->tenant_id)
            ->where('user_id', $contract->user_id)
            ->where('status', EmployeeContract::STATUS_ACTIVE)
            ->where('id', '!=', $contract->id);

        if ($contract->previous_contract_id) {
            $query->where('id', '!=', $contract->previous_contract_id);
        }

        $others = $query->get();
        foreach ($others as $other) {
            $otherEnd = $other->end_date;
            $newEnd = $contract->end_date;
            $overlaps = ($otherEnd === null || $otherEnd->gte($contract->start_date))
                && ($newEnd === null || $newEnd->gte($other->start_date));

            if ($overlaps) {
                throw ValidationException::withMessages([
                    'start_date' => 'Rentang tanggal kontrak bertabrakan dengan kontrak aktif lain (' . $other->contract_number . ').',
                ]);
            }
        }
    }

    private function generateContractNumber(int $tenantId): string
    {
        $seq = EmployeeContract::forTenant($tenantId)->count() + 1;

        return sprintf('CTR-%d-%s-%04d', $tenantId, now()->format('Ym'), $seq);
    }

    /** @return array<string, mixed>|null */
    private function normalizeTerms(mixed $terms): ?array
    {
        if (is_array($terms)) {
            return $terms;
        }
        if (is_string($terms) && trim($terms) !== '') {
            $decoded = json_decode($terms, true);

            return is_array($decoded) ? $decoded : ['summary' => trim($terms)];
        }

        return null;
    }

    private function detectAndValidateDocumentStructure(string $bytes): ?string
    {
        if (strlen($bytes) < 16) {
            return null;
        }
        if (str_starts_with($bytes, '%PDF-')) {
            // Structural sanity check: reject truncated or malformed PDFs lacking %%EOF trailer
            $tail = substr($bytes, -1024);
            if (! str_contains($tail, '%%EOF') || strlen($bytes) < 32) {
                return null;
            }
            // Reject active embedded JS/launch actions in uploaded user PDFs
            if (preg_match('/\/(?:JavaScript|JS|Launch)\b/i', $bytes) === 1) {
                return null;
            }

            return 'application/pdf';
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            $info = @getimagesizefromstring($bytes);
            if (! is_array($info) || ($info['mime'] ?? null) !== 'image/png' || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
                return null;
            }

            return 'image/png';
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            $info = @getimagesizefromstring($bytes);
            if (! is_array($info) || ($info['mime'] ?? null) !== 'image/jpeg' || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
                return null;
            }

            return 'image/jpeg';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function recordHistory(EmployeeContract $contract, ?string $from, string $to, User $actor, ?string $reason = null, ?array $meta = null): void
    {
        ContractStatusHistory::create([
            'tenant_id' => $contract->tenant_id,
            'employee_contract_id' => $contract->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'reason' => $reason,
            'metadata' => $meta,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $safeChanges
     */
    public function recordAudit(User $actor, string $action, string $entityType, int $entityId, string $targetLabel, array $safeChanges = []): void
    {
        AuditLog::create([
            'tenant_id' => $actor->tenant_id,
            'user_id' => $actor->id,
            'action' => $action,
            'log_channel' => 'contract_lifecycle',
            'correlation_id' => Str::uuid()->toString(),
            'outcome' => 'success',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'target_label' => Str::limit($targetLabel, 120, ''),
            'details' => $action . ' on ' . $entityType . '#' . $entityId,
            'safe_changes' => AuditRedactionService::redactArray($safeChanges),
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function runSqliteSafeWrite(callable $callback): mixed
    {
        $connection = DB::connection();
        $isSqlite = $connection->getDriverName() === 'sqlite';

        // Nested inside an active raw BEGIN IMMEDIATE block: use a SQLite SAVEPOINT so inner failures roll back cleanly
        if ($isSqlite && $this->sqliteImmediateDepth > 0) {
            $pdo = $connection->getPdo();
            $sp = 'sp_aerohr_' . ($this->sqliteImmediateDepth + 1) . '_' . bin2hex(random_bytes(3));
            $pdo->exec('SAVEPOINT ' . $sp);
            $this->sqliteImmediateDepth++;
            try {
                $result = $callback();
                $pdo->exec('RELEASE SAVEPOINT ' . $sp);
                $this->sqliteImmediateDepth = max(0, $this->sqliteImmediateDepth - 1);

                return $result;
            } catch (\Throwable $inner) {
                $this->sqliteImmediateDepth = max(0, $this->sqliteImmediateDepth - 1);
                try {
                    $pdo->exec('ROLLBACK TO SAVEPOINT ' . $sp);
                    $pdo->exec('RELEASE SAVEPOINT ' . $sp);
                } catch (\Throwable) {
                }
                throw $inner;
            }
        }

        // Already inside a Laravel-managed transaction (e.g., RefreshDatabase outer transaction): delegate to DB::transaction() SAVEPOINT
        if ($isSqlite && (DB::transactionLevel() > 0 || $connection->getPdo()->inTransaction())) {
            return DB::transaction($callback);
        }

        $maxAttempts = 4;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                if ($isSqlite && DB::transactionLevel() === 0) {
                    $pdo = $connection->getPdo();
                    $pdo->exec('PRAGMA busy_timeout = 5000');
                    $pdo->exec('BEGIN IMMEDIATE');
                    $this->sqliteImmediateDepth++;
                    try {
                        $result = $callback();
                        $pdo->exec('COMMIT');
                        $this->sqliteImmediateDepth = max(0, $this->sqliteImmediateDepth - 1);

                        return $result;
                    } catch (\Throwable $inner) {
                        $this->sqliteImmediateDepth = max(0, $this->sqliteImmediateDepth - 1);
                        try {
                            $pdo->exec('ROLLBACK');
                        } catch (\Throwable) {
                        }
                        throw $inner;
                    }
                }

                return DB::transaction($callback);
            } catch (QueryException|\PDOException $e) {
                $msg = strtolower($e->getMessage());
                $isLock = str_contains($msg, 'database is locked')
                    || str_contains($msg, 'database table is locked')
                    || str_contains($msg, 'sqlite_busy');
                if (! $isLock) {
                    throw $e;
                }
                if ($attempt < $maxAttempts) {
                    usleep($attempt * 40000);
                    continue;
                }

                throw new ConflictHttpException('Data kontrak sedang diproses oleh pengguna lain. Silakan coba lagi.', $e);
            }
        }

        throw new ConflictHttpException('Data kontrak sedang diproses oleh pengguna lain. Silakan coba lagi.');
    }
}
