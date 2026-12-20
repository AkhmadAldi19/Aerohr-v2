<?php

namespace App\Http\Controllers;

use App\Models\DataRetentionPolicy;
use App\Models\ExportRequest;
use App\Models\ImportBatch;
use App\Models\PrivacyRequest;
use App\Services\ActivityNotificationService;
use App\Services\DataExportService;
use App\Services\DataImportService;
use App\Services\DataRetentionService;
use App\Services\DataTemplateRegistry;
use App\Services\EntitlementService;
use App\Services\SpreadsheetSecurityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class DataManagementV5Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole']);
        $tenant = $user->tenant;
        abort_unless($tenant && $user->account_type === 'company', 403);
        abort_unless(
            $user->roleSlug() === 'owner'
            || $user->hasAnyPermission(['employees.create_edit', 'employees.manage', 'payroll.manage', 'settings.manage', 'attendance.manage', 'recruitment.manage']),
            403
        );

        $templates = collect(DataTemplateRegistry::definitions())
            ->filter(fn (array $def) => ($user->roleSlug() === 'owner' || $user->hasAnyPermission($def['required_permissions']))
                && EntitlementService::isModuleEnabled($tenant, (string) $def['required_module']));

        $exportDomains = collect(DataExportService::domains())
            ->filter(fn (array $meta) => ($user->roleSlug() === 'owner' || $user->hasAnyPermission($meta['perms']))
                && EntitlementService::isModuleEnabled($tenant, (string) $meta['module'])
                && (! ($meta['advanced'] ?? false) || EntitlementService::isModuleEnabled($tenant, 'reports_advanced')));

        $hasTables = Schema::hasTable('import_batches');
        $batches = $hasTables
            ? ImportBatch::query()->with('initiator')->where('tenant_id', $tenant->id)->latest()->limit(15)->get()
            : collect();
        $exports = Schema::hasTable('export_requests')
            ? ExportRequest::query()->with('requester')->where('tenant_id', $tenant->id)->latest()->limit(15)->get()
            : collect();
        $retentionReport = DataRetentionService::dryRunEvaluate((int) $tenant->id);
        $privacyRequests = Schema::hasTable('privacy_requests')
            ? PrivacyRequest::query()->with('requester')->where('tenant_id', $tenant->id)->latest()->limit(10)->get()
            : collect();

        return view('portals.app.data-center.index', [
            'user' => $user,
            'templates' => $templates,
            'exportDomains' => $exportDomains,
            'batches' => $batches,
            'exports' => $exports,
            'retentionReport' => $retentionReport,
            'privacyRequests' => $privacyRequests,
            'hasTables' => $hasTables,
        ]);
    }

    public function downloadTemplate(Request $request, string $domain): Response
    {
        $user = $request->user();
        $def = DataTemplateRegistry::get($domain);
        abort_unless($def !== null, 404);
        abort_unless($user->roleSlug() === 'owner' || $user->hasAnyPermission($def['required_permissions']), 403);
        abort_unless($user->tenant && EntitlementService::isModuleEnabled($user->tenant, (string) $def['required_module']), 403);

        $format = strtolower((string) $request->query('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx';
        $locale = (string) ($request->query('locale') ?: app()->getLocale() ?: 'id');
        $tpl = DataTemplateRegistry::buildTemplateBinary($domain, $format, $locale);

        return response($tpl['binary'], 200, [
            'Content-Type' => $tpl['mime'],
            'Content-Disposition' => 'attachment; filename="'.$tpl['filename'].'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadPreview(Request $request): RedirectResponse
    {
        $user = $request->user();
        $maxUploadKb = max(1, (int) config('aerohr.limits.max_upload_kb', 10240));
        $validated = $request->validate([
            'domain' => ['required', Rule::in(array_keys(DataTemplateRegistry::definitions()))],
            'file' => ['required', 'file', "max:{$maxUploadKb}"],
            'conflict_policy' => ['nullable', Rule::in(DataImportService::CONFLICT_POLICIES)],
            'execution_mode' => ['nullable', Rule::in(DataImportService::EXECUTION_MODES)],
            'blank_policy' => ['nullable', Rule::in(DataImportService::BLANK_POLICIES)],
        ]);

        try {
            $file = $request->file('file');
            $meta = SpreadsheetSecurityService::validateUploadedFile(
                $file,
                ['csv', 'xlsx'],
                ['text/csv', 'text/plain', 'application/csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']
            );
            $binary = file_get_contents((string) $file->getRealPath()) ?: '';
            $batch = DataImportService::createPreviewFromBinary(
                $user,
                $validated['domain'],
                $binary,
                $meta['safe_name'],
                $meta['extension'],
                $validated['conflict_policy'] ?? 'skip_existing',
                $validated['execution_mode'] ?? null,
                $validated['blank_policy'] ?? 'ignore'
            );

            return back()->with('success', "Preview impor #{$batch->id} selesai: {$batch->valid_rows} valid, {$batch->invalid_rows} invalid, {$batch->duplicate_rows} duplikat. Silakan konfirmasi untuk mengeksekusi.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
    }

    public function confirmImport(Request $request, ImportBatch $batch): RedirectResponse
    {
        $user = $request->user();
        abort_if((int) $batch->tenant_id !== (int) $user->tenant_id, 403);
        $validated = $request->validate([
            'file_checksum' => ['required', 'string', 'size:64'],
            'validation_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $done = DataImportService::confirmAndExecute($user, $batch, $validated['file_checksum'], (int) $validated['validation_version']);

            return back()->with('success', "Impor #{$done->id} selesai ({$done->status}): dibuat={$done->created_rows}, diperbarui={$done->updated_rows}, dilewati={$done->skipped_rows}, gagal={$done->failed_rows}.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }
    }

    public function cancelImport(Request $request, ImportBatch $batch): RedirectResponse
    {
        $user = $request->user();
        abort_if((int) $batch->tenant_id !== (int) $user->tenant_id, 403);
        if ($batch->status === 'ready_for_confirmation') {
            $batch->update(['status' => 'cancelled']);
            ActivityNotificationService::audit($user, 'import.cancelled', "{$batch->domain} #{$batch->id}", 'Batch impor dibatalkan sebelum eksekusi', 'ImportBatch', $batch->id);
        }

        return back()->with('success', "Batch impor #{$batch->id} dibatalkan.");
    }

    public function downloadImportErrors(Request $request, ImportBatch $batch): Response
    {
        $user = $request->user();
        abort_if((int) $batch->tenant_id !== (int) $user->tenant_id, 403);
        $csv = DataImportService::buildErrorReportCsv($batch);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aerohr_import_errors_'.$batch->id.'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function generateExport(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'domain' => ['required', Rule::in(array_keys(DataExportService::domains()))],
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        try {
            $export = DataExportService::generate($user, $validated['domain'], $validated['format'], [
                'date_from' => $validated['date_from'] ?? null,
                'date_to' => $validated['date_to'] ?? null,
            ]);

            return back()->with('success', "Ekspor #{$export->id} ({$export->domain}.{$export->format}, {$export->row_count} baris) siap diunduh selama 24 jam.");
        } catch (RuntimeException $e) {
            return back()->withErrors(['export' => $e->getMessage()]);
        }
    }

    public function downloadExport(Request $request, ExportRequest $export): Response
    {
        $user = $request->user();
        abort_if((int) $export->tenant_id !== (int) $user->tenant_id, 403);
        abort_if((int) $export->user_id !== (int) $user->id && $user->roleSlug() !== 'owner', 403, 'Anda hanya dapat mengunduh file ekspor yang Anda buat.');

        // Revalidate current authorization AND organizational scope on every download
        try {
            DataExportService::assertAuthorized($user, $export->domain);
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $origDept = $export->filters['_actor_department_id'] ?? null;
        $origLoc = $export->filters['_actor_location_id'] ?? null;
        $origScope = $export->filters['_actor_access_scope'] ?? null;
        $origRole = $export->filters['_actor_role_slug'] ?? null;
        $origSalary = $export->filters['_actor_can_salary'] ?? null;
        $origBank = $export->filters['_actor_can_bank'] ?? null;
        if ((int) $export->user_id === (int) $user->id) {
            if (($origRole !== null && $origRole !== $user->roleSlug())
                || ($origDept !== null && (int) $origDept !== (int) $user->department_id)
                || ($origLoc !== null && (int) $origLoc !== (int) $user->office_location_id)
                || ($origScope !== null && $origScope !== $user->access_scope)
                || ($origSalary === true && ! $user->hasPermission('employees.view_salary'))
                || ($origBank === true && ! $user->hasPermission('employees.view_bank'))
            ) {
                abort(403, 'Hak akses atau scope organisasi Anda telah berubah sejak ekspor dibuat. Silakan buat ulang ekspor.');
            }
        }

        if ($export->isExpired()) {
            $export->update(['status' => 'expired']);
            abort(410, 'Tautan unduhan ekspor sudah kedaluwarsa. Silakan buat ulang ekspor.');
        }

        abort_unless($export->storage_path && Storage::disk('local')->exists($export->storage_path), 404);
        $binary = Storage::disk('local')->get($export->storage_path);
        $export->update(['downloaded_at' => now()]);
        ActivityNotificationService::audit($user, 'export.downloaded', "{$export->domain} #{$export->id}", 'File ekspor diunduh secara terotorisasi', 'ExportRequest', $export->id);

        $mime = $export->format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8';

        return response($binary, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$export->original_filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateRetentionPolicy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->roleSlug() === 'owner' || $user->hasPermission('settings.manage'), 403);
        $validated = $request->validate([
            'data_class' => ['required', Rule::in(array_keys(DataRetentionService::dataClasses()))],
            'retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'legal_hold' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $meta = DataRetentionService::dataClasses()[$validated['data_class']];
        DataRetentionPolicy::query()->updateOrCreate(
            ['tenant_id' => $user->tenant_id, 'data_class' => $validated['data_class']],
            [
                'classification' => $meta['classification'],
                'retention_days' => (int) $validated['retention_days'],
                'legal_hold' => $request->boolean('legal_hold'),
                'auto_purge_enabled' => false, // Always disabled in Phase 5; never auto-purges records
                'notes' => $validated['notes'] ?? null,
            ]
        );

        ActivityNotificationService::audit($user, 'privacy.retention_policy_updated', $validated['data_class'], "Retention={$validated['retention_days']}d, legal_hold=".($request->boolean('legal_hold') ? 'yes' : 'no'));

        return back()->with('success', 'Kebijakan retensi diperbarui (mode evaluasi/dry-run; penghapusan otomatis tetap nonaktif).');
    }

    public function storePrivacyRequest(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'request_type' => ['required', Rule::in(['access', 'correction', 'archival', 'deletion_review'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $pr = PrivacyRequest::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'subject_user_id' => $user->id,
            'request_type' => $validated['request_type'],
            'status' => 'submitted',
            'reason' => $validated['reason'],
        ]);

        ActivityNotificationService::audit($user, 'privacy.request_submitted', $validated['request_type'], 'Permintaan privasi diajukan untuk ditinjau admin', 'PrivacyRequest', $pr->id);

        return back()->with('success', 'Permintaan privasi berhasil dicatat dan menunggu peninjauan resmi.');
    }
}
