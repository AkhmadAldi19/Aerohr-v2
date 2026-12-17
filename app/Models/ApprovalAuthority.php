<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ApprovalAuthority extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'workflow_type', 'stage_order', 'stage_name',
        'approver_role_slug', 'min_amount', 'max_amount', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'stage_order' => 'integer',
            'min_amount' => 'integer',
            'max_amount' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
