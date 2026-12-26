<?php

namespace App\Services;

use App\Models\DocumentSignatory;
use App\Models\EmployeeIdentityCard;
use App\Models\OfficialDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Centralized Official Document Lifecycle, HR Administrative Templates, Offering Letter Foundation,
 * Employee Biodata PDF, Digital ID Card PDF, QR Verification & Archive (Checkpoints 7I.11–7I.18).
 */
class DocumentLifecycleService
{
    public const ALLOWED_BODY_PLACEHOLDERS = [
        '{employee_name}',
        '{employee_code}',
        '{position}',
        '{department}',
        '{company_name}',
        '{effective_date}',
        '{document_number}',
        '{signatory_name}',
        '{candidate_name}',
        '{vacancy_title}',
        '{compensation}',
        '{start_date}',
        '{offer_valid_until}',
        '{contract_number}',
        '{agreement_type}',
        '{end_date}',
    ];

    /**
     * 10 Structured HR Administrative Templates + Offering Letter Foundation (Phase 7J).
     * Note: Default templates are configurable administrative drafts requiring company legal review.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function documentTemplates(): array
    {
        return [
            'surat_keterangan_kerja' => [
                'key' => 'surat_keterangan_kerja',
                'label' => 'Surat Keterangan Kerja',
                'category' => 'hr_letter',
                'classification' => 'internal',
                'default_subject' => 'Surat Keterangan Karyawan Aktif',
                'opening' => 'Yang bertanda tangan di bawah ini menerangkan bahwa:',
                'body' => 'Nama: {employee_name} (ID: {employee_code}), Jabatan: {position}, Divisi: {department}, adalah benar karyawan aktif di {company_name} terhitung efektif sejak {effective_date}.',
                'closing' => 'Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.',
            ],
            'paklaring' => [
                'key' => 'paklaring',
                'label' => 'Surat Pengalaman Kerja (Paklaring)',
                'category' => 'hr_letter',
                'classification' => 'internal',
                'default_subject' => 'Surat Keterangan Pengalaman Kerja',
                'opening' => 'Dengan ini manajemen {company_name} menerangkan bahwa:',
                'body' => '{employee_name} (ID: {employee_code}) telah bekerja pada perusahaan kami dengan jabatan terakhir {position} pada divisi {department} hingga tanggal efektif {effective_date}.',
                'closing' => 'Kami mengucapkan terima kasih atas dedikasi dan kontribusi yang telah diberikan selama bekerja bersama kami.',
            ],
            'surat_tugas' => [
                'key' => 'surat_tugas',
                'label' => 'Surat Tugas',
                'category' => 'hr_letter',
                'classification' => 'internal',
                'default_subject' => 'Penugasan Operasional Karyawan',
                'opening' => 'Sehubungan dengan kebutuhan operasional {company_name}, bersama ini kami menugaskan:',
                'body' => '{employee_name} (ID: {employee_code}), {position} — {department}, untuk melaksanakan tugas resmi mulai tanggal {effective_date}.',
                'closing' => 'Harap dilaksanakan dengan penuh tanggung jawab dan melaporkan hasilnya kepada atasan terkait.',
            ],
            'surat_perjalanan_dinas' => [
                'key' => 'surat_perjalanan_dinas',
                'label' => 'Surat Perjalanan Dinas (SPD)',
                'category' => 'hr_letter',
                'classification' => 'internal',
                'default_subject' => 'Surat Perintah Perjalanan Dinas',
                'opening' => 'Dengan ini manajemen {company_name} menugaskan perjalanan dinas kepada:',
                'body' => '{employee_name} (ID: {employee_code}), Jabatan {position} ({department}), efektif mulai {effective_date}.',
                'closing' => 'Seluruh biaya perjalanan dinas mengacu pada kebijakan perusahaan yang berlaku.',
            ],
            'surat_mutasi' => [
                'key' => 'surat_mutasi',
                'label' => 'Surat Mutasi Karyawan',
                'category' => 'hr_letter',
                'classification' => 'confidential',
                'default_subject' => 'Keputusan Mutasi Penempatan Kerja',
                'opening' => 'Berdasarkan kebutuhan organisasi {company_name}, dengan ini disampaikan keputusan mutasi bagi:',
                'body' => '{employee_name} (ID: {employee_code}), saat ini {position} di {department}, efektif berlaku pada {effective_date}.',
                'closing' => 'Catatan: Draf administratif ini memerlukan review HR/manajemen dan perubahan data karyawan mengikuti workflow HRIS yang disetujui.',
            ],
            'surat_promosi' => [
                'key' => 'surat_promosi',
                'label' => 'Surat Promosi Jabatan',
                'category' => 'hr_letter',
                'classification' => 'confidential',
                'default_subject' => 'Keputusan Promosi Jabatan',
                'opening' => 'Sebagai bentuk apresiasi atas kinerja dan kontribusi di {company_name}, dengan ini disampaikan:',
                'body' => '{employee_name} (ID: {employee_code}), divisi {department}, ditetapkan untuk promosi jabatan {position} efektif {effective_date}.',
                'closing' => 'Selamat atas pencapaian ini. Semoga semakin sukses dalam mengemban amanah baru.',
            ],
            'surat_peringatan' => [
                'key' => 'surat_peringatan',
                'label' => 'Surat Peringatan (SP)',
                'category' => 'hr_letter',
                'classification' => 'confidential',
                'default_subject' => 'Surat Peringatan Administratif',
                'opening' => 'Dalam rangka menegakkan kedisiplinan kerja di lingkungan {company_name}, surat ini ditujukan kepada:',
                'body' => '{employee_name} (ID: {employee_code}), {position} ({department}), efektif tanggal {effective_date}.',
                'closing' => 'Draf administratif ini wajib ditinjau sesuai Peraturan Perusahaan / PKB dan ketentuan ketenagakerjaan yang berlaku.',
            ],
            'surat_pengangkatan' => [
                'key' => 'surat_pengangkatan',
                'label' => 'Surat Pengangkatan Karyawan',
                'category' => 'hr_letter',
                'classification' => 'confidential',
                'default_subject' => 'Keputusan Pengangkatan Karyawan Tetap',
                'opening' => 'Berdasarkan hasil evaluasi masa percobaan di {company_name}, dengan ini menetapkan:',
                'body' => '{employee_name} (ID: {employee_code}) diangkat pada jabatan {position} di divisi {department} terhitung efektif {effective_date}.',
                'closing' => 'Demikian surat keputusan ini disampaikan untuk dilaksanakan sebagaimana mestinya.',
            ],
            'perjanjian_kerja' => [
                'key' => 'perjanjian_kerja',
                'label' => 'Perjanjian Kerja / Kontrak (Draf)',
                'category' => 'hr_letter',
                'classification' => 'confidential',
                'default_subject' => 'Draf Perjanjian Kerja Karyawan',
                'opening' => 'Pada hari ini, efektif tanggal {effective_date}, dibuat draf perjanjian kerja antara {company_name} dengan:',
                'body' => '{employee_name} (ID: {employee_code}) untuk posisi {position} pada divisi {department}. Ketentuan rinci hak dan kewajiban mengikuti lampiran kontrak yang ditinjau tim legal perusahaan.',
                'closing' => 'Draf administratif ini bukan nasihat hukum dan wajib direview perusahaan sebelum ditandatangani para pihak.',
            ],
            'surat_hr_umum' => [
                'key' => 'surat_hr_umum',
                'label' => 'Surat Administrasi HR Umum',
                'category' => 'hr_letter',
                'classification' => 'internal',
                'default_subject' => 'Pemberitahuan Resmi HR',
                'opening' => 'Dengan hormat,',
                'body' => 'Bersama surat ini {company_name} menyampaikan pemberitahuan administratif terkait {employee_name} ({employee_code}) — {position}, efektif {effective_date}.',
                'closing' => 'Atas perhatian dan kerja samanya kami ucapkan terima kasih.',
            ],
            'offering_letter' => [
                'key' => 'offering_letter',
                'label' => 'Recruitment Offering Letter (Phase 7J Foundation)',
                'category' => 'offering_letter',
                'classification' => 'confidential',
                'default_subject' => 'Penawaran Kerja Resmi (Offering Letter)',
                'opening' => 'Kepada Yth. {candidate_name}, kami dengan senang hati menyampaikan penawaran kerja dari {company_name}.',
                'body' => 'Posisi yang ditawarkan: {vacancy_title} ({position}) pada divisi {department}. Rencana mulai kerja: {start_date}. Paket kompensasi: {compensation}. Penawaran ini berlaku hingga {offer_valid_until}.',
                'closing' => 'Dokumen ini bersifat rahasia (Confidential). Mohon konfirmasi penerimaan penawaran melalui kanal resmi HR.',
            ],
            'contract_summary' => [
                'key' => 'contract_summary',
                'label' => 'Ringkasan Perjanjian Kerja (Phase 7M)',
                'category' => 'contract_lifecycle',
                'classification' => 'confidential',
                'default_subject' => 'Ringkasan Perjanjian Kerja Karyawan',
                'opening' => 'Ringkasan administratif perjanjian kerja yang dikelola pada {company_name} untuk:',
                'body' => '{employee_name} (ID: {employee_code}), Jabatan {position} pada Divisi {department}. Referensi: {contract_number} ({agreement_type}), berlaku mulai {effective_date} hingga {end_date}.',
                'closing' => 'Dokumen administratif ini dihasilkan dari AEROHR dan bukan pengganti kontrak tertandatangani secara hukum.',
            ],
            'contract_draft_renewal' => [
                'key' => 'contract_draft_renewal',
                'label' => 'Draft Perpanjangan Kontrak Kerja (Phase 7M)',
                'category' => 'contract_lifecycle',
                'classification' => 'confidential',
                'default_subject' => 'Draft Perpanjangan / Transisi Perjanjian Kerja',
                'opening' => 'Berdasarkan hasil tinjauan dan persetujuan internal {company_name}, disiapkan draft perpanjangan bagi:',
                'body' => '{employee_name} (ID: {employee_code}), Jabatan {position} ({department}), referensi {contract_number} ({agreement_type}), periode {effective_date} s/d {end_date}.',
                'closing' => 'STATUS DRAFT — Wajib ditinjau oleh HR/Legal perusahaan sebelum penandatanganan resmi oleh para pihak.',
            ],
            'contract_review_report' => [
                'key' => 'contract_review_report',
                'label' => 'Laporan Tinjauan & Evaluasi Kontrak (Phase 7M)',
                'category' => 'contract_lifecycle',
                'classification' => 'confidential',
                'default_subject' => 'Laporan Tinjauan Kontrak & Evaluasi Karyawan',
                'opening' => 'Laporan tinjauan siklus kontrak karyawan {company_name} untuk keperluan keputusan HR dan manajemen:',
                'body' => 'Karyawan: {employee_name} ({employee_code}) — {position} / {department}. Kontrak: {contract_number} ({agreement_type}), periode {effective_date} s/d {end_date}.',
                'closing' => 'Keputusan perpanjangan, transisi, atau pengakhiran selalu dilakukan oleh pejabat berwenang dan tidak diputuskan otomatis oleh sistem.',
            ],
        ];
    }

    /**
     * Validate text against unknown placeholders and dangerous script/Blade/PHP tags.
     */
    public static function validateSafeText(string $text, string $fieldLabel = 'Teks'): string
    {
        if (preg_match('/<\?php|<\?=|<script|@php|@endphp|\{\{|--\s*end/i', $text)) {
            throw new RuntimeException("{$fieldLabel} mengandung sintaks template atau skrip yang tidak diizinkan.", 422);
        }
        if (preg_match_all('/\{[A-Za-z0-9_]+\}/', $text, $matches)) {
            foreach ($matches[0] as $ph) {
                if (! in_array($ph, self::ALLOWED_BODY_PLACEHOLDERS, true)) {
                    throw new RuntimeException("Placeholder tidak dikenal pada {$fieldLabel}: {$ph}", 422);
                }
            }
        }

        return trim(strip_tags($text));
    }

