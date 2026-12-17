@extends('layouts.app')

@section('title', 'Offboarding & Putus Kontrak — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <div class="inline-flex items-center gap-2 text-xs font-semibold text-rose-600 dark:text-rose-400 mb-1">
            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
            <span>Khusus HR Manager &amp; Owner</span>
        </div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Offboarding, Resign &amp; Putus Kontrak</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola pengunduran diri, habis kontrak, PHK, checklist serah terima aset, hingga cetak Paklaring PDF tanpa menghapus arsip.</p>
    </div>

    <button type="button" onclick="document.getElementById('initiateOffModal').classList.remove('hidden')"
        class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold shadow-md transition cursor-pointer self-start sm:self-auto whitespace-nowrap">
        + Mulai Proses Offboarding
    </button>
</div>

<div class="space-y-4">
    @forelse ($cases as $c)
        @php
            $items = collect($c->checklist ?? []);
            $doneCnt = $items->where('done', true)->count();
            $totCnt = $items->count();
            $stBadge = match ($c->status) {
                'Selesai' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
                'Dibatalkan' => 'bg-slate-200 dark:bg-slate-800 text-slate-500',
                'Menunggu Manager' => 'bg-[#FFA000]/15 text-[#FFA000]',
                default => 'bg-[#0066FF]/15 text-[#0066FF] dark:text-sky-300',
            };
        @endphp
        <div class="aero-card p-5 space-y-4 text-xs">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-bold text-[#0B132B] dark:text-white">{{ $c->user?->name }}</span>
                        <span class="px-2 py-0.5 rounded-md bg-rose-500/10 text-rose-600 dark:text-rose-400 font-bold">{{ $c->exit_type }}</span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold {{ $stBadge }}">{{ $c->status }}</span>
                    </div>
                    <p class="text-[#475569] dark:text-slate-400">
                        {{ $c->user?->position_title }} &bull; {{ $c->user?->department?->name ?? '-' }} &bull; Hari Kerja Terakhir: <strong class="text-[#0B132B] dark:text-white">{{ $c->last_working_day->translatedFormat('d M Y') }}</strong>
                    </p>
                    <p class="text-[#475569] dark:text-slate-300"><strong>Alasan:</strong> {{ $c->reason }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('app.offboarding.paklaring', $c) }}" target="_blank"
                        class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold text-[#0B132B] dark:text-slate-200 hover:border-[#0066FF]">
                        Cetak Paklaring PDF
                    </a>
                    @if ($c->status !== 'Selesai' && $c->status !== 'Dibatalkan')
                        <form method="POST" action="{{ route('app.offboarding.finalize', $c) }}" onsubmit="return confirm('Finalisasi offboarding ini? Akun login karyawan akan dinonaktifkan dan otomatis keluar dari payroll berikutnya.')">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold shadow-sm cursor-pointer">
                                Finalisasi &amp; Nonaktifkan Akun
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Checklist Serah Terima --}}
            <div class="space-y-2">
                <p class="font-bold text-[#0B132B] dark:text-white">Checklist Serah Terima ({{ $doneCnt }}/{{ $totCnt }})</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    @foreach ($items as $idx => $it)
                        <form method="POST" action="{{ route('app.offboarding.checklist', $c) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="index" value="{{ $idx }}">
                            <button type="submit" @disabled($c->status === 'Selesai')
                                class="w-full text-left p-2.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 flex items-center gap-2.5 cursor-pointer">
                                <span class="w-4 h-4 rounded border flex items-center justify-center text-[10px] shrink-0 {{ !empty($it['done']) ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-slate-300 dark:border-slate-600' }}">
                                    {{ !empty($it['done']) ? '✓' : '' }}
                                </span>
                                <span class="{{ !empty($it['done']) ? 'line-through text-slate-400' : 'text-[#0B132B] dark:text-slate-200 font-medium' }}">{{ $it['text'] }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    @empty
        <div class="aero-card p-12 text-center text-xs text-slate-400">
            Belum ada proses offboarding (resign, habis kontrak, atau PHK). Klik <strong>+ Mulai Proses Offboarding</strong> jika ingin memproses pemberhentian karyawan.
        </div>
    @endforelse
</div>

{{-- Modal Mulai Offboarding (Putus Kontrak / PHK / Resign) --}}
<div id="initiateOffModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Mulai Proses Offboarding Karyawan</h3>
            <button type="button" onclick="document.getElementById('initiateOffModal').classList.add('hidden')" class="text-slate-400 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('app.offboarding.initiate') }}" class="p-5 space-y-3.5 text-xs">
            @csrf
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Pilih Karyawan Aktif *</label>
                <select name="user_id" required class="aero-input w-full px-3 py-2.5 mt-1 font-semibold">
                    @foreach ($activeEmployees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->name }} — {{ $emp->department?->name ?? '-' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jenis Keluar *</label>
                    <select name="exit_type" required class="aero-input w-full px-3 py-2.5 mt-1 font-semibold">
                        <option value="Habis Kontrak">Habis / Putus Kontrak</option>
                        <option value="PHK">PHK (Pemutusan Hubungan Kerja)</option>
                        <option value="Resign">Resign (Mengundurkan Diri)</option>
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Tanggal Efektif Keluar *</label>
                    <input type="date" name="last_working_day" value="{{ now()->addDays(14)->toDateString() }}" required class="aero-input w-full px-3 py-2.5 mt-1 dark:[color-scheme:dark]">
                </div>
            </div>
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Alasan / Nomor SK *</label>
                <textarea name="reason" rows="3" required placeholder="cth. Kontrak kerja berakhir sesuai PKWT No. 042/HR/2026" class="aero-input w-full px-3 py-2 mt-1"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('initiateOffModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-semibold cursor-pointer">Mulai Offboarding</button>
            </div>
        </form>
    </div>
</div>
@endsection
