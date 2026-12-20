<?php

namespace App\Services;

use App\Models\BillingDiscount;
use App\Models\SaasInvoice;
use App\Models\SaasInvoiceLineItem;
use App\Models\SaasPayment;
use App\Models\SaasPaymentEvent;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Auditable SaaS Invoice, Atomic Voucher Redemption, Manual Payment Verification,
 * Sandbox Payment Gateway & HMAC Webhook Idempotency Service (Checkpoints 6.15–6.23 & 6.30).
 */
class SaasInvoicePaymentService
{
    /**
     * Idempotently issue an auditable SaaS invoice with exact integer line-item invariants.
     * Tax defaults to 0 bps (never automatically enabling PPN).
     *
     * @param  list<array{item_type: string, description: string, quantity: int, unit_price: int}>  $extraItems
     */
    public static function issueInvoice(
        User $actor,
        Tenant $tenant,
        ?TenantSubscription $subscription = null,
        string $billingPeriod = '',
        ?string $idempotencyKey = null,
        ?string $discountCode = null,
        int $taxRateBps = 0,
        int $creditApplied = 0,
        array $extraItems = []
    ): SaasInvoice {
        abort_unless($actor->isSuperadmin(), 403);
        $periodLabel = $billingPeriod ?: now()->format('Y-m');
        $idemKey = $idempotencyKey ?: "inv:{$tenant->id}:{$periodLabel}:".($subscription?->id ?? 'manual');

        $existing = SaasInvoice::query()->where('idempotency_key', $idemKey)->first();
        if ($existing) {
            return $existing->load('lineItems');
        }

        return DB::transaction(function () use ($actor, $tenant, $subscription, $periodLabel, $idemKey, $discountCode, $taxRateBps, $creditApplied, $extraItems): SaasInvoice {
            $billable = BillableEmployeeService::snapshot($tenant, $subscription);
            $qty = ['office' => $billable['office'], 'operators' => $billable['operators'], 'total' => $billable['billable_quantity']];

            $lines = [];
            if ($subscription && $subscription->pricingVersion) {
                $calc = PricingEngineService::calculateCharge($subscription->pricingVersion, $qty);
                $lines[] = [
                    'item_type' => 'subscription',
                    'description' => "Langganan {$subscription->plan?->name} ({$periodLabel}, {$billable['billable_quantity']} karyawan)",
                    'quantity' => max(1, $billable['billable_quantity']),
                    'unit_price' => $billable['billable_quantity'] > 0 ? intdiv($calc['interval_subtotal'], $billable['billable_quantity']) : $calc['interval_subtotal'],
                    'amount' => $calc['interval_subtotal'],
                ];
            } elseif ($extraItems === []) {
                $plan = $tenant->subscriptionPlan;
                $amt = $plan ? max((int) $plan->minimum_monthly_charge, $billable['billable_quantity'] * (int) $plan->price_per_employee) : 0;
                $lines[] = [
                    'item_type' => 'subscription',
                    'description' => 'Langganan '.($plan?->name ?? $tenant->plan_slug ?? 'Custom')." ({$periodLabel})",
                    'quantity' => max(1, $billable['billable_quantity']),
                    'unit_price' => $plan ? (int) $plan->price_per_employee : 0,
                    'amount' => $amt,
                ];
            }

            foreach ($extraItems as $item) {
                $q = max(1, (int) ($item['quantity'] ?? 1));
                $u = max(0, (int) ($item['unit_price'] ?? 0));
                $lines[] = [
                    'item_type' => (string) ($item['item_type'] ?? 'addon_recurring'),
                    'description' => (string) ($item['description'] ?? 'Add-on'),
                    'quantity' => $q,
                    'unit_price' => $u,
                    'amount' => $q * $u,
                ];
            }

            $subtotal = array_sum(array_column($lines, 'amount'));
            $discountTotal = 0;
            $appliedDiscount = null;

            if ($discountCode !== null && trim($discountCode) !== '') {
                $discount = BillingDiscount::query()->where('code', strtoupper(trim($discountCode)))->where('is_active', true)->first();
                if (! $discount) {
                    throw new RuntimeException("Kode diskon/voucher '{$discountCode}' tidak ditemukan atau nonaktif.");
                }
                if ($discount->tenant_id && (int) $discount->tenant_id !== (int) $tenant->id) {
                    throw new RuntimeException('Voucher ini tidak berlaku untuk tenant ini.');
                }
                if ($discount->expires_at && $discount->expires_at->isPast()) {
                    throw new RuntimeException('Voucher sudah kedaluwarsa.');
                }
                if ($discount->first_invoice_only && SaasInvoice::query()->where('tenant_id', $tenant->id)->exists()) {
                    throw new RuntimeException('Voucher hanya berlaku untuk invoice pertama.');
                }

                // Atomic CAS redemption claim prevents concurrent over-redemption beyond max_redemptions
                $claimed = BillingDiscount::query()
                    ->where('id', $discount->id)
                    ->where('is_active', true)
                    ->where(function ($q): void {
                        $q->whereNull('max_redemptions')
                            ->orWhereColumn('redemptions_count', '<', 'max_redemptions');
                    })
                    ->increment('redemptions_count');

                if ($claimed !== 1) {
                    throw new RuntimeException('Kuota penggunaan voucher telah habis.');
                }

                $discountTotal = $discount->discount_type === 'percentage'
                    ? PricingEngineService::applyBps($subtotal, (int) $discount->value)
                    : min($subtotal, max(0, (int) $discount->value));
                $appliedDiscount = $discount;
            }

            $taxable = max(0, $subtotal - $discountTotal);
            $taxTotal = PricingEngineService::applyBps($taxable, max(0, $taxRateBps));
            $credit = min($taxable + $taxTotal, max(0, $creditApplied));
            $total = max(0, $taxable + $taxTotal - $credit);

            $seq = SaasInvoice::query()->count() + 1001;
            $invNum = 'INV-'.now()->format('Ym').'-'.str_pad((string) $seq, 5, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3));
            $correlationId = Str::uuid()->toString();

            $invoice = SaasInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'tenant_subscription_id' => $subscription?->id,
                'pricing_version_id' => $subscription?->pricing_version_id,
                'invoice_number' => $invNum,
                'plan_slug' => $subscription?->plan?->code ?? $tenant->plan_slug ?? 'custom',
                'billing_period' => $periodLabel,
                'amount' => $total,
                'currency' => 'IDR',
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_rate_bps' => max(0, $taxRateBps),
                'tax_total' => $taxTotal,
                'credit_applied' => $credit,
                'amount_paid' => 0,
                'outstanding_balance' => $total,
                'billable_snapshot' => $billable,
                'idempotency_key' => $idemKey,
                'status' => $total === 0 ? 'Paid' : 'Issued',
                'due_date' => now()->addDays(14)->toDateString(),
                'issued_at' => now(),
                'paid_at' => $total === 0 ? now() : null,
                'correlation_id' => $correlationId,
            ]);

