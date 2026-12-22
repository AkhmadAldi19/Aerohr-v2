<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOffer extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_opening_id', 'job_application_id', 'applicant_id',
        'official_document_id', 'version', 'parent_offer_id', 'position_title',
        'department_id', 'employment_type', 'work_location', 'proposed_start_date',
        'salary_basis', 'compensation_amount', 'allowances', 'benefits_summary',
        'probation_terms', 'offer_conditions', 'expires_at', 'status',
        'prepared_by', 'approved_by', 'approved_at', 'issued_at',
        'candidate_response', 'candidate_response_at', 'candidate_response_note',
        'negotiation_payload',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'proposed_start_date' => 'date',
            'compensation_amount' => 'integer',
            'allowances' => 'array',
            'expires_at' => 'datetime',
            'approved_at' => 'datetime',
            'issued_at' => 'datetime',
            'candidate_response_at' => 'datetime',
            'negotiation_payload' => 'array',
        ];
    }

    public function officialDocument(): BelongsTo
    {
        return $this->belongsTo(OfficialDocument::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function jobOpening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }
}
