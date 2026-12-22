<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InterviewSchedule extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_opening_id', 'job_application_id', 'applicant_id',
        'interview_type', 'title', 'interviewer_ids', 'scheduled_start_at',
        'scheduled_end_at', 'timezone', 'location', 'meeting_method',
        'meeting_link', 'candidate_instructions', 'status', 'candidate_note',
        'calendar_event_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'interviewer_ids' => 'array',
            'scheduled_start_at' => 'datetime',
            'scheduled_end_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function scorecards(): HasMany
    {
        return $this->hasMany(InterviewScorecard::class);
    }
}
