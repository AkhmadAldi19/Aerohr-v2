<?php

namespace App\Http\Controllers;

use App\Models\CompanyDocumentSetting;
use App\Models\Department;
use App\Models\DocumentSignatory;
use App\Models\ExportRequest;
use App\Models\OfficialDocument;
use App\Models\PayrollItem;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\DocumentLifecycleService;
use App\Services\DocumentNumberingService;
use App\Services\EmployeePhotoService;
use App\Services\EnterpriseReportRegistry;
use App\Services\PdfRenderingService;
use App\Services\SpreadsheetSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Unified Enterprise Reporting Center, Print Preview, PDF/XLSX/CSV Exports,
 * Company Document Branding & Numbering Settings, Official HR Document Lifecycle,
 * Employee Biodata PDF, Digital ID Card PDF, and Public QR Verification (Phase 7I).
 */
class EnterpriseDocumentController extends Controller
{
    public function reportsIndex(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole', 'department']);
        $reports = EnterpriseReportRegistry::availableForUser($user);
        $departments = Department::where('tenant_id', $user->tenant_id)->orderBy('name')->get(['id', 'name']);
        $exportHistory = Schema::hasTable('export_requests')
            ? ExportRequest::where('tenant_id', $user->tenant_id)->with('requester')->latest()->take(10)->get()
            : collect();
        $recentDocuments = Schema::hasTable('official_documents')
            ? OfficialDocument::where('tenant_id', $user->tenant_id)->latest()->take(8)->get()
            : collect();

        return view('portals.app.reports.index', [
            'user' => $user,
            'reports' => $reports,
            'departments' => $departments,
            'exportHistory' => $exportHistory,
            'recentDocuments' => $recentDocuments,
            'presets' => CompanyDocumentSetting::PRESETS,
            'paperSizes' => ['A4', 'F4', 'Letter', 'Legal'],
        ]);
    }

    public function reportPreview(Request $request, string $type): View
    {
        $user = $request->user()->load('tenant');
        try {
            $dataset = EnterpriseReportRegistry::fetchDataset($user, $type, $request->all(), false);
        } catch (RuntimeException $e) {
            abort($e->getCode() ?: 403, $e->getMessage());
        }

        $branding = PdfRenderingService::brandingForTenant($user->tenant);
        $preset = in_array($request->query('preset'), CompanyDocumentSetting::PRESETS, true)
            ? (string) $request->query('preset')
            : (string) $branding['default_preset'];
        $paper = in_array($request->query('paper'), ['A4', 'F4', 'Letter', 'Legal'], true)
            ? (string) $request->query('paper')
            : (string) $branding['default_paper_size'];
        $orientation = in_array($request->query('orientation'), ['portrait', 'landscape'], true)
            ? (string) $request->query('orientation')
            : (string) ($dataset['meta']['default_orientation'] ?? $branding['default_orientation']);

        return view('portals.app.reports.preview', [
            'user' => $user,
            'type' => $type,
            'dataset' => $dataset,
            'branding' => $branding,
            'preset' => $preset,
            'paper' => $paper,
            'orientation' => $orientation,
            'presets' => CompanyDocumentSetting::PRESETS,
            'paperSizes' => ['A4', 'F4', 'Letter', 'Legal'],
            'watermark' => PdfRenderingService::resolveWatermark('issued', (string) $dataset['meta']['classification'], null, (bool) $branding['enable_watermark']),
        ]);
    }

