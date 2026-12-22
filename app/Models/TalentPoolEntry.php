<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TalentPoolEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'applicant_id', 'source_application_id', 'status', 'tags',
        'skills', 'recruiter_notes', 'consent_basis', 'consent_recorded_at',
        'retention_expires_at', 'added_by',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'skills' => 'array',
            'consent_recorded_at' => 'datetime',
            'retention_expires_at' => 'date',
        ];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }
}
