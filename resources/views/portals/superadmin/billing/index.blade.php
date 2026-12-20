@extends('layouts.app')

@section('title', 'Superadmin Subscription & Billing Hub')
@section('page_title', 'Subscription & Billing')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">Superadmin Subscription &amp; Billing Hub</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Manajemen paket dinamis, versi harga, langganan tenant, invoice, pembayaran &amp; analitik MRR/ARR.</p>
        </div>
        <a href="{{ route('superadmin.billing.simulator') }}" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">
            Simulasi Harga &amp; Keuntungan
        </a>
    </div>

    {{-- Authoritative Persisted Metrics (Zero Fabricated Revenue) --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">MRR (Terkontrak)</div>
            <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">IDR {{ number_format($analytics['mrr']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">ARR (Annualized)</div>
            <div class="mt-1 text-lg font-bold text-slate-900 dark:text-white">IDR {{ number_format($analytics['arr']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Pembayaran Terkumpul</div>
            <div class="mt-1 text-lg font-bold text-emerald-600">IDR {{ number_format($analytics['collected_total']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Piutang Belum Lunas</div>
            <div class="mt-1 text-lg font-bold text-amber-600">IDR {{ number_format($analytics['outstanding_receivables']) }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Create Pricing Draft --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Buat Draft Versi Harga Baru</h2>
            <p class="mt-1 text-xs text-slate-500">Draft tidak mengubah harga aktif sampai dipublikasikan secara eksplisit.</p>
            <form method="POST" action="{{ route('superadmin.billing.pricing.draft') }}" class="mt-4 space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <select name="subscription_plan_id" required class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                        @foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->code }})</option>@endforeach
                    </select>
                    <select name="pricing_model" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                        <option value="per_employee">Per Karyawan Aktif</option>
                        <option value="minimum_plus_per_employee">Minimum + Per Karyawan</option>
                        <option value="base_plus_per_employee">Base Fee + Per Karyawan</option>
                        <option value="fixed">Harga Tetap (Fixed)</option>
                        <option value="per_category">Per Kategori (Kantor vs Operator)</option>
                    </select>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <input type="number" name="price_per_employee" min="0" placeholder="Harga / Karyawan (IDR)" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    <input type="number" name="minimum_charge" min="0" placeholder="Minimum Bulanan" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    <select name="billing_interval" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                        <option value="monthly">Bulanan</option><option value="quarterly">Triwulan</option><option value="annual">Tahunan</option>
                    </select>
                </div>
                <input type="hidden" name="transition_policy" value="new_only" />
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-blue-600">Simpan Draft Harga</button>
            </form>
        </section>

        {{-- Pricing Versions --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Riwayat Versi Harga</h2>
            <div class="mt-3 space-y-2 text-xs">
                @forelse ($pricingVersions as $v)
                    <div class="flex items-center justify-between rounded-lg border border-slate-100 p-3 dark:border-slate-800">
                        <div>
                            <div class="font-semibold">{{ $v->plan?->name }} v{{ $v->version_number }} ({{ $v->pricing_model }})</div>
                            <div class="text-slate-400">IDR {{ number_format($v->price_per_employee) }}/emp &middot; Status: {{ $v->status }}</div>
                        </div>
                        @if ($v->status === 'draft')
                            <form method="POST" action="{{ route('superadmin.billing.pricing.publish', $v) }}">@csrf<button class="rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white">Publikasikan</button></form>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada versi harga kustom. Menggunakan template paket default.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
