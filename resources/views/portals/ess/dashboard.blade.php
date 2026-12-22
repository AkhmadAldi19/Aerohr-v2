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

    {{-- 4 Quick Mobile-First Action KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
        <x-dashboard.kpi-standard
            label="Jadwal Shift"
            :value="$user->workShift?->name ?? 'Reguler'"
            icon="clock"
            accent="blue"
            class="p-4"
        />
        <x-dashboard.kpi-standard
            label="Kuota Cuti"
            :value="$user->annual_leave_quota . ' Hari'"
            icon="calendar"
            accent="green"
            class="p-4"
        />
        <x-dashboard.kpi-standard
            label="Pengajuan Aktif"
            :value="($pendingRequests ?? 0) . ' Pending'"
            icon="send"
            :accent="($pendingRequests ?? 0) > 0 ? 'orange' : 'slate'"
            :href="route('ess.requests')"
            class="p-4 min-h-[44px]"
        />
        <x-dashboard.kpi-standard
            label="Slip Gaji"
            value="Lihat & PDF"
            icon="wallet"
            accent="purple"
            :href="route('ess.payslips.index')"
            class="p-4 min-h-[44px]"
        />
    </div>

    {{-- Role-Specific Action Area: Simple Mobile-First Factory vs Office My Tasks --}}
    @if ($isFactory)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
            <a href="{{ route('factory.instructions') }}" data-kpi-card="factory-action" class="aero-card p-4 min-h-[72px] flex items-center gap-3.5 hover:border-cyan-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-cyan-500 transition">
                <div class="w-11 h-11 rounded-xl bg-cyan-50 dark:bg-cyan-500/15 border border-cyan-100 dark:border-cyan-500/25 text-cyan-700 dark:text-cyan-400 flex items-center justify-center shrink-0">
                    <x-ui.nav-icon name="book-open" class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <p class="font-extrabold text-sm text-[var(--text-primary)]">Instruksi Kerja</p>
                    <p class="text-[11px] text-[var(--text-muted)] mt-0.5 truncate">{{ $activeFactoryPlan?->sop_title ?? 'Lihat SOP & target shift' }}</p>
                </div>
            </a>
            <a href="{{ route('factory.checklist') }}" data-kpi-card="factory-action" class="aero-card p-4 min-h-[72px] flex items-center gap-3.5 hover:border-emerald-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 transition">
                <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-100 dark:border-emerald-500/25 text-emerald-700 dark:text-emerald-400 flex items-center justify-center shrink-0">
                    <x-ui.nav-icon name="list-checks" class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <p class="font-extrabold text-sm text-[var(--text-primary)]">Checklist &amp; Output</p>
                    <p class="text-[11px] text-[var(--text-muted)] mt-0.5">Input hasil produksi &amp; kendala</p>
                </div>
            </a>
            <a href="{{ route('factory.safety') }}" data-kpi-card="factory-action" class="aero-card p-4 min-h-[72px] flex items-center gap-3.5 border-rose-200 dark:border-rose-900/50 hover:border-rose-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 transition">
                <div class="w-11 h-11 rounded-xl bg-rose-50 dark:bg-rose-500/15 border border-rose-100 dark:border-rose-500/25 text-rose-700 dark:text-rose-400 flex items-center justify-center shrink-0">
                    <x-ui.nav-icon name="shield-alert" class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <p class="font-extrabold text-sm text-rose-700 dark:text-rose-400">Laporan K3</p>
                    <p class="text-[11px] text-[var(--text-muted)] mt-0.5">Lapor bahaya / Near Miss</p>
                </div>
            </a>
            <a href="{{ route('factory.handover') }}" data-kpi-card="factory-action" class="aero-card p-4 min-h-[72px] flex items-center gap-3.5 hover:border-orange-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-orange-500 transition">
                <div class="w-11 h-11 rounded-xl bg-orange-50 dark:bg-orange-500/15 border border-orange-100 dark:border-orange-500/25 text-orange-700 dark:text-orange-400 flex items-center justify-center shrink-0">
                    <x-ui.nav-icon name="repeat" class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <p class="font-extrabold text-sm text-[var(--text-primary)]">Serah Terima Shift</p>
                    <p class="text-[11px] text-[var(--text-muted)] mt-0.5">Konfirmasi &amp; catatan shift</p>
                </div>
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
