@extends('layouts.app')

@section('title', 'Evaluasi Kinerja & KPI — AEROHR v2')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Performance &amp; KPI</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Evaluasi Kinerja Karyawan</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Berikan penilaian skor KPI berkala &amp; umpan balik terstruktur untuk pengembangan tim.</p>
        </div>
        <div class="aero-card px-4 py-2.5 flex items-center gap-3 self-start">
            <span class="text-xs text-[#475569] dark:text-slate-400">Rata-rata KPI</span>
            <span class="text-lg font-extrabold text-[#0066FF] tabular-nums">{{ $avgScore }} / 100</span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Left: Create Review Form --}}
        <div class="lg:col-span-4">
            <div class="aero-card p-5">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Buat Penilaian Baru</h2>
                <form method="POST" action="{{ route('app.performance.store') }}" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Karyawan</label>
                        <select name="user_id" required class="aero-input w-full px-3 py-2.5 text-xs">
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->name }} — {{ $emp->department?->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Periode</label>
                            <input type="text" name="period_label" required value="Q4 2026" class="aero-input w-full px-3 py-2.5 text-xs">
                        </div>
                        <div>
                            <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Skor KPI (0-100)</label>
                            <input type="number" name="score" required min="0" max="100" value="90" class="aero-input w-full px-3 py-2.5 text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Pencapaian Utama</label>
                        <textarea name="goals_achieved" rows="2" placeholder="Target yang berhasil dicapai..." class="aero-input w-full px-3 py-2 text-xs"></textarea>
                    </div>
                    <div>
                        <label class="block font-semibold text-[#0B132B] dark:text-slate-200 mb-1">Catatan &amp; Arahan Pengembangan</label>
                        <textarea name="feedback" rows="2" placeholder="Feedback konstruktif untuk periode berikutnya..." class="aero-input w-full px-3 py-2 text-xs"></textarea>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">
                        Simpan &amp; Rilis Evaluasi
                    </button>
                </form>
            </div>
        </div>

        {{-- Right: Review History --}}
        <div class="lg:col-span-8">
            <div class="aero-card overflow-hidden">
                <div class="p-5 border-b border-slate-100 dark:border-slate-800">
                    <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Riwayat Penilaian Kinerja ({{ $reviews->count() }})</h2>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($reviews as $rev)
                        @php
                            $ratingColor = match ($rev->rating) {
                                'Sangat Baik' => 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                                'Baik' => 'bg-[#0066FF]/10 text-[#0066FF]',
                                'Cukup' => 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
                                default => 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
                            };
                        @endphp
                        <div class="p-5 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $rev->employee?->name }}</span>
                                    <span class="text-[#475569] dark:text-slate-400 ml-1">&bull; {{ $rev->employee?->department?->name }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-2.5 py-0.5 rounded-full font-bold text-[11px] bg-slate-100 dark:bg-slate-800 text-[#475569] dark:text-slate-300">{{ $rev->period_label }}</span>
                                    <span class="px-2.5 py-0.5 rounded-full font-bold text-[11px] {{ $ratingColor }}">{{ $rev->score }}/100 &bull; {{ $rev->rating }}</span>
                                </div>
                            </div>
                            @if ($rev->goals_achieved)
                                <p class="text-[#0B132B] dark:text-slate-200"><strong>Pencapaian:</strong> {{ $rev->goals_achieved }}</p>
                            @endif
                            @if ($rev->feedback)
                                <p class="text-[#475569] dark:text-slate-400"><strong>Feedback:</strong> {{ $rev->feedback }}</p>
                            @endif
                            <p class="text-[11px] text-slate-400">Dinilai oleh {{ $rev->reviewer?->name ?? 'Manajemen' }} &bull; {{ $rev->created_at->format('d M Y') }}</p>
                        </div>
                    @empty
                        <div class="p-8 text-center text-xs text-slate-400">Belum ada catatan evaluasi kinerja.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
