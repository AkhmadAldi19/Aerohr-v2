<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingVersion extends Model
{
    protected $fillable = [
        'subscription_plan_id', 'tenant_id', 'version_number', 'status', 'pricing_model',
        'currency', 'billing_interval', 'fixed_price', 'base_fee', 'price_per_employee',
        'office_employee_price', 'factory_operator_price', 'minimum_charge', 'included_employees',
        'volume_tiers', 'transition_policy', 'effective_date', 'published_at', 'published_by',
        'retired_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'fixed_price' => 'integer',
            'base_fee' => 'integer',
            'price_per_employee' => 'integer',
            'office_employee_price' => 'integer',
            'factory_operator_price' => 'integer',
            'minimum_charge' => 'integer',
            'included_employees' => 'integer',
            'volume_tiers' => 'array',
            'effective_date' => 'date',
            'published_at' => 'datetime',
            'retired_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
