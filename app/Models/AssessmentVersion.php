<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentVersion extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'assessment_id', 'version_number', 'duration_minutes',
        'passing_score', 'max_score', 'snapshot_payload', 'published_by', 'published_at',
    ];

    protected $hidden = ['snapshot_payload'];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'duration_minutes' => 'integer',
            'passing_score' => 'float',
            'max_score' => 'float',
            'snapshot_payload' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * Candidate-safe question projection: NEVER exposes correct_answer, grading_rubric, or explanation!
     *
     * @return list<array<string, mixed>>
     */
    public function candidateSafeQuestions(?array $orderedIds = null): array
    {
        $raw = (array) ($this->snapshot_payload['questions'] ?? []);
        $byId = [];
        foreach ($raw as $q) {
            $byId[(int) $q['id']] = [
                'id' => (int) $q['id'],
                'section' => (string) ($q['section'] ?? 'General'),
                'question_type' => (string) $q['question_type'],
                'question_text' => (string) $q['question_text'],
                'options' => (array) ($q['options'] ?? []),
                'max_score' => (float) ($q['max_score'] ?? 0),
            ];
        }
        if ($orderedIds) {
            $ordered = [];
            foreach ($orderedIds as $qid) {
                if (isset($byId[(int) $qid])) {
                    $ordered[] = $byId[(int) $qid];
                }
            }

            return $ordered;
        }

        return array_values($byId);
    }
}