    /**
     * Resolve allowlisted placeholders into plain escaped text.
     *
     * @param  array<string, string>  $vars
     */
    public static function interpolate(string $text, array $vars): string
    {
        $map = [];
        foreach (self::ALLOWED_BODY_PLACEHOLDERS as $ph) {
            $key = trim($ph, '{}');
            $map[$ph] = (string) ($vars[$key] ?? '-');
        }

        return strtr($text, $map);
    }

    public static function hashVerificationToken(string $plainToken): string
    {
        return hash_hmac('sha256', trim($plainToken), (string) config('app.key'));
    }

    /**
     * Create a new draft official document (NEVER consumes official document sequence!).
     *
     * @param  array<string, mixed>  $input
     */
    public static function createDraft(User $actor, array $input): OfficialDocument
    {
        $templates = self::documentTemplates();
        $docType = (string) ($input['document_type'] ?? '');
        if (! isset($templates[$docType])) {
            throw new RuntimeException("Jenis dokumen tidak dikenal: {$docType}", 422);
        }
        $tpl = $templates[$docType];
        $tenant = $actor->tenant;
        if (! $tenant || ! $tenant->is_active) {
            throw new RuntimeException('Tenant perusahaan tidak aktif.', 403);
        }

        $employee = null;
        if (! empty($input['employee_id'])) {
            $employee = User::where('tenant_id', $actor->tenant_id)->find((int) $input['employee_id']);
            if (! $employee) {
                throw new RuntimeException('Karyawan tidak ditemukan pada tenant ini.', 404);
            }
        }

        $opening = self::validateSafeText((string) ($input['opening'] ?? $tpl['opening']), 'Paragraf Pembuka');
        $body = self::validateSafeText((string) ($input['body'] ?? $tpl['body']), 'Isi Dokumen');
        $closing = self::validateSafeText((string) ($input['closing'] ?? $tpl['closing']), 'Paragraf Penutup');
        $title = mb_substr(trim(strip_tags((string) ($input['title'] ?? $tpl['label']))), 0, 180);
        $subject = mb_substr(trim(strip_tags((string) ($input['subject'] ?? $tpl['default_subject']))), 0, 200);

        $branding = PdfRenderingService::brandingForTenant($tenant);
        $preset = in_array($input['template_preset'] ?? '', ['corporate_formal', 'modern_professional', 'minimalist', 'black_and_white'], true)
            ? (string) $input['template_preset']
            : (string) $branding['default_preset'];
        $paper = array_key_exists($input['paper_size'] ?? '', PdfRenderingService::PAPER_POINTS)
            ? (string) $input['paper_size']
            : (string) $branding['default_paper_size'];
        $orientation = strtolower((string) ($input['orientation'] ?? $branding['default_orientation'])) === 'landscape' ? 'landscape' : 'portrait';
        $classification = in_array($input['classification'] ?? '', ['public', 'internal', 'confidential', 'restricted'], true)
            ? (string) $input['classification']
            : (string) $tpl['classification'];

        $contentSnapshot = [
            'opening' => $opening,
            'body' => $body,
            'closing' => $closing,
            'effective_date' => (string) ($input['effective_date'] ?? now()->toDateString()),
            'candidate_name' => mb_substr(trim(strip_tags((string) ($input['candidate_name'] ?? ''))), 0, 120),
            'vacancy_title' => mb_substr(trim(strip_tags((string) ($input['vacancy_title'] ?? ''))), 0, 120),
            'compensation' => mb_substr(trim(strip_tags((string) ($input['compensation'] ?? ''))), 0, 120),
            'benefits' => mb_substr(trim(strip_tags((string) ($input['benefits'] ?? ''))), 0, 250),
            'working_arrangement' => mb_substr(trim(strip_tags((string) ($input['working_arrangement'] ?? ''))), 0, 120),
            'start_date' => (string) ($input['start_date'] ?? ''),
            'offer_valid_until' => (string) ($input['offer_valid_until'] ?? ''),
            'conditions' => mb_substr(trim(strip_tags((string) ($input['conditions'] ?? ''))), 0, 300),
            'employee_name' => $employee?->name ?? (string) ($input['candidate_name'] ?? '-'),
            'employee_code' => $employee?->employee_code ?? '-',
            'position' => $employee?->position_title ?? (string) ($input['vacancy_title'] ?? '-'),
            'department' => $employee?->department?->name ?? (string) ($input['department_name'] ?? '-'),
        ];

        $doc = OfficialDocument::query()->create([
            'tenant_id' => $actor->tenant_id,
            'document_type' => $docType,
            'category' => $tpl['category'],
            'document_number' => null, // NEVER assigned on draft
            'version' => (int) ($input['version'] ?? 1),
            'parent_document_id' => $input['parent_document_id'] ?? null,
            'title' => $title,
            'subject' => $subject,
            'classification' => $classification,
            'status' => 'draft',
            'template_preset' => $preset,
            'paper_size' => $paper,
            'orientation' => $orientation,
            'related_type' => $input['related_type'] ?? ($employee ? User::class : null),
            'related_id' => $input['related_id'] ?? $employee?->id,
            'employee_id' => $employee?->id,
            'branding_snapshot' => collect($branding)->except('logo_data_uri')->all(),
            'content_snapshot' => $contentSnapshot,
            'signatory_snapshot' => self::resolveSignatories((int) $actor->tenant_id, $docType, $actor),
            'prepared_by' => $actor->id,
        ]);

        ActivityNotificationService::audit(
            $actor,
            'document.draft_created',
            $doc->title,
            "Draft dokumen {$doc->document_type} v{$doc->version} dibuat.",
            OfficialDocument::class,
            $doc->id,
            ['document_type' => $doc->document_type, 'version' => $doc->version, 'classification' => $doc->classification]
        );

        return $doc;
    }

