@extends('layouts.app')

@section('title', 'Absensi & Jadwal Shift — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Absensi &amp; Jadwal Shift</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pantau kehadiran kantor &amp; shift pabrik secara real-time.</p>
    </div>
    <form method="GET" class="flex items-center gap-2">
        <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()" class="aero-input px-3.5 py-2 text-xs font-semibold dark:[color-scheme:dark]">
    </form>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    {{-- Live Attendance Monitor --}}
    <div class="lg:col-span-8 aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Kehadiran Tanggal {{ \Carbon\Carbon::parse($date)->translatedFormat('d M Y') }}</h2>
            <span class="text-xs font-semibold text-[#0066FF] dark:text-[#FFA000] tabular-nums">{{ $logsByUser->count() }}/{{ $employees->count() }} Hadir</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#F8FAFC] dark:bg-[#111C3A] border-b border-slate-100 dark:border-slate-800 text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">
                        <th class="py-3 px-5">Karyawan</th>
                        <th class="py-3 px-4">Shift</th>
                        <th class="py-3 px-4">Masuk / Pulang</th>
                        <th class="py-3 px-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @foreach ($employees as $emp)
                        @php $log = $logsByUser->get($emp->id); @endphp
                        <tr>
                            <td class="py-3.5 px-5">
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $emp->name }}</p>
                                <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $emp->department?->name ?? '-' }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-[#475569] dark:text-slate-300">{{ $emp->workShift?->name ?? 'Reguler' }}</td>
                            <td class="py-3.5 px-4 tabular-nums font-semibold text-[#0B132B] dark:text-white">
                                {{ $log?->clock_in_at?->format('H:i') ?? '--:--' }} &ndash; {{ $log?->clock_out_at?->format('H:i') ?? '--:--' }}
                            </td>
                            <td class="py-3.5 px-4">
                                @if (! $log)
                                    <span class="px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500 text-[11px] font-semibold">Belum Absen</span>
                                @elseif ($log->status === 'Terlambat')
                                    <span class="px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-700 dark:text-[#FFA000] text-[11px] font-semibold">Terlambat</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 text-[11px] font-semibold">Hadir</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Shift Roster & Add Shift --}}
    <div class="lg:col-span-4 aero-card p-5 space-y-4">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Pola Shift Kerja</h2>
        <div class="space-y-2.5 text-xs">
            @foreach ($shifts as $s)
                <div class="p-3.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 flex items-center justify-between">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $s->name }}</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400 tabular-nums">{{ substr($s->start_time, 0, 5) }} &ndash; {{ substr($s->end_time, 0, 5) }} (Toleransi {{ $s->late_tolerance_minutes }}m)</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-md bg-[#0066FF]/10 text-[#0066FF] dark:text-sky-300 font-bold tabular-nums">{{ $s->users_count }}</span>
                </div>
            @endforeach
        </div>

        @if ($user->hasPermission('schedule.manage'))
            <form method="POST" action="{{ route('app.attendance.shifts.store') }}" class="pt-4 border-t border-slate-100 dark:border-slate-800 space-y-2.5 text-xs">
                @csrf
                <p class="font-bold text-[#0B132B] dark:text-white">Tambah Pola Shift Baru</p>
                <input type="text" name="name" required placeholder="cth. Shift Khusus Gudang" class="aero-input w-full px-3 py-2">
                <div class="grid grid-cols-2 gap-2">
                    <input type="time" name="start_time" required value="08:00" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
                    <input type="time" name="end_time" required value="16:00" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
                </div>
                <input type="number" name="late_tolerance_minutes" value="10" min="0" max="120" required class="aero-input w-full px-3 py-2" placeholder="Toleransi telat (menit)">
                <button type="submit" class="w-full py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">+ Tambah Shift</button>
            </form>
        @endif
    </div>
</div>

{{-- Antrean Koreksi Absensi --}}
<div class="aero-card overflow-hidden">
    <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
        <div>
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Pengajuan Koreksi Absensi</h2>
            <p class="text-xs text-[#475569] dark:text-slate-400">Persetujuan koreksi otomatis memperbarui log kehadiran &amp; tercatat di Audit Log.</p>
        </div>
        <span class="text-xs font-bold text-[#0066FF] dark:text-[#FFA000]">{{ $corrections->count() }} Pengajuan</span>
    </div>
    <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
        @forelse ($corrections as $corr)
            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <p class="font-bold text-[#0B132B] dark:text-white">{{ $corr->user?->name }} <span class="font-normal text-[#475569] dark:text-slate-400">({{ $corr->user?->department?->name }})</span></p>
                    <p class="text-[#475569] dark:text-slate-300 mt-0.5">
                        Tanggal <strong>{{ $corr->correction_date->format('d M Y') }}</strong> &bull;
                        Jam: <span class="tabular-nums font-semibold">{{ $corr->requested_clock_in }} &ndash; {{ $corr->requested_clock_out ?: '--:--' }}</span>
                    </p>
                    <p class="text-[#475569] dark:text-slate-400">{{ $corr->reason }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if ($corr->status === 'Menunggu HR' && $user->hasAnyPermission(['attendance.view_all', 'schedule.manage']))
                        <form method="POST" action="{{ route('app.attendance.corrections.review', $corr) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="Disetujui">
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">Setujui</button>
                        </form>
                        <form method="POST" action="{{ route('app.attendance.corrections.review', $corr) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="Ditolak">
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer">Tolak</button>
                        </form>
                    @else
                        <span class="px-2.5 py-1 rounded-full font-bold {{ $corr->status === 'Disetujui' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400' : ($corr->status === 'Ditolak' ? 'bg-rose-500/15 text-rose-600' : 'bg-amber-500/15 text-amber-700') }}">
                            {{ $corr->status }}
                        </span>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-6 text-center text-slate-400 italic">Belum ada pengajuan koreksi absensi.</p>
        @endforelse
    </div>
</div>
@endsection
