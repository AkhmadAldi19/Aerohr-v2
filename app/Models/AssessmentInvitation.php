<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentInvitation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_opening_id', 'job_application_id', 'applicant_id',
        'assessment_id', 'assessment_version_id', 'token_hash', 'available_from',
        'deadline_at', 'duration_minutes', 'max_attempts', 'status',
        'invited_by', 'invited_at', 'revoked_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'available_from' => 'datetime',
            'deadline_at' => 'datetime',
            'duration_minutes' => 'integer',
            'max_attempts' => 'integer',
            'invited_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(AssessmentVersion::class, 'assessment_version_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }
}
