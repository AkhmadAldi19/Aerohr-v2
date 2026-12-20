<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\ImportRowResult;
use App\Models\JobApplication;
use App\Models\JobVacancy;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\WorkShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Centralized 10-stage Enterprise Data Import Service (Checkpoints 5.1, 5.3–5.8, 5.13–5.15).
 * Enforces Upload -> Parse -> Normalize -> Validate -> Preview -> Explicit Confirmation -> Process -> Reconcile -> Audit -> Result.
 */
class DataImportService
{
    public const CONFLICT_POLICIES = ['create_only', 'skip_existing', 'update_allowed', 'reject_conflicts'];

    public const EXECUTION_MODES = ['atomic', 'partial'];

    public const BLANK_POLICIES = ['ignore', 'clear_allowed'];

    /**
     * Stage 1–7: Parse, validate, detect duplicates, and generate a non-mutating ImportBatch preview.
     */
    public static function createPreviewFromBinary(
        User $actor,
        string $domain,
        string $binary,
        string $originalFilename,
        string $format,
        string $conflictPolicy = 'skip_existing',
        ?string $executionMode = null,
        string $blankPolicy = 'ignore'
    ): ImportBatch {
        $def = DataTemplateRegistry::get($domain);
        if (! $def) {
            throw new RuntimeException("Domain impor tidak dikenal: {$domain}");
        }
        self::assertAuthorized($actor, $def);

        if (! in_array($conflictPolicy, self::CONFLICT_POLICIES, true)) {
            $conflictPolicy = 'skip_existing';
        }
        $execMode = in_array($executionMode, self::EXECUTION_MODES, true)
            ? $executionMode
            : (string) ($def['default_execution_mode'] ?? 'atomic');
        if (! in_array($blankPolicy, self::BLANK_POLICIES, true)) {
            $blankPolicy = 'ignore';
        }

        $parsed = SpreadsheetSecurityService::parseSpreadsheet($binary, $format);
        $maxImportRows = max(1, (int) config('aerohr.limits.max_import_rows', 10000));
        if ($parsed['total_rows'] > $maxImportRows) {
            throw new RuntimeException("Jumlah baris impor ({$parsed['total_rows']}) melebihi batas sistem ({$maxImportRows} baris).");
        }
        $missingHeaders = array_values(array_diff($def['required'], $parsed['headers']));
        if ($missingHeaders !== []) {
            throw new RuntimeException('Header wajib tidak ditemukan: '.implode(', ', $missingHeaders));
        }

        $checksum = hash('sha256', $binary);
        $correlationId = Str::uuid()->toString();
        $tenantId = (int) $actor->tenant_id;
        $storagePath = "private/imports/tenant_{$tenantId}/".Str::uuid().'.'.$format;
        Storage::disk('local')->put($storagePath, $binary);

        $batch = ImportBatch::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $actor->id,
            'domain' => $domain,
            'template_version' => (string) $def['version'],
            'original_filename' => mb_substr($originalFilename, 0, 180),
            'storage_path' => $storagePath,
            'file_checksum' => $checksum,
            'file_format' => $format,
            'conflict_policy' => $conflictPolicy,
            'execution_mode' => $execMode,
            'blank_policy' => $blankPolicy,
            'status' => 'validating',
            'validation_version' => 1,
            'total_rows' => $parsed['total_rows'],
            'correlation_id' => $correlationId,
        ]);

        $seenKeys = [];
        $counts = ['valid' => 0, 'invalid' => 0, 'duplicate' => 0, 'warning' => 0, 'proposed_create' => 0, 'proposed_update' => 0, 'proposed_skip' => 0];
        $rowInserts = [];
        $now = now();

        foreach ($parsed['rows'] as $idx => $row) {
            $rowNum = $idx + 2; // 1-based + header row
            $eval = self::validateRow($tenantId, $domain, $row, $conflictPolicy, $seenKeys);
            $status = $eval['status'];
            $action = $eval['action'];

            if ($status === 'valid') {
                $counts['valid']++;
            } elseif ($status === 'invalid') {
                $counts['invalid']++;
            } elseif ($status === 'duplicate') {
                $counts['duplicate']++;
            } elseif ($status === 'warning') {
                $counts['warning']++;
                $counts['valid']++;
            }

            if ($action === 'create') {
                $counts['proposed_create']++;
            } elseif ($action === 'update') {
                $counts['proposed_update']++;
            } elseif ($action === 'skip') {
                $counts['proposed_skip']++;
            }

            $rowInserts[] = [
                'tenant_id' => $tenantId,
                'import_batch_id' => $batch->id,
                'row_number' => $rowNum,
                'status' => $status,
                'action' => $action,
                'target_type' => $eval['target_type'],
                'target_id' => $eval['target_id'],
                'record_key' => $eval['record_key'],
                'normalized_data' => json_encode($eval['normalized'], JSON_UNESCAPED_UNICODE),
                'messages' => json_encode($eval['messages'], JSON_UNESCAPED_UNICODE),
                'changed_fields' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($rowInserts) >= 250) {
                ImportRowResult::query()->insert($rowInserts);
                $rowInserts = [];
            }
        }

        if ($rowInserts !== []) {
            ImportRowResult::query()->insert($rowInserts);
        }

        $batch->update([
            'status' => 'ready_for_confirmation',
            'valid_rows' => $counts['valid'],
            'invalid_rows' => $counts['invalid'],
            'duplicate_rows' => $counts['duplicate'],
            'warning_rows' => $counts['warning'],
            'preview_summary' => [
                'proposed_create' => $counts['proposed_create'],
                'proposed_update' => $counts['proposed_update'],
                'proposed_skip' => $counts['proposed_skip'],
                'headers' => $parsed['headers'],
            ],
        ]);

        ActivityNotificationService::audit(
            $actor,
            'import.preview_generated',
            "{$domain} #{$batch->id}",
            "Preview impor {$domain}: total={$parsed['total_rows']}, valid={$counts['valid']}, invalid={$counts['invalid']}, duplicate={$counts['duplicate']}",
            'ImportBatch',
            $batch->id
        );

        return $batch->fresh();
    }

    /**
     * Stage 8–10: Explicitly confirm and execute a validated ImportBatch with atomic concurrency claim.
     */
    public static function confirmAndExecute(
        User $actor,
        ImportBatch $batch,
        string $expectedChecksum,
        int $expectedValidationVersion
    ): ImportBatch {
        if ((int) $batch->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant terhadap batch impor ditolak.');
        }

        $def = DataTemplateRegistry::get($batch->domain);
        if (! $def) {
            throw new RuntimeException('Domain impor tidak valid.');
        }
        self::assertAuthorized($actor, $def);

        if (! hash_equals((string) $batch->file_checksum, $expectedChecksum)) {
            throw new RuntimeException('Checksum file tidak cocok dengan preview yang dikonfirmasi.');
        }
        if ((int) $batch->validation_version !== $expectedValidationVersion) {
            throw new RuntimeException('Versi validasi preview sudah kedaluwarsa. Harap validasi ulang.');
        }

        // Atomic concurrency claim prevents duplicate or concurrent confirmation
        $claimed = ImportBatch::query()
            ->where('id', $batch->id)
            ->where('tenant_id', $actor->tenant_id)
            ->where('status', 'ready_for_confirmation')
            ->update([
                'status' => 'processing',
                'confirmed_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            throw new RuntimeException('Batch impor sudah diproses, dibatalkan, atau tidak siap dikonfirmasi.');
        }

        $batch = $batch->fresh();
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $createdIds = [];
        $updatedIds = [];

        $runRows = function () use ($actor, $batch, &$created, &$updated, &$skipped, &$failed, &$createdIds, &$updatedIds): void {
            \App\Support\TenantContext::runAs((int) $batch->tenant_id, function () use ($actor, $batch, &$created, &$updated, &$skipped, &$failed, &$createdIds, &$updatedIds): void {
            ImportRowResult::query()
                ->where('import_batch_id', $batch->id)
                ->orderBy('row_number')
                ->chunk(200, function ($rows) use ($actor, $batch, &$created, &$updated, &$skipped, &$failed, &$createdIds, &$updatedIds): void {
                    foreach ($rows as $row) {
                        if ($row->action === 'skip') {
                            $row->update(['status' => 'skipped']);
                            $skipped++;
                            continue;
                        }
                        if ($row->status === 'invalid' || $row->action === 'reject') {
                            if ($batch->execution_mode === 'atomic') {
                                throw new RuntimeException("Baris #{$row->row_number} gagal validasi pada mode atomik: ".implode('; ', (array) $row->messages));
                            }
                            $row->update(['status' => 'failed']);
                            $failed++;
                            continue;
                        }

                        try {
                            $res = self::applyRow($actor, $batch, $row);
                            $row->update([
                                'status' => $res['status'],
                                'target_type' => $res['target_type'],
                                'target_id' => $res['target_id'],
                                'changed_fields' => $res['changed_fields'],
                                'messages' => $res['messages'],
                            ]);
                            if ($res['status'] === 'created') {
                                $created++;
                                $createdIds[] = $res['target_id'];
                            } elseif ($res['status'] === 'updated') {
                                $updated++;
                                $updatedIds[] = $res['target_id'];
                            } else {
                                $skipped++;
                            }
                        } catch (Throwable $e) {
                            if ($batch->execution_mode === 'atomic') {
                                throw $e;
                            }
                            $row->update([
                                'status' => 'failed',
                                'messages' => array_merge((array) $row->messages, [$e->getMessage()]),
                            ]);
                            $failed++;
                        }
                    }
                });
            });
        };

        try {
            if ($batch->execution_mode === 'atomic') {
                DB::transaction($runRows);
            } else {
                $runRows();
            }

            $finalStatus = $failed > 0 ? 'completed_with_errors' : 'completed';
            $batch->update([
                'status' => $finalStatus,
                'created_rows' => $created,
                'updated_rows' => $updated,
                'skipped_rows' => $skipped,
                'failed_rows' => $failed,
                'completed_at' => now(),
                'reconciliation_summary' => [
                    'created_count' => $created,
                    'updated_count' => $updated,
                    'skipped_count' => $skipped,
                    'failed_count' => $failed,
                    'created_ids_sample' => array_slice($createdIds, 0, 50),
                    'updated_ids_sample' => array_slice($updatedIds, 0, 50),
                    'recovery_note' => 'Record yang telah direferensikan payroll final/transaksi lanjutan tidak dapat di-rollback otomatis; gunakan alur penyesuaian resmi.',
                ],
            ]);
        } catch (Throwable $e) {
            $batch->update([
                'status' => 'failed',
                'failed_rows' => max(1, $batch->invalid_rows),
                'completed_at' => now(),
                'reconciliation_summary' => [
                    'error' => mb_substr($e->getMessage(), 0, 240),
                    'atomic_rolled_back' => $batch->execution_mode === 'atomic',
                ],
            ]);
        }

        $batch = $batch->fresh();
        ActivityNotificationService::audit(
            $actor,
            'import.executed',
            "{$batch->domain} #{$batch->id}",
            "Status={$batch->status}, created={$batch->created_rows}, updated={$batch->updated_rows}, skipped={$batch->skipped_rows}, failed={$batch->failed_rows}",
            'ImportBatch',
            $batch->id
        );

        NotificationDispatcher::dispatchAfterCommit(
            $actor,
            "Impor {$batch->domain}: ".strtoupper($batch->status),
            "Batch #{$batch->id} selesai diproses (Dibuat: {$batch->created_rows}, Diperbarui: {$batch->updated_rows}, Dilewati: {$batch->skipped_rows}, Gagal: {$batch->failed_rows}).",
            'hr',
            '/app/data-center',
            [
                'priority' => $batch->status === 'failed' ? 'important' : 'normal',
                'event_type' => 'import.'.$batch->status,
                'subject_type' => 'ImportBatch',
                'subject_id' => $batch->id,
                'dedup_key' => "import:{$batch->id}:{$batch->status}",
                'correlation_id' => $batch->correlation_id,
            ]
        );

        return $batch;
    }

    /**
     * Safely mark a crashed/interrupted 'processing' batch (>15 minutes stale) as failed so it never stays stuck.
     */
    public static function recoverStaleProcessingBatch(User $actor, ImportBatch $batch, int $staleMinutes = 15): bool
    {
        if ((int) $batch->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant terhadap batch impor ditolak.');
        }

        $cutoff = now()->subMinutes(max(1, $staleMinutes));
        $updated = ImportBatch::query()
            ->where('id', $batch->id)
            ->where('tenant_id', $actor->tenant_id)
            ->where('status', 'processing')
            ->where('updated_at', '<=', $cutoff)
            ->update([
                'status' => 'failed',
                'completed_at' => now(),
                'reconciliation_summary' => json_encode([
                    'recovered_from_stale_processing' => true,
                    'note' => 'Batch terhenti saat processing dan ditandai gagal secara aman tanpa duplikasi baris.',
                ], JSON_UNESCAPED_UNICODE),
            ]);

        if ($updated === 1) {
            ActivityNotificationService::audit($actor, 'import.stale_recovered', "{$batch->domain} #{$batch->id}", 'Batch impor yang terhenti berhasil dipulihkan ke status failed', 'ImportBatch', $batch->id);

            return true;
        }

        return false;
    }

    public static function buildErrorReportCsv(ImportBatch $batch): string
    {
        $headers = ['row_number', 'status', 'action', 'record_key', 'messages'];
        $rows = [];
        foreach (ImportRowResult::query()->where('import_batch_id', $batch->id)->whereIn('status', ['invalid', 'duplicate', 'failed', 'warning'])->orderBy('row_number')->get() as $r) {
            $rows[] = [
                $r->row_number,
                $r->status,
                $r->action,
                $r->record_key ?? '-',
                implode(' | ', (array) $r->messages),
            ];
        }

        return SpreadsheetSecurityService::generateCsv($headers, $rows, [0]);
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private static function assertAuthorized(User $actor, array $def): void
    {
        if (! $actor->is_active || ! $actor->tenant_id || ! $actor->tenant?->is_active) {
            throw new RuntimeException('Akun atau tenant tidak aktif.');
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission($def['required_permissions'])) {
            throw new RuntimeException('Anda tidak memiliki izin untuk mengimpor domain ini.');
        }
        if (! empty($def['required_module']) && ! EntitlementService::isModuleEnabled($actor->tenant, (string) $def['required_module'])) {
            throw new RuntimeException('Modul untuk domain impor ini tidak aktif pada langganan tenant.');
        }
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, bool>  $seenKeys
     * @return array{status: string, action: string, target_type: ?string, target_id: ?int, record_key: ?string, normalized: array<string, mixed>, messages: list<string>}
     */
    private static function validateRow(int $tenantId, string $domain, array $row, string $conflictPolicy, array &$seenKeys): array
    {
        $messages = [];
        $status = 'valid';
        $action = 'create';
        $targetType = null;
        $targetId = null;
        $key = null;
        $normalized = $row;

        if ($domain === 'employees') {
            $code = trim($row['employee_code'] ?? '');
            $name = trim($row['name'] ?? '');
            $email = strtolower(trim($row['email'] ?? ''));
            $deptName = trim($row['department_name'] ?? '');
            $key = $code ?: $email;

            if ($code === '' || $name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $deptName === '') {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['employee_code, name, email valid, dan department_name wajib diisi.']];
            }
            if (isset($seenKeys['code:'.$code]) || isset($seenKeys['email:'.$email])) {
                return ['status' => 'duplicate', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Duplikat employee_code atau email di dalam file impor.']];
            }
            $seenKeys['code:'.$code] = true;
            $seenKeys['email:'.$email] = true;

            $dept = Department::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [strtolower($deptName)])->first();
            if (! $dept) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ["Divisi '{$deptName}' tidak ditemukan pada tenant ini."]];
            }
            $normalized['department_id'] = $dept->id;
            $normalized['email'] = $email;

            if (! empty($row['manager_code']) && $row['manager_code'] === $code) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Circular reporting hierarchy: karyawan tidak boleh menjadi atasan dirinya sendiri.']];
            }

            $existing = User::query()->where('tenant_id', $tenantId)->where(function ($q) use ($code, $email): void {
                $q->where('employee_code', $code)->orWhere('email', $email);
            })->first();

            $targetType = 'User';
            if ($existing) {
                $targetId = $existing->id;
                [$status, $action, $messages] = self::resolveConflict($conflictPolicy, 'Karyawan sudah ada');
            }
        } elseif ($domain === 'departments') {
            $name = trim($row['name'] ?? '');
            $key = strtolower($name);
            if ($name === '') {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'Department', 'target_id' => null, 'record_key' => null, 'normalized' => $normalized, 'messages' => ['Nama divisi wajib diisi.']];
            }
            if (! empty($row['parent_department_name']) && strtolower(trim($row['parent_department_name'])) === $key) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'Department', 'target_id' => null, 'record_key' => $name, 'normalized' => $normalized, 'messages' => ['Circular hierarchy: parent_department_name tidak boleh sama dengan nama divisi sendiri.']];
            }
            if (isset($seenKeys['dept:'.$key])) {
                return ['status' => 'duplicate', 'action' => 'reject', 'target_type' => 'Department', 'target_id' => null, 'record_key' => $name, 'normalized' => $normalized, 'messages' => ['Duplikat nama divisi di dalam file.']];
            }
            $seenKeys['dept:'.$key] = true;

            $existing = Department::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [$key])->first();
            $targetType = 'Department';
            if ($existing) {
                $targetId = $existing->id;
                [$status, $action, $messages] = self::resolveConflict($conflictPolicy, 'Divisi sudah ada');
            }
        } elseif ($domain === 'shifts') {
            $name = trim($row['name'] ?? '');
            $start = trim($row['start_time'] ?? '');
            $end = trim($row['end_time'] ?? '');
            $key = strtolower($name);
            if ($name === '' || ! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end)) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'WorkShift', 'target_id' => null, 'record_key' => $name, 'normalized' => $normalized, 'messages' => ['name, start_time (HH:MM), dan end_time (HH:MM) wajib valid.']];
            }
            $existing = WorkShift::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [$key])->first();
            $targetType = 'WorkShift';
            if ($existing) {
                $targetId = $existing->id;
                [$status, $action, $messages] = self::resolveConflict($conflictPolicy, 'Shift sudah ada');
            }
        } elseif ($domain === 'attendance') {
            $code = trim($row['employee_code'] ?? '');
            $date = trim($row['attendance_date'] ?? '');
            $clockIn = trim($row['clock_in'] ?? '');
            $key = "{$code}@{$date}";
            $emp = User::query()->where('tenant_id', $tenantId)->where('employee_code', $code)->first();
            if (! $emp || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! preg_match('/^\d{2}:\d{2}$/', $clockIn)) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'AttendanceLog', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['employee_code valid, attendance_date (YYYY-MM-DD), dan clock_in (HH:MM) wajib valid.']];
            }
            if (isset($seenKeys['att:'.$key])) {
                return ['status' => 'duplicate', 'action' => 'reject', 'target_type' => 'AttendanceLog', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Duplikat absensi karyawan pada tanggal yang sama di dalam file.']];
            }
            $seenKeys['att:'.$key] = true;

            // Never allow overwriting attendance inside a locked/approved/paid payroll period
            $monthKey = substr($date, 0, 7);
            $lockedPayroll = PayrollRun::query()
                ->where('tenant_id', $tenantId)
                ->where(function ($q): void {
                    $q->where('is_locked', true)->orWhereIn('status', ['Approved', 'Paid', 'Locked']);
                })
                ->where(function ($q) use ($monthKey, $date): void {
                    $q->where('period', $monthKey)
                        ->orWhere(function ($sub) use ($date): void {
                            $sub->whereNotNull('cutoff_start_date')
                                ->whereNotNull('cutoff_end_date')
                                ->whereDate('cutoff_start_date', '<=', $date)
                                ->whereDate('cutoff_end_date', '>=', $date);
                        });
                })
                ->exists();
            if ($lockedPayroll) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'AttendanceLog', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Periode payroll untuk tanggal ini sudah dikunci/final; impor absensi ditolak.']];
            }

            $normalized['user_id'] = $emp->id;
            $existing = AttendanceLog::query()->where('tenant_id', $tenantId)->where('user_id', $emp->id)->whereDate('attendance_date', $date)->first();
            $targetType = 'AttendanceLog';
            if ($existing) {
                $targetId = $existing->id;
                [$status, $action, $messages] = self::resolveConflict($conflictPolicy, 'Catatan absensi sudah ada');
            }
        } elseif ($domain === 'leave_balances') {
            $code = trim($row['employee_code'] ?? '');
            $mode = trim($row['mode'] ?? '');
            $days = $row['days'] ?? '';
            $reason = trim($row['reason'] ?? '');
            $key = "{$code}:{$mode}";
            $emp = User::query()->where('tenant_id', $tenantId)->where('employee_code', $code)->first();
            if (! $emp || ! in_array($mode, ['opening_balance', 'adjustment'], true) || ! is_numeric($days) || $reason === '') {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['employee_code valid, mode (opening_balance/adjustment), days numerik, dan reason wajib diisi.']];
            }
            $resulting = $mode === 'opening_balance' ? (int) $days : ((int) $emp->leave_balance + (int) $days);
            if ($resulting < 0) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => $emp->id, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Saldo cuti hasil penyesuaian tidak boleh negatif.']];
            }
            $normalized['user_id'] = $emp->id;
            $normalized['resulting_balance'] = $resulting;
            $targetType = 'User';
            $targetId = $emp->id;
            $action = 'update';
        } elseif ($domain === 'compensation') {
            $code = trim($row['employee_code'] ?? '');
            $basis = strtolower(trim($row['salary_basis'] ?? 'monthly'));
            $salary = $row['base_salary'] ?? '';
            $groupCode = trim($row['payroll_group_code'] ?? '');
            $key = $code;
            $emp = User::query()->where('tenant_id', $tenantId)->where('employee_code', $code)->first();
            if (! $emp || ! in_array($basis, ['monthly', 'daily', 'hourly'], true) || ! is_numeric($salary) || (float) $salary < 0) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['employee_code valid, salary_basis (monthly/daily/hourly), dan base_salary >= 0 wajib valid.']];
            }
            if ($groupCode !== '') {
                $pg = PayrollGroup::query()->where('tenant_id', $tenantId)->where('code', $groupCode)->first();
                if (! $pg) {
                    return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => $emp->id, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ["Payroll Group '{$groupCode}' tidak ditemukan."]];
                }
                if ($basis === 'monthly' && in_array($pg->payroll_frequency, ['weekly', 'biweekly'], true)) {
                    return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'User', 'target_id' => $emp->id, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['Konversi otomatis gaji bulanan ke frekuensi mingguan/2-mingguan ditolak demi keamanan finansial.']];
                }
                $normalized['payroll_group_id'] = $pg->id;
            }
            $normalized['user_id'] = $emp->id;
            $normalized['salary_basis'] = $basis;
            $normalized['base_salary'] = (int) round((float) $salary);
            $targetType = 'User';
            $targetId = $emp->id;
            $action = 'update';
        } elseif ($domain === 'recruitment') {
            $vacancyTitle = trim($row['vacancy_title'] ?? '');
            $name = trim($row['applicant_name'] ?? '');
            $email = strtolower(trim($row['applicant_email'] ?? ''));
            $key = "{$vacancyTitle}:{$email}";
            $vacancy = JobVacancy::query()->where('tenant_id', $tenantId)->whereRaw('LOWER(title) = ?', [strtolower($vacancyTitle)])->first();
            if (! $vacancy || $name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['status' => 'invalid', 'action' => 'reject', 'target_type' => 'JobApplication', 'target_id' => null, 'record_key' => $key, 'normalized' => $normalized, 'messages' => ['vacancy_title yang aktif, applicant_name, dan applicant_email valid wajib diisi.']];
            }
            $normalized['job_vacancy_id'] = $vacancy->id;
            $normalized['applicant_email'] = $email;
            $existing = JobApplication::query()->where('tenant_id', $tenantId)->where('job_vacancy_id', $vacancy->id)->where('applicant_email', $email)->first();
            $targetType = 'JobApplication';
            if ($existing) {
                $targetId = $existing->id;
                [$status, $action, $messages] = self::resolveConflict($conflictPolicy, 'Kandidat sudah melamar pada lowongan ini');
            }
        }

        return [
            'status' => $status,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'record_key' => $key,
            'normalized' => $normalized,
            'messages' => $messages,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: list<string>}
     */
    private static function resolveConflict(string $policy, string $label): array
    {
        return match ($policy) {
            'update_allowed' => ['warning', 'update', ["{$label} — akan diperbarui sesuai kebijakan update_allowed."]],
            'skip_existing' => ['duplicate', 'skip', ["{$label} — akan dilewati (skip_existing)."]],
            default => ['duplicate', 'reject', ["{$label} — ditolak ({$policy})."]],
        };
    }

    /**
     * @return array{status: string, target_type: string, target_id: int, changed_fields: list<string>, messages: list<string>}
     */
    private static function applyRow(User $actor, ImportBatch $batch, ImportRowResult $row): array
    {
        $tenantId = (int) $batch->tenant_id;
        $data = (array) $row->normalized_data;
        $domain = $batch->domain;

        if ($domain === 'employees') {
            if ($row->action === 'update' && $row->target_id) {
                $emp = User::query()->where('tenant_id', $tenantId)->findOrFail($row->target_id);
                $updates = [];
                foreach (['name', 'phone', 'position_title', 'contract_type'] as $f) {
                    if (isset($data[$f]) && ($data[$f] !== '' || $batch->blank_policy === 'clear_allowed')) {
                        $updates[$f] = $data[$f];
                    }
                }
                if (! empty($data['department_id'])) {
                    $updates['department_id'] = (int) $data['department_id'];
                }
                $emp->update($updates);

                return ['status' => 'updated', 'target_type' => 'User', 'target_id' => $emp->id, 'changed_fields' => array_keys($updates), 'messages' => ['Diperbarui']];
            }

            $defaultRole = CompanyRole::query()->where('tenant_id', $tenantId)->where('slug', 'office_employee')->first()
                ?? CompanyRole::query()->where('tenant_id', $tenantId)->where('slug', '!=', 'owner')->first();

            $emp = User::query()->create([
                'tenant_id' => $tenantId,
                'company_role_id' => $defaultRole?->id,
                'department_id' => (int) $data['department_id'],
                'employee_code' => (string) $data['employee_code'],
                'name' => (string) $data['name'],
                'email' => (string) $data['email'],
                'phone' => $data['phone'] ?? null,
                'position_title' => ! empty($data['position_title']) ? (string) $data['position_title'] : 'Karyawan',
                'contract_type' => ! empty($data['contract_type']) ? (string) $data['contract_type'] : 'PKWTT',
                'account_type' => 'company',
                'access_scope' => 'self',
                'is_active' => strtolower((string) ($data['status'] ?? 'active')) !== 'inactive',
                'password' => Hash::make(Str::random(32)), // Cryptographically random; never shared default password
            ]);

            return ['status' => 'created', 'target_type' => 'User', 'target_id' => $emp->id, 'changed_fields' => ['employee_code', 'name', 'email', 'department_id'], 'messages' => ['Karyawan dibuat']];
        }

        if ($domain === 'departments') {
            $mode = in_array($data['workspace_mode'] ?? 'office', ['office', 'field', 'full'], true) ? $data['workspace_mode'] : 'office';
            if ($row->action === 'update' && $row->target_id) {
                $dept = Department::query()->where('tenant_id', $tenantId)->findOrFail($row->target_id);
                $dept->update(['workspace_mode' => $mode]);

                return ['status' => 'updated', 'target_type' => 'Department', 'target_id' => $dept->id, 'changed_fields' => ['workspace_mode'], 'messages' => ['Divisi diperbarui']];
            }
            $dept = Department::query()->create([
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'workspace_mode' => $mode,
                'kpi_score' => 90.0,
            ]);

            return ['status' => 'created', 'target_type' => 'Department', 'target_id' => $dept->id, 'changed_fields' => ['name', 'workspace_mode'], 'messages' => ['Divisi dibuat']];
        }

        if ($domain === 'shifts') {
            $attrs = [
                'tenant_id' => $tenantId,
                'name' => (string) $data['name'],
                'start_time' => (string) $data['start_time'],
                'end_time' => (string) $data['end_time'],
                'break_minutes' => (int) ($data['break_minutes'] ?? 60),
                'is_overnight' => ((string) ($data['is_overnight'] ?? '0')) === '1',
            ];
            if ($row->action === 'update' && $row->target_id) {
                $shift = WorkShift::query()->where('tenant_id', $tenantId)->findOrFail($row->target_id);
                $shift->update($attrs);

                return ['status' => 'updated', 'target_type' => 'WorkShift', 'target_id' => $shift->id, 'changed_fields' => ['start_time', 'end_time'], 'messages' => ['Shift diperbarui']];
            }
            $shift = WorkShift::query()->create($attrs);

            return ['status' => 'created', 'target_type' => 'WorkShift', 'target_id' => $shift->id, 'changed_fields' => ['name', 'start_time', 'end_time'], 'messages' => ['Shift dibuat']];
        }

        if ($domain === 'attendance') {
            $date = (string) $data['attendance_date'];
            $srcRef = trim((string) ($data['source_reference'] ?? ''));
            $attrs = [
                'tenant_id' => $tenantId,
                'user_id' => (int) $data['user_id'],
                'attendance_date' => $date,
                'clock_in_at' => $date.' '.$data['clock_in'].':00',
                'clock_out_at' => ! empty($data['clock_out']) ? $date.' '.$data['clock_out'].':00' : null,
                'status' => in_array($data['status'] ?? 'Hadir', ['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha'], true) ? $data['status'] : 'Hadir',
                'notes' => '[IMPORT_HISTORIS]'.($srcRef !== '' ? " ref:{$srcRef}" : ''),
            ];
            if ($row->action === 'update' && $row->target_id) {
                $att = AttendanceLog::query()->where('tenant_id', $tenantId)->findOrFail($row->target_id);
                $existingNotes = trim((string) ($att->notes ?? ''));
                if ($existingNotes !== '' && ! str_contains($existingNotes, '[IMPORT_HISTORIS]')) {
                    $attrs['notes'] = $existingNotes.' | '.$attrs['notes'];
                }
                $att->update($attrs);

                return ['status' => 'updated', 'target_type' => 'AttendanceLog', 'target_id' => $att->id, 'changed_fields' => ['clock_in_at', 'clock_out_at', 'status'], 'messages' => ['Absensi diperbarui']];
            }
            $att = AttendanceLog::query()->create($attrs);

            return ['status' => 'created', 'target_type' => 'AttendanceLog', 'target_id' => $att->id, 'changed_fields' => ['attendance_date', 'clock_in_at', 'status'], 'messages' => ['Absensi historis diimpor']];
        }

        if ($domain === 'leave_balances') {
            $emp = User::query()->where('tenant_id', $tenantId)->findOrFail((int) $data['user_id']);
            $emp->update(['leave_balance' => (int) $data['resulting_balance']]);

            return ['status' => 'updated', 'target_type' => 'User', 'target_id' => $emp->id, 'changed_fields' => ['leave_balance'], 'messages' => ["Saldo cuti diperbarui ({$data['mode']})"]];
        }

        if ($domain === 'compensation') {
            $emp = User::query()->where('tenant_id', $tenantId)->findOrFail((int) $data['user_id']);
            $updates = ['base_salary' => (int) $data['base_salary']];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'salary_basis')) {
                $updates['salary_basis'] = (string) $data['salary_basis'];
            }
            if (! empty($data['payroll_group_id']) && \Illuminate\Support\Facades\Schema::hasColumn('users', 'payroll_group_id')) {
                $updates['payroll_group_id'] = (int) $data['payroll_group_id'];
            }
            $emp->update($updates);

            return ['status' => 'updated', 'target_type' => 'User', 'target_id' => $emp->id, 'changed_fields' => array_keys($updates), 'messages' => ['Kompensasi diperbarui (nilai disembunyikan demi privasi)']];
        }

        // recruitment (never auto-hires or provisions employee accounts)
        $app = JobApplication::query()->create([
            'tenant_id' => $tenantId,
            'job_vacancy_id' => (int) $data['job_vacancy_id'],
            'applicant_name' => (string) $data['applicant_name'],
            'applicant_email' => (string) $data['applicant_email'],
            'phone' => $data['phone'] ?? null,
            'stage' => in_array($data['stage'] ?? 'applied', ['applied', 'screening', 'interview'], true) ? $data['stage'] : 'applied',
        ]);

        return ['status' => 'created', 'target_type' => 'JobApplication', 'target_id' => $app->id, 'changed_fields' => ['applicant_name', 'applicant_email', 'stage'], 'messages' => ['Kandidat diimpor']];
    }
}