            foreach ($lines as $l) {
                SaasInvoiceLineItem::query()->create([
                    'saas_invoice_id' => $invoice->id,
                    'tenant_id' => $tenant->id,
                    'item_type' => $l['item_type'],
                    'description' => $l['description'],
                    'quantity' => $l['quantity'],
                    'unit_price' => $l['unit_price'],
                    'amount' => $l['amount'],
                ]);
            }

            if ($discountTotal > 0 && $appliedDiscount) {
                SaasInvoiceLineItem::query()->create([
                    'saas_invoice_id' => $invoice->id,
                    'tenant_id' => $tenant->id,
                    'item_type' => 'discount',
                    'description' => "Diskon {$appliedDiscount->code}",
                    'quantity' => 1,
                    'unit_price' => -$discountTotal,
                    'amount' => -$discountTotal,
                ]);
                DB::table('billing_discount_redemptions')->insert([
                    'billing_discount_id' => $appliedDiscount->id,
                    'tenant_id' => $tenant->id,
                    'saas_invoice_id' => $invoice->id,
                    'amount_discounted' => $discountTotal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            ActivityNotificationService::audit($actor, 'billing.invoice_issued', $invoice->invoice_number, "Tenant={$tenant->name}, total=IDR {$total}, period={$periodLabel}", 'SaasInvoice', $invoice->id);

            return $invoice->load('lineItems');
        });
    }

