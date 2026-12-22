<?php

namespace App\Services;

use App\Models\DocumentNumberSequence;
use App\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Concurrency-Safe Atomic Document Numbering Service (Checkpoints 7I.06, 7I.11).
 * Uses allowlisted placeholders (no eval/Blade execution) and atomic per-tenant sequence locking
 * backed by UNIQUE(tenant_id, document_type, period_key, scope_key).
 */
class DocumentNumberingService
{
    public const ALLOWED_PLACEHOLDERS = [
        '{TYPE}',
        '{SEQ}',
        '{YEAR}',
        '{MONTH}',
        '{ROMAN_MONTH}',
        '{COMPANY_CODE}',
        '{DEPT_CODE}',
        '{BRANCH_CODE}',
    ];

    private const ROMAN_MONTHS = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    /**
     * Validate a configured numbering format strictly against ALLOWED_PLACEHOLDERS.
     */
    public static function validateFormat(string $format): string
    {
        $trimmed = trim($format);
        if ($trimmed === '' || strlen($trimmed) > 120) {
            throw new RuntimeException('Format nomor dokumen harus antara 1 hingga 120 karakter.');
        }
        if (! str_contains($trimmed, '{SEQ}')) {
            throw new RuntimeException('Format nomor dokumen wajib menyertakan placeholder {SEQ}.');
        }
        if (preg_match_all('/\{[A-Za-z0-9_]+\}/', $trimmed, $matches)) {
            foreach ($matches[0] as $ph) {
                if (! in_array($ph, self::ALLOWED_PLACEHOLDERS, true)) {
                    throw new RuntimeException("Placeholder nomor dokumen tidak diizinkan: {$ph}");
                }
            }
        }
        if (preg_match('/[<>\$\`\\\\;@]/', $trimmed)) {
            throw new RuntimeException('Format nomor dokumen mengandung karakter yang tidak diizinkan.');
        }

        return $trimmed;
    }

    /**
     * Atomically allocate the next unique official document number for a tenant & document type.
     * MUST only be called during approved official issuance (NEVER during draft or preview!).
     *
     * @return array{number: string, sequence: int, period_key: string}
     */
    public static function allocateNextNumber(
        Tenant $tenant,
        string $documentType,
        ?string $deptCode = null,
        ?string $branchCode = null,
        ?Carbon $issuedAt = null
    ): array {
        $branding = PdfRenderingService::brandingForTenant($tenant);
        $format = self::validateFormat((string) $branding['number_format']);
        $resetPolicy = (string) ($branding['number_reset_policy'] ?? 'annual');
        $padding = max(2, min(8, (int) ($branding['sequence_padding'] ?? 4)));
        $now = $issuedAt ?? now($tenant->timezone ?: 'Asia/Jakarta');

        $periodKey = match ($resetPolicy) {
            'never' => 'ALL',
            'monthly' => $now->format('Y-m'),
            default => $now->format('Y'),
        };

        $typeCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $documentType) ?: 'DOC');
        $typeShort = self::shortTypeCode($documentType);
        $scopeKey = 'GLOBAL';

        $seq = SmartAttendanceService::runWithTransientLockRetry(function () use ($tenant, $typeCode, $periodKey, $scopeKey): int {
            return DB::transaction(function () use ($tenant, $typeCode, $periodKey, $scopeKey): int {
                $row = DocumentNumberSequence::withoutTenantScope()
                    ->where('tenant_id', $tenant->id)
                    ->where('document_type', $typeCode)
                    ->where('period_key', $periodKey)
                    ->where('scope_key', $scopeKey)
                    ->lockForUpdate()
                    ->first();

                if (! $row) {
                    try {
                        $row = DocumentNumberSequence::withoutTenantScope()->create([
                            'tenant_id' => $tenant->id,
                            'document_type' => $typeCode,
                            'period_key' => $periodKey,
                            'scope_key' => $scopeKey,
                            'last_sequence' => 1,
                        ]);

                        return 1;
                    } catch (QueryException) {
                        // Concurrent first insert won the race; re-fetch and increment atomically
                        $row = DocumentNumberSequence::withoutTenantScope()
                            ->where('tenant_id', $tenant->id)
                            ->where('document_type', $typeCode)
                            ->where('period_key', $periodKey)
                            ->where('scope_key', $scopeKey)
                            ->lockForUpdate()
                            ->firstOrFail();
                    }
                }

                $next = (int) $row->last_sequence + 1;
                DocumentNumberSequence::withoutTenantScope()
                    ->where('id', $row->id)
                    ->update(['last_sequence' => $next, 'updated_at' => now()]);

                return $next;
            });
        });

        $replacements = [
            '{TYPE}' => $typeShort,
            '{SEQ}' => str_pad((string) $seq, $padding, '0', STR_PAD_LEFT),
            '{YEAR}' => $now->format('Y'),
            '{MONTH}' => $now->format('m'),
            '{ROMAN_MONTH}' => self::ROMAN_MONTHS[(int) $now->format('n')] ?? 'I',
            '{COMPANY_CODE}' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $branding['company_code']) ?: 'AERO'),
            '{DEPT_CODE}' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($deptCode ?: 'HRD')) ?: 'HRD'),
            '{BRANCH_CODE}' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($branchCode ?: 'HQ')) ?: 'HQ'),
        ];

        return [
            'number' => strtr($format, $replacements),
            'sequence' => $seq,
            'period_key' => $periodKey,
        ];
    }

    public static function shortTypeCode(string $documentType): string
    {
        return match ($documentType) {
            'surat_keterangan_kerja' => 'SKK',
            'paklaring' => 'PKL',
            'surat_tugas' => 'STG',
            'surat_perjalanan_dinas' => 'SPD',
            'surat_mutasi' => 'SMT',
            'surat_promosi' => 'SPR',
            'surat_peringatan' => 'SP',
            'surat_pengangkatan' => 'SPK',
            'perjanjian_kerja' => 'PKWT',
            'offering_letter' => 'OFR',
            'surat_hr_umum' => 'HRD',
            default => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $documentType) ?: 'DOC', 0, 5)),
        };
    }
}
