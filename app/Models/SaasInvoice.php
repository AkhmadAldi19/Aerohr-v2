<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasInvoice extends Model
{
    protected $fillable = [
        'tenant_id', 'tenant_subscription_id', 'pricing_version_id', 'invoice_number', 'plan_slug', 'billing_period',
        'amount', 'currency', 'subtotal', 'discount_total', 'tax_rate_bps', 'tax_total', 'credit_applied',
        'amount_paid', 'outstanding_balance', 'billable_snapshot', 'idempotency_key',
        'status', 'payment_note', 'due_date', 'paid_at', 'issued_at', 'voided_at', 'correlation_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'tax_rate_bps' => 'integer',
            'tax_total' => 'integer',
            'credit_applied' => 'integer',
            'amount_paid' => 'integer',
            'outstanding_balance' => 'integer',
            'billable_snapshot' => 'array',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function lineItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SaasInvoiceLineItem::class, 'saas_invoice_id');
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SaasPayment::class, 'saas_invoice_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
