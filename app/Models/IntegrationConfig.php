<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationConfig extends Model
{
    protected $fillable = [
        'tenant_id', 'provider', 'label', 'endpoint_url',
        'api_key', 'key_identifier', 'expires_at', 'revoked_at', 'rotated_at', 'last_used_at',
        'is_enabled', 'last_synced_at', 'rate_limit_per_minute',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'rotated_at' => 'datetime',
            'last_used_at' => 'datetime',
            'rate_limit_per_minute' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
