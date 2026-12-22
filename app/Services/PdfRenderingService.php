<?php

namespace App\Services;

use App\Models\CompanyDocumentSetting;
use App\Models\Tenant;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Security-Hardened Centralized PDF Rendering Engine using Dompdf v3.1.6 (Checkpoints 7I.03–7I.07, 7I.19).
 *
 * Security controls:
 * - isRemoteEnabled = false (blocks SSRF & remote image/font fetching)
 * - isPhpEnabled = false (blocks PHP execution inside templates)
 * - isJavascriptEnabled = false (blocks embedded PDF JS)
 * - Local bundled DejaVu Sans Unicode font (100% Indonesian/UTF-8 offline rendering)
 * - Strict tenant-scoped local image resolver converting private images to base64 data URIs
 */
class PdfRenderingService
{
    /**
     * Exact paper dimensions in PostScript points (1 mm = 2.83464567 pt).
     * F4 (Indonesian Folio) = 215 x 330 mm (distinct from US Legal 215.9 x 355.6 mm).
     * CR80 (ISO/IEC 7810 ID-1) = 85.60 x 53.98 mm.
     *
     * @var array<string, array{0: float, 1: float, 2: float, 3: float}>
     */
    public const PAPER_POINTS = [
        'A4' => [0.0, 0.0, 595.28, 841.89],
        'F4' => [0.0, 0.0, 609.45, 935.43],
        'Letter' => [0.0, 0.0, 612.00, 792.00],
        'Legal' => [0.0, 0.0, 612.00, 1008.00],
        'CR80' => [0.0, 0.0, 153.01, 242.65], // Portrait base; landscape swaps to 242.65 x 153.01
    ];

    /**
     * @return array<string, mixed>
     */
    public static function brandingForTenant(Tenant $tenant): array
    {
        $setting = Schema::hasTable('company_document_settings')
            ? CompanyDocumentSetting::withoutTenantScope()->where('tenant_id', $tenant->id)->first()
            : null;

        return [
            'tenant_id' => (int) $tenant->id,
            'legal_name' => $setting?->legal_name ?: $tenant->name,
            'company_code' => $setting?->company_code ?: strtoupper(preg_replace('/[^A-Za-z0-9]/', '', substr($tenant->name, 0, 6)) ?: 'AERO'),
            'logo_path' => $setting?->logo_path,
            'logo_data_uri' => self::safeTenantImageDataUri((int) $tenant->id, $setting?->logo_path),
            'address' => $setting?->address ?: ($tenant->address ?? ''),
            'phone' => $setting?->phone ?: '',
            'email' => $setting?->email ?: '',
            'website' => $setting?->website ?: '',
            'registration_number' => $setting?->registration_number ?: '',
            'letterhead_style' => $setting?->letterhead_style ?: 'corporate_formal',
            'primary_color' => $setting?->primary_color ?: '#0B132B',
            'secondary_color' => $setting?->secondary_color ?: '#0066FF',
            'footer_text' => $setting?->footer_text ?: 'Dokumen resmi dihasilkan melalui AEROHR Enterprise HRIS',
            'default_preset' => $setting?->default_preset ?: 'corporate_formal',
            'default_paper_size' => $setting?->default_paper_size ?: 'A4',
            'default_orientation' => $setting?->default_orientation ?: 'portrait',
            'default_language' => $setting?->default_language ?: 'id',
            'date_format' => $setting?->date_format ?: 'd M Y',
            'currency_code' => $setting?->currency_code ?: 'IDR',
            'show_page_numbers' => $setting ? (bool) $setting->show_page_numbers : true,
            'enable_watermark' => $setting ? (bool) $setting->enable_watermark : true,
            'default_classification' => $setting?->default_classification ?: 'internal',
            'show_signature_block' => $setting ? (bool) $setting->show_signature_block : true,
            'number_format' => $setting?->number_format ?: '{SEQ}/{TYPE}/{COMPANY_CODE}/{ROMAN_MONTH}/{YEAR}',
            'number_reset_policy' => $setting?->number_reset_policy ?: 'annual',
            'sequence_padding' => $setting ? (int) $setting->sequence_padding : 4,
            'allow_owner_self_approval' => $setting ? (bool) $setting->allow_owner_self_approval : false,
        ];
    }

