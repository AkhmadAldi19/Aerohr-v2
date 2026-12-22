<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AssessmentQuestion extends Model
{
    use BelongsToTenant;

    public const TYPES = [
        'single_choice', 'multiple_select', 'true_false',
        'short_answer', 'essay', 'case_study', 'file_submission',
    ];

    protected $fillable = [
        'tenant_id', 'category', 'topic', 'difficulty', 'question_type', 'question_text',
        'options', 'correct_answer', 'max_score', 'explanation', 'grading_rubric',
        'tags', 'is_active', 'version', 'author_id',
    ];

    protected $hidden = ['correct_answer', 'grading_rubric', 'explanation'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_answer' => 'array',
            'tags' => 'array',
            'max_score' => 'float',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }
}
