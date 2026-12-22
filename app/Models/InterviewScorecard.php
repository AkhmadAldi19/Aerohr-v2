<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewScorecard extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'interview_schedule_id', 'job_application_id', 'interviewer_id',
        'criteria_scores', 'total_score', 'notes', 'recommendation', 'status', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'criteria_scores' => 'array',
            'total_score' => 'float',
            'submitted_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(InterviewSchedule::class, 'interview_schedule_id');
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