    /**
     * Update an existing draft document (immutable once issued/voided/superseded).
     *
     * @param  array<string, mixed>  $input
     */
    public static function updateDraft(User $actor, OfficialDocument $doc, array $input): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($doc->isImmutable() || ! in_array($doc->status, ['draft', 'rejected'], true)) {
            throw new RuntimeException("Dokumen berstatus {$doc->status} tidak dapat diubah. Buat revisi baru.", 422);
        }

        $content = $doc->content_snapshot ?? [];
        if (isset($input['opening'])) {
            $content['opening'] = self::validateSafeText((string) $input['opening'], 'Paragraf Pembuka');
        }
        if (isset($input['body'])) {
            $content['body'] = self::validateSafeText((string) $input['body'], 'Isi Dokumen');
        }
        if (isset($input['closing'])) {
            $content['closing'] = self::validateSafeText((string) $input['closing'], 'Paragraf Penutup');
        }
        foreach (['effective_date', 'candidate_name', 'vacancy_title', 'compensation', 'start_date', 'offer_valid_until'] as $k) {
            if (isset($input[$k])) {
                $content[$k] = mb_substr(trim(strip_tags((string) $input[$k])), 0, 120);
            }
        }

        $doc->forceFill([
            'title' => isset($input['title']) ? mb_substr(trim(strip_tags((string) $input['title'])), 0, 180) : $doc->title,
            'subject' => isset($input['subject']) ? mb_substr(trim(strip_tags((string) $input['subject'])), 0, 200) : $doc->subject,
            'template_preset' => in_array($input['template_preset'] ?? '', ['corporate_formal', 'modern_professional', 'minimalist', 'black_and_white'], true) ? (string) $input['template_preset'] : $doc->template_preset,
            'paper_size' => array_key_exists($input['paper_size'] ?? '', PdfRenderingService::PAPER_POINTS) ? (string) $input['paper_size'] : $doc->paper_size,
            'orientation' => isset($input['orientation']) ? (strtolower((string) $input['orientation']) === 'landscape' ? 'landscape' : 'portrait') : $doc->orientation,
            'content_snapshot' => $content,
            'status' => 'draft',
        ])->save();

