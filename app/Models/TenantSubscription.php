<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantSubscription extends Model
{
    protected $fillable = [
        'tenant_id', 'subscription_plan_id', 'pricing_version_id', 'status', 'billing_interval',
        'quantity_policy', 'quota_policy', 'contracted_seats', 'anchor_day',
        'current_period_start', 'current_period_end', 'next_renewal_at', 'trial_ends_at',
        'grace_ends_at', 'cancel_at_period_end', 'agreed_pricing_snapshot', 'pending_change',
    ];

    protected function casts(): array
    {
        return [
            'contracted_seats' => 'integer',
            'anchor_day' => 'integer',
            'current_period_start' => 'date',
            'current_period_end' => 'date',
            'next_renewal_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'agreed_pricing_snapshot' => 'array',
            'pending_change' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function pricingVersion(): BelongsTo
    {
        return $this->belongsTo(PricingVersion::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SaasInvoice::class, 'tenant_subscription_id');
    }
}
