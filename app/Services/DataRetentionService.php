<?php

namespace App\Services;

use App\Models\DataRetentionPolicy;
use App\Models\ExportRequest;
use App\Models\ImportBatch;
use Illuminate\Support\Facades\Schema;

/**
 * Data Classification, Retention Evaluation & Privacy Foundation (Checkpoints 5.23 & 5.24).
 * Strictly read-only dry-run evaluation for business/audit data; NEVER automatically purges
 * historical employee, payroll, recruitment, or audit records.
 */
class DataRetentionService
{
    /**
     * @return array<string, array{label: string, classification: string, default_days: int, purgeable: bool}>
     */
    public static function dataClasses(): array
    {
        return [
            'export_files' => ['label' => 'Temporary Export Files', 'classification' => 'confidential', 'default_days' => 1, 'purgeable' => true],
            'import_source_files' => ['label' => 'Import Source Files', 'classification' => 'confidential', 'default_days' => 30, 'purgeable' => true],
            'import_validation_results' => ['label' => 'Import Validation Results', 'classification' => 'internal', 'default_days' => 90, 'purgeable' => false],
            'session_records' => ['label' => 'User Security Sessions', 'classification' => 'restricted', 'default_days' => 90, 'purgeable' => true],
            'notifications' => ['label' => 'In-App Notifications', 'classification' => 'internal', 'default_days' => 180, 'purgeable' => false],
            'activity_logs' => ['label' => 'Operational Activity Logs', 'classification' => 'internal', 'default_days' => 365, 'purgeable' => false],
            'audit_logs' => ['label' => 'Security Audit Trail (Statutory/Hold)', 'classification' => 'restricted', 'default_days' => 2555, 'purgeable' => false],
            'employee_documents' => ['label' => 'Employee Private Documents', 'classification' => 'restricted', 'default_days' => 1825, 'purgeable' => false],
            'recruitment_records' => ['label' => 'Recruitment Candidate Records', 'classification' => 'confidential', 'default_days' => 365, 'purgeable' => false],
            'payroll_records' => ['label' => 'Finalized Payroll & Payslips', 'classification' => 'restricted', 'default_days' => 3650, 'purgeable' => false],
        ];
    }

    /**
     * Dry-run retention evaluation for a tenant (never deletes historical records).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function dryRunEvaluate(int $tenantId): array
    {
        $policies = Schema::hasTable('data_retention_policies')
            ? DataRetentionPolicy::query()->where('tenant_id', $tenantId)->get()->keyBy('data_class')
            : collect();

        $report = [];
        foreach (self::dataClasses() as $class => $meta) {
            $policy = $policies->get($class);
            $days = $policy ? (int) $policy->retention_days : $meta['default_days'];
            $legalHold = $policy ? (bool) $policy->legal_hold : false;
            $cutoff = now()->subDays($days);

            $eligibleCount = 0;
            if (! $legalHold) {
                if ($class === 'export_files' && Schema::hasTable('export_requests')) {
                    $eligibleCount = ExportRequest::query()->where('tenant_id', $tenantId)->where('expires_at', '<=', now())->count();
                } elseif ($class === 'import_source_files' && Schema::hasTable('import_batches')) {
                    $eligibleCount = ImportBatch::query()->where('tenant_id', $tenantId)->where('created_at', '<=', $cutoff)->count();
                }
            }

            $report[$class] = [
                'label' => $meta['label'],
                'classification' => $policy?->classification ?? $meta['classification'],
                'retention_days' => $days,
                'legal_hold' => $legalHold,
                'auto_purge_enabled' => false, // Always disabled by policy in Phase 5
                'dry_run_eligible_count' => $eligibleCount,
            ];
        }

        return $report;
    }
}
