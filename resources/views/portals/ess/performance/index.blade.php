@extends('layouts.app')

@section('title', 'Evaluasi Kinerja Saya — AEROHR v2')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">KPI &amp; Feedback Pribadi</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Evaluasi Kinerja Saya</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pantau riwayat skor KPI berkala serta catatan pengembangan dari atasan dan HR.</p>
        </div>
        <div class="aero-card px-4 py-2.5 flex items-center gap-3 self-start">
            <span class="text-xs text-[#475569] dark:text-slate-400">Rata-rata Skor</span>
            <span class="text-lg font-extrabold text-[#0066FF] tabular-nums">{{ $avgScore }} / 100</span>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($reviews as $rev)
            <div class="aero-card p-5 space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="text-sm font-extrabold text-[#0B132B] dark:text-white">Periode {{ $rev->period_label }}</span>
                        <p class="text-[11px] text-slate-400">Penilai: {{ $rev->reviewer?->name ?? 'Manajemen' }} &bull; {{ $rev->created_at->format('d M Y') }}</p>
                    </div>
                    <span class="px-3 py-1 rounded-full font-extrabold text-xs bg-[#0066FF]/10 text-[#0066FF] tabular-nums">
                        {{ $rev->score }}/100 &bull; {{ $rev->rating }}
                    </span>
                </div>
                @if ($rev->goals_achieved)
                    <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
                        <p class="font-bold text-[#0B132B] dark:text-white mb-0.5">Pencapaian Utama</p>
                        <p class="text-[#475569] dark:text-slate-300">{{ $rev->goals_achieved }}</p>
                    </div>
                @endif
                @if ($rev->feedback)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60">
                        <p class="font-bold text-[#0B132B] dark:text-white mb-0.5">Umpan Balik &amp; Arahan</p>
                        <p class="text-[#475569] dark:text-slate-300">{{ $rev->feedback }}</p>
                    </div>
                @endif
            </div>
        @empty
            <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada hasil evaluasi kinerja yang dirilis untuk Anda.</div>
        @endforelse
    </div>
</div>
@endsection
