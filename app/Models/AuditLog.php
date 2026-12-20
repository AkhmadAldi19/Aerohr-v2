<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'action',
        'log_channel',
        'correlation_id',
        'outcome',
        'entity_type',
        'entity_id',
        'target_label',
        'details',
        'safe_changes',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'safe_changes' => 'array',
        ];
    }

    /**
     * Application-layer append-only enforcement (Checkpoint 4F.13).
     * Prevents ordinary update or delete operations on security audit & activity records.
     */
    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new \RuntimeException('AuditLog records are append-only and cannot be updated via application workflows.');
        });

        static::deleting(static function (): void {
            throw new \RuntimeException('AuditLog records are append-only and cannot be deleted via application workflows.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
