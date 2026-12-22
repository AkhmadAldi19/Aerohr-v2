<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateProfile extends Model
{
    protected $fillable = [
        'user_id', 'full_name', 'phone', 'location', 'summary', 'highest_education',
        'education', 'experience', 'experience_years', 'skills', 'certifications',
        'portfolio_url', 'cv_path', 'supporting_docs', 'salary_expectation',
        'availability_date', 'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'education' => 'array',
            'experience' => 'array',
            'experience_years' => 'integer',
            'skills' => 'array',
            'certifications' => 'array',
            'supporting_docs' => 'array',
            'salary_expectation' => 'integer',
            'availability_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
