@extends('layouts.app')

@section('title', 'Approval Cuti, Lembur & Klaim — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Pusat Approval Bertingkat</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Alur persetujuan 2 lapis: <strong>Level 1 (Manager / Mandor)</strong> &rarr; <strong>Level 2 (HR / Finance / Owner)</strong>.</p>
    </div>
    <div class="inline-flex p-1 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-xs font-semibold self-start">
        <a href="{{ route('app.approvals.index', ['tab' => 'leaves']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'leaves' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Cuti &amp; Izin ({{ $leaves->count() }})</a>
        <a href="{{ route('app.approvals.index', ['tab' => 'overtimes']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'overtimes' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Lembur ({{ $overtimes->count() }})</a>
        <a href="{{ route('app.approvals.index', ['tab' => 'claims']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'claims' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Klaim ({{ $claims->count() }})</a>
        <a href="{{ route('app.approvals.index', ['tab' => 'resigns']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'resigns' ? 'bg-rose-600 text-white' : 'text-[#475569] dark:text-slate-400' }}">Resign ({{ ($resigns ?? collect())->count() }})</a>
    </div>
</div>

@php
    $badge = fn (string $st) => match ($st) {
        'Disetujui', 'Dibayar' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
        'Ditolak' => 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
        'Menunggu HR', 'Menunggu Finance' => 'bg-[#0066FF]/15 text-[#0066FF] dark:text-sky-300',
        default => 'bg-[#FFA000]/15 text-[#FFA000]',
    };
@endphp

@if ($tab === 'leaves')
    <div class="space-y-3">
        @forelse ($leaves as $item)
            <div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $item->user?->name }}</span>
                        <span class="text-[#475569] dark:text-slate-400">&bull; {{ $item->user?->department?->name }}</span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold {{ $badge($item->status) }}">{{ $item->status }}</span>
                    </div>
                    <p class="font-semibold text-[#0066FF] dark:text-sky-400">{{ $item->type }} &bull; {{ $item->start_date->translatedFormat('d M') }} &ndash; {{ $item->end_date->translatedFormat('d M Y') }} ({{ $item->days_count }} hari)</p>
                    <p class="text-[#475569] dark:text-slate-300">{{ $item->reason }}</p>
                </div>

                @if (in_array($item->status, ['Menunggu Manager', 'Menunggu HR'], true))
                    @php
                        $canAct = ($item->status === 'Menunggu Manager' && $user->hasAnyPermission(['leave.approve_l1', 'leave.approve_final']))
                            || ($item->status === 'Menunggu HR' && $user->hasPermission('leave.approve_final'));
                    @endphp
                    @if ($canAct)
                        <div class="flex items-center gap-2 shrink-0">
                            <form method="POST" action="{{ route('app.approvals.leaves.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="approve">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">
                                    {{ $item->status === 'Menunggu Manager' && ! $user->hasPermission('leave.approve_final') ? 'Setujui L1 (Teruskan ke HR)' : 'Setujui Final' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('app.approvals.leaves.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="reject">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Tolak</button>
                            </form>
                        </div>
                    @endif
                @endif
            </div>
        @empty
            <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada pengajuan cuti atau izin.</div>
        @endforelse
    </div>
@elseif ($tab === 'overtimes')
    <div class="space-y-3">
        @forelse ($overtimes as $item)
            <div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $item->user?->name }}</span>
                        <span class="text-[#475569] dark:text-slate-400">&bull; {{ $item->user?->department?->name }}</span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold {{ $badge($item->status) }}">{{ $item->status }}</span>
                    </div>
                    <p class="font-semibold text-[#FFA000]">{{ $item->overtime_date->translatedFormat('d M Y') }} &bull; {{ substr($item->start_time, 0, 5) }}–{{ substr($item->end_time, 0, 5) }} ({{ $item->hours }} jam)</p>
                    <p class="text-[#475569] dark:text-slate-300">{{ $item->reason }}</p>
                </div>

                @if (in_array($item->status, ['Menunggu Manager', 'Menunggu HR'], true))
                    @php
                        $canAct = ($item->status === 'Menunggu Manager' && $user->hasAnyPermission(['leave.approve_l1', 'leave.approve_final']))
                            || ($item->status === 'Menunggu HR' && $user->hasPermission('leave.approve_final'));
                    @endphp
                    @if ($canAct)
                        <div class="flex items-center gap-2 shrink-0">
                            <form method="POST" action="{{ route('app.approvals.overtimes.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="approve">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">
                                    {{ $item->status === 'Menunggu Manager' && ! $user->hasPermission('leave.approve_final') ? 'Setujui L1 (Mandor/Mgr)' : 'Setujui Final' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('app.approvals.overtimes.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="reject">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Tolak</button>
                            </form>
                        </div>
                    @endif
                @endif
            </div>
        @empty
            <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada pengajuan lembur.</div>
        @endforelse
    </div>
@elseif ($tab === 'claims')
    <div class="space-y-3">
        @forelse ($claims as $item)
            <div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $item->user?->name }}</span>
                        <span class="text-[#475569] dark:text-slate-400">&bull; {{ $item->category }}</span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold {{ $badge($item->status) }}">{{ $item->status }}</span>
                    </div>
                    <p class="font-bold text-sm text-[#0066FF] dark:text-sky-400 tabular-nums">Rp {{ number_format($item->amount, 0, ',', '.') }} &bull; {{ $item->claim_date->translatedFormat('d M Y') }}</p>
                    <p class="text-[#475569] dark:text-slate-300">{{ $item->description }}</p>
                </div>

                @if (in_array($item->status, ['Menunggu Manager', 'Menunggu Finance'], true))
                    @php
                        $canAct = ($item->status === 'Menunggu Manager' && $user->hasAnyPermission(['claim.approve_l1', 'claim.approve_final']))
                            || ($item->status === 'Menunggu Finance' && $user->hasPermission('claim.approve_final'));
                    @endphp
                    @if ($canAct)
                        <div class="flex items-center gap-2 shrink-0">
                            <form method="POST" action="{{ route('app.approvals.claims.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="approve">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">
                                    {{ $item->status === 'Menunggu Manager' && ! $user->hasPermission('claim.approve_final') ? 'Setujui L1 (Teruskan Finance)' : 'Setujui Finance' }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('app.approvals.claims.review', $item) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="decision" value="reject">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-600 dark:text-rose-400 font-semibold cursor-pointer">Tolak</button>
                            </form>
                        </div>
                    @endif
                @endif
            </div>
        @empty
            <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada pengajuan klaim.</div>
        @endforelse
    </div>
@else
    <div class="space-y-3">
        @forelse ($resigns ?? [] as $item)
            <div class="aero-card p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $item->user?->name }}</span>
                        <span class="px-2 py-0.5 rounded-md bg-rose-500/10 text-rose-600 font-bold">Pengunduran Diri (Resign)</span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold {{ $badge($item->status) }}">{{ $item->status }}</span>
                    </div>
                    <p class="font-semibold text-[#475569] dark:text-slate-300">Hari Kerja Terakhir: {{ $item->last_working_day->translatedFormat('d M Y') }}</p>
                    <p class="text-[#475569] dark:text-slate-400">{{ $item->reason }}</p>
                </div>

                @if ($item->status === 'Menunggu Manager')
                    <div class="flex items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('app.offboarding.l1-review', $item) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="decision" value="approve">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">Setujui L1 (Teruskan ke HR)</button>
                        </form>
                        <form method="POST" action="{{ route('app.offboarding.l1-review', $item) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="decision" value="reject">
                            <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-500/10 text-rose-600 font-semibold cursor-pointer">Batalkan</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada pengajuan resign.</div>
        @endforelse
    </div>
@endif
@endsection
