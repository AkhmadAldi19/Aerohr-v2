@extends('layouts.app')

@section('title', 'Kalender Terintegrasi — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#0066FF] dark:text-[#FFA000] mb-1">
            <span class="w-2 h-2 rounded-full bg-[#FFA000]"></span>
            <span>Terintegrasi Lintas Modul &bull; {{ $user->roleLabel() }}</span>
        </div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Kalender Terintegrasi</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Agenda perusahaan, cuti disetujui, lembur, deadline proyek, payday payroll, &amp; offboarding dalam 1 kalender.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex items-center rounded-xl bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 p-1 text-xs font-semibold">
            <button type="button" onclick="shiftV2Cal(-1)" class="px-2.5 py-1.5 rounded-lg hover:bg-[#F0F5FF] dark:hover:bg-white/5 cursor-pointer">&larr;</button>
            <span id="v2CalTitle" class="px-3 font-bold min-w-[130px] text-center"></span>
            <button type="button" onclick="shiftV2Cal(1)" class="px-2.5 py-1.5 rounded-lg hover:bg-[#F0F5FF] dark:hover:bg-white/5 cursor-pointer">&rarr;</button>
        </div>

        @if ($canCreate)
            <button type="button" onclick="document.getElementById('addCalEventModal').classList.remove('hidden')"
                class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 cursor-pointer">
                + Tambah Agenda
            </button>
        @endif
    </div>
</div>

{{-- Filter Chips --}}
<div class="flex flex-wrap items-center gap-1.5 text-xs font-semibold">
    @foreach (['ALL' => 'Semua', 'Agenda' => 'Agenda', 'Cuti' => 'Cuti', 'Lembur' => 'Lembur', 'Proyek' => 'Deadline Proyek', 'Payroll' => 'Payroll', 'Offboarding' => 'Offboarding', 'Rekrutmen' => 'Rekrutmen'] as $k => $lbl)
        <button type="button" onclick="setV2CalFilter('{{ $k }}')" data-cal-filter="{{ $k }}"
            class="px-3 py-1.5 rounded-xl transition cursor-pointer {{ $k === 'ALL' ? 'bg-[#0066FF] text-white' : 'bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-[#475569] dark:text-slate-300' }}">
            {{ $lbl }}
        </button>
    @endforeach
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
    {{-- Monthly Calendar Grid --}}
    <div class="lg:col-span-8 aero-card p-4 sm:p-5">
        <div class="grid grid-cols-7 gap-1.5 text-center text-[11px] font-bold uppercase text-slate-400 mb-2">
            <div>Min</div><div>Sen</div><div>Sel</div><div>Rab</div><div>Kam</div><div>Jum</div><div>Sab</div>
        </div>
        <div id="v2CalGrid" class="grid grid-cols-7 gap-1.5"></div>
    </div>

    {{-- Selected Day Detail Panel --}}
    <div class="lg:col-span-4 aero-card p-5 space-y-3">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-[#0066FF] dark:text-[#FFA000]">Detail Tanggal</p>
            <h2 id="v2CalDayTitle" class="text-base font-bold text-[#0B132B] dark:text-white mt-0.5">Agenda Bulan Ini</h2>
        </div>
        <div id="v2CalDayList" class="space-y-2.5 text-xs max-h-[460px] overflow-y-auto"></div>
    </div>
</div>

@if ($canCreate)
<div id="addCalEventModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-md shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Tambah Agenda Kalender</h3>
            <button type="button" onclick="document.getElementById('addCalEventModal').classList.add('hidden')" class="text-slate-400 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('calendar.events.store') }}" class="p-5 space-y-3 text-xs">
            @csrf
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Judul Agenda *</label>
                <input type="text" name="title" required placeholder="cth. Townhall Bulanan / Libur Nasional" class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Kategori</label>
                    <select name="category" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="Agenda">Agenda</option>
                        <option value="Meeting">Meeting</option>
                        <option value="Libur">Libur</option>
                        <option value="Shift">Shift</option>
                        <option value="Training">Training</option>
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Divisi (Opsional)</label>
                    <select name="department_id" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="">Seluruh Perusahaan</option>
                        @foreach ($departments as $d) <option value="{{ $d->id }}">{{ $d->name }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Tanggal *</label>
                    <input type="date" name="event_date" required value="{{ now()->toDateString() }}" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Jam (Opsional)</label>
                    <input type="time" name="start_time" class="aero-input w-full px-3 py-2 mt-1 dark:[color-scheme:dark]">
                </div>
            </div>
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Catatan</label>
                <input type="text" name="notes" placeholder="Lokasi rapat / info singkat..." class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('addCalEventModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan Agenda</button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
(function () {
    const allEvents = @json($events);
    const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    const now = new Date();
    let y = now.getFullYear(), m = now.getMonth(), activeFilter = 'ALL';
    const pad = (n) => String(n).padStart(2, '0');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;' }[c]));

    const srcColor = (src) => ({
        Agenda: 'bg-[#0066FF]/15 text-[#0066FF] dark:text-sky-300',
        Cuti: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
        Lembur: 'bg-[#FFA000]/15 text-[#FFA000]',
        Proyek: 'bg-purple-500/15 text-purple-700 dark:text-purple-300',
        Payroll: 'bg-teal-500/15 text-teal-700 dark:text-teal-300',
        Offboarding: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
        Rekrutmen: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
    }[src] || 'bg-slate-100 text-slate-600');

    function filtered() {
        return activeFilter === 'ALL' ? allEvents : allEvents.filter((e) => e.source === activeFilter);
    }

    function renderDayList(iso, titleLabel) {
        const list = iso ? filtered().filter((e) => e.date === iso) : filtered().filter((e) => e.date.startsWith(`${y}-${pad(m + 1)}`));
        document.getElementById('v2CalDayTitle').textContent = titleLabel;
        document.getElementById('v2CalDayList').innerHTML = list.length
            ? list.map((e) => `
                <div class="p-3 rounded-xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase ${srcColor(e.source)}">${esc(e.source)}</span>
                        <span class="text-[10px] text-slate-400 tabular-nums">${esc(e.date)}${e.time ? ' • ' + esc(e.time) : ''}</span>
                    </div>
                    <p class="font-bold text-[#0B132B] dark:text-white">${esc(e.title)}</p>
                    <p class="text-[11px] text-[#475569] dark:text-slate-400">${esc(e.meta)}</p>
                    ${e.url ? `<a href="${esc(e.url)}" class="inline-block text-[11px] font-semibold text-[#0066FF] hover:underline pt-0.5">Buka Modul &rarr;</a>` : ''}
                </div>`).join('')
            : '<p class="text-slate-400 italic py-6 text-center">Tidak ada agenda pada tanggal ini.</p>';
    }

    function render() {
        document.getElementById('v2CalTitle').textContent = `${months[m]} ${y}`;
        const firstDay = new Date(y, m, 1).getDay();
        const daysInMonth = new Date(y, m + 1, 0).getDate();
        const todayIso = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
        const evs = filtered();

        let html = '';
        for (let i = 0; i < firstDay; i++) html += '<div class="min-h-[76px] rounded-xl bg-slate-50/40 dark:bg-slate-900/20"></div>';
        for (let d = 1; d <= daysInMonth; d++) {
            const iso = `${y}-${pad(m + 1)}-${pad(d)}`;
            const dayEvs = evs.filter((e) => e.date === iso);
            const isToday = iso === todayIso;
            html += `<button type="button" onclick="selectV2CalDay('${iso}', '${d} ${months[m]} ${y}')"
                class="text-left min-h-[76px] p-1.5 rounded-xl border transition cursor-pointer flex flex-col gap-1 ${isToday ? 'border-[#0066FF] bg-[#0066FF]/5' : 'border-slate-200/70 dark:border-slate-800 hover:border-[#0066FF]/50'}">
                <span class="text-[11px] font-bold tabular-nums ${isToday ? 'px-1.5 py-0.5 rounded bg-[#0066FF] text-white self-start' : 'text-[#475569] dark:text-slate-300'}">${d}</span>
                <div class="space-y-0.5 w-full overflow-hidden">
                    ${dayEvs.slice(0, 2).map((e) => `<div class="px-1.5 py-0.5 rounded text-[9px] font-bold truncate ${srcColor(e.source)}">${esc(e.title)}</div>`).join('')}
                    ${dayEvs.length > 2 ? `<div class="text-[9px] text-slate-400 font-bold px-1">+${dayEvs.length - 2} lagi</div>` : ''}
                </div>
            </button>`;
        }
        document.getElementById('v2CalGrid').innerHTML = html;
        renderDayList(null, `Semua Agenda — ${months[m]} ${y}`);
    }

    window.shiftV2Cal = (delta) => { m += delta; if (m < 0) { m = 11; y--; } if (m > 11) { m = 0; y++; } render(); };
    window.selectV2CalDay = (iso, label) => renderDayList(iso, label);
    window.setV2CalFilter = (f) => {
        activeFilter = f;
        document.querySelectorAll('[data-cal-filter]').forEach((b) => {
            const act = b.dataset.calFilter === f;
            b.className = act
                ? 'px-3 py-1.5 rounded-xl transition cursor-pointer bg-[#0066FF] text-white'
                : 'px-3 py-1.5 rounded-xl transition cursor-pointer bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-800 text-[#475569] dark:text-slate-300';
        });
        render();
    };
    render();
})();
</script>
@endsection
