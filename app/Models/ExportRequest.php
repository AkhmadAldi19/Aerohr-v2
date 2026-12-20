<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExportRequest extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'user_id', 'domain', 'format', 'status', 'filters', 'selected_columns',
        'row_count', 'storage_path', 'original_filename', 'file_checksum', 'file_size',
        'expires_at', 'downloaded_at', 'correlation_id',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'selected_columns' => 'array',
            'expires_at' => 'datetime',
            'downloaded_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
