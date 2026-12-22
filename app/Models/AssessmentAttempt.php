<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentAttempt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'assessment_invitation_id', 'job_application_id', 'applicant_id',
        'assessment_version_id', 'attempt_number', 'question_order', 'started_at',
        'server_deadline_at', 'submitted_at', 'status', 'objective_score',
        'subjective_score', 'total_score', 'max_score', 'passed',
        'pending_manual_review', 'reviewed_by', 'reviewed_at', 'reviewer_notes',
        'integrity_events', 'response_seq',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'question_order' => 'array',
            'started_at' => 'datetime',
            'server_deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'objective_score' => 'float',
            'subjective_score' => 'float',
            'total_score' => 'float',
            'max_score' => 'float',
            'passed' => 'boolean',
            'pending_manual_review' => 'boolean',
            'reviewed_at' => 'datetime',
            'integrity_events' => 'array',
            'response_seq' => 'integer',
        ];
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(AssessmentInvitation::class, 'assessment_invitation_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssessmentVersion::class, 'assessment_version_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(AssessmentResponse::class);
    }

    public function remainingSeconds(): int
    {
        if ($this->status !== 'in_progress') {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->server_deadline_at, false));
    }
}
