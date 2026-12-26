<?php

namespace App\Http\Controllers;

use App\Models\ApprovalAuthority;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\ClaimRequest;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\EmployeeCertification;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftHandover;
use App\Models\FactoryShiftLog;
use App\Models\FactoryShiftPlan;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkRequest;
use App\Services\ActivityNotificationService;
use App\Support\AccessScope;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppPortalController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole', 'department', 'officeLocation']);
        $tenant = $user->tenant;
        $slug = $user->roleSlug();

        $employeesQuery = User::query()->with(['companyRole', 'department', 'manager'])->orderBy('name');
        AccessScope::scopeUsersQuery($employeesQuery, $user);
        $employees = $employeesQuery->get();

        $departments = Department::query()
            ->withCount('users')
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get();

        $roles = CompanyRole::query()
            ->withCount('users')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_system')
            ->orderBy('id')
            ->get();

        // Role-specific operational metrics (distinct & real DB queries per role)
        $roleData = match ($slug) {
            'owner' => [
                'pendingOwnerPayrolls' => PayrollRun::where('tenant_id', $tenant->id)->where('status', 'Menunggu Owner')->latest()->get(),
                'unpaidInvoicesCount' => SaasInvoice::where('tenant_id', $tenant->id)->where('status', '!=', 'Lunas')->count(),
                'recentAudits' => AuditLog::with('user')->where('tenant_id', $tenant->id)->latest()->take(5)->get(),
                'avgKpi' => $departments->count() ? round((float) $departments->avg('kpi_score'), 1) : 0,
                'activeProjectsCount' => Project::where('tenant_id', $tenant->id)->whereNotIn('status', ['Selesai'])->count(),
                'openApplicantsCount' => JobApplication::where('tenant_id', $tenant->id)->whereNotIn('stage', ['Diterima', 'Ditolak'])->count(),
                'escalatedWorkRequestsCount' => WorkRequest::where('tenant_id', $tenant->id)->whereIn('status', ['Need Information', 'Revision'])->count()
                    + ProjectTask::where('tenant_id', $tenant->id)->whereNotNull('escalated_at')->where('status', '!=', 'Selesai')->count(),
            ],
            'hr_manager' => [
                'pendingHrApprovals' => LeaveRequest::where('tenant_id', $tenant->id)->where('status', 'Menunggu HR')->count()
                    + OvertimeRequest::where('tenant_id', $tenant->id)->where('status', 'Menunggu HR')->count()
                    + AttendanceCorrection::where('tenant_id', $tenant->id)->where('status', 'Menunggu HR')->count(),
                'activeApplicants' => JobApplication::where('tenant_id', $tenant->id)->whereNotIn('stage', ['Diterima', 'Ditolak'])->count(),
                'hrTasksToReview' => ProjectTask::with('assignee')->where('tenant_id', $tenant->id)->where('task_kind', 'hr_ops')->where('status', 'Review')->get(),
                'expiringCerts' => EmployeeCertification::with('employee')->where('tenant_id', $tenant->id)->whereNotNull('expires_at')->whereDate('expires_at', '<=', now()->addDays(30))->get(),
                'expiringContractsCount' => User::where('tenant_id', $tenant->id)->where('account_type', 'company')->where('is_active', true)->whereNotNull('contract_end_date')->whereDate('contract_end_date', '<=', now()->addDays(30))->count(),
                'onboardingProgressCount' => User::where('tenant_id', $tenant->id)->where('account_type', 'company')->whereIn('onboarding_stage', ['Pre-Boarding', 'Probation'])->count(),
                'attendanceTodayCount' => AttendanceLog::where('tenant_id', $tenant->id)->whereDate('attendance_date', now()->toDateString())->count(),
            ],
            'hr_staff' => [
                'hrOpsTasks' => ProjectTask::where('tenant_id', $tenant->id)->where('task_kind', 'hr_ops')->where('status', '!=', 'Selesai')->orderBy('due_date')->take(5)->get(),
                'pendingOnboardingDocs' => JobApplication::where('tenant_id', $tenant->id)->where('onboarding_docs_submitted', true)->where('onboarding_docs_validated', false)->count(),
                'pendingAttendanceCorrections' => AttendanceCorrection::where('tenant_id', $tenant->id)->where('status', 'Menunggu HR')->count(),
                'overdueTasksCount' => ProjectTask::where('tenant_id', $tenant->id)->where('assigned_to', $user->id)->where('status', '!=', 'Selesai')->whereDate('due_date', '<', now()->toDateString())->count(),
            ],
            'finance_payroll' => [
                'latestPayroll' => PayrollRun::where('tenant_id', $tenant->id)->latest('id')->first(),
                'pendingClaims' => ClaimRequest::with('user')->where('tenant_id', $tenant->id)->whereIn('status', ['Menunggu Manager', 'Menunggu Finance'])->latest()->take(5)->get(),
                'missingBankCount' => User::where('tenant_id', $tenant->id)->where('account_type', 'company')->where('is_active', true)->whereNull('bank_account')->count(),
                'unpaidInvoices' => SaasInvoice::where('tenant_id', $tenant->id)->where('status', '!=', 'Lunas')->get(),
                'failedTransfersCount' => PayrollItem::where('tenant_id', $tenant->id)->where('transfer_status', 'Gagal')->count(),
                'pendingApprovalPayrollsCount' => PayrollRun::where('tenant_id', $tenant->id)->where('status', 'Menunggu Owner')->count(),
            ],
            'office_manager' => [
                'teamAttendanceToday' => AttendanceLog::where('tenant_id', $tenant->id)->whereDate('attendance_date', now()->toDateString())->whereIn('user_id', $employees->pluck('id'))->count(),
                'pendingL1' => LeaveRequest::where('tenant_id', $tenant->id)->where('status', 'Menunggu Manager')->where('manager_id', $user->id)->count()
                    + ClaimRequest::where('tenant_id', $tenant->id)->where('status', 'Menunggu Manager')->where('manager_id', $user->id)->count(),
                'teamTasks' => ProjectTask::with('assignee')->where('tenant_id', $tenant->id)->where('department_id', $user->department_id)->where('status', '!=', 'Selesai')->orderBy('due_date')->take(5)->get(),
                'overdueTeamTasksCount' => ProjectTask::where('tenant_id', $tenant->id)->where('department_id', $user->department_id)->where('status', '!=', 'Selesai')->whereDate('due_date', '<', now()->toDateString())->count(),
                'incomingWorkRequests' => WorkRequest::with('requesterDepartment')->where('tenant_id', $tenant->id)->where('target_department_id', $user->department_id)->whereNotIn('status', ['Completed', 'Rejected', 'Cancelled'])->take(5)->get(),
            ],
            'factory_supervisor' => [
                'activeShiftPlan' => FactoryShiftPlan::with(['shift', 'logs'])->where('tenant_id', $tenant->id)->where('department_id', $user->department_id)->orderByDesc('plan_date')->first(),
                'openFactoryIssues' => FactoryShiftLog::with('operator')->where('tenant_id', $tenant->id)->whereIn('issue_status', ['Terbuka', 'Eskalasi'])->latest()->take(5)->get(),
                'openSafetyIncidents' => FactorySafetyIncident::where('tenant_id', $tenant->id)->where('department_id', $user->department_id)->where('status', '!=', 'Ditutup')->count(),
                'latestHandover' => FactoryShiftHandover::with(['fromShift', 'toShift'])->where('tenant_id', $tenant->id)->where('department_id', $user->department_id)->latest()->first(),
                'totalDowntimeToday' => (int) FactoryShiftLog::where('tenant_id', $tenant->id)->whereDate('created_at', now()->toDateString())->sum('downtime_minutes'),
            ],
            default => [],
        };

        return view('portals.app.dashboard', [
            'user' => $user,
            'tenant' => $tenant,
            'roleSlug' => $slug,
            'employees' => $employees,
            'departments' => $departments,
            'roles' => $roles,
            'totalPayrollEstimate' => $employees->sum('base_salary'),
            'roleData' => $roleData,
        ]);
    }

    public function roles(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole']);
        $tenant = $user->tenant;

        return view('portals.app.roles', [
            'user' => $user,
            'tenant' => $tenant,
            'roles' => CompanyRole::query()->withCount('users')->where('tenant_id', $tenant->id)->orderByDesc('is_system')->orderBy('id')->get(),
            'members' => User::query()->with(['companyRole', 'department', 'position', 'manager'])->where('tenant_id', $tenant->id)->where('account_type', 'company')->orderBy('name')->get(),
            'departments' => Department::query()->withCount('users')->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'positions' => Position::query()->with('department')->where('tenant_id', $tenant->id)->orderBy('level')->orderBy('name')->get(),
            'approvalAuthorities' => ApprovalAuthority::query()->where('tenant_id', $tenant->id)->orderBy('workflow_type')->orderBy('stage_order')->get(),
            'permissionGroups' => PermissionRegistry::groups(),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;
        $validKeys = PermissionRegistry::allKeys();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'badge_color' => ['required', Rule::in(['blue', 'emerald', 'amber', 'purple', 'slate', 'rose'])],
            'portal_access' => ['required', Rule::in(['management', 'employee'])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in($validKeys)],
        ]);

        $baseSlug = Str::slug($validated['name'], '_') ?: 'custom_role';
        $slug = substr($baseSlug, 0, 50);
        $n = 1;
        while (CompanyRole::query()->where('tenant_id', $tenant->id)->where('slug', $slug)->exists()) {
            $slug = substr($baseSlug, 0, 45).'_'.(++$n);
        }

        $role = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'slug' => $slug,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'badge_color' => $validated['badge_color'],
            'portal_access' => $validated['portal_access'],
            'default_scope' => $validated['portal_access'] === 'management' ? 'department' : 'self',
            'workspace_type' => 'office',
            'permissions' => array_values(array_unique($validated['permissions'] ?? [])),
            'is_system' => false,
        ]);

        ActivityNotificationService::audit($request->user(), 'role.created', $role->name, 'Custom Role dibuat dengan '.count($role->permissions ?? []).' izin.', 'CompanyRole', $role->id);

        return back()->with('success', "Custom Role \"{$validated['name']}\" berhasil dibuat.");
    }

    public function assignRole(Request $request, User $member): RedirectResponse
    {
        $tenant = $request->user()->tenant;
        abort_if($member->tenant_id !== $tenant->id, 403);

        $validated = $request->validate([
            'company_role_id' => ['required', 'integer', Rule::exists('company_roles', 'id')->where('tenant_id', $tenant->id)],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $member->update([
            'company_role_id' => $validated['company_role_id'],
            'manager_id' => ($validated['manager_id'] ?? null) == $member->id ? null : ($validated['manager_id'] ?? null),
        ]);

        ActivityNotificationService::audit($request->user(), 'role.assigned', $member->name, "Role ID #{$validated['company_role_id']}", 'User', $member->id);

        return back()->with('success', "Role & atasan untuk {$member->name} berhasil diperbarui.");
    }

    public function updateDepartmentMode(Request $request, Department $department): RedirectResponse
    {
        abort_if($department->tenant_id !== $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'workspace_mode' => ['required', Rule::in(['full', 'field'])],
        ]);

        $department->update(['workspace_mode' => $validated['workspace_mode']]);

        return back()->with('success', "Mode ruang kerja divisi {$department->name} diperbarui.");
    }

    public function storePosition(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('positions', 'code')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'level' => ['required', 'integer', 'min:1', 'max:6'],
        ]);

        $pos = Position::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $validated['department_id'] ?? null,
            'code' => strtoupper(trim($validated['code'])),
            'name' => $validated['name'],
            'level' => $validated['level'],
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'position.created', $pos->name, "Kode {$pos->code} (Level {$pos->level})", 'Position', $pos->id);

        return back()->with('success', "Jabatan \"{$pos->name}\" berhasil ditambahkan.");
    }

    public function storeApprovalAuthority(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $validated = $request->validate([
            'workflow_type' => ['required', Rule::in(['leave', 'overtime', 'claim', 'attendance_correction', 'resignation', 'payroll', 'offboarding', 'work_request'])],
            'stage_order' => ['required', 'integer', 'min:1', 'max:5'],
            'stage_name' => ['required', 'string', 'max:80'],
            'approver_type' => ['nullable', Rule::in(['role', 'direct_manager', 'department_head', 'specific_user'])],
            'approver_role_slug' => ['required_if:approver_type,role', 'nullable', 'string', 'max:60'],
            'approver_user_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'min_amount' => ['nullable', 'integer', 'min:0'],
            'max_amount' => ['nullable', 'integer', 'min:0'],
            'allow_self_approval' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $approverType = $validated['approver_type'] ?? 'role';

        if (! empty($validated['approver_user_id'])) {
            $approverOk = User::query()
                ->where('tenant_id', $tenant->id)
                ->where('id', $validated['approver_user_id'])
                ->where('is_active', true)
                ->exists();
            if (! $approverOk) {
                return back()->withErrors(['approver_user_id' => 'Approver tidak valid atau tidak berada dalam tenant ini.']);
            }
        }
        if (! empty($validated['department_id'])) {
            $deptOk = Department::query()
                ->where('tenant_id', $tenant->id)
                ->where('id', $validated['department_id'])
                ->exists();
            if (! $deptOk) {
                return back()->withErrors(['department_id' => 'Departemen tidak valid untuk tenant ini.']);
            }
        }
        if (isset($validated['min_amount'], $validated['max_amount']) && $validated['max_amount'] < $validated['min_amount']) {
            return back()->withErrors(['max_amount' => 'Batas nominal maksimum tidak boleh lebih kecil dari minimum.']);
        }

        $existing = ApprovalAuthority::query()
            ->where('tenant_id', $tenant->id)
            ->where('workflow_type', $validated['workflow_type'])
            ->where('stage_order', $validated['stage_order'])
            ->first();

        $auth = ApprovalAuthority::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'workflow_type' => $validated['workflow_type'],
                'stage_order' => $validated['stage_order'],
            ],
            [
                'stage_name' => $validated['stage_name'],
                'approver_type' => $approverType,
                'approver_role_slug' => $validated['approver_role_slug'] ?? 'hr_manager',
                'approver_user_id' => $approverType === 'specific_user' ? ($validated['approver_user_id'] ?? null) : null,
                'department_id' => $validated['department_id'] ?? null,
                'min_amount' => $validated['min_amount'] ?? null,
                'max_amount' => $validated['max_amount'] ?? null,
                'allow_self_approval' => false, // Enforce segregation of duties
                'workflow_version' => ((int) ($existing?->workflow_version ?? 0)) + 1,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]
        );

        ActivityNotificationService::audit($user, 'approval_authority.updated', "{$auth->workflow_type} Stage {$auth->stage_order} (v{$auth->workflow_version})", "{$auth->stage_name} -> {$auth->approver_type}:{$auth->approver_role_slug}", 'ApprovalAuthority', $auth->id);

        return back()->with('success', "Kewenangan approval {$auth->workflow_type} tahap {$auth->stage_order} berhasil disimpan.");
    }

    public function essDashboard(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole', 'department', 'manager', 'workShift']);
        $todayLog = AttendanceLog::query()
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->first();

        $pendingRequests = LeaveRequest::query()->where('user_id', $user->id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + OvertimeRequest::query()->where('user_id', $user->id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + ClaimRequest::query()->where('user_id', $user->id)->whereIn('status', ['Menunggu Manager', 'Menunggu Finance'])->count();

        $myTasks = ! $user->isFactoryRole()
            ? ProjectTask::where('tenant_id', $user->tenant_id)->where('assigned_to', $user->id)->where('status', '!=', 'Selesai')->orderBy('due_date')->take(4)->get()
            : collect();

        $activeFactoryPlan = $user->isFactoryRole()
            ? FactoryShiftPlan::with(['shift', 'supervisor', 'logs'])->where('tenant_id', $user->tenant_id)->where('department_id', $user->department_id)->orderByDesc('plan_date')->first()
            : null;

        return view('portals.ess.dashboard', [
            'user' => $user,
            'tenant' => $user->tenant,
            'department' => $user->department,
            'todayLog' => $todayLog,
            'pendingRequests' => $pendingRequests,
            'recentLogs' => AttendanceLog::query()->where('user_id', $user->id)->latest('attendance_date')->take(5)->get(),
            'myTasks' => $myTasks,
            'activeFactoryPlan' => $activeFactoryPlan,
        ]);
    }

    public function applicantDashboard(Request $request): View
    {
        $user = $request->user();
        $has7j = \Illuminate\Support\Facades\Schema::hasTable('candidate_profiles');
        $openJobs = JobOpening::query()->with(['tenant', 'department'])->where('is_open', true)->latest()->get();
        $relations = ['jobOpening.tenant', 'jobOpening.department'];
        if ($has7j) {
            $relations = array_merge($relations, ['assessmentInvitations.assessment', 'assessmentInvitations.attempts', 'interviewSchedules', 'offers.officialDocument', 'onboardingChecklistRecord']);
        }
        $myApplications = JobApplication::query()->with($relations)->where('applicant_id', $user->id)->latest()->get();
        $profile = $has7j ? \App\Models\CandidateProfile::where('user_id', $user->id)->first() : null;
        $selectedVacancyId = $request->integer('vacancy');
        $selectedVacancy = $selectedVacancyId > 0
            ? app(\App\Services\WebsiteContentService::class)->findPublicVacancy($selectedVacancyId)
            : null;

        return view('portals.applicant.dashboard', [
            'user' => $user,
            'has7j' => $has7j,
            'profile' => $profile,
            'openJobs' => $openJobs,
            'myApplications' => $myApplications,
            'appliedJobIds' => $myApplications->pluck('job_opening_id')->all(),
            'selectedVacancy' => $selectedVacancy,
        ]);
    }

    public function superadminDashboard(Request $request): View
    {
        return view('portals.superadmin.dashboard', [
            'user' => $request->user(),
            'tenants' => Tenant::query()->withCount(['users', 'departments'])->latest()->get(),
            'invoices' => SaasInvoice::query()->with('tenant')->orderByDesc('id')->get(),
        ]);
    }

    public function superadminTenants(Request $request): View
    {
        $status = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));

        $query = Tenant::query()->withCount(['users', 'departments'])->latest();
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'suspended') {
            $query->where('is_active', false);
        }
        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('slug', 'like', "%{$q}%");
            });
        }

        return view('portals.superadmin.tenants', [
            'user' => $request->user(),
            'tenants' => $query->get(),
            'statusFilter' => $status,
            'searchQuery' => $q,
        ]);
    }

    public function superadminMonitoring(Request $request): View
    {
        return view('portals.superadmin.monitoring', [
            'user' => $request->user(),
            'stats' => [
                'tenants_total' => Tenant::count(),
                'tenants_active' => Tenant::where('is_active', true)->count(),
                'users_total' => User::count(),
                'audit_logs_total' => AuditLog::count(),
                'attendance_today' => AttendanceLog::whereDate('attendance_date', now()->toDateString())->count(),
                'payroll_runs_total' => PayrollRun::count(),
            ],
            'recentAudits' => AuditLog::with('user')->latest()->take(15)->get(),
        ]);
    }

    public function superadminUpdateTenant(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'plan_slug' => ['required', Rule::in(['starter', 'growth', 'enterprise'])],
            'is_active' => ['required', 'boolean'],
        ]);

        $maxMap = ['starter' => 10, 'growth' => 150, 'enterprise' => 1000];
        $tenant->update([
            'plan_slug' => $validated['plan_slug'],
            'max_employees' => $maxMap[$validated['plan_slug']],
            'is_active' => (bool) $validated['is_active'],
        ]);

        \App\Services\EntitlementService::clearCache($tenant->id);

        return back()->with('success', "Pengaturan tenant {$tenant->name} berhasil diperbarui.");
    }
}
