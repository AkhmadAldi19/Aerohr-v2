<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assessment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'title', 'description', 'instructions', 'category',
        'duration_minutes', 'availability_start', 'availability_end', 'max_attempts',
        'passing_score', 'randomize_questions', 'randomize_options',
        'require_manual_review', 'show_result_to_candidate', 'status',
        'current_version', 'draft_config', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'availability_start' => 'datetime',
            'availability_end' => 'datetime',
            'max_attempts' => 'integer',
            'passing_score' => 'float',
            'randomize_questions' => 'boolean',
            'randomize_options' => 'boolean',
            'require_manual_review' => 'boolean',
            'show_result_to_candidate' => 'boolean',
            'current_version' => 'integer',
            'draft_config' => 'array',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AssessmentVersion::class);
    }

    public function latestVersion(): ?AssessmentVersion
    {
        return $this->versions()->orderByDesc('version_number')->first();
    }
}
