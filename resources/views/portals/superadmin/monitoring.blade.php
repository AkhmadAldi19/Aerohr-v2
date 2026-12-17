@extends('layouts.app')

@section('title', 'System Monitoring — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#FFA000]">Superadmin Platform • System Monitoring</span>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Pemantauan Kesehatan &amp; Aktivitas Platform</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Metrik agregat lintas platform tanpa mengakses data operasional pribadi perusahaan klien.</p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Tenant Aktif / Total</p><p class="text-2xl font-extrabold text-emerald-600 mt-1 tabular-nums">{{ $stats['tenants_active'] }} / {{ $stats['tenants_total'] }}</p></div>
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Total Akun Terdaftar</p><p class="text-2xl font-extrabold text-[#0066FF] mt-1 tabular-nums">{{ $stats['users_total'] }}</p></div>
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Absensi Tercatat Hari Ini</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $stats['attendance_today'] }}</p></div>
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Total Payroll Runs</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $stats['payroll_runs_total'] }}</p></div>
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Total Entri Audit Log</p><p class="text-2xl font-extrabold mt-1 tabular-nums">{{ $stats['audit_logs_total'] }}</p></div>
        <div class="aero-card p-5"><p class="text-xs text-slate-400 font-semibold">Runtime Stack</p><p class="text-sm font-extrabold text-[#0066FF] mt-2">PHP {{ PHP_VERSION }} &bull; Laravel {{ app()->version() }}</p></div>
    </div>

    <div class="aero-card overflow-hidden">
        <div class="p-4 border-b border-slate-100 dark:border-slate-800"><h2 class="text-sm font-bold">Stream Audit Log Terbaru</h2></div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            @forelse ($recentAudits as $aud)
                <div class="p-3.5 flex flex-wrap justify-between gap-2">
                    <div><strong class="text-[#0B132B] dark:text-white">{{ $aud->action }}</strong> <span class="text-slate-400">&bull; {{ $aud->target_label }}</span></div>
                    <span class="text-[11px] text-slate-400">{{ $aud->created_at->diffForHumans() }}</span>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400">Belum ada aktivitas audit.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
