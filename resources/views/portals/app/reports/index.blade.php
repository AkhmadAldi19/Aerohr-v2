@extends('layouts.app')

@section('title', 'Pusat Laporan Enterprise & Dokumen — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Enterprise Reporting &amp; Document Engine &bull; RBAC &amp; Audit Protected</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Pusat Laporan Terintegrasi &amp; PDF AEROHR</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Pratinjau cetak, unduh PDF resmi (A4/F4/Letter/Legal), Excel XLSX, dan CSV sesuai cakupan otorisasi role Anda.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('app.documents.index') }}" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white text-xs font-semibold hover:opacity-90">
                Surat HR &amp; Arsip Dokumen
            </a>
            @if ($user->roleSlug() === 'owner' || $user->hasAnyPermission(['settings.manage', 'employees.manage']))
                <a href="{{ route('app.documents.settings') }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-[#0B132B] dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
                    Branding &amp; Penomoran Dokumen
                </a>
            @endif
        </div>
    </div>

    {{-- Global Filter & Print Preferences Bar --}}
    <form method="GET" action="{{ route('app.reports.index') }}" class="aero-card p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
        <div>
            <label class="block font-semibold mb-1 text-[#475569] dark:text-slate-300">Dari Tanggal</label>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="aero-input w-full px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block font-semibold mb-1 text-[#475569] dark:text-slate-300">Sampai Tanggal</label>
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="aero-input w-full px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block font-semibold mb-1 text-[#475569] dark:text-slate-300">Divisi</label>
            <select name="department_id" class="aero-input w-full px-3 py-2 text-xs">
                <option value="">Semua Divisi</option>
                @foreach ($departments as $dept)
                    <option value="{{ $dept->id }}" @selected(request('department_id') == $dept->id)>{{ $dept->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block font-semibold mb-1 text-[#475569] dark:text-slate-300">Preset Template PDF</label>
            <select name="preset" class="aero-input w-full px-3 py-2 text-xs">
                @foreach ($presets as $p)
                    <option value="{{ $p }}" @selected(request('preset', 'corporate_formal') === $p)>{{ ucwords(str_replace('_', ' ', $p)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2">
            <select name="paper" class="aero-input flex-1 px-2.5 py-2 text-xs">
                @foreach ($paperSizes as $ps)
                    <option value="{{ $ps }}" @selected(request('paper', 'A4') === $ps)>{{ $ps }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Terapkan</button>
        </div>
    </form>

    @php($qParams = array_filter(request()->only(['date_from', 'date_to', 'department_id', 'preset', 'paper'])))

    {{-- Report Cards Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse ($reports as $rep)
            <div class="aero-card p-5 flex flex-col justify-between gap-4 text-xs">
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-white font-bold text-xs shrink-0" style="background: {{ $rep['accent'] ?? '#0066FF' }};">
                                {{ strtoupper(substr($rep['label'], 0, 2)) }}
                            </span>
                            <div>
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">{{ $rep['category'] ?? 'Report' }}</span>
                                <h2 class="text-sm font-extrabold text-[#0B132B] dark:text-white leading-tight">{{ $rep['label'] }}</h2>
                            </div>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] font-bold tabular-nums shrink-0">{{ $rep['count'] }} data</span>
                    </div>
                    <p class="text-[#475569] dark:text-slate-400 leading-relaxed">{{ $rep['desc'] }}</p>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <a href="{{ route('app.reports.preview', array_merge(['type' => $rep['key']], $qParams)) }}"
                        class="py-2 rounded-lg border border-slate-300 dark:border-slate-700 text-[#0B132B] dark:text-slate-200 font-semibold text-center hover:bg-slate-50 dark:hover:bg-slate-800">
                        Pratinjau Cetak
                    </a>
                    <a href="{{ route('app.reports.pdf', array_merge(['type' => $rep['key']], $qParams)) }}"
                        class="py-2 rounded-lg bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold text-center">
                        Unduh PDF
                    </a>
                    @if (in_array('xlsx', $rep['formats'] ?? [], true))
                        <a href="{{ route('app.reports.export', array_merge(['type' => $rep['key'], 'format' => 'xlsx'], $qParams)) }}"
                            class="py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-center">
                            Excel XLSX
                        </a>
                    @endif
                    <a href="{{ route('app.reports.export', array_merge(['type' => $rep['key'], 'format' => 'csv'], $qParams)) }}"
                        class="py-1.5 rounded-lg bg-slate-700 hover:bg-slate-800 text-white font-semibold text-center {{ in_array('xlsx', $rep['formats'] ?? [], true) ? '' : 'col-span-2' }}">
                        Unduh CSV
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full aero-card p-8 text-center text-xs text-slate-400">Tidak ada laporan yang tersedia untuk role Anda.</div>
        @endforelse
    </div>

    {{-- Recent Export History --}}
    @if ($exportHistory->isNotEmpty())
        <div class="aero-card p-5 space-y-3">
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Riwayat Ekspor Data Terbaru</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="py-2 pr-3">Domain</th>
                            <th class="py-2 pr-3">Pemohon</th>
                            <th class="py-2 pr-3">Format</th>
                            <th class="py-2 pr-3">Baris</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Waktu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($exportHistory as $ex)
                            <tr>
                                <td class="py-2 pr-3 font-semibold">{{ $ex->domain }}</td>
                                <td class="py-2 pr-3">{{ $ex->requester?->name ?? '-' }}</td>
                                <td class="py-2 pr-3 uppercase">{{ $ex->format }}</td>
                                <td class="py-2 pr-3">{{ $ex->row_count }}</td>
                                <td class="py-2 pr-3">{{ $ex->status }}</td>
                                <td class="py-2 text-slate-400">{{ $ex->created_at?->format('d M Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
