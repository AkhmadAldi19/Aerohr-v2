@extends('layouts.app')

@section('title', 'Beranda Karyawan — AEROHR v2')

@section('content')
@php
    $isFactory = $department?->isFieldMode() ?? false;
@endphp

<div class="max-w-3xl mx-auto space-y-5">
    {{-- Greeting & Live Clock-In / Clock-Out --}}
    <div class="rounded-2xl bg-gradient-to-br from-[#0066FF] to-[#0B132B] text-white p-6 shadow-lg space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/15 text-[11px] font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FFA000]"></span>
                    {{ $isFactory ? 'Mode Pabrik / Lapangan (Ringkas)' : 'Mode Perkantoran' }}
                </span>
                <h1 class="text-xl sm:text-2xl font-extrabold mt-2">Halo, {{ explode(' ', $user->name)[0] }}!</h1>
                <p class="text-xs sm:text-sm text-blue-100 mt-1">
                    {{ $user->position_title }} &bull; {{ $department?->name ?? '-' }}
                    @if ($user->workShift)
                        &bull; {{ $user->workShift->name }} ({{ substr($user->workShift->start_time, 0, 5) }}–{{ substr($user->workShift->end_time, 0, 5) }})
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('ess.clock') }}" enctype="multipart/form-data" class="flex flex-col sm:items-end gap-2 shrink-0">
                @csrf
                @if (! $todayLog)
                    <input type="hidden" name="lat" id="essLat">
                    <input type="hidden" name="lng" id="essLng">
                    <div class="flex flex-wrap items-center gap-2">
                        <select name="mood" class="px-3 py-1.5 rounded-xl bg-white/15 border border-white/25 text-xs font-semibold text-white outline-none">
                            <option value="semangat" class="text-slate-900">🔥 Semangat</option>
                            <option value="fokus" class="text-slate-900">🎯 Fokus</option>
                            <option value="santai" class="text-slate-900">😌 Santai</option>
                            <option value="lelah" class="text-slate-900">😴 Sedikit Lelah</option>
                        </select>
                        <label class="px-3 py-1.5 rounded-xl bg-white/15 border border-white/25 text-[11px] font-semibold text-white cursor-pointer hover:bg-white/25">
                            📷 Selfie (Opsional)
                            <input type="file" name="selfie" accept="image/*" capture="user" class="hidden">
                        </label>
                    </div>
                    <button type="submit" class="px-5 py-3 rounded-xl bg-[#FFA000] hover:bg-amber-500 text-[#0B132B] text-xs font-extrabold shadow-lg transition cursor-pointer">
                        Absen Masuk (GPS)
                    </button>
                    <script>
                        if (navigator.geolocation) {
                            navigator.geolocation.getCurrentPosition((pos) => {
                                document.getElementById('essLat').value = pos.coords.latitude.toFixed(7);
                                document.getElementById('essLng').value = pos.coords.longitude.toFixed(7);
                            }, () => {});
                        }
                    </script>
                @elseif (! $todayLog->clock_out_at)
                    <span class="text-[11px] text-emerald-200 font-semibold">Masuk: {{ $todayLog->clock_in_at->format('H:i') }} ({{ $todayLog->status }})</span>
                    <button type="submit" class="px-5 py-3 rounded-xl bg-white text-[#0066FF] hover:bg-blue-50 text-xs font-extrabold shadow-lg transition cursor-pointer">
                        Absen Pulang Sekarang
                    </button>
                @else
                    <span class="px-3.5 py-2 rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-100 text-xs font-bold">
                        ✓ Selesai ({{ $todayLog->clock_in_at->format('H:i') }} – {{ $todayLog->clock_out_at->format('H:i') }})
                    </span>
                @endif
            </form>
        </div>
    </div>

    {{-- 4 Quick Mobile-First Action Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5 text-center">
        <div class="aero-card p-4">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Jadwal Shift</p>
            <p class="text-sm font-extrabold text-[#0066FF] mt-1">{{ $user->workShift?->name ?? 'Reguler' }}</p>
        </div>
        <div class="aero-card p-4">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Kuota Cuti</p>
            <p class="text-sm font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $user->annual_leave_quota }} Hari</p>
        </div>
        <a href="{{ route('ess.requests') }}" class="aero-card p-4 hover:border-[#0066FF] transition">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Pengajuan Aktif</p>
            <p class="text-sm font-extrabold text-[#FFA000] mt-1 tabular-nums">{{ $pendingRequests ?? 0 }} Pending</p>
        </a>
        <a href="{{ route('ess.payslips.index') }}" class="aero-card p-4 hover:border-[#0066FF] transition">
            <p class="text-[11px] font-semibold text-[#475569] dark:text-slate-400">Slip Gaji</p>
            <p class="text-sm font-extrabold text-purple-600 dark:text-purple-400 mt-1">Lihat &amp; PDF</p>
        </a>
    </div>

    {{-- Role-Specific Action Area: Simple Mobile-First Factory vs Office My Tasks --}}
    @if ($isFactory)
        <div class="grid grid-cols-2 gap-3 text-xs">
            <a href="{{ route('factory.instructions') }}" class="aero-card p-4 hover:border-[#0066FF] transition">
                <p class="font-extrabold text-sm text-[#0066FF]">📋 Instruksi Kerja</p>
                <p class="text-[11px] text-slate-400 mt-0.5">{{ $activeFactoryPlan?->sop_title ?? 'Lihat SOP & target shift' }}</p>
            </a>
            <a href="{{ route('factory.checklist') }}" class="aero-card p-4 hover:border-[#0066FF] transition">
                <p class="font-extrabold text-sm text-emerald-600">✅ Checklist &amp; Output</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Input hasil produksi &amp; kendala</p>
            </a>
            <a href="{{ route('factory.safety') }}" class="aero-card p-4 hover:border-rose-500 transition">
                <p class="font-extrabold text-sm text-rose-600">⚠️ Laporan K3</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Lapor bahaya / Near Miss</p>
            </a>
            <a href="{{ route('factory.handover') }}" class="aero-card p-4 hover:border-[#0066FF] transition">
                <p class="font-extrabold text-sm text-[#FFA000]">🔄 Serah Terima Shift</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Konfirmasi &amp; catatan shift</p>
            </a>
        </div>
    @else
        <div class="aero-card p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">My Tasks Aktif</h2>
                <div class="flex gap-3 text-xs font-semibold">
                    <a href="{{ route('tasks.index', ['view' => 'my']) }}" class="text-[#0066FF] hover:underline">Semua Tugas &rarr;</a>
                    <a href="{{ route('work-requests.index') }}" class="text-purple-600 hover:underline">Team Requests &rarr;</a>
                </div>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                @forelse ($myTasks ?? [] as $mt)
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-[#0B132B] dark:text-white">{{ $mt->title }}</p>
                            <p class="text-[11px] text-slate-400">{{ $mt->priority }} @if($mt->due_date) &bull; Deadline {{ $mt->due_date->format('d M Y') }} @endif</p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] font-semibold text-[11px]">{{ $mt->status }}</span>
                    </div>
                @empty
                    <p class="text-slate-400 italic py-2 text-center">Tidak ada tugas mendesak saat ini.</p>
                @endforelse
            </div>
        </div>
    @endif

    {{-- Recent Attendance History --}}
    <div class="aero-card p-5 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Riwayat Kehadiran Terbaru</h2>
            <a href="{{ route('ess.requests') }}" class="text-xs font-semibold text-[#0066FF] hover:underline">Ajukan Cuti / Lembur &rarr;</a>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            @forelse ($recentLogs ?? [] as $log)
                <div class="py-2.5 flex items-center justify-between">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $log->attendance_date->translatedFormat('l, d M Y') }}</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400 tabular-nums">Masuk {{ $log->clock_in_at?->format('H:i') ?? '--:--' }} &bull; Pulang {{ $log->clock_out_at?->format('H:i') ?? '--:--' }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full {{ $log->status === 'Terlambat' ? 'bg-amber-500/15 text-amber-700 dark:text-[#FFA000]' : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400' }} font-semibold text-[11px]">{{ $log->status }}</span>
                </div>
            @empty
                <p class="text-slate-400 italic py-3 text-center">Belum ada riwayat absensi. Klik <strong>Absen Masuk Sekarang</strong> di atas.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
