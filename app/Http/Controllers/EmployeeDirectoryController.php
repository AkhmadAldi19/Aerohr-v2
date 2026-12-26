<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\CareerLog;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\EmployeeIdentityCard;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\ActivityNotificationService;
use App\Services\AttendancePolicyResolver;
use App\Support\AccessScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeDirectoryController extends Controller
{
    public function index(Request $request): View
    {
        $actor = $request->user();
        $tenant = $actor->tenant;

        $employeesQuery = User::query()->with(['companyRole', 'department', 'position', 'manager', 'workShift'])->orderBy('name');
        AccessScope::scopeUsersQuery($employeesQuery, $actor);

        return view('portals.app.employees.index', [
            'user' => $actor,
            'tenant' => $tenant,
            'employees' => $employeesQuery->get(),
            'departments' => Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'roles' => CompanyRole::query()->where('tenant_id', $tenant->id)->orderByDesc('is_system')->orderBy('id')->get(),
            'shifts' => WorkShift::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('start_time')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'position_title' => ['required', 'string', 'max:120'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'company_role_id' => ['required', 'integer', Rule::exists('company_roles', 'id')->where('tenant_id', $tenant->id)],
            'work_shift_id' => ['nullable', 'integer', Rule::exists('work_shifts', 'id')->where('tenant_id', $tenant->id)],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'base_salary' => ['nullable', 'integer', 'min:0'],
            'annual_leave_quota' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $count = User::query()->where('tenant_id', $tenant->id)->where('account_type', 'company')->count() + 1;

        User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $validated['company_role_id'],
            'department_id' => $validated['department_id'],
            'work_shift_id' => $validated['work_shift_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'account_type' => 'company',
            'employee_code' => 'EMP-'.str_pad((string) $count, 3, '0', STR_PAD_LEFT),
            'position_title' => $validated['position_title'],
            'base_salary' => $validated['base_salary'] ?? 0,
            'annual_leave_quota' => $validated['annual_leave_quota'] ?? 12,
            'is_active' => true,
        ]);

        return back()->with('success', "Karyawan {$validated['name']} berhasil ditambahkan.");
    }

    public function show(Request $request, User $member): View
    {
        $actor = $request->user();
        $tenant = $actor->tenant;
        abort_unless(AccessScope::canAccessUser($actor, $member), 403, 'Akses ditolak: karyawan di luar cakupan divisi/lokasi Anda.');

        $member->load(['companyRole', 'department', 'position', 'manager', 'workShift', 'careerLogs.recorder']);

        $hasCardTable = Schema::hasTable('employee_identity_cards');
        $activeCard = $hasCardTable
            ? EmployeeIdentityCard::query()->where('tenant_id', $tenant->id)->where('user_id', $member->id)->where('status', 'active')->latest('id')->first()
            : null;
        $cardHistory = $hasCardTable
            ? EmployeeIdentityCard::query()->where('tenant_id', $tenant->id)->where('user_id', $member->id)->latest('id')->limit(10)->get()
            : collect();
        $attendancePolicy = Schema::hasTable('attendance_method_policies')
            ? AttendancePolicyResolver::resolveForEmployee($member)
            : ['enabled_methods' => ['personal_selfie', 'personal_selfie_gps'], 'required_method' => null];

        return view('portals.app.employees.show', [
            'user' => $actor,
            'tenant' => $tenant,
            'member' => $member,
            'canViewSalary' => $actor->id === $member->id || $actor->hasPermission('employees.view_salary'),
            'canViewBank' => $actor->id === $member->id || $actor->hasPermission('employees.view_bank'),
            'canManageIdentity' => $actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['employees.create_edit', 'employees.manage']),
            'hasCardTable' => $hasCardTable,
            'activeCard' => $activeCard,
            'cardHistory' => $cardHistory,
            'attendancePolicy' => $attendancePolicy,
            'overviewMetrics' => [
                'attendance_month' => AttendanceLog::query()->where('tenant_id', $tenant->id)->where('user_id', $member->id)->whereMonth('attendance_date', now()->month)->count(),
                'assigned_tasks' => Schema::hasTable('project_tasks') ? ProjectTask::query()->where('tenant_id', $tenant->id)->where('assignee_id', $member->id)->whereNotIn('status', ['Done', 'Completed'])->count() : 0,
                'leave_quota' => (int) ($member->annual_leave_quota ?? 12),
            ],
            'departments' => Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'roles' => CompanyRole::query()->where('tenant_id', $tenant->id)->orderByDesc('is_system')->orderBy('id')->get(),
            'shifts' => WorkShift::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('start_time')->get(),
            'managers' => User::query()->where('tenant_id', $tenant->id)->where('id', '!=', $member->id)->orderBy('name')->get(),
            'hasContractTables' => Schema::hasTable('employee_contracts'),
            'currentContractSummary' => app(\App\Services\ContractCompatibilityService::class)->resolveCurrentForEmployee($member),
            'employeeContracts' => Schema::hasTable('employee_contracts')
                ? \App\Models\EmployeeContract::forTenant($tenant->id)->where('user_id', $member->id)->orderByDesc('start_date')->orderByDesc('id')->get()
                : collect(),
            'employeeLifecyclePeriods' => Schema::hasTable('employee_lifecycle_periods')
                ? \App\Models\EmployeeLifecyclePeriod::forTenant($tenant->id)->where('user_id', $member->id)->orderByDesc('start_date')->get()
                : collect(),
            'employeeEvaluations' => Schema::hasTable('contract_evaluations')
                ? \App\Models\ContractEvaluation::forTenant($tenant->id)->with('evaluator:id,name')->where('user_id', $member->id)->latest('id')->get()
                : collect(),
        ]);
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        $tenant = $actor->tenant;
        abort_unless(AccessScope::canAccessUser($actor, $member), 403, 'Akses ditolak: karyawan di luar cakupan Anda.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'position_title' => ['required', 'string', 'max:120'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'work_shift_id' => ['nullable', 'integer', Rule::exists('work_shifts', 'id')->where('tenant_id', $tenant->id)],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'base_salary' => ['nullable', 'integer', 'min:0'],
            'bank_name' => ['nullable', 'string', 'max:60'],
            'bank_account' => ['nullable', 'string', 'max:60'],
            'annual_leave_quota' => ['required', 'integer', 'min:0', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // Strict sensitive-field protection: HR Staff (without employees.view_salary / employees.view_bank) cannot modify salary or bank details
        $canEditSalary = $actor->hasPermission('employees.view_salary');
        $canEditBank = $actor->hasPermission('employees.view_bank');

        $oldSalary = $member->base_salary;
        $oldBank = $member->bank_account;

        $member->update([
            'name' => $validated['name'],
            'position_title' => $validated['position_title'],
            'department_id' => $validated['department_id'],
            'work_shift_id' => $validated['work_shift_id'] ?? null,
            'manager_id' => ($validated['manager_id'] ?? null) == $member->id ? null : ($validated['manager_id'] ?? null),
            'base_salary' => $canEditSalary ? ($validated['base_salary'] ?? $member->base_salary) : $member->base_salary,
            'bank_name' => $canEditBank && array_key_exists('bank_name', $validated) ? $validated['bank_name'] : $member->bank_name,
            'bank_account' => $canEditBank && array_key_exists('bank_account', $validated) ? $validated['bank_account'] : $member->bank_account,
            'annual_leave_quota' => $validated['annual_leave_quota'],
            'is_active' => $request->has('is_active') ? (bool) $request->boolean('is_active') : $member->is_active,
        ]);

        if ($canEditSalary && $oldSalary !== $member->base_salary) {
            ActivityNotificationService::audit($actor, 'employee.salary_updated', $member->name, "Gaji pokok: {$oldSalary} -> {$member->base_salary}", 'User', $member->id);
        }
        if ($canEditBank && $oldBank !== $member->bank_account) {
            ActivityNotificationService::audit($actor, 'employee.bank_updated', $member->name, 'Nomor rekening bank diperbarui', 'User', $member->id);
        }

        return back()->with('success', "Profil {$member->name} berhasil diperbarui.");
    }

    public function storeCareerLog(Request $request, User $member): RedirectResponse
    {
        $tenant = $request->user()->tenant;
        abort_if($member->tenant_id !== $tenant->id, 403);

        $validated = $request->validate([
            'category' => ['required', Rule::in(['Promosi', 'Mutasi', 'Penghargaan', 'Catatan HR'])],
            'title' => ['required', 'string', 'max:160'],
            'effective_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        CareerLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $member->id,
            'recorded_by' => $request->user()->id,
            'category' => $validated['category'],
            'title' => $validated['title'],
            'effective_date' => $validated['effective_date'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', 'Log karir berhasil dicatat.');
    }

    public function transfer(Request $request, User $member): RedirectResponse
    {
        $actor = $request->user();
        $tenant = $actor->tenant;
        abort_if($member->tenant_id !== $tenant->id, 403);
        abort_unless($actor->hasPermission('employees.manage'), 403, 'Mutasi karyawan hanya dapat diproses oleh HR Manager atau Owner.');

        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'position_title' => ['required', 'string', 'max:120'],
            'office_location_id' => ['nullable', 'integer', Rule::exists('office_locations', 'id')->where('tenant_id', $tenant->id)],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $oldDept = $member->department?->name ?? '-';
        $oldPos = $member->position_title ?? '-';
        $newDept = Department::query()->find($validated['department_id']);

        $member->update([
            'department_id' => $validated['department_id'],
            'position_title' => $validated['position_title'],
            'office_location_id' => $validated['office_location_id'] ?? $member->office_location_id,
            'manager_id' => ($validated['manager_id'] ?? null) == $member->id ? null : ($validated['manager_id'] ?? $member->manager_id),
        ]);

        CareerLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $member->id,
            'recorded_by' => $actor->id,
            'category' => 'Mutasi',
            'title' => "Mutasi ke {$newDept?->name} — {$validated['position_title']}",
            'effective_date' => $validated['effective_date'],
            'notes' => ($validated['reason'] ?? 'Penyesuaian organisasi.')." (Sebelumnya: {$oldDept} / {$oldPos})",
        ]);

        ActivityNotificationService::audit(
            $actor,
            'employee.transferred',
            $member->name,
            "Mutasi {$oldDept} ({$oldPos}) -> {$newDept?->name} ({$validated['position_title']}) efektif {$validated['effective_date']}",
            'User',
            $member->id
        );

        ActivityNotificationService::notify(
            $member,
            'Mutasi & Perubahan Penempatan',
            "Anda dimutasi ke divisi {$newDept?->name} sebagai {$validated['position_title']} efektif {$validated['effective_date']}.",
            'hr',
            route('app.employees.show', $member)
        );

        if ($member->manager_id) {
            $newManager = User::query()->find($member->manager_id);
            if ($newManager && $newManager->id !== $actor->id) {
                ActivityNotificationService::notify(
                    $newManager,
                    'Anggota Tim Mutasi Masuk',
                    "{$member->name} dimutasi ke tim Anda sebagai {$validated['position_title']} efektif {$validated['effective_date']}.",
                    'hr',
                    route('app.employees.show', $member)
                );
            }
        }

        return back()->with('success', "Mutasi {$member->name} ke divisi {$newDept?->name} berhasil dicatat dan dinotifikasi.");
    }
}
