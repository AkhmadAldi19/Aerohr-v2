@extends('layouts.app')

@section('title', 'Production Monitoring & Rekap — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#FFA000]">Operasional Pabrik &bull; Production Monitoring</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-0.5">Monitoring &amp; Rekap Produksi</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400">Pantau Target vs Actual, Reject/Defect, Downtime, dan rekap berdasarkan shift, area, line, serta periode.</p>
        </div>
        @if ($canManage)
            <a href="{{ route('factory.monitoring.export-csv', request()->query()) }}"
                class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-bold shadow-md shadow-[#0066FF]/20 self-start sm:self-auto">
                Ekspor Rekap CSV
            </a>
        @endif
    </div>

    {{-- Filter Rekap per Shift, Area, Line & Periode --}}
    <form method="GET" class="aero-card p-4 grid grid-cols-2 md:grid-cols-6 gap-2.5 text-xs">
        <select name="shift_id" class="aero-input px-3 py-2">
            <option value="">Semua Shift</option>
            @foreach ($shifts as $sh)
                <option value="{{ $sh->id }}" @selected((string) $filters['shift_id'] === (string) $sh->id)>{{ $sh->name }}</option>
            @endforeach
        </select>
        <select name="location_id" class="aero-input px-3 py-2">
            <option value="">Semua Area/Lokasi</option>
            @foreach ($locations as $loc)
                <option value="{{ $loc->id }}" @selected((string) $filters['location_id'] === (string) $loc->id)>{{ $loc->name }}</option>
            @endforeach
        </select>
        <select name="line_area" class="aero-input px-3 py-2">
            <option value="">Semua Line</option>
            @foreach ($lines as $ln)
                <option value="{{ $ln }}" @selected($filters['line_area'] === $ln)>{{ $ln }}</option>
            @endforeach
        </select>
        <input type="date" name="from_date" value="{{ $filters['from_date'] }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
        <input type="date" name="to_date" value="{{ $filters['to_date'] }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-bold cursor-pointer">Terapkan Filter</button>
    </form>

    {{-- KPI Ringkas Mobile-First --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="aero-card p-4">
            <p class="text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">Target vs Actual</p>
            <p class="text-xl font-extrabold text-[#0B132B] dark:text-white mt-1 tabular-nums">
                {{ number_format($summary['total_actual']) }} <span class="text-xs font-semibold text-slate-400">/ {{ number_format($summary['total_target']) }}</span>
            </p>
            <p class="text-xs font-bold text-[#0066FF] mt-0.5 tabular-nums">{{ $summary['achievement_pct'] }}% Tercapai</p>
        </div>
        <div class="aero-card p-4">
            <p class="text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">Reject / Defect</p>
            <p class="text-xl font-extrabold text-rose-600 dark:text-rose-400 mt-1 tabular-nums">{{ number_format($summary['total_reject']) }}</p>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Quality Yield: <strong>{{ $summary['yield_pct'] }}%</strong></p>
        </div>
        <div class="aero-card p-4">
            <p class="text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">Total Downtime</p>
            <p class="text-xl font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $summary['total_downtime'] }} <span class="text-xs font-semibold">menit</span></p>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Akumulasi henti mesin/line</p>
        </div>
        <div class="aero-card p-4">
            <p class="text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">Total Shift Terecord</p>
            <p class="text-xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $plans->count() }}</p>
            <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">Rencana shift aktif &amp; selesai</p>
        </div>
    </div>

    {{-- Ringkasan Per Shift & Line --}}
    <div class="space-y-3">
        @forelse ($plans as $plan)
            @php
                $actual = (int) $plan->logs->sum('actual_output');
                $reject = (int) $plan->logs->sum('reject_output');
                $downtime = (int) $plan->logs->sum('downtime_minutes');
                $reasons = $plan->logs->pluck('downtime_reason')->filter()->unique()->implode(', ');
                $pct = $plan->target_output > 0 ? min(100, (int) round(($actual / $plan->target_output) * 100)) : 0;
            @endphp
            <div class="aero-card p-4 space-y-2.5 text-xs">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-extrabold text-sm text-[#0B132B] dark:text-white">{{ $plan->line_area }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-sky-300 font-bold">{{ $plan->shift?->name }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[#475569] dark:text-slate-300 font-semibold">{{ $plan->plan_date?->format('d M Y') }}</span>
                            <span class="px-2 py-0.5 rounded-full {{ $plan->status === 'Selesai' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400' : 'bg-amber-500/15 text-amber-700 dark:text-[#FFA000]' }} font-bold">{{ $plan->status }}</span>
                        </div>
                        <p class="text-[#475569] dark:text-slate-400 mt-0.5">
                            SOP: <strong>{{ $plan->sop_title }}</strong> &bull; Mandor: {{ $plan->supervisor?->name ?? '-' }}
                            @if ($plan->location) &bull; Area: {{ $plan->location->name }} @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($canManage)
                            <form method="POST" action="{{ route('factory.plans.status', $plan) }}" class="flex items-center gap-1.5">
                                @csrf @method('PATCH')
                                <select name="status" class="aero-input px-2.5 py-1.5 text-xs font-semibold">
                                    @foreach (['Aktif', 'Berjalan', 'Selesai', 'Tertunda'] as $st)
                                        <option value="{{ $st }}" @selected($plan->status === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-bold cursor-pointer">Simpan</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="w-full h-2.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full bg-[#0066FF]" style="width: {{ $pct }}%"></div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                    <div class="p-2 rounded-lg bg-[#F8FAFC] dark:bg-[#111C3A]">
                        <span class="text-slate-400">Actual / Target:</span>
                        <strong class="block text-[#0B132B] dark:text-white tabular-nums">{{ $actual }} / {{ $plan->target_output }} {{ $plan->output_unit }} ({{ $pct }}%)</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-[#F8FAFC] dark:bg-[#111C3A]">
                        <span class="text-slate-400">Reject / Defect:</span>
                        <strong class="block text-rose-600 dark:text-rose-400 tabular-nums">{{ $reject }} {{ $plan->output_unit }}</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-[#F8FAFC] dark:bg-[#111C3A]">
                        <span class="text-slate-400">Downtime:</span>
                        <strong class="block text-[#FFA000] tabular-nums">{{ $downtime }} menit</strong>
                    </div>
                    <div class="p-2 rounded-lg bg-[#F8FAFC] dark:bg-[#111C3A]">
                        <span class="text-slate-400">Alasan Downtime:</span>
                        <strong class="block text-[#0B132B] dark:text-white truncate">{{ $reasons ?: 'Tidak ada downtime' }}</strong>
                    </div>
                </div>
            </div>
        @empty
            <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada data produksi untuk filter yang dipilih.</div>
        @endforelse
    </div>
</div>
@endsection