    public function reportPdf(Request $request, string $type): Response
    {
        $user = $request->user()->load('tenant');
        try {
            $dataset = EnterpriseReportRegistry::fetchDataset($user, $type, $request->all(), true);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            abort(in_array($code, [403, 404, 422], true) ? $code : 422, $e->getMessage());
        }

        $branding = PdfRenderingService::brandingForTenant($user->tenant);
        $preset = in_array($request->query('preset'), CompanyDocumentSetting::PRESETS, true)
            ? (string) $request->query('preset')
            : (string) $branding['default_preset'];
        $paper = in_array($request->query('paper'), ['A4', 'F4', 'Letter', 'Legal'], true)
            ? (string) $request->query('paper')
            : (string) $branding['default_paper_size'];
        $orientation = in_array($request->query('orientation'), ['portrait', 'landscape'], true)
            ? (string) $request->query('orientation')
            : (string) ($dataset['meta']['default_orientation'] ?? $branding['default_orientation']);

        $pdf = PdfRenderingService::renderView('documents.pdf.report', [
            'title' => $dataset['meta']['label'],
            'classification' => $dataset['meta']['classification'],
            'branding' => $branding,
            'preset' => $preset,
            'headers' => $dataset['headers'],
            'rows' => $dataset['rows'],
            'numericIndexes' => $dataset['numeric_indexes'],
            'summaryMetrics' => $dataset['summary_metrics'],
            'appliedFilters' => $dataset['applied_filters'],
            'watermark' => PdfRenderingService::resolveWatermark('issued', (string) $dataset['meta']['classification'], null, (bool) $branding['enable_watermark']),
            'generatedAt' => now()->format('d M Y H:i'),
            'generatedBy' => $user->name,
        ], $paper, $orientation, (bool) $branding['show_page_numbers']);

        ActivityNotificationService::audit(
            $user,
            'report.pdf_exported',
            $dataset['meta']['label'],
            "Ekspor PDF laporan {$type} ({$dataset['row_count']} baris, {$pdf['page_count']} halaman, preset: {$preset}).",
            'Report',
            null,
            ['report' => $type, 'rows' => $dataset['row_count'], 'pages' => $pdf['page_count'], 'sha256' => $pdf['sha256']]
        );

        $safeName = 'aerohr-report-'.preg_replace('/[^a-z0-9_-]/i', '', $type).'-'.now()->format('Ymd').'.pdf';

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function reportSpreadsheet(Request $request, string $type): Response
    {
        $user = $request->user()->load('tenant');
        try {
            $dataset = EnterpriseReportRegistry::fetchDataset($user, $type, $request->all(), false);
        } catch (RuntimeException $e) {
            $code = (int) $e->getCode();
            abort(in_array($code, [403, 404, 422], true) ? $code : 403, $e->getMessage());
        }

        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $binary = $format === 'xlsx'
            ? SpreadsheetSecurityService::generateXlsx([ucfirst($type) => ['headers' => $dataset['headers'], 'rows' => $dataset['rows'], 'numericIndexes' => $dataset['numeric_indexes']]])
            : SpreadsheetSecurityService::generateCsv($dataset['headers'], $dataset['rows'], $dataset['numeric_indexes']);

        ActivityNotificationService::audit($user, 'report.exported', $dataset['meta']['label'], "Ekspor ".strtoupper($format)." laporan {$type} ({$dataset['row_count']} baris).", 'Report', null);

        $mime = $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8';

        return response($binary, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "attachment; filename=\"aerohr-report-{$type}.{$format}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function employeeBiodataPdf(Request $request, User $member): Response
    {
        $actor = $request->user()->load('tenant');
        try {
            $pdf = DocumentLifecycleService::renderEmployeeBiodataPdf(
                $actor,
                $member,
                (string) $request->query('variant', 'formal'),
                (string) $request->query('preset', 'corporate_formal'),
                (string) $request->query('paper', 'A4')
            );
        } catch (RuntimeException $e) {
            abort(in_array((int) $e->getCode(), [403, 404, 422], true) ? (int) $e->getCode() : 403, $e->getMessage());
        }

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"aerohr-biodata-emp-{$member->id}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function employeeIdCardPdf(Request $request, User $member): Response
    {
        $actor = $request->user()->load('tenant');
        abort_unless((int) $actor->tenant_id === (int) $member->tenant_id, 403);
        abort_unless((int) $actor->id === (int) $member->id || $actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.view', 'employees.manage']), 403);

        $pdf = DocumentLifecycleService::renderDigitalIdCardsPdf(
            $actor,
            [$member],
            (string) $request->query('mode', 'cr80'),
            (string) $request->query('layout', 'landscape'),
            (bool) $request->boolean('crop_marks')
        );

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"aerohr-id-card-{$member->id}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function batchIdCardsPdf(Request $request): Response
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.manage', 'employees.create_edit']), 403);

        $validated = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:50'],
            'employee_ids.*' => ['integer'],
            'layout' => ['nullable', Rule::in(['landscape', 'portrait'])],
            'crop_marks' => ['nullable', 'boolean'],
        ]);

        $employees = User::where('tenant_id', $actor->tenant_id)
            ->whereIn('id', $validated['employee_ids'])
            ->orderBy('name')
            ->get()
            ->all();

        if (count($employees) === 0) {
            abort(422, 'Tidak ada karyawan valid pada tenant Anda yang dipilih.');
        }

        $pdf = DocumentLifecycleService::renderDigitalIdCardsPdf(
            $actor,
            $employees,
            'a4_sheet',
            $validated['layout'] ?? 'landscape',
            (bool) ($validated['crop_marks'] ?? true)
        );

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="aerohr-id-cards-batch-'.now()->format('Ymd').'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function payslipPdf(Request $request, PayrollItem $payrollItem): Response
    {
        $actor = $request->user()->load('tenant');
        try {
            $data = EnterpriseReportRegistry::fetchPayslipData($actor, $payrollItem);
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }
        $branding = PdfRenderingService::brandingForTenant($actor->tenant);
        $pdf = PdfRenderingService::renderView('documents.pdf.payslip', [
            'item' => $data['item'],
            'run' => $data['run'],
            'employee' => $data['employee'],
            'branding' => $branding,
            'watermark' => PdfRenderingService::resolveWatermark('issued', 'confidential', null, (bool) $branding['enable_watermark']),
            'generatedAt' => now()->format('d M Y H:i'),
        ], 'A4', 'portrait', true);

        ActivityNotificationService::audit($actor, 'document.payslip_pdf_exported', (string) ($data['run']?->period ?? $payrollItem->id), 'Slip gaji PDF diunduh.', PayrollItem::class, $payrollItem->id);

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"aerohr-payslip-{$payrollItem->id}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function settingsIndex(Request $request): View
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'employees.manage']), 403);
        $hasTables = Schema::hasTable('company_document_settings');
        $branding = PdfRenderingService::brandingForTenant($actor->tenant);
        $signatories = $hasTables
            ? DocumentSignatory::where('tenant_id', $actor->tenant_id)->with('user')->orderBy('sort_order')->get()
            : collect();
        $staffUsers = User::where('tenant_id', $actor->tenant_id)->where('account_type', 'company')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position_title']);

        return view('portals.app.documents.settings', [
            'user' => $actor,
            'hasTables' => $hasTables,
            'branding' => $branding,
            'signatories' => $signatories,
            'staffUsers' => $staffUsers,
            'presets' => CompanyDocumentSetting::PRESETS,
            'paperSizes' => ['A4', 'F4', 'Letter', 'Legal'],
            'templates' => DocumentLifecycleService::documentTemplates(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'employees.manage']), 403);

        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'],
            'company_code' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/'],
            'address' => ['nullable', 'string', 'max:400'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'string', 'max:160'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'footer_text' => ['nullable', 'string', 'max:180'],
            'default_preset' => ['required', Rule::in(CompanyDocumentSetting::PRESETS)],
            'default_paper_size' => ['required', Rule::in(['A4', 'F4', 'Letter', 'Legal'])],
            'default_orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'default_language' => ['required', Rule::in(['id', 'en'])],
            'default_classification' => ['required', Rule::in(CompanyDocumentSetting::CLASSIFICATIONS)],
            'number_format' => ['required', 'string', 'max:120'],
            'number_reset_policy' => ['required', Rule::in(CompanyDocumentSetting::RESET_POLICIES)],
            'sequence_padding' => ['required', 'integer', 'min:2', 'max:8'],
            'logo' => ['nullable', 'file', 'max:1024'],
        ]);

        try {
            $validated['number_format'] = DocumentNumberingService::validateFormat($validated['number_format']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['number_format' => $e->getMessage()]);
        }

        $existing = CompanyDocumentSetting::where('tenant_id', $actor->tenant_id)->first();
        $logoPath = $existing?->logo_path;

        if ($request->hasFile('logo')) {
            $raw = (string) file_get_contents($request->file('logo')->getRealPath());
            EmployeePhotoService::validateImagePayload($raw, 1024);
            $logoPath = "private/branding/tenant_{$actor->tenant_id}/logo_".Str::uuid().'.png';
            Storage::disk('local')->put($logoPath, $raw);
        }

        CompanyDocumentSetting::updateOrCreate(
            ['tenant_id' => $actor->tenant_id],
            [
                'legal_name' => strip_tags($validated['legal_name']),
                'company_code' => strtoupper($validated['company_code']),
                'logo_path' => $logoPath,
                'address' => strip_tags((string) ($validated['address'] ?? '')),
                'phone' => strip_tags((string) ($validated['phone'] ?? '')),
                'email' => $validated['email'] ?? null,
                'website' => strip_tags((string) ($validated['website'] ?? '')),
                'primary_color' => $validated['primary_color'],
                'secondary_color' => $validated['secondary_color'],
                'footer_text' => strip_tags((string) ($validated['footer_text'] ?? 'AEROHR Enterprise HRIS')),
                'default_preset' => $validated['default_preset'],
                'default_paper_size' => $validated['default_paper_size'],
                'default_orientation' => $validated['default_orientation'],
                'default_language' => $validated['default_language'],
                'default_classification' => $validated['default_classification'],
                'show_page_numbers' => $request->boolean('show_page_numbers', true),
                'enable_watermark' => $request->boolean('enable_watermark', true),
                'show_signature_block' => $request->boolean('show_signature_block', true),
                'number_format' => $validated['number_format'],
                'number_reset_policy' => $validated['number_reset_policy'],
                'sequence_padding' => (int) $validated['sequence_padding'],
                'allow_owner_self_approval' => $actor->roleSlug() === 'owner'
                    ? $request->boolean('allow_owner_self_approval', false)
                    : (bool) ($existing?->allow_owner_self_approval ?? false),
                'updated_by' => $actor->id,
            ]
        );

        ActivityNotificationService::audit($actor, 'document_settings.updated', 'Document & Branding Settings', 'Pengaturan branding, kop surat & penomoran dokumen diperbarui.', CompanyDocumentSetting::class, null);

        return back()->with('success', 'Pengaturan branding & penomoran dokumen berhasil disimpan.');
    }

