@extends('layouts.app')

@section('title', 'Manajemen Kontrak & Masa Percobaan — AEROHR')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Phase 7M &bull; Contract Lifecycle Engine</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-0.5">Ringkasan Kontrak, Training &amp; Masa Percobaan</h1>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Pantau masa berlaku perjanjian kerja, jadwal evaluasi, pengajuan perpanjangan, dan pengingat otomatis perusahaan.</p>
        </div>
        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('app.contracts.create') }}" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold">
                    + Buat Draft Kontrak
                </a>
                <a href="{{ route('app.contracts.reminders') }}" class="px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-[#0B132B] dark:text-slate-200">
                    Pengingat Pintar
                </a>
            </div>
        @endif
    </div>

    @include('contracts._nav')

    {{-- Phase 7K KPI Strip (Clickable Drill-Down Cards — H.18) --}}
    <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3">
        <a href="{{ route('app.contracts.index', ['status' => 'active']) }}" class="aero-card p-4 border-l-4 border-[#0066FF] hover:ring-1 hover:ring-[#0066FF]/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Kontrak Aktif</p>
            <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">{{ $kpis['active_contracts'] }}</p>
        </a>
        <a href="{{ route('app.contracts.lifecycle', ['type' => 'training']) }}" class="aero-card p-4 border-l-4 border-sky-500 hover:ring-1 hover:ring-sky-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Dalam Training</p>
            <p class="text-2xl font-extrabold text-sky-600 dark:text-sky-400 mt-1 tabular-nums">{{ $kpis['in_training'] }}</p>
        </a>
        <a href="{{ route('app.contracts.lifecycle', ['type' => 'probation']) }}" class="aero-card p-4 border-l-4 border-indigo-500 hover:ring-1 hover:ring-indigo-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Masa Probation</p>
            <p class="text-2xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{{ $kpis['in_probation'] }}</p>
        </a>
        <a href="{{ route('app.contracts.index', ['expiring' => '30']) }}" class="aero-card p-4 border-l-4 border-amber-500 hover:ring-1 hover:ring-amber-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Berakhir &le; 30 Hari</p>
            <p class="text-2xl font-extrabold text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{{ $kpis['expiring_30d'] }}</p>
        </a>
        <a href="{{ route('app.contracts.index', ['expiring' => 'expired']) }}" class="aero-card p-4 border-l-4 border-rose-500 hover:ring-1 hover:ring-rose-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Kontrak Berakhir</p>
            <p class="text-2xl font-extrabold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{{ $kpis['expired_contracts'] }}</p>
        </a>
        <a href="{{ route('app.contracts.evaluations') }}" class="aero-card p-4 border-l-4 border-violet-500 hover:ring-1 hover:ring-violet-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Evaluasi Draft</p>
            <p class="text-2xl font-extrabold text-violet-600 dark:text-violet-400 mt-1 tabular-nums">{{ $kpis['evaluations_awaiting'] }}</p>
        </a>
        <a href="{{ route('app.contracts.renewals') }}" class="aero-card p-4 border-l-4 border-emerald-500 hover:ring-1 hover:ring-emerald-500/40 transition block">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Menunggu Approval</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $kpis['renewals_pending'] }}</p>
        </a>
    </div>

    @if (! empty($legacyUnreconciledCount) && $canManage)
        <div class="aero-card p-4 border border-amber-300/60 dark:border-amber-700/60 bg-amber-50/70 dark:bg-amber-950/20 text-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <p class="font-bold text-amber-900 dark:text-amber-300">Data Kontrak Legacy Memerlukan Konfirmasi HR ({{ $legacyUnreconciledCount }} karyawan)</p>
                    <p class="text-[11px] text-amber-800 dark:text-amber-200/80 mt-0.5">Karyawan berikut masih menggunakan data legacy profil dan belum memiliki rekaman pada modul kontrak baru. Sistem tidak memfabrikasi tanggal mulai atau nomor kontrak legal.</p>
                </div>
                <a href="{{ route('app.contracts.create') }}" class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold shrink-0 text-center">Input Kontrak Resmi</a>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Upcoming Contract Expirations --}}
        <div class="lg:col-span-7 aero-card p-5">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Kontrak Akan Berakhir (&le; 90 Hari)</h2>
                <a href="{{ route('app.contracts.index', ['expiring' => '30']) }}" class="text-xs font-semibold text-[#0066FF] hover:underline">Lihat Semua</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-700 text-[#475569] dark:text-slate-400">
                            <th class="py-2 pr-3">Karyawan</th>
                            <th class="py-2 pr-3">No. Kontrak</th>
                            <th class="py-2 pr-3">Berakhir</th>
                            <th class="py-2 text-right">Sisa Hari</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($upcomingExpirations as $c)
                            @php $days = $c->daysRemaining(null, $timezone); @endphp
                            <tr>
                                <td class="py-2.5 pr-3 min-w-0 max-w-[200px]">
                                    <a href="{{ route('app.contracts.show', $c) }}" class="font-bold text-[#0B132B] dark:text-white hover:text-[#0066FF] break-words">{{ $c->employee?->name }}</a>
                                    <div class="text-[11px] text-slate-500 truncate">{{ $c->department?->name ?? '-' }}</div>
                                </td>
                                <td class="py-2.5 pr-3 font-mono text-[11px]">{{ $c->contract_number }}</td>
                                <td class="py-2.5 pr-3">{{ $c->end_date?->format('d M Y') }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($days !== null && $days < 0)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">Lewat {{ abs($days) }} hr</span>
                                    @elseif ($days !== null && $days <= 7)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700">H-{{ $days }}</span>
                                    @elseif ($days !== null && $days <= 30)
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">H-{{ $days }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-100 text-sky-700">H-{{ $days }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-6 text-center text-slate-400">Belum ada kontrak aktif yang mendekati tanggal berakhir.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Pending Renewal Approvals & Recent Approved --}}
        <div class="lg:col-span-5 space-y-5">
            <div class="aero-card p-5">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Keputusan Perpanjangan Menunggu</h2>
                    <a href="{{ route('app.contracts.renewals') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">Kelola</a>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                    @forelse ($pendingRenewals as $r)
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $r->employee?->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ $r->contract?->contract_number }} &bull; {{ $r->decisionLabel() }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800">{{ $r->statusLabel() }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-slate-400 text-center">Tidak ada pengajuan perpanjangan yang tertunda.</p>
                    @endforelse
                </div>
            </div>

            <div class="aero-card p-5">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white mb-3">Evaluasi Training &amp; Probation Mendatang</h2>
                <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                    @forelse ($upcomingTraining->merge($upcomingProbation)->sortBy('planned_end_date')->take(6) as $p)
                        <div class="py-2.5 flex items-center justify-between gap-2">
                            <div>
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $p->employee?->name }}</p>
                                <p class="text-[11px] text-slate-500">{{ ucfirst($p->period_type) }}: {{ $p->title }} &bull; Target {{ $p->planned_end_date?->format('d M Y') }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-700">{{ $p->statusLabel() }}</span>
                        </div>
                    @empty
                        <p class="py-4 text-slate-400 text-center">Belum ada periode training atau probation aktif.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
