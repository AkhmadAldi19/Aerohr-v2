@extends('layouts.app')

@section('title', 'Simulasi Harga & Keuntungan — Superadmin')
@section('page_title', 'Simulasi Harga & Keuntungan')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">Simulasi Harga &amp; Keuntungan (Pricing &amp; Profit Simulator)</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Terisolasi 100% dari billing aktif. Harga contoh (IDR 3.000 / 7.000 / 12.000) hanya untuk simulasi, bukan harga produksi.</p>
        </div>
        <a href="{{ route('superadmin.billing.index') }}" class="rounded-lg border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-200">&larr; Kembali ke Billing Hub</a>
    </div>

    {{-- KPI Summary Cards --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Perusahaan / Karyawan</div>
            <div class="mt-1 text-base font-bold text-slate-900 dark:text-white">{{ $summary['companies'] }} / {{ number_format($summary['billable_employees']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Estimasi Pendapatan / Bln</div>
            <div class="mt-1 text-base font-bold text-blue-600">IDR {{ number_format($summary['mrr']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Biaya Gateway + Operasional</div>
            <div class="mt-1 text-base font-bold text-rose-600">IDR {{ number_format($summary['total_modeled_expenses']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Estimasi Surplus Operasi</div>
            <div class="mt-1 text-base font-bold text-emerald-600">IDR {{ number_format($summary['estimated_operating_surplus']) }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">Break-Even Revenue</div>
            <div class="mt-1 text-base font-bold text-slate-900 dark:text-white">{{ $summary['break_even_revenue'] !== null ? 'IDR '.number_format($summary['break_even_revenue']) : 'N/A' }}</div>
        </div>
    </div>

    {{-- Plan Breakdown & Save Scenario --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Rincian Pendapatan per Paket (Simulasi)</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-left text-xs">
                    <thead class="border-b border-slate-200 text-slate-500 dark:border-slate-800"><tr><th class="py-2">Paket</th><th class="py-2">Perusahaan</th><th class="py-2">Karyawan</th><th class="py-2">Net / Bulan</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($summary['plan_breakdown'] as $pb)
                            <tr><td class="py-2 font-semibold">{{ $pb['name'] }}</td><td class="py-2">{{ $pb['companies'] }}</td><td class="py-2">{{ number_format($pb['employees']) }}</td><td class="py-2 font-mono">IDR {{ number_format($pb['net_revenue']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Simpan &amp; Bandingkan Skenario</h2>
            <form method="POST" action="{{ route('superadmin.billing.simulator.save') }}" class="mt-3 space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <input type="text" name="name" required placeholder="Nama skenario (mis. Base Case 2026)" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    <select name="label" class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                        <option value="base_case">Base Case</option><option value="conservative">Conservative</option><option value="optimistic">Optimistic</option><option value="launch">Launch Pricing</option>
                    </select>
                </div>
                <input type="hidden" name="plans_json" value='@json($plansInput)' />
                <input type="hidden" name="expenses_json" value='@json($expensesInput)' />
                <input type="hidden" name="assumptions_json" value='@json($assumptionsInput)' />
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Simpan Skenario Simulasi</button>
            </form>
            @if ($scenarios->isNotEmpty())
                <div class="mt-4 space-y-2 text-xs">
                    @foreach ($scenarios as $sc)
                        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800">
                            <a href="{{ route('superadmin.billing.simulator', ['scenario_id' => $sc->id]) }}" class="font-semibold text-blue-600">{{ $sc->name }} ({{ $sc->label }})</a>
                            <a href="{{ route('superadmin.billing.simulator.export', $sc) }}" class="text-slate-500 hover:underline">Export CSV</a>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    {{-- 12-Month Growth Projection --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Proyeksi Pertumbuhan ({{ count($projection) }} Bulan — Ilustratif)</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-xs">
                <thead class="border-b border-slate-200 text-slate-500 dark:border-slate-800"><tr><th class="py-2">Bulan</th><th class="py-2">Perusahaan</th><th class="py-2">Karyawan</th><th class="py-2">Pendapatan</th><th class="py-2">Beban</th><th class="py-2">Surplus</th><th class="py-2">Kumulatif</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($projection as $row)
                        <tr>
                            <td class="py-1.5 font-mono">M{{ $row['month'] }}</td>
                            <td class="py-1.5">{{ $row['ending_companies'] }}</td>
                            <td class="py-1.5">{{ number_format($row['billable_employees']) }}</td>
                            <td class="py-1.5 font-mono">IDR {{ number_format($row['recurring_revenue']) }}</td>
                            <td class="py-1.5 font-mono text-rose-600">IDR {{ number_format($row['operating_expenses']) }}</td>
                            <td class="py-1.5 font-mono text-emerald-600">IDR {{ number_format($row['operating_surplus']) }}</td>
                            <td class="py-1.5 font-mono font-semibold">IDR {{ number_format($row['cumulative_surplus']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
