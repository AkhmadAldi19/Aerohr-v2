<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManpowerRequest extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'submitted', 'under_review', 'approved', 'rejected', 'returned', 'cancelled'];

    protected $fillable = [
        'tenant_id', 'department_id', 'position_title', 'requested_headcount', 'allocated_headcount',
        'employment_type', 'work_location', 'target_start_date', 'request_type', 'request_reason',
        'job_requirements', 'budget_min', 'budget_max', 'supporting_document_path', 'status',
        'requester_id', 'approved_by', 'approved_at', 'decision_notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_headcount' => 'integer',
            'allocated_headcount' => 'integer',
            'budget_min' => 'integer',
            'budget_max' => 'integer',
            'target_start_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(JobOpening::class, 'manpower_request_id');
    }

    public function remainingHeadcount(): int
    {
        return max(0, (int) $this->requested_headcount - (int) $this->allocated_headcount);
    }
}
