<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentResponse extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'assessment_attempt_id', 'question_id', 'answer_payload',
        'file_path', 'is_correct', 'score', 'max_score', 'grader_id',
        'grader_notes', 'graded_at', 'seq',
    ];

    protected function casts(): array
    {
        return [
            'question_id' => 'integer',
            'answer_payload' => 'array',
            'is_correct' => 'boolean',
            'score' => 'float',
            'max_score' => 'float',
            'graded_at' => 'datetime',
            'seq' => 'integer',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'assessment_attempt_id');
    }
}
