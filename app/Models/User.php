<?php

namespace App\Models;

use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'tenant_id',
        'company_role_id',
        'department_id',
        'position_id',
        'office_location_id',
        'work_shift_id',
        'manager_id',
        'name',
        'email',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_required',
        'password_changed_at',
        'account_type',
        'access_scope',
        'employee_code',
        'position_title',
        'base_salary',
        'salary_basis',
        'daily_rate',
        'hourly_rate',
        'bank_name',
        'bank_account',
        'annual_leave_quota',
        'is_active',
        'employment_status',
        'contract_type',
        'contract_end_date',
        'onboarding_stage',
        'join_date',
        'exit_date',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'base_salary' => 'integer',
            'daily_rate' => 'integer',
            'hourly_rate' => 'integer',
            'annual_leave_quota' => 'integer',
            'join_date' => 'date',
            'exit_date' => 'date',
            'contract_end_date' => 'date',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_required' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function companyRole(): BelongsTo
    {
        return $this->belongsTo(CompanyRole::class, 'company_role_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function officeLocation(): BelongsTo
    {
        return $this->belongsTo(OfficeLocation::class, 'office_location_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function workShift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }

    public function attendanceLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    public function careerLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CareerLog::class)->latest('effective_date');
    }

    public function isSuperadmin(): bool
    {
        return $this->account_type === 'superadmin';
    }

    public function isApplicant(): bool
    {
        return $this->account_type === 'applicant';
    }

    public function isManagementPortal(): bool
    {
        return $this->account_type === 'company'
            && $this->companyRole?->portal_access === 'management';
    }

    public function hasPermission(string $permission): bool
    {
        // v3 Security: Superadmin is strictly isolated from tenant operational permissions
        if ($this->isSuperadmin() || $this->isApplicant()) {
            return false;
        }

        return (bool) $this->companyRole?->hasPermission($permission);
    }

    public function effectiveScope(): string
    {
        return AccessScope::effectiveScope($this);
    }

    public function canAccessUser(User $target): bool
    {
        return AccessScope::canAccessUser($this, $target);
    }

    public function isFactoryRole(): bool
    {
        return in_array($this->roleSlug(), ['factory_supervisor', 'factory_operator'], true)
            || ($this->department?->isFieldMode() && ! $this->hasPermission('workspace.view_all'));
    }

    /**
     * @param  list<string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    public function roleSlug(): string
    {
        if ($this->isSuperadmin()) {
            return 'superadmin';
        }
        if ($this->isApplicant()) {
            return 'applicant';
        }

        return $this->companyRole?->slug ?? 'employee';
    }

    public function roleLabel(): string
    {
        if ($this->isSuperadmin()) {
            return 'Superadmin Platform';
        }
        if ($this->isApplicant()) {
            return 'Pelamar Kerja';
        }

        return $this->companyRole?->name ?? 'Karyawan';
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1).substr($parts[1], 0, 1));
        }

        return strtoupper(substr((string) $this->name, 0, 2));
    }

    public function homeUrl(): string
    {
        if ($this->isSuperadmin()) {
            return route('superadmin.dashboard');
        }
        if ($this->isApplicant()) {
            return route('applicant.dashboard');
        }
        if ($this->roleSlug() === 'hr_staff') {
            return route('hr.workspace');
        }
        if ($this->isManagementPortal()) {
            return route('app.dashboard');
        }

        return route('ess.dashboard');
    }
}
