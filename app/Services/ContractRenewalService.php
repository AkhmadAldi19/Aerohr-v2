<?php

namespace App\Services;

use App\Models\ContractEvaluation;
use App\Models\ContractRenewalRequest;
use App\Models\EmployeeContract;
use App\Models\User;
use App\Support\AccessScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContractRenewalService
{
    public function __construct(
        private readonly ContractLifecycleService $lifecycleService,
    ) {}

    /**
     * Create a new controlled renewal or employment transition request.
     * Prevents duplicate open renewal requests for the same contract.
     *
     * @param  array<string, mixed>  $data
     */
    public function createRequest(User $requester, EmployeeContract $contract, array $data): ContractRenewalRequest
    {
        if (! $requester->is_active || ! $requester->tenant_id || (int) $requester->tenant_id !== (int) $contract->tenant_id) {
            abort(403, 'Akses lintas perusahaan ditolak.');
        }
        if (! $this->lifecycleService->canManageContracts($requester) && ! $this->lifecycleService->canApproveContracts($requester)) {
            abort(403, 'Anda tidak memiliki wewenang mengajukan perpanjangan kontrak.');
        }
        if ($contract->employee && ! AccessScope::canAccessUser($requester, $contract->employee)) {
            abort(403, 'Karyawan berada di luar cakupan wewenang Anda.');
        }

        $openStatuses = [
            ContractRenewalRequest::STATUS_PENDING_REVIEW,
            ContractRenewalRequest::STATUS_EVALUATION_COMPLETED,
            ContractRenewalRequest::STATUS_RECOMMENDED,
        ];

        $hasOpen = ContractRenewalRequest::forTenant((int) $requester->tenant_id)
            ->where('employee_contract_id', $contract->id)
            ->whereIn('status', $openStatuses)
            ->exists();

        if ($hasOpen) {
            throw ValidationException::withMessages([
                'employee_contract_id' => 'Masih terdapat pengajuan perpanjangan/keputusan aktif untuk kontrak ini.',
            ]);
        }

        $decisionType = (string) ($data['decision_type'] ?? 'renew');
        if (! array_key_exists($decisionType, ContractRenewalRequest::DECISION_TYPES)) {
            throw ValidationException::withMessages(['decision_type' => 'Jenis keputusan tidak valid.']);
        }

        $evaluation = null;
        if (! empty($data['evaluation_id'])) {
            $evaluation = ContractEvaluation::forTenant((int) $requester->tenant_id)
                ->where('id', (int) $data['evaluation_id'])
                ->where('user_id', $contract->user_id)
                ->first();
            if (! $evaluation) {
                throw ValidationException::withMessages(['evaluation_id' => 'Evaluasi tidak valid untuk karyawan ini.']);
            }
        }

        if (! empty($data['proposed_start_date']) && ! empty($data['proposed_end_date'])) {
            if (Carbon::parse((string) $data['proposed_end_date'])->lt(Carbon::parse((string) $data['proposed_start_date']))) {
                throw ValidationException::withMessages(['proposed_end_date' => 'Tanggal berakhir usulan harus setelah tanggal mulai usulan.']);
            }
        }

        return $this->lifecycleService->runSqliteSafeWrite(function () use ($requester, $contract, $data, $decisionType, $evaluation): ContractRenewalRequest {
            $initialStatus = $evaluation && $evaluation->status === ContractEvaluation::STATUS_FINALIZED
                ? ContractRenewalRequest::STATUS_RECOMMENDED
                : ContractRenewalRequest::STATUS_PENDING_REVIEW;

            $req = ContractRenewalRequest::create([
                'tenant_id' => $requester->tenant_id,
                'user_id' => $contract->user_id,
                'employee_contract_id' => $contract->id,
                'evaluation_id' => $evaluation?->id,
                'requested_by' => $requester->id,
                'decision_type' => $decisionType,
                'proposed_agreement_type' => $data['proposed_agreement_type'] ?? ($decisionType === 'transition_permanent' ? 'permanent' : $contract->agreement_type),
                'proposed_start_date' => ! empty($data['proposed_start_date']) ? Carbon::parse((string) $data['proposed_start_date'])->toDateString() : null,
                'proposed_end_date' => ! empty($data['proposed_end_date']) ? Carbon::parse((string) $data['proposed_end_date'])->toDateString() : null,
                'proposed_duration_months' => ! empty($data['proposed_duration_months']) ? (int) $data['proposed_duration_months'] : null,
                'status' => $initialStatus,
                'hr_recommendation' => $data['hr_recommendation'] ?? null,
                'follow_up_date' => ! empty($data['follow_up_date']) ? Carbon::parse((string) $data['follow_up_date'])->toDateString() : null,
                'version' => 1,
            ]);

            $this->lifecycleService->recordAudit($requester, 'renewal.requested', 'contract_renewal_request', $req->id, $contract->contract_number, [
                'decision_type' => $decisionType,
                'status' => $req->status,
            ]);

            return $req;
        });
    }

    /**
     * Atomically approve, reject, defer, or cancel a renewal request.
     * Enforces:
     * - Employee NEVER approves own employment decision (even if holding an admin/approver role).
     * - Requester self-approval rejected (owner allowed only for OTHER employees, never self-employment).
     * - Stale optimistic lock version rejected with HTTP 409.
     * - Multi-process atomic conditional UPDATE prevents duplicate approvals and duplicate resulting agreements.
     * - Approval prepares an APPROVED linked contract without prematurely superseding the current active contract.
     */
    public function decide(
        User $approver,
        ContractRenewalRequest $request,
        string $outcome,
        string $reason,
        ?int $expectedVersion = null,
        ?string $followUpDate = null
    ): ContractRenewalRequest {
        if (! $approver->is_active || ! $approver->tenant_id || (int) $approver->tenant_id !== (int) $request->tenant_id) {
            abort(403, 'Akses lintas perusahaan ditolak.');
        }

        if (! $this->lifecycleService->canApproveContracts($approver)) {
            abort(403, 'Anda tidak memiliki wewenang untuk menyetujui keputusan kontrak.');
        }

        // H.12: Employee can NEVER approve their own employment decision
        if ((int) $request->user_id === (int) $approver->id) {
            abort(403, 'Karyawan tidak dapat menyetujui keputusan kontraknya sendiri.');
        }

        // Anti-self-approval guard for requester
        if ((int) $request->requested_by === (int) $approver->id && $approver->roleSlug() !== 'owner') {
            abort(403, 'Self-approval tidak diizinkan: pengaju tidak dapat menyetujui permintaannya sendiri.');
        }

        if ($request->employee && ! AccessScope::canAccessUser($approver, $request->employee)) {
            abort(403, 'Karyawan berada di luar cakupan wewenang Anda.');
        }

        if (! in_array($outcome, ['approved', 'rejected', 'deferred', 'cancelled'], true)) {
            throw ValidationException::withMessages(['outcome' => 'Keputusan tidak valid.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['decision_reason' => 'Alasan keputusan wajib dicatat untuk jejak audit.']);
        }

        return $this->lifecycleService->runSqliteSafeWrite(function () use ($approver, $request, $outcome, $reason, $expectedVersion, $followUpDate): ContractRenewalRequest {
            $current = ContractRenewalRequest::forTenant((int) $approver->tenant_id)->findOrFail($request->id);

            $openStatuses = [
                ContractRenewalRequest::STATUS_PENDING_REVIEW,
                ContractRenewalRequest::STATUS_EVALUATION_COMPLETED,
                ContractRenewalRequest::STATUS_RECOMMENDED,
                ContractRenewalRequest::STATUS_DEFERRED,
            ];
            if (! in_array($current->status, $openStatuses, true)) {
                throw new ConflictHttpException('Pengajuan ini sudah diputuskan sebelumnya (' . $current->statusLabel() . ').');
            }

            if ($expectedVersion !== null && (int) $current->version !== $expectedVersion) {
                throw new ConflictHttpException('Versi pengajuan sudah usang. Muat ulang halaman sebelum mengambil keputusan.');
            }

            $targetVersion = $expectedVersion ?? (int) $current->version;
            $evalSnapshot = null;
            if ($current->evaluation) {
                $criteria = is_array($current->evaluation->criteria_snapshot) ? $current->evaluation->criteria_snapshot : [];
                $scored = count(array_filter($criteria, fn ($c) => isset($c['score']) && $c['score'] !== null && $c['score'] !== ''));
                $evalSnapshot = [
                    'evaluation_id' => $current->evaluation->id,
                    'period_label' => $current->evaluation->period_label,
                    'status' => $current->evaluation->status,
                    'missing_data_policy' => $current->evaluation->missing_data_policy,
                    'criteria_count' => count($criteria),
                    'scored_criteria_count' => $scored,
                    'is_partial' => $scored < count($criteria),
                    'weighted_score' => $current->evaluation->weighted_score,
                    'revision' => $current->evaluation->revision,
                    'finalized_at' => $current->evaluation->finalized_at?->toIso8601String(),
                ];
            }

            // Atomic conditional UPDATE prevents duplicate concurrent approvals/rejections across OS processes
            $affected = ContractRenewalRequest::forTenant((int) $approver->tenant_id)
                ->where('id', $current->id)
                ->where('version', $targetVersion)
                ->whereIn('status', $openStatuses)
                ->update([
                    'status' => $outcome,
                    'approver_id' => $approver->id,
                    'decided_by' => $approver->id,
                    'decided_at' => now(),
                    'decision_reason' => trim($reason),
                    'evaluation_snapshot' => $evalSnapshot ? json_encode($evalSnapshot) : null,
                    'follow_up_date' => $outcome === 'deferred' && $followUpDate ? Carbon::parse($followUpDate)->toDateString() : $current->follow_up_date,
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                throw new ConflictHttpException('Konflik persetujuan terdeteksi: pengajuan ini telah diproses oleh approver lain.');
            }

            $fresh = ContractRenewalRequest::forTenant((int) $approver->tenant_id)->findOrFail($current->id);

            // On approval of renewal/transition: prepare an APPROVED linked contract.
            // NEVER prematurely supersedes or deactivates the current active agreement!
            if (
                $outcome === ContractRenewalRequest::STATUS_APPROVED
                && in_array($fresh->decision_type, ['renew', 'transition_permanent', 'transition_other'], true)
                && $fresh->resulting_contract_id === null
            ) {
                $oldContract = $fresh->contract;
                $proposedStart = $fresh->proposed_start_date
                    ? $fresh->proposed_start_date->toDateString()
                    : ($oldContract->end_date ? $oldContract->end_date->copy()->addDay()->toDateString() : now()->toDateString());
                $proposedType = $fresh->decision_type === 'transition_permanent'
                    ? 'permanent'
                    : ($fresh->proposed_agreement_type ?: $oldContract->agreement_type);
                $proposedEnd = $proposedType === 'permanent'
                    ? null
                    : ($fresh->proposed_end_date
                        ? $fresh->proposed_end_date->toDateString()
                        : Carbon::parse($proposedStart)->addMonths($fresh->proposed_duration_months ?: 12)->subDay()->toDateString());

                $newContract = $this->lifecycleService->createDraft($approver, $fresh->employee, [
                    'agreement_type' => $proposedType,
                    'start_date' => $proposedStart,
                    'end_date' => $proposedEnd,
                    'duration_months' => $fresh->proposed_duration_months,
                    'department_id' => $oldContract->department_id,
                    'position_id' => $oldContract->position_id,
                    'office_location_id' => $oldContract->office_location_id,
                    'reviewer_id' => $oldContract->reviewer_id,
                    'previous_contract_id' => $oldContract->id,
                    'internal_notes' => 'Dibuat otomatis dari persetujuan renewal #' . $fresh->id . '. Memerlukan aktivasi terotorisasi saat tanggal efektif berlaku.',
                ]);

                // Mark newly prepared contract as APPROVED (separate from ACTIVE; future effective dates are respected!)
                $newContract = $this->lifecycleService->transitionStatus(
                    $approver,
                    $newContract,
                    EmployeeContract::STATUS_APPROVED,
                    'Disiapkan dari persetujuan renewal #' . $fresh->id . ' (menunggu aktivasi terotorisasi).'
                );

                $fresh->update(['resulting_contract_id' => $newContract->id]);
                $fresh = $fresh->fresh();
            }

            $this->lifecycleService->recordAudit($approver, 'renewal.' . $outcome, 'contract_renewal_request', $fresh->id, $fresh->contract->contract_number, [
                'outcome' => $outcome,
                'decision_type' => $fresh->decision_type,
                'resulting_contract_id' => $fresh->resulting_contract_id,
                'reason' => trim($reason),
            ]);

            return $fresh;
        });
    }
}
