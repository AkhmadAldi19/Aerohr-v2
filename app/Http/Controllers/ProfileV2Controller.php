<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\CompanyAsset;
use App\Models\JobOpening;
use App\Models\ProjectTask;
use App\Models\User;
use App\Services\EntitlementService;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ProfileV2Controller extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole', 'department', 'manager', 'workShift']);
        $assignedAssets = $user->tenant_id
            ? CompanyAsset::query()->where('tenant_id', $user->tenant_id)->where('assigned_to', $user->id)->where('status', 'Dipinjam')->latest()->get()
            : collect();

        $hasContractTables = $user->account_type === 'company' && $user->tenant_id && \Illuminate\Support\Facades\Schema::hasTable('employee_contracts');
        $myContracts = $hasContractTables
            ? \App\Models\EmployeeContract::forTenant((int) $user->tenant_id)
                ->where('user_id', $user->id)
                ->whereIn('status', \App\Services\ContractLifecycleService::EMPLOYEE_VISIBLE_STATUSES)
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get(['id', 'tenant_id', 'user_id', 'contract_number', 'agreement_type', 'agreement_label', 'start_date', 'end_date', 'duration_months', 'status', 'employee_visible_notes', 'document_path', 'document_original_name'])
            : collect();
        $myLifecyclePeriods = $hasContractTables && \Illuminate\Support\Facades\Schema::hasTable('employee_lifecycle_periods')
            ? \App\Models\EmployeeLifecyclePeriod::forTenant((int) $user->tenant_id)
                ->where('user_id', $user->id)
                ->orderByDesc('start_date')
                ->get(['id', 'period_type', 'title', 'start_date', 'planned_end_date', 'review_deadline', 'completion_date', 'status', 'employee_visible_summary'])
            : collect();
        $myAuthorizedEvaluations = $hasContractTables && \Illuminate\Support\Facades\Schema::hasTable('contract_evaluations')
            ? \App\Models\ContractEvaluation::forTenant((int) $user->tenant_id)
                ->where('user_id', $user->id)
                ->where('status', 'finalized')
                ->where('is_visible_to_employee', true)
                ->latest('finalized_at')
                ->get(['id', 'evaluation_type', 'period_label', 'weighted_score', 'employee_visible_summary', 'finalized_at'])
            : collect();

        return view('portals.profile.show', [
            'user' => $user,
            'assignedAssets' => $assignedAssets,
            'hasContractTables' => $hasContractTables,
            'currentContractSummary' => $user->account_type === 'company' ? app(\App\Services\ContractCompatibilityService::class)->resolveCurrentForEmployee($user) : null,
            'myContracts' => $myContracts,
            'myLifecyclePeriods' => $myLifecyclePeriods,
            'myAuthorizedEvaluations' => $myAuthorizedEvaluations,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:60'],
            'bank_account' => ['nullable', 'string', 'max:60'],
        ]);

        $payload = ['name' => $validated['name']];
        if ($user->account_type === 'company') {
            $payload['bank_name'] = $validated['bank_name'] ?? $user->bank_name;
            $payload['bank_account'] = $validated['bank_account'] ?? $user->bank_account;
        }

        $user->update($payload);

        return back()->with('success', 'Profil pribadi berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Kata sandi akun berhasil diperbarui.');
    }

    public function quickSearch(Request $request): JsonResponse
    {
        $user = $request->user()->load(['department', 'companyRole']);
        $q = trim((string) $request->query('q', ''));
        $results = [];

        // 1. Role-aware menu shortcuts
        $menus = [
            ['title' => 'Profil & Keamanan Akun', 'sub' => 'Ganti password & aset dipinjam', 'url' => route('profile.show'), 'type' => 'Menu'],
            ['title' => 'Kalender Terintegrasi', 'sub' => 'Agenda, cuti, deadline & interview', 'url' => route('calendar.index'), 'type' => 'Menu'],
        ];

        if ($user->isSuperadmin()) {
            $menus[] = ['title' => 'Overview Platform SaaS', 'sub' => 'Kelola tenant & verifikasi invoice', 'url' => route('superadmin.dashboard'), 'type' => 'Menu'];
            $menus[] = ['title' => 'Platform Settings', 'sub' => 'Konfigurasi global platform', 'url' => route('superadmin.settings'), 'type' => 'Menu'];
            $menus[] = ['title' => 'System Monitoring', 'sub' => 'Statistik sistem & audit stream', 'url' => route('superadmin.monitoring'), 'type' => 'Menu'];
        } elseif ($user->isApplicant()) {
            $menus[] = ['title' => 'Portal Karir & Lamaran', 'sub' => 'Cari lowongan & pantau status', 'url' => route('applicant.dashboard'), 'type' => 'Menu'];
        } else {
            $tenant = $user->tenant;
            $hasMod = fn (string $m): bool => $tenant ? EntitlementService::isModuleEnabled($tenant, $m) : false;

            if ($hasMod('ess')) {
                $menus[] = ['title' => 'Beranda & Absensi ESS', 'sub' => 'Clock-in GPS & selfie harian', 'url' => route('ess.dashboard'), 'type' => 'Menu'];
            }
            if ($hasMod('ess') && $hasMod('payroll')) {
                $menus[] = ['title' => 'Slip Gaji PDF', 'sub' => 'Lihat & cetak slip gaji resmi', 'url' => route('ess.payslips.index'), 'type' => 'Menu'];
            }
            if ($hasMod('ess') && $hasMod('performance')) {
                $menus[] = ['title' => 'Evaluasi Kinerja Saya', 'sub' => 'Skor KPI & feedback atasan', 'url' => route('ess.performance.index'), 'type' => 'Menu'];
            }
            if ($hasMod('division_reporting')) {
                $menus[] = ['title' => 'Hub Komunikasi & Laporan', 'sub' => 'Pengumuman, chat divisi & laporan', 'url' => route('hub.index'), 'type' => 'Menu'];
            }
            $menus[] = ['title' => 'Employee Feedback & Pulse', 'sub' => 'Survei mood & saran karyawan', 'url' => route('feedback.index'), 'type' => 'Menu'];

            if ($user->isFactoryRole()) {
                if ($hasMod('factory_operations')) {
                    $menus[] = ['title' => 'Instruksi Kerja Shift', 'sub' => 'SOP & target produksi pabrik', 'url' => route('factory.instructions'), 'type' => 'Menu'];
                    $menus[] = ['title' => 'Checklist Produksi', 'sub' => 'Input output, K3 & kendala', 'url' => route('factory.checklist'), 'type' => 'Menu'];
                    $menus[] = ['title' => 'Laporan K3 & Near Miss', 'sub' => 'Keselamatan kerja pabrik', 'url' => route('factory.safety'), 'type' => 'Menu'];
                    $menus[] = ['title' => 'Serah Terima Shift', 'sub' => 'Handover shift terstruktur', 'url' => route('factory.handover'), 'type' => 'Menu'];
                }
            } else {
                if ($hasMod('tasks')) {
                    $menus[] = ['title' => 'My Tasks / Team Tasks', 'sub' => 'Tugas harian & berulang', 'url' => route('tasks.index'), 'type' => 'Menu'];
                }
                if ($hasMod('work_requests')) {
                    $menus[] = ['title' => 'Work Requests Lintas Divisi', 'sub' => 'Tiket permintaan antar divisi', 'url' => route('work-requests.index'), 'type' => 'Menu'];
                }
            }

            if ($user->hasAnyPermission(['dashboard.hr', 'employees.create_edit', 'employees.manage'])) {
                $menus[] = ['title' => 'HR Workspace', 'sub' => 'Tugas operasional HR & review', 'url' => route('hr.workspace'), 'type' => 'Menu'];
                $menus[] = ['title' => 'HRIS Suite (Org Chart & Dokumen)', 'sub' => 'Struktur organisasi, kontrak & sertifikasi', 'url' => route('hris.suite'), 'type' => 'Menu'];
            }
            if ($user->hasPermission('settings.manage') && $hasMod('attendance_integration')) {
                $menus[] = ['title' => 'Integrasi & Automasi', 'sub' => 'API mesin absensi, .ics & pengingat', 'url' => route('app.integrations.index'), 'type' => 'Menu'];
            }

            if ($user->isManagementPortal()) {
                $menus[] = ['title' => 'Dashboard Manajemen', 'sub' => 'Ringkasan tim & operasional', 'url' => route('app.dashboard'), 'type' => 'Menu'];
            }
            if ($user->hasAnyPermission(['employees.view', 'employees.manage'])) {
                $menus[] = ['title' => 'Direktori Karyawan', 'sub' => 'Data staf, rekening & log karir', 'url' => route('app.employees.index'), 'type' => 'Menu'];
            }
            if ($user->hasPermission('employees.manage')) {
                $menus[] = ['title' => 'Inventaris & Aset Perusahaan', 'sub' => 'Laptop, ID card, seragam/APD', 'url' => route('app.assets.index'), 'type' => 'Menu'];
                if ($hasMod('offboarding')) {
                    $menus[] = ['title' => 'Offboarding & Paklaring', 'sub' => 'Resign, habis kontrak & PHK', 'url' => route('app.offboarding.index'), 'type' => 'Menu'];
                }
            }
            if ($hasMod('performance') && $user->hasAnyPermission(['employees.manage', 'workspace.manage_division', 'workspace.view_all'])) {
                $menus[] = ['title' => 'Evaluasi Kinerja & KPI', 'sub' => 'Penilaian performa berkala tim', 'url' => route('app.performance.index'), 'type' => 'Menu'];
            }
            if ($hasMod('payroll') && $user->hasAnyPermission(['payroll.view', 'payroll.manage', 'payroll.approve_final'])) {
                $menus[] = ['title' => 'Finance & Payroll', 'sub' => 'Hitung gaji, bonus & CSV bank', 'url' => route('app.payroll.index'), 'type' => 'Menu'];
            }
            if ($user->hasPermission('billing.manage')) {
                $menus[] = ['title' => 'Paket & Tagihan SaaS', 'sub' => 'Kuota paket & cetak invoice PDF', 'url' => route('app.billing.index'), 'type' => 'Menu'];
            }
            if ($hasMod('projects') && ! ($user->department?->isFieldMode())) {
                $menus[] = ['title' => 'Project Management', 'sub' => 'Board, List, Gantt & Assets', 'url' => route('projects.index'), 'type' => 'Menu'];
            }
        }

        foreach ($menus as $m) {
            if ($q === '' || stripos($m['title'].' '.$m['sub'], $q) !== false) {
                $results[] = $m;
            }
        }

        // 2. Dynamic database records when query >= 2 chars
        if (strlen($q) >= 2 && $user->tenant_id) {
            if ($user->hasAnyPermission(['employees.view', 'employees.manage', 'employees.create_edit'])) {
                $empQuery = User::query()
                    ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('employee_code', 'like', "%{$q}%")->orWhere('position_title', 'like', "%{$q}%"));
                AccessScope::scopeUsersQuery($empQuery, $user);

                foreach ($empQuery->take(5)->get() as $e) {
                    $results[] = [
                        'title' => $e->name,
                        'sub' => ($e->employee_code ?: 'Karyawan').' • '.($e->position_title ?: '-'),
                        'url' => route('app.employees.show', $e),
                        'type' => 'Karyawan',
                    ];
                }
            }

            $tasksAllowed = $user->tenant && (EntitlementService::isModuleEnabled($user->tenant, 'tasks') || EntitlementService::isModuleEnabled($user->tenant, 'projects'));
            if ($tasksAllowed && ! ($user->department?->isFieldMode())) {
                $canViewHrOps = $user->roleSlug() === 'owner'
                    || $user->hasAnyPermission(['dashboard.hr', 'employees.manage', 'employees.create_edit']);
                $canViewAllTasks = $user->roleSlug() === 'owner' || $user->hasPermission('workspace.view_all');

                $tasksQuery = ProjectTask::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->where('title', 'like', "%{$q}%")
                    ->where(function ($vis) use ($user): void {
                        if ($user->roleSlug() === 'owner') {
                            return;
                        }
                        $vis->where('visibility', '!=', 'private')
                            ->orWhereNull('visibility')
                            ->orWhere('created_by', $user->id)
                            ->orWhere('assigned_to', $user->id)
                            ->orWhere('reviewer_id', $user->id);
                    });

                if (! $canViewHrOps) {
                    $tasksQuery->where('task_kind', '!=', 'hr_ops');
                }

                if (! $canViewAllTasks) {
                    $tasksQuery->where(function ($scopeQ) use ($user): void {
                        $scopeQ->where('created_by', $user->id)
                            ->orWhere('assigned_to', $user->id)
                            ->orWhere('reviewer_id', $user->id);
                        if ($user->department_id) {
                            $scopeQ->orWhere('department_id', $user->department_id);
                        }
                    });
                }

                foreach ($tasksQuery->take(4)->get() as $t) {
                    $results[] = [
                        'title' => $t->title,
                        'sub' => "{$t->status} • Prioritas {$t->priority}",
                        'url' => $t->task_kind === 'project'
                            ? route('projects.index', ['view' => 'board'])
                            : route('tasks.index', ['view' => 'my']),
                        'type' => 'Tugas',
                    ];
                }
            }

            $anns = Announcement::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('title', 'like', "%{$q}%")
                ->take(3)
                ->get();

            foreach ($anns as $a) {
                $results[] = [
                    'title' => $a->title,
                    'sub' => 'Pengumuman Perusahaan',
                    'url' => route('hub.index', ['tab' => 'announcements']),
                    'type' => 'Pengumuman',
                ];
            }
        } elseif (strlen($q) >= 2 && $user->isApplicant()) {
            $jobs = JobOpening::query()->where('is_open', true)->where('title', 'like', "%{$q}%")->take(5)->get();
            foreach ($jobs as $j) {
                $results[] = [
                    'title' => $j->title,
                    'sub' => ($j->location ?: 'Indonesia').' • '.($j->salary_range ?: ''),
                    'url' => route('applicant.dashboard'),
                    'type' => 'Lowongan',
                ];
            }
        }

        return response()->json(['items' => array_slice($results, 0, 12)]);
    }
}
