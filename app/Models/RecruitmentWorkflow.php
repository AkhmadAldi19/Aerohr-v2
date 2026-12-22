<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class RecruitmentWorkflow extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'preset_key', 'version', 'is_default', 'is_active', 'stages', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'stages' => 'array',
        ];
    }
}
