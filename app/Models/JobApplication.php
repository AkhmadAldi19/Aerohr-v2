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
        'workflow_id',
        'workflow_version',
        'ai_score',
        'match_score',
        'match_breakdown',
        'match_version',
        'stage',
        'ats_status',
        'screening_draft_decision',
        'screening_draft_notes',
        'screening_draft_criteria',
        'screening_draft_by',
        'screening_outcome',
        'screening_committed_at',
        'screening_committed_by',
        'final_decision',
        'final_decision_reason',
        'final_decided_by',
        'final_decided_at',
        'medical_status',
        'medical_notes',
        'medical_document_path',
        'medical_updated_by',
        'medical_updated_at',
        'candidate_profile_snapshot',
        'row_version',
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
            'match_score' => 'float',
            'match_breakdown' => 'array',
            'screening_draft_criteria' => 'array',
            'screening_committed_at' => 'datetime',
            'final_decided_at' => 'datetime',
            'medical_updated_at' => 'datetime',
            'candidate_profile_snapshot' => 'array',
            'row_version' => 'integer',
            'workflow_version' => 'integer',
            'offering_salary' => 'integer',
            'interview_at' => 'datetime',
            'interview_score' => 'integer',
            'onboarding_docs_submitted' => 'boolean',
            'onboarding_docs_validated' => 'boolean',
            'onboarding_checklist' => 'array',
        ];
    }

    public function stageHistories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ApplicationStageHistory::class);
    }

    public function assessmentInvitations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssessmentInvitation::class);
    }

    public function interviewSchedules(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InterviewSchedule::class);
    }

    public function offers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    public function onboardingChecklistRecord(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OnboardingChecklist::class);
    }

    public function activation(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(RecruitmentEmployeeActivation::class);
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