    public function storeSignatory(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'employees.manage']), 403);

        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $actor->tenant_id)],
            'signatory_role' => ['required', Rule::in(DocumentSignatory::ROLES)],
            'display_title' => ['nullable', 'string', 'max:120'],
        ]);

        DocumentSignatory::create([
            'tenant_id' => $actor->tenant_id,
            'document_type' => $validated['document_type'],
            'user_id' => $validated['user_id'],
            'signatory_role' => $validated['signatory_role'],
            'display_title' => strip_tags((string) ($validated['display_title'] ?? '')),
            'is_active' => true,
        ]);

        return back()->with('success', 'Penandatangan resmi berhasil ditambahkan.');
    }

    public function documentsIndex(Request $request): View
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.view', 'employees.create_edit', 'employees.manage', 'recruitment.manage', 'settings.manage']), 403);
        $hasTables = Schema::hasTable('official_documents');
        $documents = $hasTables
            ? OfficialDocument::where('tenant_id', $actor->tenant_id)
                ->with(['employee', 'preparer', 'approver'])
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($request->query('type'), fn ($q, $t) => $q->where('document_type', $t))
                ->latest()
                ->paginate(15)
            : null;
        $employees = User::where('tenant_id', $actor->tenant_id)->where('account_type', 'company')->orderBy('name')->get(['id', 'name', 'employee_code', 'position_title']);

        return view('portals.app.documents.index', [
            'user' => $actor,
            'hasTables' => $hasTables,
            'documents' => $documents,
            'employees' => $employees,
            'templates' => DocumentLifecycleService::documentTemplates(),
            'presets' => CompanyDocumentSetting::PRESETS,
            'paperSizes' => ['A4', 'F4', 'Letter', 'Legal'],
        ]);
    }

    public function storeDraft(Request $request): RedirectResponse
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage', 'recruitment.manage']), 403);

        try {
            $doc = DocumentLifecycleService::createDraft($actor, $request->all());
        } catch (RuntimeException $e) {
            return back()->withErrors(['document' => $e->getMessage()])->withInput();
        }

        return back()->with('success', "Draft dokumen \"{$doc->title}\" berhasil dibuat (belum mengonsumsi nomor resmi).");
    }

    public function previewDocument(Request $request, OfficialDocument $document): View
    {
        $actor = $request->user()->load('tenant');
        abort_unless((int) $actor->tenant_id === (int) $document->tenant_id, 403);
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.view', 'employees.create_edit', 'employees.manage', 'recruitment.manage']), 403);

        $branding = $document->branding_snapshot ?: PdfRenderingService::brandingForTenant($actor->tenant);
        $branding['logo_data_uri'] = PdfRenderingService::safeTenantImageDataUri((int) $actor->tenant_id, $branding['logo_path'] ?? null);
        $data = DocumentLifecycleService::buildLetterViewData($document, $branding);

        return view('documents.pdf.official-letter', $data);
    }

    public function submitDocument(Request $request, OfficialDocument $document): RedirectResponse
    {
        $actor = $request->user();
        try {
            DocumentLifecycleService::submitForApproval($actor, $document);
        } catch (RuntimeException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', 'Dokumen diajukan untuk persetujuan.');
    }

    public function approveDocument(Request $request, OfficialDocument $document): RedirectResponse
    {
        $actor = $request->user();
        try {
            DocumentLifecycleService::approve($actor, $document);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', 'Dokumen berhasil disetujui dan siap diterbitkan.');
    }

    public function issueDocument(Request $request, OfficialDocument $document): RedirectResponse
    {
        $actor = $request->user()->load('tenant');
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.manage', 'settings.manage', 'recruitment.manage']), 403);
        try {
            $res = DocumentLifecycleService::issue($actor, $document);
        } catch (RuntimeException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()
            ->with('success', "Dokumen resmi diterbitkan dengan nomor {$res['document']->document_number}.")
            ->with('issued_verification_token', $res['plain_verification_token']);
    }

    public function reviseDocument(Request $request, OfficialDocument $document): RedirectResponse
    {
        $actor = $request->user()->load('tenant');
        $rev = DocumentLifecycleService::createRevision($actor, $document);

        return back()->with('success', "Revisi draft v{$rev->version} berhasil dibuat.");
    }

    public function voidDocument(Request $request, OfficialDocument $document): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.manage', 'settings.manage']), 403);
        try {
            DocumentLifecycleService::voidDocument($actor, $document, (string) $request->input('void_reason', 'Dibatalkan oleh HR'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', 'Dokumen resmi telah di-void dan token QR dicabut.');
    }

    public function downloadDocumentPdf(Request $request, OfficialDocument $document): Response
    {
        $actor = $request->user()->load('tenant');
        abort_unless((int) $actor->tenant_id === (int) $document->tenant_id, 403);
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.view', 'employees.create_edit', 'employees.manage', 'recruitment.manage']), 403);

        if ($document->isImmutable()) {
            // Strict artifact integrity verification for issued/voided/superseded documents — NEVER silently regenerate!
            if (! $document->pdf_path || ! Storage::disk('local')->exists($document->pdf_path)) {
                ActivityNotificationService::audit($actor, 'document.integrity_failed', (string) ($document->document_number ?: $document->id), "Artefak PDF resmi #{$document->id} tidak ditemukan di penyimpanan privat.", OfficialDocument::class, $document->id);
                abort(409, 'Artefak PDF resmi tidak ditemukan di penyimpanan privat. Hubungi administrator untuk pemulihan dari backup.');
            }
            $binary = (string) Storage::disk('local')->get($document->pdf_path);
            if ($document->pdf_sha256 && ! hash_equals((string) $document->pdf_sha256, hash('sha256', $binary))) {
                ActivityNotificationService::audit($actor, 'document.integrity_failed', (string) ($document->document_number ?: $document->id), "Checksum SHA-256 artefak PDF resmi #{$document->id} tidak cocok (indikasi korupsi/modifikasi).", OfficialDocument::class, $document->id);
                abort(409, 'Verifikasi integritas SHA-256 artefak PDF resmi gagal. Unduhan diblokir demi keamanan.');
            }
        } elseif ($document->pdf_path && Storage::disk('local')->exists($document->pdf_path)) {
            $binary = (string) Storage::disk('local')->get($document->pdf_path);
        } else {
            // Draft PDF preview download (watermarked DRAFT, no official number consumed)
            $branding = $document->branding_snapshot ?: PdfRenderingService::brandingForTenant($actor->tenant);
            $branding['logo_data_uri'] = PdfRenderingService::safeTenantImageDataUri((int) $actor->tenant_id, $branding['logo_path'] ?? null);
            $data = DocumentLifecycleService::buildLetterViewData($document, $branding);
            $pdf = PdfRenderingService::renderView('documents.pdf.official-letter', $data, $document->paper_size ?: 'A4', $document->orientation ?: 'portrait', true);
            $binary = $pdf['binary'];
        }

        ActivityNotificationService::audit($actor, 'document.downloaded', (string) ($document->document_number ?: $document->title), "PDF dokumen #{$document->id} diunduh.", OfficialDocument::class, $document->id);

        $fname = 'aerohr-doc-'.$document->id.'-v'.$document->version.'.pdf';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$fname}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function publicVerify(string $token): Response
    {
        $verification = DocumentLifecycleService::resolvePublicVerification($token);

        return response()
            ->view('documents.public-verify', ['verification' => $verification])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
