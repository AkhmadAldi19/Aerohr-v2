<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitmentEmployeeActivation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_application_id', 'job_opening_id', 'job_offer_id',
        'applicant_id', 'activated_user_id', 'employee_code', 'effective_start_date',
        'department_id', 'company_role_id', 'payroll_group_id', 'shift_name',
        'activated_by', 'activated_at', 'preview_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'effective_start_date' => 'date',
            'activated_at' => 'datetime',
            'preview_snapshot' => 'array',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function activatedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_user_id');
    }
}
