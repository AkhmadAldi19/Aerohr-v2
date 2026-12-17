@extends('layouts.app')

@section('title', 'Pengajuan Cuti, Lembur & Klaim — AEROHR v2')

@section('content')
<div class="max-w-4xl mx-auto space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">Pengajuan Cuti, Lembur &amp; Klaim</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pantau status persetujuan bertingkat secara real-time (Atasan Langsung: <strong>{{ $user->manager?->name ?? 'Otomatis HR' }}</strong>).</p>
    </div>

    {{-- 3 Submission Forms --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-xs">
        {{-- Form Cuti --}}
        <form method="POST" action="{{ route('ess.requests.leave') }}" enctype="multipart/form-data" class="aero-card p-5 space-y-3">
            @csrf
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Ajukan Cuti / Izin</h2>
            <select name="type" class="aero-input w-full px-3 py-2">
                <option value="Cuti Tahunan">Cuti Tahunan (Sisa {{ $user->annual_leave_quota }} hari)</option>
                <option value="Sakit">Sakit</option>
                <option value="Izin Khusus">Izin Khusus</option>
            </select>
            <div class="grid grid-cols-2 gap-2">
                <input type="date" name="start_date" required value="{{ now()->addDay()->toDateString() }}" class="aero-input px-2.5 py-2 dark:[color-scheme:dark]">
                <input type="date" name="end_date" required value="{{ now()->addDay()->toDateString() }}" class="aero-input px-2.5 py-2 dark:[color-scheme:dark]">
            </div>
            <textarea name="reason" rows="2" required placeholder="Alasan cuti/izin..." class="aero-input w-full px-3 py-2"></textarea>
            <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full text-[11px] text-[#475569] dark:text-slate-400">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Kirim Pengajuan Cuti</button>
        </form>

        {{-- Form Lembur --}}
        <form method="POST" action="{{ route('ess.requests.overtime') }}" class="aero-card p-5 space-y-3">
            @csrf
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Ajukan Lembur (Overtime)</h2>
            <input type="date" name="overtime_date" required value="{{ now()->toDateString() }}" class="aero-input w-full px-3 py-2 dark:[color-scheme:dark]">
            <div class="grid grid-cols-3 gap-2">
                <input type="time" name="start_time" required value="17:00" class="aero-input px-2 py-2 dark:[color-scheme:dark]">
                <input type="time" name="end_time" required value="19:00" class="aero-input px-2 py-2 dark:[color-scheme:dark]">
                <input type="number" step="0.5" min="0.5" max="12" name="hours" required value="2" placeholder="Jam" class="aero-input px-2 py-2">
            </div>
            <textarea name="reason" rows="2" required placeholder="Keperluan lembur / target..." class="aero-input w-full px-3 py-2"></textarea>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#FFA000] hover:bg-amber-500 text-[#0B132B] font-bold cursor-pointer">Kirim Pengajuan Lembur</button>
        </form>

        {{-- Form Klaim --}}
        <form method="POST" action="{{ route('ess.requests.claim') }}" enctype="multipart/form-data" class="aero-card p-5 space-y-3">
            @csrf
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Ajukan Klaim Biaya</h2>
            <select name="category" class="aero-input w-full px-3 py-2">
                <option value="Transportasi">Transportasi</option>
                <option value="Makan Dinas">Makan Dinas</option>
                <option value="Kesehatan">Kesehatan</option>
                <option value="Operasional">Operasional</option>
            </select>
            <div class="grid grid-cols-2 gap-2">
                <input type="number" name="amount" required min="1000" placeholder="Nominal (Rp)" class="aero-input px-2.5 py-2">
                <input type="date" name="claim_date" required value="{{ now()->toDateString() }}" class="aero-input px-2.5 py-2 dark:[color-scheme:dark]">
            </div>
            <textarea name="description" rows="2" required placeholder="Keterangan nota/klaim..." class="aero-input w-full px-3 py-2"></textarea>
            <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png,.webp" class="w-full text-[11px] text-[#475569] dark:text-slate-400">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-semibold cursor-pointer">Kirim Pengajuan Klaim</button>
        </form>
    </div>

    {{-- My Requests Status List --}}
    <div class="aero-card p-5 space-y-3 text-xs">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Riwayat Pengajuan Saya</h2>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($leaves as $l)
                <div class="py-3 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $l->type }} ({{ $l->days_count }} hari)</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $l->start_date->translatedFormat('d M') }}–{{ $l->end_date->translatedFormat('d M Y') }} &bull; {{ $l->reason }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] font-bold shrink-0">{{ $l->status }}</span>
                </div>
            @endforeach
            @foreach ($overtimes as $o)
                <div class="py-3 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">Lembur {{ $o->hours }} Jam</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $o->overtime_date->translatedFormat('d M Y') }} &bull; {{ $o->reason }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-[#FFA000]/15 text-[#FFA000] font-bold shrink-0">{{ $o->status }}</span>
                </div>
            @endforeach
            @foreach ($claims as $c)
                <div class="py-3 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-bold text-[#0B132B] dark:text-white">Klaim {{ $c->category }} (Rp {{ number_format($c->amount, 0, ',', '.') }})</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $c->claim_date->translatedFormat('d M Y') }} &bull; {{ $c->description }}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 font-bold shrink-0">{{ $c->status }}</span>
                </div>
            @endforeach
        </div>
    </div>
    {{-- Pengajuan Pengunduran Diri (Resign) --}}
    <div class="aero-card p-5 space-y-3 text-xs border-rose-200/70 dark:border-rose-500/20">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-rose-600 dark:text-rose-400">Pengajuan Pengunduran Diri (Resign)</h2>
                <p class="text-[11px] text-[#475569] dark:text-slate-400">Akan ditinjau Atasan Langsung (Level 1) lalu diproses oleh HR Manager untuk serah terima &amp; Paklaring.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('ess.requests.resign') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end" onsubmit="return confirm('Yakin ingin mengajukan pengunduran diri?')">
            @csrf
            <div class="sm:col-span-3">
                <label class="font-semibold text-[#475569] dark:text-slate-300">Hari Kerja Terakhir *</label>
                <input type="date" name="last_working_day" required value="{{ now()->addDays(30)->toDateString() }}" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]">
            </div>
            <div class="sm:col-span-6">
                <label class="font-semibold text-[#475569] dark:text-slate-300">Alasan Pengunduran Diri *</label>
                <input type="text" name="reason" required placeholder="cth. Melanjutkan pendidikan / pindah domisili" class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div class="sm:col-span-3">
                <button type="submit" class="w-full py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-semibold cursor-pointer">Ajukan Resign</button>
            </div>
        </form>
        @if (!empty($offboardings) && $offboardings->isNotEmpty())
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-1.5">
                @foreach ($offboardings as $ob)
                    <div class="flex items-center justify-between">
                        <span class="text-[#475569] dark:text-slate-300">{{ $ob->exit_type }} &bull; Hari terakhir: {{ $ob->last_working_day->translatedFormat('d M Y') }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-rose-500/10 text-rose-600 dark:text-rose-400 font-bold">{{ $ob->status }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Koreksi Absensi --}}
    <div class="aero-card p-5 space-y-3 text-xs">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Pengajuan Koreksi Absensi</h2>
        <p class="text-[#475569] dark:text-slate-400">Lupa absen masuk/pulang atau terkendala GPS? Ajukan koreksi jam kehadiran ke tim HR.</p>
        <form method="POST" action="{{ route('ess.requests.attendance-correction') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
            @csrf
            <input type="date" name="correction_date" required value="{{ now()->toDateString() }}" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
            <input type="time" name="requested_clock_in" required value="08:00" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
            <input type="time" name="requested_clock_out" value="17:00" class="aero-input px-3 py-2 dark:[color-scheme:dark]">
            <input type="text" name="reason" required placeholder="Alasan koreksi absensi..." class="aero-input px-3 py-2">
            <button type="submit" class="sm:col-span-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">
                Kirim Pengajuan Koreksi Absensi
            </button>
        </form>
        @if (!empty($corrections) && $corrections->isNotEmpty())
            <div class="pt-2 border-t border-slate-100 dark:border-slate-800 space-y-1.5">
                @foreach ($corrections as $corr)
                    <div class="flex items-center justify-between">
                        <span class="text-[#475569] dark:text-slate-300">{{ $corr->correction_date->format('d M Y') }} &bull; {{ $corr->requested_clock_in }}–{{ $corr->requested_clock_out ?: '--:--' }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-sky-300 font-bold">{{ $corr->status }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