    /**
     * Tenant submits manual bank transfer payment — NEVER marks invoice Paid until Superadmin verifies.
     */
    public static function submitManualPayment(User $actor, SaasInvoice $invoice, int $amount, string $reference, ?string $evidencePath = null): SaasPayment
    {
        abort_if((int) $invoice->tenant_id !== (int) $actor->tenant_id, 403);
        if (in_array($invoice->status, ['Paid', 'Lunas', 'Void'], true)) {
            throw new RuntimeException('Invoice sudah lunas atau dibatalkan (Void).');
        }
        if ($amount <= 0) {
            throw new RuntimeException('Nominal pembayaran harus lebih dari nol.');
        }

        $payment = SaasPayment::query()->create([
            'tenant_id' => $invoice->tenant_id,
            'saas_invoice_id' => $invoice->id,
            'payment_method' => 'manual_transfer',
            'provider_reference' => $reference,
            'amount' => $amount,
            'currency' => $invoice->currency ?: 'IDR',
            'status' => 'pending_verification',
            'evidence_path' => $evidencePath,
            'paid_at' => now(),
            'correlation_id' => Str::uuid()->toString(),
        ]);

        ActivityNotificationService::audit($actor, 'billing.manual_payment_submitted', $invoice->invoice_number, "Ref={$reference}, amount=IDR {$amount} (menunggu verifikasi)", 'SaasPayment', $payment->id);

        return $payment;
    }

    /**
     * Superadmin verifies a pending manual payment atomically and updates invoice balance.
     */
    public static function verifyPayment(User $actor, SaasPayment $payment, bool $approve = true, ?string $reason = null): SaasPayment
    {
        abort_unless($actor->isSuperadmin(), 403);

        return DB::transaction(function () use ($actor, $payment, $approve, $reason): SaasPayment {
            $claimed = SaasPayment::query()
                ->where('id', $payment->id)
                ->where('status', 'pending_verification')
                ->update([
                    'status' => $approve ? 'verified' : 'rejected',
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                    'rejection_reason' => $approve ? null : ($reason ?: 'Ditolak oleh verifikator'),
                ]);

            if ($claimed !== 1) {
                throw new RuntimeException('Pembayaran ini sudah diverifikasi sebelumnya.');
            }

            $payment = $payment->fresh();
            if ($approve) {
                self::recalculateInvoicePaymentTotals($payment->invoice);
            }

            ActivityNotificationService::audit($actor, $approve ? 'billing.payment_verified' : 'billing.payment_rejected', "Payment #{$payment->id}", "Invoice #{$payment->saas_invoice_id}, amount=IDR {$payment->amount}", 'SaasPayment', $payment->id);

            return $payment;
        });
    }

    /**
     * Provider-independent HMAC-SHA256 Payment Webhook Processor (Sandbox / Gateway Foundation).
     * Verifies signature, currency, amount, invoice match, and unique provider_event_id idempotency.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: string, event_id: ?int}
     */
    public static function processPaymentWebhook(string $provider, string $rawBody, string $signatureHeader, string $webhookSecret): array
    {
        $expectedSig = hash_hmac('sha256', $rawBody, $webhookSecret);
        $sigValid = $signatureHeader !== '' && hash_equals($expectedSig, $signatureHeader);

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || empty($payload['event_id']) || empty($payload['invoice_number'])) {
            throw new RuntimeException('Payload webhook pembayaran tidak valid.');
        }

        $eventId = (string) $payload['event_id'];
        $invNumber = (string) $payload['invoice_number'];
        $amount = (int) ($payload['amount'] ?? 0);
        $currency = strtoupper((string) ($payload['currency'] ?? 'IDR'));
        $eventType = (string) ($payload['event_type'] ?? 'payment.settled');

        if (! $sigValid) {
            return ['ok' => false, 'status' => 'invalid_signature', 'event_id' => null];
        }

