<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class DataRetentionPolicy extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'data_class', 'classification', 'retention_days', 'legal_hold', 'auto_purge_enabled', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'legal_hold' => 'boolean',
            'auto_purge_enabled' => 'boolean',
        ];
    }
}
