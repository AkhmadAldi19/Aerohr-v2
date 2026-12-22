<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOpening extends Model
{
    protected $fillable = [
        'tenant_id',
        'department_id',
        'manpower_request_id',
        'workflow_id',
        'title',
        'location',
        'employment_type',
        'work_arrangement',
        'required_headcount',
        'filled_headcount',
        'opens_at',
        'deadline_at',
        'recruiter_id',
        'hiring_manager_id',
        'salary_range',
        'publish_salary',
        'assessment_required',
        'medical_clearance_required',
        'description',
        'requirements',
        'required_skills',
        'min_experience_years',
        'required_education',
        'required_certifications',
        'is_open',
        'status',
        'publication_scope',
    ];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'publish_salary' => 'boolean',
            'assessment_required' => 'boolean',
            'medical_clearance_required' => 'boolean',
            'required_headcount' => 'integer',
            'filled_headcount' => 'integer',
            'min_experience_years' => 'integer',
            'opens_at' => 'date',
            'deadline_at' => 'date',
            'required_skills' => 'array',
            'required_certifications' => 'array',
        ];
    }

    public function manpowerRequest(): BelongsTo
    {
        return $this->belongsTo(ManpowerRequest::class);
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(RecruitmentWorkflow::class, 'workflow_id');
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }

    public function hiringManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hiring_manager_id');
    }

    public function isAcceptingApplications(): bool
    {
        if (! $this->is_open) {
            return false;
        }
        $status = $this->status ?: 'open';
        if ($status !== 'open') {
            return false;
        }
        if ($this->deadline_at && $this->deadline_at->endOfDay()->isPast()) {
            return false;
        }

        return true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }
}
