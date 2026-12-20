<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaasPaymentEvent extends Model
{
    protected $fillable = [
        'tenant_id', 'saas_invoice_id', 'saas_payment_id', 'provider', 'provider_event_id',
        'event_type', 'status', 'amount', 'currency', 'signature_valid', 'payload_summary', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'signature_valid' => 'boolean',
            'payload_summary' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
