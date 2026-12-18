<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LeavePolicy extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'category', 'annual_quota', 'accrual_type',
        'is_paid', 'carry_forward_limit', 'expiry_months', 'eligibility_months',
        'requires_attachment', 'approval_flow', 'effective_date', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'annual_quota' => 'integer',
            'is_paid' => 'boolean',
            'carry_forward_limit' => 'integer',
            'expiry_months' => 'integer',
            'eligibility_months' => 'integer',
            'requires_attachment' => 'boolean',
            'effective_date' => 'date',
            'is_active' => 'boolean',
        ];
    }
}