    /**
     * Resolve a tenant-owned private image into a base64 data URI.
     * Strictly prevents path traversal, cross-tenant reads, and remote URL fetching.
     */
    public static function safeTenantImageDataUri(int $tenantId, ?string $relativePath): ?string
    {
        if (! $relativePath || str_contains($relativePath, '..') || str_contains($relativePath, '://')) {
            return null;
        }
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        $allowedPrefixes = [
            "private/tenants/{$tenantId}/",
            "private/branding/tenant_{$tenantId}/",
        ];
        $allowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed || ! Storage::disk('local')->exists($normalized)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($normalized);
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 2 * 1024 * 1024) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) && ! empty($info['mime']) ? $info['mime'] : null;
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Render a Blade view into a hardened PDF binary string.
     *
     * @param  array<string, mixed>  $data
     * @return array{binary: string, sha256: string, page_count: int, bytes: int, paper: string, orientation: string}
     */
    public static function renderView(
        string $viewName,
        array $data,
        string $paperSize = 'A4',
        string $orientation = 'portrait',
        bool $addPageNumbers = true
    ): array {
        $paper = array_key_exists($paperSize, self::PAPER_POINTS) ? $paperSize : 'A4';
        $orient = strtolower($orientation) === 'landscape' ? 'landscape' : 'portrait';

        $html = view($viewName, array_merge($data, [
            'isPdfRender' => true,
            'paperSize' => $paper,
            'orientation' => $orient,
        ]))->render();

        return self::renderHtml($html, $paper, $orient, $addPageNumbers);
    }

    public const MAX_CONCURRENT_RENDERS = 4;

    /**
     * Render trusted application-generated HTML to PDF binary with strict Dompdf security options.
     * Enforces least-privilege empty chroot, data://-only protocol allowlist, per-render temp cleanup,
     * and OS-level flock() concurrency slots (shared-hosting safe, zero abandoned locks).
     *
     * @return array{binary: string, sha256: string, page_count: int, bytes: int, paper: string, orientation: string}
     */
    public static function renderHtml(
        string $html,
        string $paperSize = 'A4',
        string $orientation = 'portrait',
        bool $addPageNumbers = true
    ): array {
        $paper = array_key_exists($paperSize, self::PAPER_POINTS) ? $paperSize : 'A4';
        $orient = strtolower($orientation) === 'landscape' ? 'landscape' : 'portrait';

        // Complexity protection: reject pathological HTML/embedded-image payloads before Dompdf parses DOM
        if (strlen($html) > 4_000_000) {
            throw new RuntimeException('Ukuran konten HTML melebihi batas aman pembuatan PDF (maks 4 MB). Gunakan ekspor XLSX/CSV untuk dataset besar.', 422);
        }

        // Defense-in-depth: block dangerous protocols, active tags, CSS @import/external url(), SVG external refs, and unsafe data URIs before Dompdf sees HTML
        if (
            preg_match('/<\?php|<\?=|<script\b|file:\/\/|phar:\/\/|@import\b/i', $html)
            || preg_match('/url\s*\(\s*[\'"]?\s*(?:https?:|ftp:|file:|phar:|\/\/)/i', $html)
            || preg_match('/(?:xlink:)?href\s*=\s*[\'"]\s*(?:file:|phar:)/i', $html)
            || preg_match('/<image\b[^>]*(?:xlink:)?href\s*=\s*[\'"]\s*(?:https?:|ftp:|file:|phar:|\/\/)/i', $html)
            || preg_match('/data\s*:\s*(?!image\/(?:png|jpeg|jpg|webp|svg\+xml)\s*;base64,)/i', $html)
        ) {
            throw new RuntimeException('Konten HTML mengandung protokol, CSS/SVG eksternal, atau skrip yang dilarang oleh kebijakan keamanan PDF.', 422);
        }

        return self::withRenderSlot(function () use ($html, $paper, $orient, $addPageNumbers): array {
            $chrootDir = storage_path('app/private/pdf_chroot');
            if (! is_dir($chrootDir)) {
                @mkdir($chrootDir, 0750, true);
            }

            $runTmpDir = storage_path('app/private/pdf_tmp/run_'.bin2hex(random_bytes(8)));
            @mkdir($runTmpDir, 0750, true);

            try {
                $options = new Options();
                $options->set('isRemoteEnabled', false);
                $options->set('isPhpEnabled', false);
                $options->set('isJavascriptEnabled', false);
                $options->set('isHtml5ParserEnabled', true);
                $options->set('defaultFont', 'DejaVu Sans');
                $options->set('tempDir', $runTmpDir);
                // Least-privilege chroot: empty dedicated directory — zero access to tenant photos, .env, or storage/app/private!
                $options->set('chroot', [$chrootDir]);
                // Explicitly allow ONLY data:// URIs (blocks file://, http://, https://, ftp://, phar://)
                $options->set('allowedProtocols', [
                    'data://' => ['rules' => []],
                ]);

                $dompdf = new Dompdf($options);
                $dompdf->setPaper(self::PAPER_POINTS[$paper], $orient);
                $dompdf->loadHtml($html, 'UTF-8');
                $dompdf->render();

                $canvas = $dompdf->getCanvas();
                $pageCount = max(1, (int) $canvas->get_page_count());

                if ($addPageNumbers && $paper !== 'CR80') {
                    $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
                    $w = $canvas->get_width();
                    $h = $canvas->get_height();
                    $canvas->page_text($w - 110, $h - 24, 'Hal. {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.35, 0.40, 0.48]);
                }

                $binary = (string) $dompdf->output();
                if (! str_starts_with($binary, '%PDF-')) {
                    throw new RuntimeException('PDF rendering gagal menghasilkan binary PDF yang valid.');
                }

                return [
                    'binary' => $binary,
                    'sha256' => hash('sha256', $binary),
                    'page_count' => $pageCount,
                    'bytes' => strlen($binary),
                    'paper' => $paper,
                    'orientation' => $orient,
                ];
            } finally {
                self::cleanupTempDir($runTmpDir);
            }
        });
    }

    /**
     * Cross-process OS-level flock() concurrency guard for PDF rendering (auto-releases on crash/exit).
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withRenderSlot(callable $callback, int $maxWaitMs = 5000): mixed
    {
        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }

        $maxSlots = max(1, (int) config('aerohr.limits.max_concurrent_pdf_renders', self::MAX_CONCURRENT_RENDERS));
        $deadline = hrtime(true) + ($maxWaitMs * 1_000_000);
        $handle = null;

        while (true) {
            for ($i = 0; $i < $maxSlots; $i++) {
                $fp = @fopen($lockDir.DIRECTORY_SEPARATOR."render_slot_{$i}.lock", 'c');
                if ($fp && @flock($fp, LOCK_EX | LOCK_NB)) {
                    $handle = $fp;
                    break 2;
                }
                if ($fp) {
                    fclose($fp);
                }
            }
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('Antrean pembuatan PDF sedang sibuk. Silakan coba beberapa detik lagi.', 503);
            }
            usleep(40_000);
        }

        try {
            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    private static function cleanupTempDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $full = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($full)) {
                self::cleanupTempDir($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }

    /**
     * Resolve effective watermark label for a document/report based on status, classification, and demo mode.
     */
    public static function resolveWatermark(?string $status, string $classification = 'internal', ?string $override = null, bool $enableWatermark = true): ?string
    {
        if (config('aerohr.demo_mode', false) || env('AEROHR_DEMO_MODE', false)) {
            return 'DEMO';
        }
        if ($override !== null && trim($override) !== '') {
            return strtoupper(mb_substr(trim(strip_tags($override)), 0, 24));
        }
        if (! $enableWatermark) {
            return null;
        }

        return match ($status) {
            'draft', 'pending_approval' => 'DRAFT',
            'voided' => 'VOID',
            'superseded' => 'SUPERSEDED',
            default => in_array($classification, ['confidential', 'restricted'], true) ? 'CONFIDENTIAL' : null,
        };
    }

    /**
     * Build inline SVG data URI from LocalQrGenerator for offline PDF rendering.
     */
    public static function qrSvgDataUri(string $payload, int $size = 96): string
    {
        $svg = \App\Support\LocalQrGenerator::svg($payload, $size);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
