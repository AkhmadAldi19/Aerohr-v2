<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'user_id', 'domain', 'template_version', 'original_filename', 'storage_path',
        'file_checksum', 'file_format', 'conflict_policy', 'execution_mode', 'blank_policy',
        'status', 'validation_version', 'total_rows', 'valid_rows', 'invalid_rows',
        'duplicate_rows', 'warning_rows', 'created_rows', 'updated_rows', 'skipped_rows',
        'failed_rows', 'correlation_id', 'confirmed_at', 'completed_at',
        'preview_summary', 'reconciliation_summary',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'preview_summary' => 'array',
            'reconciliation_summary' => 'array',
        ];
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRowResult::class);
    }
}
