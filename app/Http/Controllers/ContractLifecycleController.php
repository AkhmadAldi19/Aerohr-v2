<?php

namespace App\Http\Controllers;

use App\Models\ContractEvaluation;
use App\Models\ContractReminderDelivery;
use App\Models\ContractRenewalRequest;
use App\Models\Department;
use App\Models\EmployeeContract;
use App\Models\EmployeeLifecyclePeriod;
use App\Models\OfficeLocation;
use App\Models\Position;
use App\Models\User;
use App\Services\ContractCompatibilityService;
use App\Services\ContractEvaluationService;
use App\Services\ContractLifecycleService;
use App\Services\ContractReminderService;
use App\Services\ContractRenewalService;
use App\Services\DocumentLifecycleService;
use App\Services\PdfRenderingService;
use App\Services\SpreadsheetSecurityService;
use App\Support\AccessScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractLifecycleController extends Controller
{
    public function __construct(
        private readonly ContractLifecycleService $lifecycleService,
        private readonly ContractEvaluationService $evaluationService,
        private readonly ContractRenewalService $renewalService,
        private readonly ContractReminderService $reminderService,
        private readonly ContractCompatibilityService $compatibilityService,
    ) {}

    /**
     * Phase 7M.06: HR Contract Lifecycle Dashboard (Phase 7K KPI cards, real tenant-scoped metrics).
     * Strictly read-only on GET (NEVER creates reminder records on dashboard load).
     */
    public function overview(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $setting = $this->reminderService->getOrDefaultSetting($tenantId);
        $tz = $setting->timezone ?: 'Asia/Jakarta';
        $today = now($tz)->startOfDay();
        $in30Days = $today->copy()->addDays(30);

        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');

        $contractsBase = EmployeeContract::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds);
        $periodsBase = EmployeeLifecyclePeriod::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds);
        $evalsBase = ContractEvaluation::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds);
        $renewalsBase = ContractRenewalRequest::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds);

        $legacyUnreconciled = $this->compatibilityService->unreconciledLegacyEmployees($tenantId, $scopedEmployeeIds);

        $kpis = [
            'active_contracts' => (clone $contractsBase)->where('status', EmployeeContract::STATUS_ACTIVE)->count(),
            'in_training' => (clone $periodsBase)->where('period_type', 'training')->whereIn('status', ['planned', 'in_progress', 'review_required', 'additional_evaluation_required'])->count(),
            'in_probation' => (clone $periodsBase)->where('period_type', 'probation')->whereIn('status', ['planned', 'in_progress', 'review_required', 'additional_evaluation_required'])->count(),
            'expiring_30d' => $this->compatibilityService->countExpiringContracts($tenantId, $today, 30, $scopedEmployeeIds),
            'expired_contracts' => (clone $contractsBase)->where(function ($q) use ($today): void {
                $q->where('status', EmployeeContract::STATUS_EXPIRED)
                    ->orWhere(function ($q2) use ($today): void {
                        $q2->where('status', EmployeeContract::STATUS_ACTIVE)->whereNotNull('end_date')->whereDate('end_date', '<', $today->toDateString());
                    });
            })->count(),
            'evaluations_awaiting' => (clone $evalsBase)->where('status', ContractEvaluation::STATUS_DRAFT)->count(),
            'renewals_pending' => (clone $renewalsBase)->whereIn('status', ['pending_review', 'evaluation_completed', 'recommended'])->count(),
        ];

        $upcomingExpirations = (clone $contractsBase)
            ->with(['employee:id,name,employee_code,position_title,department_id', 'department:id,name', 'reviewer:id,name'])
            ->where('status', EmployeeContract::STATUS_ACTIVE)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<=', $today->copy()->addDays(90)->toDateString())
            ->orderBy('end_date')
            ->limit(10)
            ->get();

        $upcomingTraining = (clone $periodsBase)
            ->with(['employee:id,name,employee_code', 'hrReviewer:id,name', 'manager:id,name'])
            ->where('period_type', 'training')
            ->whereIn('status', ['planned', 'in_progress', 'review_required', 'additional_evaluation_required'])
            ->orderBy('planned_end_date')
            ->limit(6)
            ->get();

        $upcomingProbation = (clone $periodsBase)
            ->with(['employee:id,name,employee_code', 'hrReviewer:id,name', 'manager:id,name'])
            ->where('period_type', 'probation')
            ->whereIn('status', ['planned', 'in_progress', 'review_required', 'additional_evaluation_required'])
            ->orderBy('planned_end_date')
            ->limit(6)
            ->get();

        $pendingRenewals = (clone $renewalsBase)
            ->with(['employee:id,name,employee_code', 'contract:id,contract_number,end_date', 'requester:id,name'])
            ->whereIn('status', ['pending_review', 'evaluation_completed', 'recommended', 'deferred'])
            ->latest('id')
            ->limit(8)
            ->get();

        $recentApproved = (clone $renewalsBase)
            ->with(['employee:id,name', 'contract:id,contract_number', 'decider:id,name'])
            ->where('status', ContractRenewalRequest::STATUS_APPROVED)
            ->latest('decided_at')
            ->limit(5)
            ->get();

        return view('contracts.overview', [
            'kpis' => $kpis,
            'legacyUnreconciled' => $legacyUnreconciled->take(8),
            'legacyUnreconciledCount' => $legacyUnreconciled->count(),
            'upcomingExpirations' => $upcomingExpirations,
            'upcomingTraining' => $upcomingTraining,
            'upcomingProbation' => $upcomingProbation,
            'pendingRenewals' => $pendingRenewals,
            'recentApproved' => $recentApproved,
            'timezone' => $tz,
            'canManage' => $this->lifecycleService->canManageContracts($user),
            'canApprove' => $this->lifecycleService->canApproveContracts($user),
        ]);
    }

    /**
     * Phase 7M.04 & 7M.07: Employee contracts list with search, filters, sorting, and pagination.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
        $setting = $this->reminderService->getOrDefaultSetting($tenantId);
        $tz = $setting->timezone ?: 'Asia/Jakarta';
        $today = now($tz)->startOfDay();

        $query = EmployeeContract::forTenant($tenantId)
            ->with(['employee:id,name,employee_code,position_title', 'department:id,name', 'officeLocation:id,name', 'reviewer:id,name'])
            ->whereIn('user_id', $scopedEmployeeIds);

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q): void {
                $sub->where('contract_number', 'like', "%{$q}%")
                    ->orWhereHas('employee', fn ($eq) => $eq->where('name', 'like', "%{$q}%")->orWhere('employee_code', 'like', "%{$q}%"));
            });
        }
        if ($dept = $request->integer('department_id')) {
            $query->where('department_id', $dept);
        }
        if ($loc = $request->integer('office_location_id')) {
            $query->where('office_location_id', $loc);
        }
        if ($type = trim((string) $request->query('agreement_type', ''))) {
            $query->where('agreement_type', $type);
        }
        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        }
        if ($expRange = trim((string) $request->query('expiring', ''))) {
            if ($expRange === 'expired') {
                $query->whereNotNull('end_date')->whereDate('end_date', '<', $today->toDateString());
            } elseif (in_array($expRange, ['7', '30', '60', '90'], true)) {
                $query->whereNotNull('end_date')
                    ->whereDate('end_date', '>=', $today->toDateString())
                    ->whereDate('end_date', '<=', $today->copy()->addDays((int) $expRange)->toDateString());
            }
        }

        $contracts = $query->orderByRaw('CASE WHEN end_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('end_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('contracts.index', [
            'contracts' => $contracts,
            'departments' => Department::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'locations' => OfficeLocation::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'timezone' => $tz,
            'canManage' => $this->lifecycleService->canManageContracts($user),
            'canApprove' => $this->lifecycleService->canApproveContracts($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $tenantId = (int) $user->tenant_id;

        return view('contracts.create', [
            'employees' => AccessScope::scopeUsersQuery(User::query(), $user)->orderBy('name')->get(['id', 'name', 'employee_code', 'position_title', 'department_id']),
            'departments' => Department::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'positions' => Position::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'locations' => OfficeLocation::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'reviewers' => User::query()->where('tenant_id', $tenantId)->where('account_type', 'company')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position_title']),
            'preselectedEmployeeId' => $request->integer('user_id') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'contract_number' => ['nullable', 'string', 'max:80'],
            'agreement_type' => ['required', 'in:fixed_term,permanent,internship,outsourcing,custom'],
            'agreement_label' => ['nullable', 'string', 'max:120'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'department_id' => ['nullable', 'integer'],
            'position_id' => ['nullable', 'integer'],
            'office_location_id' => ['nullable', 'integer'],
            'reviewer_id' => ['nullable', 'integer'],
            'employment_terms' => ['nullable', 'string', 'max:4000'],
            'internal_notes' => ['nullable', 'string', 'max:4000'],
            'employee_visible_notes' => ['nullable', 'string', 'max:2000'],
            'document' => ['nullable', 'file', 'max:5120'],
        ]);

        $employee = User::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('account_type', 'company')
            ->findOrFail((int) $validated['user_id']);
        abort_unless(AccessScope::canAccessUser($user, $employee), 403);

        $contract = $this->lifecycleService->createDraft($user, $employee, $validated, $request->file('document'));

        return redirect()->route('app.contracts.show', $contract)
            ->with('status', 'Draft kontrak ' . $contract->contract_number . ' berhasil dibuat.');
    }

    public function show(Request $request, EmployeeContract $contract): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $isSelfOnly = (int) $contract->user_id === (int) $user->id && ! $this->lifecycleService->hasOrganizationalContractAccess($user, $contract);
        $setting = $this->reminderService->getOrDefaultSetting((int) $contract->tenant_id);

        if ($isSelfOnly) {
            $contract->load([
                'employee:id,name,employee_code,email,position_title,department_id,employment_status,is_active',
                'department:id,name',
                'position:id,name',
                'officeLocation:id,name',
                'previousContract' => fn ($q) => $q->whereIn('status', ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES)
                    ->select(['id', 'contract_number', 'status', 'start_date', 'end_date']),
                'histories' => fn ($q) => $q->whereIn('to_status', ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES)
                    ->select(['id', 'tenant_id', 'employee_contract_id', 'from_status', 'to_status', 'created_at']),
                'lifecyclePeriods' => fn ($q) => $q->select(['id', 'tenant_id', 'employee_contract_id', 'period_type', 'title', 'start_date', 'planned_end_date', 'status', 'employee_visible_summary']),
                'evaluations' => fn ($q) => $q->where('status', ContractEvaluation::STATUS_FINALIZED)
                    ->where('is_visible_to_employee', true)
                    ->select(['id', 'tenant_id', 'employee_contract_id', 'evaluation_type', 'period_label', 'weighted_score', 'status', 'employee_visible_summary', 'is_visible_to_employee', 'finalized_at']),
            ]);

            $employeeContractsHistory = EmployeeContract::forTenant((int) $contract->tenant_id)
                ->where('user_id', $contract->user_id)
                ->whereIn('status', ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get(['id', 'tenant_id', 'user_id', 'contract_number', 'agreement_type', 'start_date', 'end_date', 'status']);
        } else {
            $contract->load([
                'employee:id,name,employee_code,email,position_title,department_id,manager_id,employment_status,is_active',
                'department:id,name',
                'position:id,name',
                'officeLocation:id,name',
                'reviewer:id,name',
                'approver:id,name',
                'activator:id,name',
                'previousContract:id,contract_number,status,start_date,end_date',
                'histories.actor:id,name',
                'lifecyclePeriods.hrReviewer:id,name',
                'evaluations.evaluator:id,name',
                'renewalRequests.requester:id,name',
                'renewalRequests.decider:id,name',
                'renewalRequests.resultingContract:id,contract_number,status',
            ]);

            $employeeContractsHistory = EmployeeContract::forTenant((int) $contract->tenant_id)
                ->where('user_id', $contract->user_id)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get();
        }

        return view('contracts.show', [
            'contract' => $contract,
            'employeeContractsHistory' => $employeeContractsHistory,
            'isSelfOnly' => $isSelfOnly,
            'canManage' => ! $isSelfOnly && $this->lifecycleService->canManageContracts($user),
            'canApprove' => ! $isSelfOnly && $this->lifecycleService->canApproveContracts($user),
            'timezone' => $setting->timezone ?: 'Asia/Jakarta',
        ]);
    }

    public function reconcileLegacy(Request $request, User $member): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);
        abort_unless((int) $member->tenant_id === (int) $user->tenant_id && $member->account_type === 'company', 403);
        abort_unless(AccessScope::canAccessUser($user, $member), 403);

        $validated = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'contract_number' => ['nullable', 'string', 'max:80'],
            'agreement_type' => ['nullable', 'in:fixed_term,permanent,internship,outsourcing,custom'],
        ]);

        $res = $this->compatibilityService->reconcileLegacyEmployee($user, $member, $validated);
        $msg = $res['created']
            ? 'Draft rekonsiliasi kontrak legacy berhasil dibuat (' . $res['contract']->contract_number . '). Lengkapi dan setujui sebelum diaktifkan.'
            : 'Karyawan ini sudah memiliki rekaman kontrak (' . $res['contract']->contract_number . '); tidak ada duplikat dibuat.';

        return redirect()->route('app.contracts.show', $res['contract'])->with('status', $msg);
    }

    public function update(Request $request, EmployeeContract $contract): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $validated = $request->validate([
            'contract_number' => ['required', 'string', 'max:80'],
            'agreement_type' => ['required', 'in:fixed_term,permanent,internship,outsourcing,custom'],
            'agreement_label' => ['nullable', 'string', 'max:120'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'internal_notes' => ['nullable', 'string', 'max:4000'],
            'employee_visible_notes' => ['nullable', 'string', 'max:2000'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
            'document' => ['nullable', 'file', 'max:5120'],
        ]);

        $this->lifecycleService->updateDraft(
            $user,
            $contract,
            $validated,
            $request->file('document'),
            $request->filled('expected_version') ? $request->integer('expected_version') : null
        );

        return redirect()->route('app.contracts.show', $contract)->with('status', 'Draft kontrak berhasil diperbarui.');
    }

    public function transition(Request $request, EmployeeContract $contract): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $validated = $request->validate([
            'target_status' => ['required', 'in:draft,under_review,approved,active,superseded,expired,terminated,cancelled'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ]);

        $target = (string) $validated['target_status'];
        if (in_array($target, ['approved', 'active', 'terminated'], true)) {
            abort_unless($this->lifecycleService->canApproveContracts($user), 403, 'Hanya approver berwenang yang dapat menyetujui atau mengaktifkan kontrak.');
        } else {
            abort_unless($this->lifecycleService->canManageContracts($user), 403);
        }

        $this->lifecycleService->transitionStatus(
            $user,
            $contract,
            $target,
            $validated['reason'] ?? null,
            $request->filled('expected_version') ? $request->integer('expected_version') : null
        );

        return redirect()->route('app.contracts.show', $contract)->with('status', 'Status kontrak diperbarui ke ' . (EmployeeContract::STATUS_LABELS[$target] ?? $target) . '.');
    }

    public function downloadDocument(Request $request, EmployeeContract $contract): Response
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);
        abort_unless(! empty($contract->document_path) && str_starts_with($contract->document_path, "private/tenants/{$contract->tenant_id}/contracts/") && ! str_contains($contract->document_path, '..'), 404);
        abort_unless(Storage::disk('local')->exists($contract->document_path), 404);

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) ($contract->document_original_name ?: 'contract-document.pdf'))) ?: 'contract-document.pdf';

        return response(Storage::disk('local')->get($contract->document_path), 200, [
            'Content-Type' => $contract->document_mime ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $safeDownloadName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function deleteDocument(Request $request, EmployeeContract $contract): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $this->lifecycleService->deleteDocument(
            $user,
            $contract,
            $request->filled('expected_version') ? $request->integer('expected_version') : null
        );

        return redirect()->route('app.contracts.show', $contract)->with('status', 'Lampiran dokumen kontrak berhasil dihapus.');
    }

    /**
     * Phase 7M.14 & 7M-H H.15: Hardened DomPDF document generation integrated with Phase 7I
     * DocumentLifecycleService templates, CompanyDocumentSetting, and PdfRenderingService.
     */
    public function exportPdf(Request $request, EmployeeContract $contract): Response
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $rawDocType = trim((string) $request->query('type', 'summary'));
        $isSelfOnly = (int) $contract->user_id === (int) $user->id && ! $this->lifecycleService->hasOrganizationalContractAccess($user, $contract);

        if ($isSelfOnly) {
            abort_unless($rawDocType === 'summary', 403, 'Karyawan hanya diizinkan mengakses ringkasan dokumen kontrak.');
            $docType = 'summary';
        } else {
            abort_unless(in_array($rawDocType, ['summary', 'draft_renewal', 'review_report'], true), 403, 'Jenis template dokumen kontrak tidak diizinkan.');
            $docType = $rawDocType;
        }

        if ($isSelfOnly) {
            $contract->load([
                'employee:id,name,employee_code,position_title,department_id',
                'department:id,name',
                'position:id,name',
                'tenant',
                'previousContract' => fn ($q) => $q->whereIn('status', ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES)
                    ->select(['id', 'contract_number', 'status']),
                'evaluations' => fn ($q) => $q->where('status', ContractEvaluation::STATUS_FINALIZED)
                    ->where('is_visible_to_employee', true)
                    ->select(['id', 'tenant_id', 'employee_contract_id', 'evaluation_type', 'period_label', 'missing_data_policy', 'weighted_score', 'status', 'revision', 'is_visible_to_employee']),
            ]);
        } else {
            $contract->load(['employee', 'department', 'position', 'tenant', 'approver', 'evaluations.evaluator', 'renewalRequests.decider', 'histories.actor']);
        }
        $branding = PdfRenderingService::brandingForTenant($contract->tenant);
        $dateFormat = $branding['date_format'] ?: 'd M Y';

        $templateKey = match ($docType) {
            'draft_renewal' => 'contract_draft_renewal',
            'review_report' => 'contract_review_report',
            default => 'contract_summary',
        };
        $templates = DocumentLifecycleService::documentTemplates();
        $tpl = $templates[$templateKey] ?? $templates['contract_summary'];
        $vars = [
            '{employee_name}' => (string) ($contract->employee?->name ?? '-'),
            '{employee_code}' => (string) ($contract->employee?->employee_code ?? '-'),
            '{position}' => (string) ($contract->position?->name ?? $contract->employee?->position_title ?? '-'),
            '{department}' => (string) ($contract->department?->name ?? '-'),
            '{company_name}' => (string) ($branding['legal_name'] ?? $contract->tenant?->name ?? 'AEROHR'),
            '{effective_date}' => $contract->start_date ? $contract->start_date->format($dateFormat) : '-',
            '{end_date}' => $contract->end_date ? $contract->end_date->format($dateFormat) : 'Tidak Terbatas (PKWTT)',
            '{contract_number}' => (string) $contract->contract_number,
            '{agreement_type}' => (string) $contract->agreementTypeLabel(),
            '{document_number}' => (string) $contract->contract_number,
            '{signatory_name}' => $isSelfOnly ? 'Pejabat Berwenang HR' : (string) ($contract->approver?->name ?? 'Pejabat Berwenang'),
        ];

        $resolvedTemplate = [
            'key' => $templateKey,
            'label' => $tpl['label'],
            'subject' => $tpl['default_subject'],
            'opening' => DocumentLifecycleService::interpolate((string) $tpl['opening'], $vars),
            'body' => DocumentLifecycleService::interpolate((string) $tpl['body'], $vars),
            'closing' => DocumentLifecycleService::interpolate((string) $tpl['closing'], $vars),
        ];

        $pdf = PdfRenderingService::renderView('contracts.pdf.contract-document', [
            'contract' => $contract,
            'branding' => $branding,
            'resolvedTemplate' => $resolvedTemplate,
            'dateFormat' => $dateFormat,
            'docType' => $docType,
            'isSelfOnly' => $isSelfOnly,
            'generatedBy' => $user,
            'generatedAt' => now('Asia/Jakarta'),
        ], $branding['default_paper_size'] ?? 'A4', 'portrait', (bool) ($branding['show_page_numbers'] ?? true));

        $this->lifecycleService->recordAudit($user, 'contract.document_generated', 'employee_contract', $contract->id, $contract->contract_number, [
            'doc_type' => $docType,
            'template_key' => $templateKey,
            'sha256' => $pdf['sha256'],
        ]);

        $disposition = $request->boolean('preview') ? 'inline' : 'attachment';

        return response($pdf['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $contract->contract_number . '_' . $docType . '.pdf') . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Phase 7M.05: Training & Probation Monitoring workspace.
     */
    public function lifecycle(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
        $type = trim((string) $request->query('type', 'all'));

        $query = EmployeeLifecyclePeriod::forTenant($tenantId)
            ->with(['employee:id,name,employee_code,position_title', 'contract:id,contract_number,status', 'hrReviewer:id,name', 'manager:id,name'])
            ->whereIn('user_id', $scopedEmployeeIds);

        if (in_array($type, ['training', 'probation'], true)) {
            $query->where('period_type', $type);
        }

        return view('contracts.lifecycle', [
            'periods' => $query->orderBy('planned_end_date')->paginate(15)->withQueryString(),
            'activeType' => $type,
            'employees' => AccessScope::scopeUsersQuery(User::query(), $user)->orderBy('name')->get(['id', 'name', 'employee_code']),
            'contracts' => EmployeeContract::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds)->orderByDesc('id')->limit(50)->get(['id', 'user_id', 'contract_number', 'status']),
            'canManage' => $this->lifecycleService->canManageContracts($user),
        ]);
    }

    public function storeLifecyclePeriod(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'employee_contract_id' => ['nullable', 'integer'],
            'period_type' => ['required', 'in:training,probation'],
            'title' => ['required', 'string', 'max:160'],
            'start_date' => ['required', 'date'],
            'planned_end_date' => ['required', 'date'],
            'review_deadline' => ['nullable', 'date'],
            'status' => ['nullable', 'in:planned,in_progress,review_required,completed,additional_evaluation_required,closed'],
            'evaluation_notes' => ['nullable', 'string', 'max:3000'],
            'employee_visible_summary' => ['nullable', 'string', 'max:1500'],
        ]);

        $employee = User::query()->where('tenant_id', $user->tenant_id)->where('account_type', 'company')->findOrFail((int) $validated['user_id']);
        abort_unless(AccessScope::canAccessUser($user, $employee), 403);

        $this->lifecycleService->createLifecyclePeriod($user, $employee, $validated);

        return redirect()->route('app.contracts.lifecycle')->with('status', 'Periode ' . $validated['period_type'] . ' berhasil ditambahkan.');
    }

    public function updateLifecyclePeriod(Request $request, EmployeeLifecyclePeriod $period): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user) || (int) $period->manager_id === (int) $user->id, 403);
        abort_unless((int) $period->tenant_id === (int) $user->tenant_id, 403);

        $validated = $request->validate([
            'status' => ['required', 'in:planned,in_progress,review_required,completed,additional_evaluation_required,closed'],
            'final_decision' => ['nullable', 'string', 'max:64'],
            'evaluation_notes' => ['nullable', 'string', 'max:3000'],
            'employee_visible_summary' => ['nullable', 'string', 'max:1500'],
        ]);

        $this->lifecycleService->updateLifecyclePeriod($user, $period, $validated);

        return redirect()->route('app.contracts.lifecycle')->with('status', 'Status periode berhasil diperbarui.');
    }

    /**
     * Phase 7M.11: Configurable Employee Evaluation Engine workspace.
     */
    public function evaluations(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
        $setting = $this->reminderService->getOrDefaultSetting($tenantId);

        $evaluations = ContractEvaluation::forTenant($tenantId)
            ->with(['employee:id,name,employee_code', 'evaluator:id,name', 'contract:id,contract_number', 'lifecyclePeriod:id,title,period_type'])
            ->whereIn('user_id', $scopedEmployeeIds)
            ->latest('id')
            ->paginate(15);

        return view('contracts.evaluations', [
            'evaluations' => $evaluations,
            'defaultCriteria' => $setting->resolvedEvaluationCriteria(),
            'employees' => AccessScope::scopeUsersQuery(User::query(), $user)->orderBy('name')->get(['id', 'name', 'employee_code']),
            'contracts' => EmployeeContract::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds)->orderByDesc('id')->limit(50)->get(['id', 'user_id', 'contract_number']),
            'periods' => EmployeeLifecyclePeriod::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds)->orderByDesc('id')->limit(50)->get(['id', 'user_id', 'title', 'period_type']),
            'canEvaluate' => $this->lifecycleService->canManageContracts($user) || $user->hasPermission('performance.review_team') || in_array($user->roleSlug(), ['owner', 'hr_manager', 'office_manager', 'factory_supervisor'], true),
        ]);
    }

    public function storeEvaluation(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $canEvaluate = $this->lifecycleService->canManageContracts($user) || $user->hasPermission('performance.review_team') || in_array($user->roleSlug(), ['owner', 'hr_manager', 'office_manager', 'factory_supervisor'], true);
        abort_unless($canEvaluate, 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'employee_contract_id' => ['nullable', 'integer'],
            'lifecycle_period_id' => ['nullable', 'integer'],
            'evaluation_type' => ['required', 'in:training,probation,contract_review'],
            'period_label' => ['required', 'string', 'max:120'],
            'missing_data_policy' => ['required', 'in:exclude_missing,require_all,zero_if_missing'],
            'criteria' => ['required', 'array', 'min:1'],
            'criteria.*.label' => ['required', 'string', 'max:120'],
            'criteria.*.weight' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'criteria.*.score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'criteria.*.evidence' => ['nullable', 'string', 'max:500'],
            'confidential_comments' => ['nullable', 'string', 'max:4000'],
            'employee_visible_summary' => ['nullable', 'string', 'max:2000'],
            'is_visible_to_employee' => ['nullable', 'boolean'],
            'finalize' => ['nullable', 'boolean'],
        ]);

        $employee = User::query()->where('tenant_id', $user->tenant_id)->where('account_type', 'company')->findOrFail((int) $validated['user_id']);
        abort_unless(AccessScope::canAccessUser($user, $employee), 403);

        $validated['is_visible_to_employee'] = $request->boolean('is_visible_to_employee');
        $validated['finalize'] = $request->boolean('finalize');

        $eval = $this->evaluationService->saveEvaluation($user, $employee, $validated);

        return redirect()->route('app.contracts.evaluations')
            ->with('status', 'Evaluasi "' . $eval->period_label . '" berhasil disimpan (' . ($eval->status === 'finalized' ? 'Final' : 'Draft') . ').');
    }

    /**
     * Phase 7M.13: Controlled Contract Renewal & Transition Workflow.
     */
    public function renewals(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');

        $renewals = ContractRenewalRequest::forTenant($tenantId)
            ->with(['employee:id,name,employee_code', 'contract:id,contract_number,agreement_type,end_date', 'evaluation:id,period_label,weighted_score,status', 'requester:id,name', 'decider:id,name', 'resultingContract:id,contract_number,status'])
            ->whereIn('user_id', $scopedEmployeeIds)
            ->latest('id')
            ->paginate(15);

        return view('contracts.renewals', [
            'renewals' => $renewals,
            'activeContracts' => EmployeeContract::forTenant($tenantId)->with('employee:id,name')->whereIn('user_id', $scopedEmployeeIds)->whereIn('status', ['active', 'expired'])->orderBy('end_date')->get(),
            'evaluations' => ContractEvaluation::forTenant($tenantId)->whereIn('user_id', $scopedEmployeeIds)->where('status', 'finalized')->latest('id')->limit(50)->get(['id', 'user_id', 'period_label', 'weighted_score']),
            'canManage' => $this->lifecycleService->canManageContracts($user),
            'canApprove' => $this->lifecycleService->canApproveContracts($user),
        ]);
    }

    public function storeRenewal(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $validated = $request->validate([
            'employee_contract_id' => ['required', 'integer'],
            'evaluation_id' => ['nullable', 'integer'],
            'decision_type' => ['required', 'in:renew,transition_permanent,transition_other,confirm_training,continue_evaluation,do_not_renew,defer'],
            'proposed_agreement_type' => ['nullable', 'in:fixed_term,permanent,internship,outsourcing,custom'],
            'proposed_start_date' => ['nullable', 'date'],
            'proposed_end_date' => ['nullable', 'date'],
            'proposed_duration_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'hr_recommendation' => ['nullable', 'string', 'max:3000'],
            'follow_up_date' => ['nullable', 'date'],
        ]);

        $contract = EmployeeContract::forTenant((int) $user->tenant_id)->findOrFail((int) $validated['employee_contract_id']);
        abort_unless($this->lifecycleService->canViewContract($user, $contract), 403);

        $this->renewalService->createRequest($user, $contract, $validated);

        return redirect()->route('app.contracts.renewals')->with('status', 'Pengajuan keputusan kontrak berhasil dibuat.');
    }

    public function decideRenewal(Request $request, ContractRenewalRequest $renewal): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();

        $validated = $request->validate([
            'outcome' => ['required', 'in:approved,rejected,deferred,cancelled'],
            'decision_reason' => ['required', 'string', 'min:3', 'max:2000'],
            'expected_version' => ['nullable', 'integer'],
            'follow_up_date' => ['nullable', 'date'],
        ]);

        $this->renewalService->decide(
            $user,
            $renewal,
            (string) $validated['outcome'],
            (string) $validated['decision_reason'],
            $request->filled('expected_version') ? $request->integer('expected_version') : null,
            $validated['follow_up_date'] ?? null
        );

        return redirect()->route('app.contracts.renewals')->with('status', 'Keputusan perpanjangan kontrak berhasil dicatat.');
    }

    /**
     * Phase 7M.09 & 7M.10: Reminder Configuration & Authorized Manual Run.
     */
    public function reminderSettings(Request $request): View
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $tenantId = (int) $user->tenant_id;

        return view('contracts.reminders', [
            'setting' => $this->reminderService->getOrDefaultSetting($tenantId),
            'recentDeliveries' => ContractReminderDelivery::forTenant($tenantId)->with('recipient:id,name')->latest('sent_at')->limit(25)->get(),
        ]);
    }

    public function updateReminderSettings(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $validated = $request->validate([
            'is_enabled' => ['nullable', 'boolean'],
            'contract_offsets' => ['required', 'string', 'max:120'],
            'training_offsets' => ['required', 'string', 'max:120'],
            'probation_offsets' => ['required', 'string', 'max:120'],
            'catch_up_window_days' => ['required', 'integer', 'min:0', 'max:30'],
            'recipient_roles' => ['nullable', 'array'],
            'notify_employee' => ['nullable', 'boolean'],
            'email_enabled' => ['nullable', 'boolean'],
            'timezone' => ['required', 'string', 'max:64'],
        ]);

        $validated['is_enabled'] = $request->boolean('is_enabled');
        $validated['notify_employee'] = $request->boolean('notify_employee');
        $validated['email_enabled'] = $request->boolean('email_enabled');

        $this->reminderService->updateSetting($user, $validated);

        return redirect()->route('app.contracts.reminders')->with('status', 'Pengaturan pengingat kontrak berhasil disimpan.');
    }

    public function runRemindersNow(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        abort_unless($this->lifecycleService->canManageContracts($user), 403);

        $stats = $this->reminderService->processTenant((int) $user->tenant_id, null, 'manual', false);

        return redirect()->route('app.contracts.reminders')
            ->with('status', "Pengecekan pengingat selesai: {$stats['evaluated']} dievaluasi, {$stats['sent']} notifikasi dikirim, {$stats['skipped_duplicate']} duplikat dilewati.");
    }

    /**
     * Phase 7M.15: Tenant-scoped Contract & Evaluation Reporting (HTML + PDF + CSV).
     */
    public function reports(Request $request): View|Response|StreamedResponse
    {
        $user = $request->user();
        $this->ensureModuleTablesReady();
        $this->authorizeWorkspace($user);

        $tenantId = (int) $user->tenant_id;
        $scopedEmployeeIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
        $setting = $this->reminderService->getOrDefaultSetting($tenantId);
        $tz = $setting->timezone ?: 'Asia/Jakarta';
        $today = now($tz)->startOfDay();

        $reportType = (string) $request->query('report', 'active_contracts');
        $deptId = $request->integer('department_id') ?: null;
        $agreementType = trim((string) $request->query('agreement_type', ''));

        $contractsQuery = EmployeeContract::forTenant($tenantId)
            ->with(['employee:id,name,employee_code,position_title', 'department:id,name', 'officeLocation:id,name'])
            ->whereIn('user_id', $scopedEmployeeIds);

        if ($deptId) {
            $contractsQuery->where('department_id', $deptId);
        }
        if ($agreementType !== '') {
            $contractsQuery->where('agreement_type', $agreementType);
        }

        if ($reportType === 'expiring_30d') {
            $contractsQuery->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '>=', $today->toDateString())->whereDate('end_date', '<=', $today->copy()->addDays(30)->toDateString());
        } elseif ($reportType === 'expired') {
            $contractsQuery->where(function ($q) use ($today): void {
                $q->where('status', 'expired')->orWhere(fn ($q2) => $q2->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<', $today->toDateString()));
            });
        } else {
            $contractsQuery->where('status', 'active');
        }

        $contracts = $contractsQuery->orderBy('end_date')->get();
        $periods = EmployeeLifecyclePeriod::forTenant($tenantId)->with('employee:id,name,employee_code')->whereIn('user_id', $scopedEmployeeIds)->orderBy('planned_end_date')->get();
        $renewals = ContractRenewalRequest::forTenant($tenantId)->with(['employee:id,name', 'contract:id,contract_number', 'decider:id,name'])->whereIn('user_id', $scopedEmployeeIds)->latest('id')->get();
        $pendingEvals = ContractEvaluation::forTenant($tenantId)->with(['employee:id,name', 'evaluator:id,name'])->whereIn('user_id', $scopedEmployeeIds)->where('status', 'draft')->get();

        if ($request->query('format') === 'csv') {
            $filename = 'contract_report_' . $reportType . '_' . now()->format('Ymd_His') . '.csv';
            $headers = ['Nomor Kontrak', 'Kode Karyawan', 'Nama Karyawan', 'Divisi', 'Jenis Perjanjian', 'Mulai', 'Berakhir', 'Sisa Hari', 'Status'];
            $rows = [];
            foreach ($contracts as $c) {
                $daysVal = $c->daysRemaining(null, $tz);
                $rows[] = [
                    (string) $c->contract_number,
                    (string) ($c->employee?->employee_code ?? '-'),
                    (string) ($c->employee?->name ?? '-'),
                    (string) ($c->department?->name ?? '-'),
                    (string) $c->agreementTypeLabel(),
                    $c->start_date?->toDateString() ?? '-',
                    $c->end_date?->toDateString() ?? 'Tidak Terbatas',
                    $daysVal !== null ? (string) $daysVal : 'N/A',
                    (string) $c->statusLabel(),
                ];
            }
            $csvPayload = SpreadsheetSecurityService::generateCsv($headers, $rows, [7]);

            return response()->streamDownload(function () use ($csvPayload): void {
                echo $csvPayload;
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        if ($request->query('format') === 'pdf') {
            $branding = PdfRenderingService::brandingForTenant($user->tenant);
            $pdf = PdfRenderingService::renderView('contracts.pdf.contract-report', [
                'branding' => $branding,
                'reportType' => $reportType,
                'contracts' => $contracts,
                'periods' => $periods,
                'renewals' => $renewals,
                'timezone' => $tz,
                'generatedBy' => $user,
                'generatedAt' => now($tz),
            ], $branding['default_paper_size'] ?? 'A4', 'landscape', true);

            return response($pdf['binary'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="laporan_kontrak_' . $reportType . '.pdf"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return view('contracts.reports', [
            'reportType' => $reportType,
            'contracts' => $contracts,
            'periods' => $periods,
            'renewals' => $renewals,
            'pendingEvals' => $pendingEvals,
            'departments' => Department::query()->where('tenant_id', $tenantId)->orderBy('name')->get(['id', 'name']),
            'timezone' => $tz,
        ]);
    }

    private function authorizeWorkspace(User $user): void
    {
        if ($user->isSuperadmin() || $user->isApplicant() || ! $user->tenant_id) {
            abort(403, 'Akses workspace manajemen kontrak hanya tersedia untuk pengguna internal perusahaan berwenang.');
        }

        $allowed = $this->lifecycleService->canManageContracts($user)
            || $this->lifecycleService->canApproveContracts($user)
            || $user->hasAnyPermission(['employees.view', 'performance.review_team', 'attendance.view_team']);

        abort_unless($allowed, 403, 'Anda tidak memiliki izin mengakses workspace manajemen kontrak.');
    }

    private function ensureModuleTablesReady(): void
    {
        abort_unless(Schema::hasTable('employee_contracts'), 503, 'Skema Phase 7M manajemen kontrak belum dimigrasikan pada database ini.');
    }
}
