<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BillingV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole']);
        $tenant = $user->tenant;

        $activeEmployees = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->count();

        $invoices = SaasInvoice::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();

        $planCatalog = [
            'starter' => ['name' => 'Starter', 'price' => 0, 'quota' => 10, 'desc' => 'Tim kecil & startup awal'],
            'growth' => ['name' => 'Growth', 'price' => 12000, 'quota' => 150, 'desc' => 'Otomatisasi HR, Payroll & Project'],
            'enterprise' => ['name' => 'Enterprise', 'price' => 25000, 'quota' => 1000, 'desc' => 'Korporasi multi-cabang & SLA 24/7'],
        ];

        return view('portals.app.billing.index', [
            'user' => $user,
            'tenant' => $tenant,
            'activeEmployees' => $activeEmployees,
            'invoices' => $invoices,
            'planCatalog' => $planCatalog,
        ]);
    }

    public function confirmPayment(Request $request, SaasInvoice $invoice): RedirectResponse
    {
        $user = $request->user();
        abort_if($invoice->tenant_id !== $user->tenant_id, 403);

        if ($invoice->status === 'Lunas') {
            return back()->withErrors(['payment_note' => 'Invoice ini sudah berstatus Lunas.']);
        }

        $validated = $request->validate([
            'payment_note' => ['required', 'string', 'max:255'],
        ]);

        $invoice->update([
            'status' => 'Menunggu Verifikasi',
            'payment_note' => $validated['payment_note'],
        ]);

        $superadmins = User::query()->where('account_type', 'superadmin')->get();
        foreach ($superadmins as $admin) {
            AppNotification::query()->create([
                'tenant_id' => $invoice->tenant_id,
                'user_id' => $admin->id,
                'category' => 'billing',
                'title' => "Konfirmasi Pembayaran {$invoice->invoice_number}",
                'message' => "{$user->tenant->name} mengirim bukti transfer: {$validated['payment_note']}.",
                'action_url' => route('superadmin.dashboard'),
            ]);
        }

        return back()->with('success', "Konfirmasi pembayaran untuk {$invoice->invoice_number} terkirim. Menunggu verifikasi Superadmin.");
    }

    public function printInvoice(Request $request, SaasInvoice $invoice): View
    {
        $user = $request->user();
        abort_if(! $user->isSuperadmin() && $invoice->tenant_id !== $user->tenant_id, 403);

        return view('portals.app.billing.print', [
            'invoice' => $invoice->load('tenant'),
        ]);
    }

    public function superadminStoreInvoice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'plan_slug' => ['required', Rule::in(['starter', 'growth', 'enterprise'])],
            'billing_period' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'integer', 'min:0'],
            'due_date' => ['required', 'date'],
        ]);

        $seq = SaasInvoice::query()->count() + 101;
        $invoiceNumber = 'INV-'.now()->format('Ym').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        SaasInvoice::query()->create([
            'tenant_id' => $validated['tenant_id'],
            'invoice_number' => $invoiceNumber,
            'plan_slug' => $validated['plan_slug'],
            'billing_period' => $validated['billing_period'],
            'amount' => $validated['amount'],
            'status' => 'Belum Bayar',
            'due_date' => $validated['due_date'],
        ]);

        return back()->with('success', "Invoice {$invoiceNumber} berhasil diterbitkan.");
    }

    public function superadminVerify(Request $request, SaasInvoice $invoice): RedirectResponse
    {
        $invoice->update([
            'status' => 'Lunas',
            'paid_at' => now(),
        ]);

        $tenant = $invoice->tenant;
        if ($tenant && ! $tenant->is_active) {
            $tenant->update(['is_active' => true]);
        }

        if ($tenant) {
            $recipients = User::query()
                ->where('tenant_id', $tenant->id)
                ->where('account_type', 'company')
                ->whereHas('companyRole', fn ($q) => $q->whereIn('slug', ['owner', 'finance_payroll']))
                ->get();

            foreach ($recipients as $recipient) {
                AppNotification::query()->create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $recipient->id,
                    'category' => 'billing',
                    'title' => "Invoice {$invoice->invoice_number} Lunas",
                    'message' => "Pembayaran periode {$invoice->billing_period} telah diverifikasi oleh Superadmin.",
                    'action_url' => route('app.billing.index'),
                ]);
            }
        }

        return back()->with('success', "Invoice {$invoice->invoice_number} berhasil diverifikasi Lunas.");
    }
}
