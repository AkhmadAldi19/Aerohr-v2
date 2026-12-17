<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    protected $fillable = [
        'tenant_id',
        'job_opening_id',
        'applicant_id',
        'ai_score',
        'stage',
        'cover_note',
        'cv_path',
        'offering_salary',
        'hr_note',
        'interview_at',
        'interview_location',
        'interview_score',
        'interview_result',
        'interview_notes',
        'offer_status',
        'onboarding_docs_submitted',
        'onboarding_docs_validated',
        'onboarding_validated_by',
        'onboarding_checklist',
        'onboarded_user_id',
    ];

    protected function casts(): array
    {
        return [
            'ai_score' => 'integer',
            'offering_salary' => 'integer',
            'interview_at' => 'datetime',
            'interview_score' => 'integer',
            'onboarding_docs_submitted' => 'boolean',
            'onboarding_docs_validated' => 'boolean',
            'onboarding_checklist' => 'array',
        ];
    }

    public function jobOpening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarding_validated_by');
    }

    public function onboardedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'onboarded_user_id');
    }
}
