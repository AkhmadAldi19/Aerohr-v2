@extends('layouts.app')

@section('title', 'Laporan Kontrak & Evaluasi — AEROHR')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Laporan Kontrak, Training &amp; Keputusan Perpanjangan</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400">Laporan tenant-scoped dengan ekspor PDF (Phase 7I DomPDF) dan CSV aman formula.</p>
        </div>
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="{{ route('app.contracts.reports', array_merge(request()->query(), ['format' => 'pdf'])) }}" class="px-3.5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold">Ekspor PDF</a>
            <a href="{{ route('app.contracts.reports', array_merge(request()->query(), ['format' => 'csv'])) }}" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold">Ekspor CSV</a>
        </div>
    </div>

    @include('contracts._nav')

    <form method="GET" action="{{ route('app.contracts.reports') }}" class="aero-card p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
        <select name="report" class="aero-input px-3 py-2">
            <option value="active_contracts" @selected($reportType === 'active_contracts')>Kontrak Aktif</option>
            <option value="expiring_30d" @selected($reportType === 'expiring_30d')>Kontrak Berakhir &le; 30 Hari</option>
            <option value="expired" @selected($reportType === 'expired')>Kontrak Sudah Berakhir</option>
        </select>
        <select name="department_id" class="aero-input px-3 py-2">
            <option value="">Semua Divisi</option>
            @foreach ($departments as $d)
                <option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        <select name="agreement_type" class="aero-input px-3 py-2">
            <option value="">Semua Klasifikasi</option>
            @foreach (\App\Models\EmployeeContract::AGREEMENT_TYPES as $k => $v)
                <option value="{{ $k }}" @selected(request('agreement_type') === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Terapkan Filter</button>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
        <div class="aero-card p-4"><p class="text-slate-500">Total Kontrak Terfilter</p><p class="text-xl font-extrabold mt-1">{{ $contracts->count() }}</p></div>
        <div class="aero-card p-4"><p class="text-slate-500">Periode Training/Probation</p><p class="text-xl font-extrabold mt-1">{{ $periods->count() }}</p></div>
        <div class="aero-card p-4"><p class="text-slate-500">Keputusan Perpanjangan</p><p class="text-xl font-extrabold mt-1">{{ $renewals->count() }}</p></div>
        <div class="aero-card p-4"><p class="text-slate-500">Evaluasi Menunggu Finalisasi</p><p class="text-xl font-extrabold mt-1">{{ $pendingEvals->count() }}</p></div>
    </div>

    <div class="aero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700">
                    <tr>
                        <th class="px-4 py-3">No. Kontrak</th>
                        <th class="px-4 py-3">Karyawan</th>
                        <th class="px-4 py-3">Divisi</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($contracts as $c)
                        <tr>
                            <td class="px-4 py-2.5 font-mono">{{ $c->contract_number }}</td>
                            <td class="px-4 py-2.5 font-bold">{{ $c->employee?->name }}</td>
                            <td class="px-4 py-2.5">{{ $c->department?->name ?? '-' }}</td>
                            <td class="px-4 py-2.5">{{ $c->agreementTypeLabel() }}</td>
                            <td class="px-4 py-2.5">{{ $c->start_date?->format('d M Y') }} &ndash; {{ $c->end_date ? $c->end_date->format('d M Y') : 'Tetap' }}</td>
                            <td class="px-4 py-2.5">{{ $c->statusLabel() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Tidak ada data sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
