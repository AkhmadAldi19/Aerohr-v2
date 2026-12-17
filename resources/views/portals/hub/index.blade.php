@extends('layouts.app')

@section('title', 'Komunikasi, Pengumuman & Laporan — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Pusat Komunikasi &amp; Laporan</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pengumuman resmi perusahaan, chat koordinasi divisi (kantor &amp; pabrik), serta laporan berkala Manager ke HR/Owner.</p>
    </div>

    <div class="inline-flex p-1 rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-xs font-semibold self-start">
        <a href="{{ route('hub.index', ['tab' => 'announcements']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'announcements' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Pengumuman ({{ $announcements->count() }})</a>
        <a href="{{ route('hub.index', ['tab' => 'chat', 'dept' => $activeDept?->id]) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'chat' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Chat Divisi</a>
        <a href="{{ route('hub.index', ['tab' => 'reports']) }}" class="px-3.5 py-2 rounded-lg {{ $tab === 'reports' ? 'bg-[#0066FF] text-white' : 'text-[#475569] dark:text-slate-400' }}">Laporan Divisi ({{ $reports->count() }})</a>
    </div>
</div>

@if ($tab === 'announcements')
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        @if ($canPostAnnouncement)
            <div class="lg:col-span-4 aero-card p-5 space-y-3 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Buat Pengumuman Baru</h2>
                <form method="POST" action="{{ route('hub.announcements.store') }}" class="space-y-3">
                    @csrf
                    <input type="text" name="title" required placeholder="Judul pengumuman (cth. Info Libur / Shift)" class="aero-input w-full px-3 py-2">
                    <textarea name="body" rows="4" required placeholder="Isi pengumuman untuk seluruh karyawan..." class="aero-input w-full px-3 py-2"></textarea>
                    <label class="flex items-center gap-2 cursor-pointer text-[#475569] dark:text-slate-300">
                        <input type="checkbox" name="is_pinned" value="1" class="rounded text-[#0066FF]">
                        <span>Sematkan di paling atas (Pin)</span>
                    </label>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Publikasikan Pengumuman</button>
                </form>
            </div>
        @endif

        <div class="{{ $canPostAnnouncement ? 'lg:col-span-8' : 'lg:col-span-12' }} space-y-3">
            @forelse ($announcements as $a)
                <div class="aero-card p-5 space-y-2 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            @if ($a->is_pinned)
                                <span class="px-2 py-0.5 rounded bg-[#FFA000]/15 text-[#FFA000] font-bold text-[10px] uppercase">Disematkan</span>
                            @endif
                            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">{{ $a->title }}</h3>
                        </div>
                        <span class="text-[11px] text-slate-400">{{ $a->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="text-[#475569] dark:text-slate-300 leading-relaxed whitespace-pre-line">{{ $a->body }}</p>
                    <p class="text-[11px] text-slate-400 pt-1">Oleh: {{ $a->author?->name ?? 'HR / Manajemen' }}</p>
                </div>
            @empty
                <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada pengumuman perusahaan.</div>
            @endforelse
        </div>
    </div>

@elseif ($tab === 'chat')
    <div class="aero-card overflow-hidden flex flex-col h-[520px]">
        <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 bg-[#F8FAFC] dark:bg-[#111C3A]">
            <div>
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Chat Divisi: {{ $activeDept?->name ?? '-' }}</h2>
                <p class="text-[11px] text-[#475569] dark:text-slate-400">Ruang koordinasi harian tim &amp; serah terima shift.</p>
            </div>
            @if ($departments->count() > 1)
                <form method="GET">
                    <input type="hidden" name="tab" value="chat">
                    <select name="dept" onchange="this.form.submit()" class="aero-input px-3 py-1.5 text-xs font-semibold">
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}" @selected($activeDept && $activeDept->id === $d->id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        <div class="flex-1 overflow-y-auto p-5 space-y-3 text-xs">
            @forelse ($messages as $msg)
                @php $mine = $msg->user_id === $user->id; @endphp
                <div class="flex flex-col {{ $mine ? 'items-end' : 'items-start' }}">
                    <span class="text-[10px] text-slate-400 mb-1 px-1">{{ $msg->user?->name }} &bull; {{ $msg->created_at->format('H:i') }}</span>
                    <div class="max-w-[80%] px-4 py-2.5 rounded-2xl {{ $mine ? 'bg-[#0066FF] text-white rounded-tr-sm' : 'bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 text-[#0B132B] dark:text-slate-200 rounded-tl-sm' }}">
                        {{ $msg->message }}
                    </div>
                </div>
            @empty
                <p class="text-center text-slate-400 italic py-10">Belum ada pesan di divisi ini. Mulai koordinasi tim di bawah!</p>
            @endforelse
        </div>

        @if ($activeDept)
            <form method="POST" action="{{ route('hub.chat.store') }}" class="p-3.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2 bg-[#F8FAFC] dark:bg-[#111C3A]">
                @csrf
                <input type="hidden" name="department_id" value="{{ $activeDept->id }}">
                <input type="text" name="message" required placeholder="Tulis pesan untuk tim {{ $activeDept->name }}..." class="aero-input flex-1 px-4 py-2.5 text-xs">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold cursor-pointer">Kirim</button>
            </form>
        @endif
    </div>

@else
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        @if ($canSubmitReport)
            <div class="lg:col-span-4 aero-card p-5 space-y-3 text-xs">
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Kirim Laporan Divisi ke HR/Owner</h2>
                <form method="POST" action="{{ route('hub.reports.store') }}" class="space-y-3">
                    @csrf
                    <input type="text" name="period_label" required placeholder="Periode (cth. Minggu 2 Des 2026)" class="aero-input w-full px-3 py-2">
                    <input type="text" name="title" required placeholder="Judul Laporan" class="aero-input w-full px-3 py-2">
                    <textarea name="summary" rows="3" required placeholder="Ringkasan pencapaian / hasil produksi..." class="aero-input w-full px-3 py-2"></textarea>
                    <input type="text" name="blockers" placeholder="Kendala lapangan / proyek (opsional)" class="aero-input w-full px-3 py-2">
                    <input type="text" name="hiring_need" placeholder="Kebutuhan tambah karyawan (opsional)" class="aero-input w-full px-3 py-2">
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Kirim Laporan Resmi</button>
                </form>
            </div>
        @endif

        <div class="{{ $canSubmitReport ? 'lg:col-span-8' : 'lg:col-span-12' }} space-y-3">
            @forelse ($reports as $rep)
                <div class="aero-card p-5 space-y-2.5 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="text-[11px] font-bold uppercase text-[#0066FF] dark:text-[#FFA000]">{{ $rep->department?->name }} &bull; {{ $rep->period_label }}</span>
                            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">{{ $rep->title }}</h3>
                        </div>
                        <span class="px-2.5 py-1 rounded-full font-bold {{ $rep->status === 'Diterima' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400' : ($rep->status === 'Perlu Tindak Lanjut' ? 'bg-rose-500/15 text-rose-600' : 'bg-[#FFA000]/15 text-[#FFA000]') }}">{{ $rep->status }}</span>
                    </div>
                    <p class="text-[#475569] dark:text-slate-300 leading-relaxed">{{ $rep->summary }}</p>
                    @if ($rep->blockers) <p class="text-rose-600 dark:text-rose-400"><strong>Kendala:</strong> {{ $rep->blockers }}</p> @endif
                    @if ($rep->hiring_need) <p class="text-[#0066FF] dark:text-sky-400"><strong>Kebutuhan SDM:</strong> {{ $rep->hiring_need }}</p> @endif
                    @if ($rep->reviewer_note) <p class="p-2.5 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A]"><strong>Arahan HR/Owner:</strong> {{ $rep->reviewer_note }}</p> @endif

                    @if ($canReviewReport)
                        <form method="POST" action="{{ route('hub.reports.review', $rep) }}" class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row gap-2">
                            @csrf @method('PATCH')
                            <input type="text" name="reviewer_note" value="{{ $rep->reviewer_note }}" placeholder="Tulis arahan / catatan evaluasi..." class="aero-input flex-1 px-3 py-1.5">
                            <select name="status" class="aero-input px-3 py-1.5 font-semibold">
                                <option value="Diterima" @selected($rep->status === 'Diterima')>Diterima</option>
                                <option value="Perlu Tindak Lanjut" @selected($rep->status === 'Perlu Tindak Lanjut')>Perlu Tindak Lanjut</option>
                            </select>
                            <button type="submit" class="px-4 py-1.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="aero-card p-10 text-center text-xs text-slate-400">Belum ada laporan divisi masuk.</div>
            @endforelse
        </div>
    </div>
@endif
@endsection