        // Idempotency check BEFORE invoice balance validation so retried webhooks for settled invoices return duplicate_ignored
        if (SaasPaymentEvent::query()->where('provider_event_id', $eventId)->exists()) {
            return ['ok' => true, 'status' => 'duplicate_ignored', 'event_id' => null];
        }

        $invoice = SaasInvoice::query()->where('invoice_number', $invNumber)->first();
        if (! $invoice) {
            return ['ok' => false, 'status' => 'unknown_invoice', 'event_id' => null];
        }
        if ($currency !== strtoupper($invoice->currency ?: 'IDR')) {
            return ['ok' => false, 'status' => 'currency_mismatch', 'event_id' => null];
        }
        if ($amount <= 0 || ($eventType === 'payment.settled' && $amount !== (int) $invoice->outstanding_balance && $amount !== (int) $invoice->amount)) {
            return ['ok' => false, 'status' => 'amount_mismatch', 'event_id' => null];
        }

        try {
            return DB::transaction(function () use ($provider, $eventId, $eventType, $invoice, $amount, $currency): array {
                $event = SaasPaymentEvent::query()->create([
                    'tenant_id' => $invoice->tenant_id,
                    'saas_invoice_id' => $invoice->id,
                    'provider' => $provider,
                    'provider_event_id' => $eventId,
                    'event_type' => $eventType,
                    'status' => 'processed',
                    'amount' => $amount,
                    'currency' => $currency,
                    'signature_valid' => true,
                    'payload_summary' => ['invoice_number' => $invoice->invoice_number, 'event_type' => $eventType],
                    'processed_at' => now(),
                ]);

                if ($eventType === 'payment.settled') {
                    $payment = SaasPayment::query()->create([
                        'tenant_id' => $invoice->tenant_id,
                        'saas_invoice_id' => $invoice->id,
                        'payment_method' => $provider,
                        'provider_reference' => $eventId,
                        'amount' => $amount,
                        'currency' => $currency,
                        'status' => 'settled',
                        'paid_at' => now(),
                        'verified_at' => now(),
                        'correlation_id' => Str::uuid()->toString(),
                    ]);
                    $event->update(['saas_payment_id' => $payment->id]);
                    self::recalculateInvoicePaymentTotals($invoice);
                }

                return ['ok' => true, 'status' => 'processed', 'event_id' => $event->id];
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' && SaasPaymentEvent::query()->where('provider_event_id', $eventId)->exists()) {
                return ['ok' => true, 'status' => 'duplicate_ignored', 'event_id' => null];
            }
            throw $e;
        }
    }

    public static function voidInvoice(User $actor, SaasInvoice $invoice, string $reason): SaasInvoice
    {
        abort_unless($actor->isSuperadmin(), 403);
        if (in_array($invoice->status, ['Paid', 'Lunas'], true)) {
            throw new RuntimeException('Invoice yang sudah lunas tidak dapat di-void; gunakan alur credit note/refund.');
        }
        $invoice->update([
            'status' => 'Void',
            'outstanding_balance' => 0,
            'voided_at' => now(),
            'payment_note' => 'VOID: '.$reason,
        ]);
        ActivityNotificationService::audit($actor, 'billing.invoice_voided', $invoice->invoice_number, "Alasan: {$reason}", 'SaasInvoice', $invoice->id);

        return $invoice->fresh();
    }

    private static function recalculateInvoicePaymentTotals(SaasInvoice $invoice): void
    {
        $paid = (int) SaasPayment::query()
            ->where('saas_invoice_id', $invoice->id)
            ->whereIn('status', ['verified', 'settled'])
            ->sum('amount');

        $outstanding = max(0, (int) $invoice->amount - $paid);
        $status = $outstanding === 0 ? 'Paid' : ($paid > 0 ? 'Partially Paid' : $invoice->status);

        $invoice->update([
            'amount_paid' => $paid,
            'outstanding_balance' => $outstanding,
            'status' => $status,
            'paid_at' => $outstanding === 0 ? ($invoice->paid_at ?? now()) : null,
        ]);
    }
}