        ActivityNotificationService::audit($actor, 'document.draft_updated', $doc->title, "Draft dokumen #{$doc->id} diperbarui.", OfficialDocument::class, $doc->id);

        return $doc->fresh();
    }

    public static function submitForApproval(User $actor, OfficialDocument $doc): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($doc->status, ['draft', 'rejected'], true)) {
            throw new RuntimeException("Dokumen berstatus {$doc->status} tidak dapat diajukan persetujuan.", 422);
        }

        $doc->forceFill([
            'status' => 'pending_approval',
            'submitted_at' => now(),
        ])->save();

        ActivityNotificationService::audit($actor, 'document.approval_requested', $doc->title, "Dokumen #{$doc->id} diajukan untuk persetujuan.", OfficialDocument::class, $doc->id);

        return $doc->fresh();
    }

    public static function approve(User $approver, OfficialDocument $doc): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $approver->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($doc->status !== 'pending_approval') {
            throw new RuntimeException("Dokumen berstatus {$doc->status} tidak dalam antrean persetujuan.", 422);
        }
        $tenantSetting = \App\Models\CompanyDocumentSetting::withoutTenantScope()
            ->where('tenant_id', $doc->tenant_id)
            ->first();
        $ownerSelfApprovalAllowed = (bool) ($tenantSetting?->allow_owner_self_approval ?? false);
        $isSelfApprovalAttempt = (int) $doc->prepared_by === (int) $approver->id;
        $isOwnerSelfApproval = $isSelfApprovalAttempt && $approver->roleSlug() === 'owner' && $ownerSelfApprovalAllowed;

        // Strict separation of duties by default: BOTH HR and Owner preparers are blocked unless tenant explicitly enables allow_owner_self_approval
        if ($isSelfApprovalAttempt && ! $isOwnerSelfApproval) {
            throw new RuntimeException('Anti-self-approval: kebijakan perusahaan melarang penyusun menyetujui dokumennya sendiri.', 403);
        }
        if ($approver->roleSlug() !== 'owner' && ! $approver->hasAnyPermission(['employees.manage', 'settings.manage', 'payroll.approve_final'])) {
            throw new RuntimeException('Anda tidak memiliki kewenangan menyetujui penerbitan dokumen resmi.', 403);
        }

        $signatories = $doc->signatory_snapshot ?? [];
        $signatories['approved_by'] = [
            'name' => $approver->name,
            'title' => $approver->position_title ?: ($approver->companyRole?->name ?? 'Authorized Approver'),
            'approved_at' => now()->toIso8601String(),
            'owner_self_approval' => $isOwnerSelfApproval,
            'policy_decision' => $isOwnerSelfApproval ? 'explicit_tenant_owner_self_approval' : 'separation_of_duties',
        ];

        $doc->forceFill([
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'signatory_snapshot' => $signatories,
        ])->save();

        ActivityNotificationService::audit(
            $approver,
            'document.approved',
            $doc->title,
            "Dokumen #{$doc->id} disetujui oleh {$approver->name}".($isOwnerSelfApproval ? ' (owner self-approval).' : '.'),
            OfficialDocument::class,
            $doc->id,
            ['owner_self_approval' => $isOwnerSelfApproval]
        );

        return $doc->fresh();
    }

    public static function reject(User $approver, OfficialDocument $doc, string $reason = ''): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $approver->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."issue_doc_{$doc->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = OfficialDocument::withoutTenantScope()->findOrFail($doc->id);
            if (! in_array($fresh->status, ['pending_approval', 'approved'], true)) {
                throw new RuntimeException("Dokumen berstatus {$fresh->status} tidak dapat ditolak atau dicabut persetujuannya.", 422);
            }

            $cleanReason = mb_substr(trim(strip_tags($reason)), 0, 255) ?: 'Ditolak saat review persetujuan.';
            $affected = SmartAttendanceService::runWithTransientLockRetry(function () use ($fresh, $cleanReason): int {
                return OfficialDocument::withoutTenantScope()
                    ->where('id', $fresh->id)
                    ->whereIn('status', ['pending_approval', 'approved'])
                    ->update([
                        'status' => 'rejected',
                        'void_reason' => $cleanReason,
                        'updated_at' => now(),
                    ]);
            });

            if ($affected !== 1) {
                throw new RuntimeException('Status dokumen telah berubah secara bersamaan.', 409);
            }

            ActivityNotificationService::audit($approver, 'document.rejected', $fresh->title, "Dokumen #{$fresh->id} ditolak/dicabut persetujuannya.", OfficialDocument::class, $fresh->id);

            return OfficialDocument::withoutTenantScope()->findOrFail($fresh->id);
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Atomically issue an approved official document:
     * allocates unique concurrency-safe document number, generates opaque QR verification token,
     * renders hardened PDF, stores privately, records SHA-256, and marks immutable.
     *
     * @return array{document: OfficialDocument, plain_verification_token: string}
     */
    public static function issue(User $issuer, OfficialDocument $doc): array
    {
        if ((int) $doc->tenant_id !== (int) $issuer->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."issue_doc_{$doc->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            // Re-read authoritative fresh state inside per-document mutex to eliminate duplicate numbering & wasted renders
            $freshDoc = OfficialDocument::withoutTenantScope()->with(['tenant', 'employee.department'])->findOrFail($doc->id);
            if ($freshDoc->status === 'issued' && $freshDoc->document_number && $freshDoc->pdf_path) {
                throw new RuntimeException("Dokumen sudah diterbitkan dengan nomor {$freshDoc->document_number}.", 409);
            }
            if ($freshDoc->status !== 'approved') {
                throw new RuntimeException("Hanya dokumen berstatus approved yang dapat diterbitkan (saat ini: {$freshDoc->status}).", 422);
            }

            $tenant = $freshDoc->tenant;
            if (! $tenant || ! $tenant->is_active) {
                throw new RuntimeException('Tenant tidak aktif.', 403);
            }

            // Prepare & render PDF BEFORE allocating official sequence if rendering fails -> zero wasted sequence numbers!
            $plainToken = 'AERODOC-'.bin2hex(random_bytes(24));
            $tokenHash = self::hashVerificationToken($plainToken);
            $issuedAt = now();

            $deptCode = $freshDoc->employee?->department?->code ?? null;
            $numRes = DocumentNumberingService::allocateNextNumber($tenant, $freshDoc->document_type, $deptCode);

            $branding = $freshDoc->branding_snapshot ?: PdfRenderingService::brandingForTenant($tenant);
            $branding['logo_data_uri'] = PdfRenderingService::safeTenantImageDataUri((int) $tenant->id, $branding['logo_path'] ?? null);
            $verifyUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/').'/verify-doc/'.$plainToken;
            $qrDataUri = PdfRenderingService::qrSvgDataUri($verifyUrl, 86);

            $renderData = self::buildLetterViewData($freshDoc, $branding, $numRes['number'], $qrDataUri, 'issued');
            $pdf = PdfRenderingService::renderView(
                'documents.pdf.official-letter',
                $renderData,
                $freshDoc->paper_size ?: 'A4',
                $freshDoc->orientation ?: 'portrait',
                (bool) ($branding['show_page_numbers'] ?? true)
            );

            $storagePath = "private/documents/tenant_{$tenant->id}/doc_{$freshDoc->id}_v{$freshDoc->version}_".Str::uuid().'.pdf';
            $stored = Storage::disk('local')->put($storagePath, $pdf['binary']);
            if ($stored === false || ! Storage::disk('local')->exists($storagePath)) {
                throw new RuntimeException('Gagal menyimpan artefak PDF ke penyimpanan privat.', 500);
            }

            try {
                $updated = SmartAttendanceService::runWithTransientLockRetry(function () use ($freshDoc, $issuer, $numRes, $storagePath, $pdf, $tokenHash, $plainToken, $issuedAt): OfficialDocument {
                    return DB::transaction(function () use ($freshDoc, $issuer, $numRes, $storagePath, $pdf, $tokenHash, $plainToken, $issuedAt): OfficialDocument {
                        $affected = OfficialDocument::withoutTenantScope()
                            ->where('id', $freshDoc->id)
                            ->where('status', 'approved')
                            ->update([
                                'document_number' => $numRes['number'],
                                'status' => 'issued',
                                'pdf_path' => $storagePath,
                                'pdf_sha256' => $pdf['sha256'],
                                'verification_token_hash' => $tokenHash,
                                'verification_token_prefix' => substr($plainToken, 0, 14),
                                'issued_by' => $issuer->id,
                                'issued_at' => $issuedAt,
                                'updated_at' => $issuedAt,
                            ]);

                        if ($affected !== 1) {
                            throw new RuntimeException('Dokumen telah diterbitkan atau berubah status secara bersamaan (idempotency guard).', 409);
                        }

                        // Mark parent document and any prior issued sibling revision as superseded so lineage has at most ONE active issued version
                        if ($freshDoc->parent_document_id) {
                            OfficialDocument::withoutTenantScope()
                                ->where('tenant_id', $freshDoc->tenant_id)
                                ->where('status', 'issued')
                                ->where('id', '!=', $freshDoc->id)
                                ->where(function ($q) use ($freshDoc): void {
                                    $q->where('id', $freshDoc->parent_document_id)
                                        ->orWhere('parent_document_id', $freshDoc->parent_document_id);
                                })
                                ->update(['status' => 'superseded', 'updated_at' => $issuedAt]);
                        }

                        return OfficialDocument::withoutTenantScope()->findOrFail($freshDoc->id);
                    });
                });
            } catch (\Throwable $e) {
                if (Storage::disk('local')->exists($storagePath)) {
                    Storage::disk('local')->delete($storagePath);
                }
                throw $e;
            }

            ActivityNotificationService::audit(
                $issuer,
                'document.issued',
                $updated->document_number,
                "Dokumen resmi {$updated->title} ({$updated->document_number}) diterbitkan (SHA-256: ".substr((string) $updated->pdf_sha256, 0, 12).'...).',
                OfficialDocument::class,
                $updated->id,
                ['document_number' => $updated->document_number, 'version' => $updated->version, 'pdf_sha256' => $updated->pdf_sha256]
            );

            return ['document' => $updated, 'plain_verification_token' => $plainToken];
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Create a new draft revision (version + 1) linked to an issued document (never alters original immutable artifact).
     */
    public static function createRevision(User $actor, OfficialDocument $original): OfficialDocument
    {
        if ((int) $original->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $rootId = (int) ($original->parent_document_id ?: $original->id);
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."revise_lineage_{$rootId}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $maxVersion = (int) SmartAttendanceService::runWithTransientLockRetry(function () use ($original, $rootId): int {
                return (int) OfficialDocument::withoutTenantScope()
                    ->where('tenant_id', $original->tenant_id)
                    ->where(function ($q) use ($rootId): void {
                        $q->where('id', $rootId)->orWhere('parent_document_id', $rootId);
                    })
                    ->max('version');
            });

            $content = $original->content_snapshot ?? [];

            return self::createDraft($actor, array_merge($content, [
                'document_type' => $original->document_type,
                'title' => $original->title,
                'subject' => $original->subject,
                'classification' => $original->classification,
                'template_preset' => $original->template_preset,
                'paper_size' => $original->paper_size,
                'orientation' => $original->orientation,
                'employee_id' => $original->employee_id,
                'related_type' => $original->related_type,
                'related_id' => $original->related_id,
                'version' => max((int) $original->version, $maxVersion) + 1,
                'parent_document_id' => $rootId,
            ]));
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    public static function voidDocument(User $actor, OfficialDocument $doc, string $reason): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."issue_doc_{$doc->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = OfficialDocument::withoutTenantScope()->findOrFail($doc->id);
            if ($fresh->status !== 'issued') {
                throw new RuntimeException("Hanya dokumen berstatus issued yang dapat di-void (saat ini: {$fresh->status}).", 422);
            }

            $cleanReason = mb_substr(trim(strip_tags($reason)), 0, 255) ?: 'Dibatalkan oleh administrator berwenang.';
            $now = now();
            $affected = SmartAttendanceService::runWithTransientLockRetry(function () use ($fresh, $cleanReason, $now): int {
                return OfficialDocument::withoutTenantScope()
                    ->where('id', $fresh->id)
                    ->where('status', 'issued')
                    ->update([
                        'status' => 'voided',
                        'voided_at' => $now,
                        'void_reason' => $cleanReason,
                        'verification_revoked_at' => $now,
                        'updated_at' => $now,
                    ]);
            });

            if ($affected !== 1) {
                throw new RuntimeException('Dokumen sudah di-void atau berubah status secara bersamaan.', 409);
            }

            ActivityNotificationService::audit($actor, 'document.voided', (string) $fresh->document_number, "Dokumen {$fresh->document_number} di-void.", OfficialDocument::class, $fresh->id);

            return OfficialDocument::withoutTenantScope()->findOrFail($fresh->id);
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    public static function revokeVerificationToken(User $actor, OfficialDocument $doc): OfficialDocument
    {
        if ((int) $doc->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $doc->forceFill(['verification_revoked_at' => now()])->save();
        ActivityNotificationService::audit($actor, 'document.verification_revoked', (string) ($doc->document_number ?: $doc->id), 'Token verifikasi QR dokumen dicabut.', OfficialDocument::class, $doc->id);

        return $doc->fresh();
    }

    /**
     * Public minimal-disclosure QR document verification (NEVER exposes salary, biodata, bank, or confidential offer contents!).
     *
     * @return array<string, mixed>|null
     */
    public static function resolvePublicVerification(string $plainToken): ?array
    {
        if (trim($plainToken) === '') {
            return null;
        }
        $hash = self::hashVerificationToken($plainToken);
        $doc = OfficialDocument::withoutTenantScope()->with('tenant')->where('verification_token_hash', $hash)->first();
        if (! $doc) {
            return null;
        }

        $isConfidential = in_array($doc->classification, ['confidential', 'restricted'], true) || $doc->category === 'offering_letter';
        $maskedNumber = $doc->document_number
            ? (strlen($doc->document_number) > 6 ? substr($doc->document_number, 0, 4).'***'.substr($doc->document_number, -4) : '***')
            : '-';

        return [
            'valid' => $doc->isVerificationValid(),
            'status' => $doc->verification_revoked_at !== null && $doc->status === 'issued' ? 'revoked' : $doc->status,
            'company_name' => $doc->branding_snapshot['legal_name'] ?? $doc->tenant?->name ?? 'Perusahaan Terdaftar',
            'document_type' => $isConfidential ? 'Dokumen Rahasia (Confidential)' : ($doc->title ?: $doc->document_type),
            'masked_number' => $maskedNumber,
            'version' => $doc->version,
            'issued_date' => $doc->issued_at?->format('d M Y'),
            'classification' => $doc->classification,
            'pdf_sha256_prefix' => $doc->pdf_sha256 ? substr($doc->pdf_sha256, 0, 16).'...' : null,
            'disclaimer' => 'Verifikasi ini membuktikan keabsahan catatan penerbitan dokumen pada AEROHR, bukan tanda tangan elektronik tersertifikasi.',
        ];
    }

    /**
     * Build view data for official letter preview or PDF render.
     *
     * @param  array<string, mixed>  $branding
     * @return array<string, mixed>
     */
    public static function buildLetterViewData(OfficialDocument $doc, array $branding, ?string $docNumber = null, ?string $qrDataUri = null, ?string $statusOverride = null): array
    {
        $content = $doc->content_snapshot ?? [];
        $status = $statusOverride ?? $doc->status;
        $vars = [
            'employee_name' => (string) ($content['employee_name'] ?? '-'),
            'employee_code' => (string) ($content['employee_code'] ?? '-'),
            'position' => (string) ($content['position'] ?? '-'),
            'department' => (string) ($content['department'] ?? '-'),
            'company_name' => (string) ($branding['legal_name'] ?? 'Perusahaan'),
            'effective_date' => (string) ($content['effective_date'] ?? now()->toDateString()),
            'document_number' => $docNumber ?? ($doc->document_number ?: 'DRAFT-UNNUMBERED'),
            'signatory_name' => (string) ($doc->signatory_snapshot['approved_by']['name'] ?? $doc->signatory_snapshot['authorized_signatory']['name'] ?? 'Manajemen HR'),
            'candidate_name' => (string) ($content['candidate_name'] ?? $content['employee_name'] ?? '-'),
            'vacancy_title' => (string) ($content['vacancy_title'] ?? $content['position'] ?? '-'),
            'compensation' => (string) ($content['compensation'] ?? '-'),
            'start_date' => (string) ($content['start_date'] ?? $content['effective_date'] ?? '-'),
            'offer_valid_until' => (string) ($content['offer_valid_until'] ?? '-'),
        ];

        return [
            'document' => $doc,
            'branding' => $branding,
            'preset' => $doc->template_preset ?: ($branding['default_preset'] ?? 'corporate_formal'),
            'documentNumber' => $vars['document_number'],
            'openingText' => self::interpolate((string) ($content['opening'] ?? ''), $vars),
            'bodyText' => self::interpolate((string) ($content['body'] ?? ''), $vars),
            'closingText' => self::interpolate((string) ($content['closing'] ?? ''), $vars),
            'signatories' => $doc->signatory_snapshot ?? [],
            'qrDataUri' => $qrDataUri,
            'watermark' => PdfRenderingService::resolveWatermark($status, $doc->classification, $doc->watermark_override, (bool) ($branding['enable_watermark'] ?? true)),
            'generatedAt' => now()->format('d M Y H:i'),
        ];
    }

    /**
     * Render authorized Employee Biodata PDF (Checkpoint 7I.15 — private official photo, zero default sensitive leaks).
     *
     * @return array{binary: string, sha256: string, page_count: int, bytes: int, paper: string, orientation: string}
     */
    public static function renderEmployeeBiodataPdf(User $actor, User $employee, string $variant = 'formal', string $preset = 'corporate_formal', string $paper = 'A4'): array
    {
        if ((int) $actor->tenant_id !== (int) $employee->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $isSelf = (int) $actor->id === (int) $employee->id;
        if (! $isSelf && $actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['employees.view', 'employees.create_edit', 'employees.manage'])) {
            throw new RuntimeException('Anda tidak memiliki izin mengakses biodata karyawan ini.', 403);
        }

        $employee->loadMissing(['department', 'officeLocation', 'workShift', 'companyRole', 'tenant']);
        $branding = PdfRenderingService::brandingForTenant($employee->tenant);
        $photoDataUri = PdfRenderingService::safeTenantImageDataUri((int) $employee->tenant_id, $employee->official_photo_path);

        $pdf = PdfRenderingService::renderView('documents.pdf.employee-biodata', [
            'employee' => $employee,
            'branding' => $branding,
            'preset' => in_array($preset, ['corporate_formal', 'modern_professional', 'minimalist', 'black_and_white'], true) ? $preset : 'corporate_formal',
            'variant' => in_array($variant, ['formal', 'compact', 'full'], true) ? $variant : 'formal',
            'photoDataUri' => $photoDataUri,
            'showContact' => $isSelf || $actor->roleSlug() === 'owner' || $actor->hasPermission('employees.manage'),
            'watermark' => PdfRenderingService::resolveWatermark('issued', 'internal', null, (bool) ($branding['enable_watermark'] ?? true)),
            'generatedAt' => now()->format('d M Y H:i'),
            'generatedBy' => $actor->name,
        ], $paper, 'portrait', true);

        ActivityNotificationService::audit($actor, 'document.biodata_pdf_exported', $employee->name, "Biodata PDF ({$variant}) untuk {$employee->name} diekspor.", User::class, $employee->id);

        return $pdf;
    }

    /**
     * Render Single CR80 OR Batch A4 Digital ID Card PDF (Checkpoint 7I.15).
     * Reuses existing active EmployeeIdentityCard QR without rotating tokens!
     *
     * @param  list<User>  $employees
     * @return array{binary: string, sha256: string, page_count: int, bytes: int, paper: string, orientation: string}
     */
    public static function renderDigitalIdCardsPdf(User $actor, array $employees, string $mode = 'cr80', string $cardLayout = 'landscape', bool $cropMarks = false): array
    {
        if (count($employees) === 0) {
            throw new RuntimeException('Minimal satu karyawan harus dipilih untuk mencetak ID Card PDF.', 422);
        }
        if (count($employees) > 50) {
            throw new RuntimeException('Maksimum 50 kartu per batch PDF untuk menjaga performa shared hosting.', 422);
        }

        $tenant = $actor->tenant;
        $branding = PdfRenderingService::brandingForTenant($tenant);
        $cardBranding = EmployeeIdentityCardService::brandingForTenant((int) $actor->tenant_id);
        $cardsData = [];

        foreach ($employees as $emp) {
            if ((int) $emp->tenant_id !== (int) $actor->tenant_id) {
                throw new RuntimeException('Batch ID Card lintas tenant ditolak.', 403);
            }
            $emp->loadMissing(['department', 'officeLocation']);
            $activeCard = EmployeeIdentityCard::where('tenant_id', $actor->tenant_id)
                ->where('user_id', $emp->id)
                ->where('status', 'active')
                ->latest('id')
                ->first();

            // Never regenerate/rotate existing active card! Use non-secret verification reference or card number for offline display
            $qrPayload = $activeCard
                ? rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/').'/verify-id/'.$activeCard->card_number
                : 'AEROID-UNISSUED-'.$emp->id;

            $cardsData[] = [
                'employee' => $emp,
                'card' => $activeCard,
                'photo_data_uri' => PdfRenderingService::safeTenantImageDataUri((int) $emp->tenant_id, $emp->official_photo_thumb_path ?: $emp->official_photo_path),
                'qr_data_uri' => PdfRenderingService::qrSvgDataUri($qrPayload, 76),
            ];
        }

        $isSingleCr80 = $mode === 'cr80' && count($cardsData) === 1;
        $paper = $isSingleCr80 ? 'CR80' : 'A4';
        $orientation = $isSingleCr80 ? ($cardLayout === 'portrait' ? 'portrait' : 'landscape') : 'portrait';

        $pdf = PdfRenderingService::renderView('documents.pdf.digital-id-cards', [
            'cards' => $cardsData,
            'branding' => $branding,
            'cardBranding' => $cardBranding,
            'mode' => $isSingleCr80 ? 'cr80' : 'a4_sheet',
            'cardLayout' => $cardLayout === 'portrait' ? 'portrait' : 'landscape',
            'cropMarks' => $cropMarks,
        ], $paper, $orientation, ! $isSingleCr80);

        ActivityNotificationService::audit($actor, 'document.id_card_pdf_exported', count($cardsData).' ID Card', 'Ekspor PDF Digital ID Card ('.count($cardsData)." kartu, mode: {$mode}).", OfficialDocument::class, null);

        return $pdf;
    }

    /**
     * Resolve configured signatories for a tenant & document type.
     *
     * @return array<string, array<string, string>>
     */
    private static function resolveSignatories(int $tenantId, string $docType, User $preparer): array
    {
        $result = [
            'prepared_by' => [
                'name' => $preparer->name,
                'title' => $preparer->position_title ?: ($preparer->companyRole?->name ?? 'HR Administration'),
            ],
        ];

        $configured = DocumentSignatory::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereIn('document_type', [$docType, '*'])
            ->with('user')
            ->orderBy('sort_order')
            ->get();

        foreach ($configured as $sig) {
            $result[$sig->signatory_role] = [
                'name' => $sig->user?->name ?? 'Pejabat Berwenang',
                'title' => $sig->display_title ?: ($sig->user?->position_title ?? ucfirst(str_replace('_', ' ', $sig->signatory_role))),
            ];
        }

        return $result;
    }
}
