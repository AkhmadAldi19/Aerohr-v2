<?php

namespace App\Http\Controllers;

use App\Models\CompanyHoliday;
use App\Models\Department;
use App\Models\EmployeeCertification;
use App\Models\EmployeeDocument;
use App\Models\EmployeeFeedback;
use App\Models\LeavePolicy;
use App\Models\OfficeLocation;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Support\AccessScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrisSuiteV3Controller extends Controller
{
    public function suite(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        $tab = $request->query('tab', 'org-chart');
        if (! in_array($tab, ['org-chart', 'documents', 'leave-policies', 'certifications'], true)) {
            $tab = 'org-chart';
        }

        // Strict RBAC check for sensitive HR admin tabs
        if ($tab === 'leave-policies') {
            abort_unless($user->hasPermission('settings.manage'), 403, 'Pengaturan kebijakan cuti hanya untuk HR Manager & Owner.');
        }

        $deptFilter = $request->query('dept');
        $locFilter = $request->query('location');

        $employees = User::query()
            ->with(['department', 'officeLocation', 'companyRole', 'manager'])
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->when($deptFilter, fn ($q) => $q->where('department_id', $deptFilter))
            ->when($locFilter, fn ($q) => $q->where('office_location_id', $locFilter))
            ->orderBy('name')
            ->get();

        $documents = EmployeeDocument::query()
            ->with(['employee.department', 'uploader'])
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->get()
            ->filter(fn (EmployeeDocument $d) => $d->canBeAccessedBy($user))
            ->values();

        return view('portals.hris.suite', [
            'user' => $user,
            'tab' => $tab,
            'employees' => $employees,
            'departments' => Department::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'locations' => OfficeLocation::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'documents' => $documents,
            'leavePolicies' => LeavePolicy::where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'holidays' => CompanyHoliday::where('tenant_id', $tenant->id)->orderBy('holiday_date')->get(),
            'certifications' => EmployeeCertification::with('employee.department')->where('tenant_id', $tenant->id)->latest()->get(),
            'canManageSensitiveHr' => in_array($user->roleSlug(), ['owner', 'hr_manager'], true),
            'canEditDailyHr' => $user->hasAnyPermission(['employees.manage', 'employees.create_edit']),
        ]);
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['employees.manage', 'employees.create_edit']), 403);
        $tenant = $user->tenant;

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['Kontrak', 'KTP/NPWP', 'Surat Resmi', 'Sertifikat', 'Paklaring', 'Lainnya'])],
            'expires_at' => ['nullable', 'date'],
            'is_sensitive' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $file = $request->file('file');
        $path = $file->store("employee-documents/{$tenant->id}", 'local');
        $doc = EmployeeDocument::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $validated['user_id'],
            'uploaded_by' => $user->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'expires_at' => $validated['expires_at'] ?? null,
            'is_sensitive' => $request->boolean('is_sensitive'),
            'notes' => $validated['notes'] ?? null,
        ]);

        ActivityNotificationService::audit($user, 'document.uploaded', $doc->title, "Kategori: {$doc->category} | Sensitif: ".($doc->is_sensitive ? 'Ya' : 'Tidak'), 'EmployeeDocument', $doc->id);

        return redirect()->route('hris.suite', ['tab' => 'documents'])->with('success', "Dokumen \"{$doc->title}\" berhasil disimpan.");
    }

    public function downloadDocument(Request $request, EmployeeDocument $document): StreamedResponse
    {
        $user = $request->user();
        abort_unless($document->canBeAccessedBy($user), 403, 'Dokumen HR ini bersifat sensitif dan dibatasi oleh RBAC.');

        ActivityNotificationService::audit($user, 'document.downloaded', $document->title, "Diunduh oleh {$user->name}", 'EmployeeDocument', $document->id);

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function updateLifecycle(Request $request, User $member): RedirectResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->roleSlug(), ['owner', 'hr_manager'], true), 403);
        abort_if($member->tenant_id !== $user->tenant_id, 403);

        $validated = $request->validate([
            'contract_type' => ['required', Rule::in(['PKWT', 'PKWTT', 'Magang', 'Kontrak'])],
            'contract_end_date' => ['nullable', 'date'],
            'onboarding_stage' => ['required', Rule::in(['Pre-Boarding', 'Probation', 'Aktif', 'Offboarding'])],
        ]);

        // Source-of-truth guard: if an authoritative active EmployeeContract exists in Phase 7M,
        // preserve active contract consistency and avoid silent conflicting dual-write overwrites.
        if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()
            && \App\Models\EmployeeContract::forTenant((int) $user->tenant_id)
                ->where('user_id', $member->id)
                ->where('status', \App\Models\EmployeeContract::STATUS_ACTIVE)
                ->exists()) {
            $member->update(['onboarding_stage' => $validated['onboarding_stage']]);
            ActivityNotificationService::audit($user, 'employee.lifecycle_updated', $member->name, "Stage: {$validated['onboarding_stage']} (kontrak aktif dikelola melalui Modul Kontrak Phase 7M)", 'User', $member->id);

            return back()->with('success', "Stage onboarding {$member->name} diperbarui. Perubahan jenis/tanggal kontrak aktif dilakukan melalui Manajemen Kontrak agar tetap konsisten.");
        }

        $member->update($validated);
        ActivityNotificationService::audit($user, 'employee.lifecycle_updated', $member->name, "{$validated['contract_type']} | Stage: {$validated['onboarding_stage']}", 'User', $member->id);

        return back()->with('success', "Status kontrak & lifecycle {$member->name} diperbarui.");
    }

    public function storeLeavePolicy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('settings.manage'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['annual', 'sick', 'maternity', 'unpaid', 'special', 'other'])],
            'annual_quota' => ['required', 'integer', 'min:0', 'max:180'],
            'accrual_type' => ['required', Rule::in(['Tahunan', 'Bulanan'])],
            'is_paid' => ['nullable', 'boolean'],
            'carry_forward_limit' => ['nullable', 'integer', 'min:0', 'max:60'],
            'expiry_months' => ['nullable', 'integer', 'min:1', 'max:36'],
            'eligibility_months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'requires_attachment' => ['nullable', 'boolean'],
            'approval_flow' => ['required', 'string', 'max:60'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $policy = LeavePolicy::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => $validated['name'],
            'category' => $validated['category'] ?? 'annual',
            'annual_quota' => $validated['annual_quota'],
            'accrual_type' => $validated['accrual_type'],
            'is_paid' => $request->has('is_paid') ? $request->boolean('is_paid') : true,
            'carry_forward_limit' => (int) ($validated['carry_forward_limit'] ?? 0),
            'expiry_months' => $validated['expiry_months'] ?? null,
            'eligibility_months' => (int) ($validated['eligibility_months'] ?? 0),
            'requires_attachment' => $request->boolean('requires_attachment'),
            'approval_flow' => $validated['approval_flow'],
            'effective_date' => $validated['effective_date'] ?? null,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'leave_policy.created', $policy->name, "Kategori {$policy->category} | Kuota {$policy->annual_quota} hari ({$policy->accrual_type})", 'LeavePolicy', $policy->id);

        return redirect()->route('hris.suite', ['tab' => 'leave-policies'])->with('success', "Kebijakan cuti \"{$policy->name}\" disimpan.");
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('settings.manage'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'holiday_date' => ['required', 'date'],
            'is_national' => ['nullable', 'boolean'],
            'holiday_type' => ['nullable', Rule::in(['national', 'company', 'collective_leave'])],
            'office_location_id' => ['nullable', 'integer'],
        ]);

        if (! empty($validated['office_location_id'])) {
            $locOk = \App\Models\OfficeLocation::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('id', $validated['office_location_id'])
                ->exists();
            if (! $locOk) {
                return back()->withErrors(['office_location_id' => 'Lokasi hari libur tidak valid untuk tenant ini.']);
            }
        }

        $holiday = CompanyHoliday::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => $validated['name'],
            'holiday_date' => $validated['holiday_date'],
            'is_national' => $request->boolean('is_national', true),
            'holiday_type' => $validated['holiday_type'] ?? ($request->boolean('is_national', true) ? 'national' : 'company'),
            'office_location_id' => $validated['office_location_id'] ?? null,
        ]);

        ActivityNotificationService::audit($user, 'holiday.created', $holiday->name, "Tanggal {$validated['holiday_date']} ({$holiday->holiday_type})", 'CompanyHoliday', $holiday->id);

        return redirect()->route('hris.suite', ['tab' => 'leave-policies'])->with('success', "Hari libur \"{$validated['name']}\" ditambahkan.");
    }

    public function storeCertification(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['employees.manage', 'employees.create_edit', 'performance.review_team']), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
            'title' => ['required', 'string', 'max:160'],
            'provider' => ['nullable', 'string', 'max:120'],
            'category' => ['required', Rule::in(['Teknis', 'K3', 'Kepemimpinan', 'Sertifikasi Profesi'])],
            'credential_code' => ['nullable', 'string', 'max:80'],
            'issued_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $cert = EmployeeCertification::query()->create([
            ...$validated,
            'tenant_id' => $user->tenant_id,
            'recorded_by' => $user->id,
        ]);

        ActivityNotificationService::audit($user, 'certification.recorded', $cert->title, "Kategori: {$cert->category}", 'EmployeeCertification', $cert->id);

        return redirect()->route('hris.suite', ['tab' => 'certifications'])->with('success', "Sertifikasi \"{$cert->title}\" dicatat.");
    }

    public function feedbackIndex(Request $request): View
    {
        $user = $request->user()->load('tenant');
        $canReviewAll = in_array($user->roleSlug(), ['owner', 'hr_manager'], true);

        $query = EmployeeFeedback::query()->with(['author', 'responder'])->where('tenant_id', $user->tenant_id)->latest();
        if (! $canReviewAll) {
            $query->where('user_id', $user->id);
        }

        $items = $query->get();

        return view('portals.hris.feedback', [
            'user' => $user,
            'feedbacks' => $items,
            'avgMood' => $items->count() ? round($items->avg('mood_score'), 1) : 0,
            'canReviewAll' => $canReviewAll,
        ]);
    }

    public function storeFeedback(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'category' => ['required', Rule::in(['Pulse Check', 'Saran', 'Keluhan', 'Apresiasi'])],
            'mood_score' => ['required', 'integer', 'min:1', 'max:5'],
            'message' => ['required', 'string', 'max:1500'],
            'is_anonymous' => ['nullable', 'boolean'],
        ]);

        $isAnon = $request->boolean('is_anonymous');
        EmployeeFeedback::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $isAnon ? null : $user->id,
            'category' => $validated['category'],
            'mood_score' => $validated['mood_score'],
            'message' => $validated['message'],
            'is_anonymous' => $isAnon,
        ]);

        ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'settings.manage', "Masukan Karyawan ({$validated['category']})", "Skor mood: {$validated['mood_score']}/5 • ".($isAnon ? 'Anonim' : $user->name), 'hr', route('feedback.index'), $user->id);

        return back()->with('success', 'Terima kasih! Masukan & pulse check Anda berhasil dikirim.');
    }

    public function respondFeedback(Request $request, EmployeeFeedback $feedback): RedirectResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->roleSlug(), ['owner', 'hr_manager'], true) && $feedback->tenant_id === $user->tenant_id, 403);

        $validated = $request->validate(['hr_response' => ['required', 'string', 'max:255']]);
        $feedback->update([
            'hr_response' => $validated['hr_response'],
            'responded_by' => $user->id,
        ]);

        if ($feedback->user_id && $feedback->author) {
            ActivityNotificationService::notify($feedback->author, 'Tanggapan HR atas Masukan Anda', $validated['hr_response'], 'hr', route('feedback.index'));
        }

        return back()->with('success', 'Tanggapan HR berhasil dikirim.');
    }

    public function exportEmployeeReportCsv(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->hasAnyPermission(['employees.manage', 'employees.create_edit', 'employees.view']), 403);

        $canViewSalary = $actor->hasPermission('employees.view_salary');
        $canViewBank = $actor->hasPermission('employees.view_bank');

        $query = User::query()
            ->with(['department', 'companyRole', 'manager'])
            ->orderBy('name');
        AccessScope::scopeUsersQuery($query, $actor);
        $employees = $query->get();

        $headers = ['NIP', 'Nama', 'Email', 'Divisi', 'Jabatan', 'Role', 'Atasan', 'Kontrak', 'Akhir Kontrak', 'Stage', 'Status'];
        if ($canViewSalary) {
            $headers[] = 'Gaji Pokok';
        }
        if ($canViewBank) {
            $headers[] = 'Bank';
            $headers[] = 'No Rekening';
        }

        $lines = [implode(',', $headers)];
        foreach ($employees as $emp) {
            $row = [
                $emp->employee_code ?? '-',
                '"'.str_replace('"', '""', $emp->name).'"',
                $emp->email,
                '"'.str_replace('"', '""', $emp->department?->name ?? '-').'"',
                '"'.str_replace('"', '""', $emp->position_title ?? '-').'"',
                '"'.str_replace('"', '""', $emp->companyRole?->name ?? '-').'"',
                '"'.str_replace('"', '""', $emp->manager?->name ?? '-').'"',
                $emp->contract_type ?? 'PKWTT',
                $emp->contract_end_date?->toDateString() ?? '-',
                $emp->onboarding_stage ?? 'Aktif',
                $emp->is_active ? 'Aktif' : 'Nonaktif',
            ];

            if ($canViewSalary) {
                $row[] = (string) ($emp->base_salary ?? 0);
            }
            if ($canViewBank) {
                $row[] = '"'.str_replace('"', '""', $emp->bank_name ?? '-').'"';
                $row[] = '"'.str_replace('"', '""', $emp->bank_account ?? '-').'"';
            }

            $lines[] = implode(',', $row);
        }

        ActivityNotificationService::audit(
            $actor,
            'hr_report.exported',
            'Laporan Data Karyawan CSV',
            'Jumlah baris: '.$employees->count().' | Gaji: '.($canViewSalary ? 'Ya' : 'Disembunyikan').' | Bank: '.($canViewBank ? 'Ya' : 'Disembunyikan'),
            'Report',
            null
        );

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="laporan-karyawan-aerohr.csv"',
        ]);
    }
}
