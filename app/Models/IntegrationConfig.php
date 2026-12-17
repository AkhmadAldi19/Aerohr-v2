<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationConfig extends Model
{
    protected $fillable = [
        'tenant_id', 'provider', 'label', 'endpoint_url',
        'api_key', 'is_enabled', 'last_synced_at',
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'last_synced_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
