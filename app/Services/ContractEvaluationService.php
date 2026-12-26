<?php

namespace App\Services;

use App\Models\ContractEvaluation;
use App\Models\EmployeeContract;
use App\Models\EmployeeLifecyclePeriod;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ContractEvaluationService
{
    public function __construct(
        private readonly ContractLifecycleService $lifecycleService,
    ) {}

    /**
     * Create or update a draft evaluation with weighted criteria validation (total weight = 100%).
     * Strictly recalculates weighted_score server-side (ignoring any client-tampered final score),
     * enforces explicit missing-data policies, rejects duplicate criteria, and guards finalized immutability.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveEvaluation(
        User $evaluator,
        User $employee,
        array $data,
        ?ContractEvaluation $existing = null,
        ?int $expectedRevision = null
    ): ContractEvaluation {
        $this->assertEvaluatorCanEvaluate($evaluator, $employee);

        // Strip any client-tampered computed fields
        unset($data['weighted_score'], $data['total_weight'], $data['revision'], $data['finalized_at']);

        if ($existing) {
            if ((int) $existing->tenant_id !== (int) $evaluator->tenant_id) {
                abort(403, 'Evaluasi lintas perusahaan ditolak.');
            }
            if ($existing->status === ContractEvaluation::STATUS_FINALIZED) {
                throw ValidationException::withMessages([
                    'status' => 'Evaluasi yang sudah difinalisasi bersifat historis dan tidak dapat diubah. Buat evaluasi revisi baru jika diperlukan.',
                ]);
            }
        }

        $criteria = $this->validateAndNormalizeCriteria((array) ($data['criteria'] ?? []));
        $policy = (string) ($data['missing_data_policy'] ?? ContractEvaluation::POLICY_EXCLUDE_MISSING);
        if (! in_array($policy, [
            ContractEvaluation::POLICY_EXCLUDE_MISSING,
            ContractEvaluation::POLICY_REQUIRE_ALL,
            ContractEvaluation::POLICY_ZERO_IF_MISSING,
        ], true)) {
            throw ValidationException::withMessages([
                'missing_data_policy' => 'Kebijakan data evaluasi kosong tidak valid.',
            ]);
        }

        $finalize = ! empty($data['finalize']);
        $calc = $this->computeWeightedScore($criteria, $policy, $finalize);

        $contractId = ! empty($data['employee_contract_id']) ? (int) $data['employee_contract_id'] : null;
        if ($contractId !== null) {
            $validContract = EmployeeContract::forTenant((int) $evaluator->tenant_id)
                ->where('id', $contractId)
                ->where('user_id', $employee->id)
                ->exists();
            if (! $validContract) {
                throw ValidationException::withMessages(['employee_contract_id' => 'Kontrak tidak valid untuk karyawan ini.']);
            }
        }

        $periodId = ! empty($data['lifecycle_period_id']) ? (int) $data['lifecycle_period_id'] : null;
        if ($periodId !== null) {
            $validPeriod = EmployeeLifecyclePeriod::forTenant((int) $evaluator->tenant_id)
                ->where('id', $periodId)
                ->where('user_id', $employee->id)
                ->exists();
            if (! $validPeriod) {
                throw ValidationException::withMessages(['lifecycle_period_id' => 'Periode training/probation tidak valid untuk karyawan ini.']);
            }
        }

        $lmsSnapshot = $this->sanitizeLmsSnapshot($data['lms_payload_snapshot'] ?? null, (int) $evaluator->tenant_id, (int) $employee->id);

        return $this->lifecycleService->runSqliteSafeWrite(function () use ($evaluator, $employee, $data, $existing, $expectedRevision, $criteria, $policy, $finalize, $calc, $contractId, $periodId, $lmsSnapshot): ContractEvaluation {
            $payload = [
                'tenant_id' => $evaluator->tenant_id,
                'user_id' => $employee->id,
                'employee_contract_id' => $contractId,
                'lifecycle_period_id' => $periodId,
                'evaluation_type' => in_array($data['evaluation_type'] ?? '', ['training', 'probation', 'contract_review'], true) ? $data['evaluation_type'] : 'contract_review',
                'period_label' => trim((string) ($data['period_label'] ?? ('Evaluasi ' . now()->format('M Y')))),
                'evaluator_id' => $evaluator->id,
                'status' => $finalize ? ContractEvaluation::STATUS_FINALIZED : ContractEvaluation::STATUS_DRAFT,
                'missing_data_policy' => $policy,
                'criteria_snapshot' => $criteria,
                'total_weight' => 100.00,
                'weighted_score' => $calc['weighted_score'],
                'confidential_comments' => $data['confidential_comments'] ?? null,
                'employee_visible_summary' => $data['employee_visible_summary'] ?? null,
                'is_visible_to_employee' => (bool) ($data['is_visible_to_employee'] ?? false),
                'lms_payload_snapshot' => $lmsSnapshot,
                'finalized_at' => $finalize ? now() : null,
            ];

            if ($existing) {
                $current = ContractEvaluation::forTenant((int) $evaluator->tenant_id)->findOrFail($existing->id);
                if ($current->status === ContractEvaluation::STATUS_FINALIZED) {
                    throw new ConflictHttpException('Evaluasi sudah difinalisasi oleh proses lain dan bersifat historis.');
                }
                $targetRevision = $expectedRevision ?? (int) $current->revision;
                $updateRow = $payload;
                $updateRow['criteria_snapshot'] = json_encode($criteria);
                $updateRow['lms_payload_snapshot'] = $lmsSnapshot !== null ? json_encode($lmsSnapshot) : null;
                $updateRow['revision'] = DB::raw('revision + 1');
                $updateRow['updated_at'] = now();

                $affected = ContractEvaluation::forTenant((int) $evaluator->tenant_id)
                    ->where('id', $current->id)
                    ->where('status', ContractEvaluation::STATUS_DRAFT)
                    ->where('revision', $targetRevision)
                    ->update($updateRow);

                if ($affected !== 1) {
                    throw new ConflictHttpException('Konflik revisi evaluasi: draft evaluasi telah diubah secara bersamaan.');
                }

                $eval = ContractEvaluation::forTenant((int) $evaluator->tenant_id)->findOrFail($current->id);
                $action = $finalize ? 'evaluation.finalized' : 'evaluation.revised';
            } else {
                $payload['revision'] = 1;
                $eval = ContractEvaluation::create($payload);
                $action = $finalize ? 'evaluation.finalized' : 'evaluation.created';
            }

            $this->lifecycleService->recordAudit($evaluator, $action, 'contract_evaluation', $eval->id, $eval->period_label, [
                'employee_id' => $employee->id,
                'status' => $eval->status,
                'missing_data_policy' => $policy,
                'scored_criteria_count' => $calc['scored_count'],
                'total_criteria_count' => $calc['total_count'],
                'is_partial' => $calc['is_partial'],
                'weighted_score' => $eval->weighted_score,
                'revision' => $eval->revision,
            ]);

            return $eval;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawCriteria
     * @return list<array{key: string, label: string, weight: float, score: float|null, evidence: string|null, source: string}>
     */
    public function validateAndNormalizeCriteria(array $rawCriteria): array
    {
        if ($rawCriteria === []) {
            throw ValidationException::withMessages([
                'criteria' => 'Minimal satu kriteria evaluasi harus dikonfigurasi.',
            ]);
        }

        if (count($rawCriteria) > 25) {
            throw ValidationException::withMessages([
                'criteria' => 'Jumlah kriteria evaluasi maksimal 25 item.',
            ]);
        }

        $normalized = [];
        $seenKeys = [];
        $seenLabels = [];
        $totalWeight = 0.0;

        foreach ($rawCriteria as $idx => $item) {
            $label = trim((string) ($item['label'] ?? ''));
            $weight = isset($item['weight']) ? (float) $item['weight'] : 0.0;
            if ($label === '' || $weight <= 0 || $weight > 100) {
                throw ValidationException::withMessages([
                    "criteria.{$idx}" => 'Setiap kriteria harus memiliki label valid dan bobot antara 0.01% hingga 100%.',
                ]);
            }

            $key = trim((string) ($item['key'] ?? ('criterion_' . ($idx + 1))));
            $normKey = strtolower($key);
            $normLabel = strtolower(preg_replace('/\s+/', ' ', $label) ?? $label);
            if (isset($seenKeys[$normKey]) || isset($seenLabels[$normLabel])) {
                throw ValidationException::withMessages([
                    "criteria.{$idx}" => 'Kriteria evaluasi duplikat tidak diizinkan (' . $label . ').',
                ]);
            }
            $seenKeys[$normKey] = true;
            $seenLabels[$normLabel] = true;

            $score = null;
            if (array_key_exists('score', $item) && $item['score'] !== '' && $item['score'] !== null) {
                if (! is_numeric($item['score'])) {
                    throw ValidationException::withMessages([
                        "criteria.{$idx}.score" => 'Skor evaluasi harus berupa angka valid.',
                    ]);
                }
                $s = (float) $item['score'];
                if ($s < 0 || $s > 100) {
                    throw ValidationException::withMessages([
                        "criteria.{$idx}.score" => 'Skor evaluasi harus berada dalam rentang 0 sampai 100.',
                    ]);
                }
                $score = round($s, 2);
            }

            $totalWeight += $weight;
            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'weight' => round($weight, 2),
                'score' => $score,
                'evidence' => ! empty($item['evidence']) ? trim((string) $item['evidence']) : null,
                // PM-D04: Until Phase 7O server-side LMS verifier exists, all evaluated criteria are strictly manual.
                'source' => 'manual',
            ];
        }

        if (abs($totalWeight - 100.0) > 0.05) {
            throw ValidationException::withMessages([
                'criteria' => 'Total bobot kriteria evaluasi wajib tepat 100% (saat ini: ' . round($totalWeight, 2) . '%).',
            ]);
        }

        return $normalized;
    }

    /**
     * @param  list<array{key: string, label: string, weight: float, score: float|null, evidence: string|null, source: string}>  $criteria
     * @return array{weighted_score: float|null, scored_count: int, total_count: int, is_partial: bool}
     */
    public function computeWeightedScore(array $criteria, string $policy, bool $finalize): array
    {
        $totalCount = count($criteria);
        $missingCount = 0;
        $scoredCount = 0;
        $scoredWeight = 0.0;
        $weightedSum = 0.0;

        foreach ($criteria as $c) {
            if ($c['score'] === null) {
                $missingCount++;
                if ($policy === ContractEvaluation::POLICY_ZERO_IF_MISSING) {
                    $scoredWeight += $c['weight'];
                }
            } else {
                $scoredCount++;
                $scoredWeight += $c['weight'];
                $weightedSum += ($c['score'] * $c['weight']);
            }
        }

        // H.11: Never produce a misleading completed numeric score when ALL criteria are missing!
        if ($scoredCount === 0) {
            if ($finalize) {
                throw ValidationException::withMessages([
                    'criteria' => 'Semua kriteria evaluasi masih kosong. Minimal satu kriteria wajib dinilai sebelum finalisasi.',
                ]);
            }

            return [
                'weighted_score' => null,
                'scored_count' => 0,
                'total_count' => $totalCount,
                'is_partial' => true,
            ];
        }

        if ($finalize && $policy === ContractEvaluation::POLICY_REQUIRE_ALL && $missingCount > 0) {
            throw ValidationException::withMessages([
                'criteria' => 'Kebijakan "wajib semua kriteria" aktif: lengkapi seluruh skor (' . $missingCount . ' kriteria masih kosong) sebelum finalisasi evaluasi.',
            ]);
        }

        return [
            'weighted_score' => $scoredWeight > 0.0 ? round($weightedSum / $scoredWeight, 2) : null,
            'scored_count' => $scoredCount,
            'total_count' => $totalCount,
            'is_partial' => $missingCount > 0,
        ];
    }

    private function assertEvaluatorCanEvaluate(User $evaluator, User $employee): void
    {
        if (! $evaluator->is_active || $evaluator->isSuperadmin() || $evaluator->isApplicant() || ! $evaluator->tenant_id) {
            abort(403, 'Penilai tidak memiliki wewenang evaluasi.');
        }
        if ((int) $evaluator->tenant_id !== (int) $employee->tenant_id || $employee->account_type !== 'company') {
            abort(403, 'Evaluasi lintas perusahaan ditolak.');
        }
        if ((int) $evaluator->id === (int) $employee->id) {
            abort(403, 'Karyawan tidak dapat menilai evaluasi kontraknya sendiri.');
        }

        $canEvaluate = $this->lifecycleService->canManageContracts($evaluator)
            || $this->lifecycleService->canApproveContracts($evaluator)
            || $evaluator->hasPermission('performance.review_team')
            || in_array($evaluator->roleSlug(), ['owner', 'hr_manager', 'office_manager', 'factory_supervisor'], true);

        if (! $canEvaluate || ! AccessScope::canAccessUser($evaluator, $employee)) {
            abort(403, 'Anda tidak memiliki cakupan wewenang untuk menilai karyawan ini.');
        }
    }

    /**
     * Fail-closed future Phase 7O LMS integration snapshot boundary (H.16 & PM-D04).
     *
     * Because Phase 7O Lightweight LMS is not yet implemented, NO client-supplied payload can
     * self-assert verification_status='verified', trusted source_record_id, quiz scores, or
     * learning completion progress. Cross-tenant/cross-employee payloads are rejected outright,
     * and any submitted LMS metadata is stripped to an explicit server-authored unavailable state.
     *
     * @return array<string, mixed>|null
     */
    private function sanitizeLmsSnapshot(mixed $raw, int $tenantId, int $employeeId): ?array
    {
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        if (isset($raw['tenant_id']) && (int) $raw['tenant_id'] !== $tenantId) {
            throw ValidationException::withMessages(['lms_payload_snapshot' => 'Metadata sumber LMS tidak sesuai dengan perusahaan aktif.']);
        }
        if (isset($raw['employee_id']) && (int) $raw['employee_id'] !== $employeeId) {
            throw ValidationException::withMessages(['lms_payload_snapshot' => 'Metadata sumber LMS tidak sesuai dengan karyawan yang dievaluasi.']);
        }

        return [
            'source_module' => 'phase_7o_lms',
            'source_record_id' => null,
            'tenant_id' => $tenantId,
            'employee_id' => $employeeId,
            'assessment_date' => null,
            'result_version' => null,
            'verification_status' => 'unavailable',
            'server_verified' => false,
            'reason' => 'phase_7o_lms_not_installed',
        ];
    }
}
