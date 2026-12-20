@extends('layouts.app')

@section('title', 'Portal Billing & Langganan Perusahaan')
@section('page_title', 'Billing Perusahaan')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">{{ session('success') }}</div>
    @endif

    <div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-white">Portal Billing &amp; Langganan — {{ $tenant->name }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Ringkasan paket aktif, jumlah karyawan billable, kuota, dan riwayat tagihan perusahaan Anda.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Paket Aktif</div>
            <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ $tenant->subscriptionPlan?->name ?? strtoupper((string) $tenant->plan_slug) }}</div>
            <div class="text-xs text-slate-400">Status: {{ $subscription?->status ?? 'legacy_active' }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Karyawan Billable / Kuota</div>
            <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ $billable['billable_quantity'] }} / {{ $billable['quota_limit'] }}</div>
            <div class="text-xs text-slate-400">Kantor: {{ $billable['office'] }} &middot; Operator: {{ $billable['operators'] }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Perpanjangan Berikutnya</div>
            <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ $subscription?->next_renewal_at?->format('d M Y') ?? 'Belum Dijadwalkan' }}</div>
        </div>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Riwayat Invoice Perusahaan</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-xs">
                <thead class="border-b border-slate-200 text-slate-500 dark:border-slate-800"><tr><th class="py-2">No Invoice</th><th class="py-2">Periode</th><th class="py-2">Total</th><th class="py-2">Sisa Tagihan</th><th class="py-2">Status</th><th class="py-2">Aksi</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($invoices as $inv)
                        <tr>
                            <td class="py-2 font-mono">{{ $inv->invoice_number }}</td>
                            <td class="py-2">{{ $inv->billing_period }}</td>
                            <td class="py-2 font-mono">IDR {{ number_format($inv->amount) }}</td>
                            <td class="py-2 font-mono">IDR {{ number_format($inv->outstanding_balance ?? $inv->amount) }}</td>
                            <td class="py-2"><span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold dark:bg-slate-800">{{ $inv->status }}</span></td>
                            <td class="py-2"><a href="{{ route('app.billing.print', $inv) }}" class="text-blue-600 hover:underline">Lihat Invoice</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-slate-400">Belum ada tagihan diterbitkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
