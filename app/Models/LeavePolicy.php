<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LeavePolicy extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'annual_quota', 'accrual_type',
        'requires_attachment', 'approval_flow', 'is_active',
    ];

    protected function casts(): array
    {
        return ['annual_quota' => 'integer', 'requires_attachment' => 'boolean', 'is_active' => 'boolean'];
    }
}
