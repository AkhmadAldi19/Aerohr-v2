<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ApprovalAuthority extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'workflow_type', 'stage_order', 'stage_name',
        'approver_type', 'approver_role_slug', 'approver_user_id',
        'department_id', 'min_amount', 'max_amount', 'allow_self_approval',
        'workflow_version', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'stage_order' => 'integer',
            'min_amount' => 'integer',
            'max_amount' => 'integer',
            'allow_self_approval' => 'boolean',
            'workflow_version' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
