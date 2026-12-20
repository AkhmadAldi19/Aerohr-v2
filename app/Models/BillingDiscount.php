<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingDiscount extends Model
{
    protected $fillable = [
        'code', 'name', 'discount_type', 'value', 'max_redemptions', 'redemptions_count',
        'tenant_id', 'first_invoice_only', 'is_active', 'starts_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_redemptions' => 'integer',
            'redemptions_count' => 'integer',
            'first_invoice_only' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
