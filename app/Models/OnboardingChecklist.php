<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingChecklist extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'job_application_id', 'applicant_id', 'template_type',
        'items', 'progress_percent', 'completed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'progress_percent' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}
