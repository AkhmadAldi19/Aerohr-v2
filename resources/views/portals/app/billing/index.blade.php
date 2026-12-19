@extends('layouts.app')

@section('title', 'Paket & Tagihan SaaS — AEROHR HRIS')

@section('content')
@php
    $assignedPlan = $tenant->subscriptionPlan;
    $currentPlan = $planCatalog[$tenant->plan_slug] ?? $planCatalog['growth'];
    $planDisplayName = $assignedPlan ? $assignedPlan->name : ('Legacy: ' . $currentPlan['name']);
    $usagePct = $tenant->max_employees > 0 ? min(100, (int) round(($activeEmployees / $tenant->max_employees) * 100)) : 0;
@endphp

<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Billing &amp; Langganan SaaS</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Paket &amp; Tagihan Perusahaan</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pantau kuota karyawan aktif, status langganan, konfirmasi transfer, dan cetak Invoice PDF resmi.</p>
        </div>
        <span class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#0066FF]/10 text-[#0066FF] text-xs font-bold self-start">
            Paket Aktif: {{ $planDisplayName }}
        </span>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Paket Berlangganan</p>
            <div class="flex items-baseline justify-between mt-1.5">
                <p class="text-2xl font-extrabold text-[#0066FF] uppercase">{{ $planDisplayName }}</p>
                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $tenant->is_active ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-rose-500/10 text-rose-500' }}">
                    {{ $tenant->is_active ? 'Aktif' : 'Suspend' }}
                </span>
            </div>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-1">{{ $currentPlan['desc'] }}</p>
        </div>

        <div class="aero-card p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Kuota Karyawan Aktif</p>
                <span class="text-xs font-bold text-[#0B132B] dark:text-white tabular-nums">{{ $activeEmployees }} / {{ $tenant->max_employees }}</span>
            </div>
            <div class="mt-3 h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                <div class="h-full rounded-full bg-[#0066FF]" style="width: {{ $usagePct }}%"></div>
            </div>
            <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-2">Terpakai {{ $usagePct }}% dari batas paket {{ $currentPlan['name'] }}.</p>
        </div>

        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Tagihan Belum Lunas</p>
            @php
                $unpaidTotal = $invoices->where('status', '!=', 'Lunas')->sum('amount');
                $unpaidCount = $invoices->where('status', '!=', 'Lunas')->count();
            @endphp
            <p class="text-2xl font-extrabold {{ $unpaidCount > 0 ? 'text-[#FFA000]' : 'text-emerald-600 dark:text-emerald-400' }} mt-1.5 tabular-nums">
                Rp {{ number_format($unpaidTotal, 0, ',', '.') }}
            </p>
            <p class="text-[11px] text-[#475569] dark:text-slate-400 mt-1">
                {{ $unpaidCount > 0 ? "{$unpaidCount} invoice menunggu pembayaran / verifikasi" : 'Seluruh tagihan sudah lunas' }}
            </p>
        </div>
    </div>

    {{-- Invoice List --}}
    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Riwayat Tagihan &amp; Invoice ({{ $invoices->count() }})</h2>
                <p class="text-xs text-[#475569] dark:text-slate-400">Transfer ke BCA <strong>8820-9910-22</strong> a.n. PT AEROHR Teknologi Nusantara, lalu kirim catatan konfirmasi.</p>
            </div>
        </div>

        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($invoices as $inv)
                @php
                    $badge = match ($inv->status) {
                        'Lunas' => 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                        'Menunggu Verifikasi' => 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
                        default => 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
                    };
                @endphp
                <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-extrabold text-sm text-[#0B132B] dark:text-white">{{ $inv->invoice_number }}</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $badge }}">{{ $inv->status }}</span>
                            <span class="uppercase text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[#475569] dark:text-slate-300">{{ $inv->plan_slug }}</span>
                        </div>
                        <p class="text-[#475569] dark:text-slate-400">
                            Periode: <strong class="text-[#0B132B] dark:text-slate-200">{{ $inv->billing_period }}</strong>
                            &bull; Jatuh Tempo: <strong>{{ $inv->due_date->format('d M Y') }}</strong>
                            @if ($inv->paid_at)
                                &bull; Lunas: <strong>{{ $inv->paid_at->format('d M Y H:i') }}</strong>
                            @endif
                        </p>
                        @if ($inv->payment_note)
                            <p class="text-[11px] text-[#0066FF] dark:text-blue-400">Catatan Transfer: {{ $inv->payment_note }}</p>
                        @endif
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <p class="text-base font-extrabold text-[#0B132B] dark:text-white tabular-nums">
                            Rp {{ number_format($inv->amount, 0, ',', '.') }}
                        </p>

                        <a href="{{ route('app.billing.print', $inv) }}" target="_blank"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-[#0B132B] dark:text-white font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition text-center">
                            Cetak Invoice PDF
                        </a>

                        @if ($inv->status !== 'Lunas')
                            <form method="POST" action="{{ route('app.billing.confirm', $inv) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="payment_note" required placeholder="Ref transfer (mis. BCA #1234)"
                                    value="{{ old('payment_note', $inv->payment_note) }}"
                                    class="aero-input px-3 py-2 text-xs w-48">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer whitespace-nowrap">
                                    Konfirmasi Bayar
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs text-slate-400">Belum ada tagihan SaaS yang diterbitkan.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
