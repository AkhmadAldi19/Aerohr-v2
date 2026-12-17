@extends('layouts.app')

@section('title', 'Checklist Produksi & Laporan Kendala — AEROHR v3')

@section('content')
<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Tahap 3 &amp; 4 • Pencatatan Operator &amp; Review Mandor</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Checklist Produksi, Output &amp; Kendala</h1>
        </div>
        <a href="{{ route('factory.handover') }}" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white text-xs font-bold">Lanjut ke Handover Shift &rarr;</a>
    </div>

    {{-- Stage 3: Quick Mobile-First Operator Form --}}
    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Input Cepat Realisasi Output, Checklist K3 &amp; Kendala</h2>
        <form method="POST" action="{{ route('factory.logs.store') }}" enctype="multipart/form-data" class="mt-4 space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Pilih Rencana Shift</label>
                    <select name="factory_shift_plan_id" required class="aero-input w-full px-3 py-3 text-xs font-semibold">
                        @foreach ($plans as $p)
                            <option value="{{ $p->id }}">{{ $p->plan_date->format('d M') }} — {{ $p->line_area }} ({{ $p->shift?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Realisasi Output Tercapai</label>
                    <input type="number" name="actual_output" required min="0" value="500" class="aero-input w-full px-3 py-3 text-sm font-bold">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1">Reject / Defect</label>
                    <input type="number" name="reject_output" min="0" value="0" class="aero-input w-full px-3 py-2.5 text-xs font-bold">
                </div>
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1">Pemeriksaan Kualitas</label>
                    <select name="quality_status" class="aero-input w-full px-2.5 py-2.5 text-xs font-semibold">
                        <option value="Lulus QC">Lulus QC</option>
                        <option value="Perlu Pengecekan">Perlu Pengecekan</option>
                        <option value="Reject">Reject</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1">Downtime (Menit)</label>
                    <input type="number" name="downtime_minutes" min="0" value="0" class="aero-input w-full px-3 py-2.5 text-xs font-bold">
                </div>
                <div>
                    <label class="block font-semibold text-[#475569] dark:text-slate-300 mb-1">Alasan Downtime</label>
                    <input type="text" name="downtime_reason" placeholder="Opsional..." class="aero-input w-full px-3 py-2.5 text-xs">
                </div>
            </div>
            <input type="text" name="operator_notes" placeholder="Catatan singkat operator (opsional)..." class="aero-input w-full px-3 py-2.5 text-xs">

            <div>
                <p class="font-semibold text-[#0B132B] dark:text-slate-200 mb-2">Checklist Produksi, Kualitas &amp; K3</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach ([
                        'Kalibrasi & kesiapan mesin sebelum jalan',
                        'Pemeriksaan kualitas sampel produksi',
                        'Penggunaan APD & kepatuhan K3 lengkap',
                        'Kebersihan area kerja (5R) terjaga',
                    ] as $chk)
                        <label class="flex items-center gap-2.5 p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] cursor-pointer">
                            <input type="checkbox" name="checks[]" value="{{ $chk }}" checked class="w-4 h-4 rounded text-[#0066FF]">
                            <span class="font-medium text-[#0B132B] dark:text-white">{{ $chk }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="p-4 rounded-xl border border-amber-500/30 bg-amber-500/5 space-y-3">
                <p class="font-bold text-amber-700 dark:text-amber-400">Laporan Kendala (Isi jika ada masalah mesin/material/K3)</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <select name="issue_category" class="aero-input px-3 py-2.5 text-xs">
                        <option value="">Kategori Kendala (Opsional)</option>
                        <option value="Mesin">Mesin</option>
                        <option value="Material">Material</option>
                        <option value="Kualitas">Kualitas</option>
                        <option value="K3">K3 / Keselamatan</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                    <input type="file" name="issue_photo" accept=".jpg,.jpeg,.png,.webp,.pdf" class="aero-input px-2.5 py-2 text-[11px]">
                </div>
                <textarea name="issue_description" rows="2" placeholder="Jelaskan kendala secara singkat agar segera ditindaklanjuti Mandor..." class="aero-input w-full px-3 py-2.5 text-xs"></textarea>
            </div>

            <button type="submit" class="w-full py-3.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-sm font-bold cursor-pointer">
                Simpan Laporan Produksi &amp; Checklist
            </button>
        </form>
    </div>

    {{-- Stage 4: Operator Logs & Mandor Review --}}
    <div class="space-y-3">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Riwayat Pencatatan &amp; Review Mandor ({{ $logs->count() }})</h2>
        @forelse ($logs as $log)
            @php
                $stColor = match ($log->issue_status) {
                    'Eskalasi' => 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
                    'Terbuka' => 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
                    'Ditindaklanjuti' => 'bg-[#0066FF]/15 text-[#0066FF]',
                    default => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
                };
            @endphp
            <div class="aero-card p-5 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $log->operator?->name }} &bull; {{ $log->plan?->line_area }}</p>
                        <p class="text-[11px] text-slate-400">{{ $log->created_at->format('d M Y H:i') }} &bull; {{ $log->plan?->shift?->name }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-3 py-1 rounded-full font-extrabold bg-[#0066FF]/10 text-[#0066FF] tabular-nums">Output: {{ number_format($log->actual_output) }}</span>
                        @if ($log->reject_output > 0)
                            <span class="px-2.5 py-1 rounded-full font-bold bg-rose-500/10 text-rose-600 tabular-nums">Reject: {{ $log->reject_output }}</span>
                        @endif
                        @if ($log->downtime_minutes > 0)
                            <span class="px-2.5 py-1 rounded-full font-bold bg-amber-500/15 text-amber-700 tabular-nums">Downtime: {{ $log->downtime_minutes }}m</span>
                        @endif
                        <span class="px-2.5 py-1 rounded-full font-bold text-[11px] {{ $stColor }}">{{ $log->issue_status }}</span>
                    </div>
                </div>

                @if ($log->issue_description)
                    <div class="p-3 rounded-xl bg-amber-500/10 text-[#0B132B] dark:text-slate-200">
                        <strong>Kendala ({{ $log->issue_category }}):</strong> {{ $log->issue_description }}
                        @if ($log->issue_photo_path)
                            <a href="{{ route('factory.logs.photo', $log) }}" class="ml-2 text-[#0066FF] font-bold hover:underline">📷 Lihat Foto</a>
                        @endif
                    </div>
                @endif

                @if ($log->supervisor_review_note)
                    <p class="text-emerald-700 dark:text-emerald-400 font-semibold">
                        Tindak Lanjut Mandor ({{ $log->reviewer?->name }}): {{ $log->supervisor_review_note }}
                    </p>
                @endif

                @if ($canReview)
                    <form method="POST" action="{{ route('factory.logs.review', $log) }}" class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        @csrf @method('PATCH')
                        <select name="issue_status" class="aero-input px-2.5 py-2 text-xs font-semibold">
                            @foreach (['Tidak Ada', 'Terbuka', 'Ditindaklanjuti', 'Eskalasi', 'Selesai'] as $st)
                                <option value="{{ $st }}" @selected($log->issue_status === $st)>{{ $st }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="supervisor_review_note" required placeholder="Catatan tindak lanjut / eskalasi Mandor..." value="{{ $log->supervisor_review_note }}" class="aero-input px-3 py-2 text-xs flex-1 min-w-[180px]">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Review</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="aero-card p-8 text-center text-xs text-slate-400">Belum ada laporan produksi yang dicatat.</div>
        @endforelse
    </div>
</div>
@endsection
