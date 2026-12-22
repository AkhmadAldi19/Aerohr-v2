@extends('layouts.app')

@section('title', 'Surat HR Resmi, Offering Letter & Arsip Dokumen — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Official Document Lifecycle &amp; Archive</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Surat Administratif HR &amp; Offering Letter</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400">Draft, persetujuan berjenjang, penomoran otomatis atomik, QR verifikasi, dan arsip dokumen privat.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('app.reports.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">Pusat Laporan</a>
            <a href="{{ route('app.documents.settings') }}" class="px-3.5 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white text-xs font-semibold">Branding &amp; Nomor</a>
        </div>
    </div>

    @if (session('issued_verification_token'))
        <div class="rounded-xl border border-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 p-4 text-xs">
            <p class="font-bold text-emerald-900 dark:text-emerald-200">Tautan Verifikasi QR Dokumen Resmi (Satu Kali Tampil):</p>
            <code class="block mt-1 p-2 rounded bg-white dark:bg-slate-900 select-all">{{ route('documents.public-verify', session('issued_verification_token')) }}</code>
        </div>
    @endif

    @if (! $hasTables)
        <x-ui.alert tone="warning">Tabel Document Engine Phase 7I (migration 0027) belum dimigrasi pada database aktif.</x-ui.alert>
    @else
        {{-- Create Draft Form --}}
        <div class="aero-card p-5 space-y-4">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Buat Draft Dokumen Resmi Baru</h2>
            <form method="POST" action="{{ route('app.documents.store') }}" class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">Jenis Template Dokumen</label>
                    <select name="document_type" required class="aero-input w-full px-3 py-2 text-xs">
                        @foreach ($templates as $tk => $tm)
                            <option value="{{ $tk }}">{{ $tm['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Karyawan Terkait (Opsional untuk Offering)</label>
                    <select name="employee_id" class="aero-input w-full px-3 py-2 text-xs">
                        <option value="">-- Pilih Karyawan --</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->employee_code ?? $emp->id }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Tanggal Efektif</label>
                    <input type="date" name="effective_date" value="{{ now()->toDateString() }}" class="aero-input w-full px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Nama Kandidat (Khusus Offering Letter)</label>
                    <input type="text" name="candidate_name" placeholder="Nama kandidat" class="aero-input w-full px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Posisi / Lowongan &amp; Kompensasi</label>
                    <input type="text" name="vacancy_title" placeholder="Contoh: Senior Backend Engineer" class="aero-input w-full px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Preset &amp; Kertas</label>
                    <div class="flex gap-2">
                        <select name="template_preset" class="aero-input flex-1 px-2 py-2 text-xs">
                            @foreach ($presets as $p)
                                <option value="{{ $p }}">{{ ucwords(str_replace('_', ' ', $p)) }}</option>
                            @endforeach
                        </select>
                        <select name="paper_size" class="aero-input w-20 px-2 py-2 text-xs">
                            @foreach ($paperSizes as $ps)
                                <option value="{{ $ps }}">{{ $ps }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="md:col-span-3 flex justify-end">
                    <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">
                        + Simpan sebagai Draft
                    </button>
                </div>
            </form>
        </div>

        {{-- Document Archive Table --}}
        <div class="aero-card p-5 space-y-3">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Arsip &amp; Status Penerbitan Dokumen</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[11px] uppercase text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="py-2 pr-3">Nomor</th>
                            <th class="py-2 pr-3">Judul &amp; Versi</th>
                            <th class="py-2 pr-3">Karyawan / Subjek</th>
                            <th class="py-2 pr-3">Klasifikasi</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($documents as $doc)
                            <tr>
                                <td class="py-2.5 pr-3 font-mono font-bold">{{ $doc->document_number ?? 'DRAFT' }}</td>
                                <td class="py-2.5 pr-3">
                                    <span class="font-bold text-[#0B132B] dark:text-white">{{ $doc->title }}</span>
                                    <span class="text-[10px] text-slate-400 ml-1">v{{ $doc->version }}</span>
                                </td>
                                <td class="py-2.5 pr-3">{{ $doc->employee?->name ?? ($doc->content_snapshot['candidate_name'] ?? '-') }}</td>
                                <td class="py-2.5 pr-3 uppercase text-[10px] font-bold">{{ $doc->classification }}</td>
                                <td class="py-2.5 pr-3 uppercase text-[10px] font-bold">{{ $doc->status }}</td>
                                <td class="py-2.5 flex flex-wrap gap-1.5">
                                    <a href="{{ route('app.documents.preview', $doc) }}" target="_blank" class="px-2 py-1 rounded bg-slate-200 dark:bg-slate-700 font-semibold">Preview</a>
                                    <a href="{{ route('app.documents.download', $doc) }}" class="px-2 py-1 rounded bg-[#0066FF] text-white font-semibold">PDF</a>
                                    @if (in_array($doc->status, ['draft', 'rejected'], true))
                                        <form method="POST" action="{{ route('app.documents.submit', $doc) }}">@csrf<button class="px-2 py-1 rounded bg-amber-500 text-white font-semibold cursor-pointer">Ajukan</button></form>
                                    @elseif ($doc->status === 'pending_approval')
                                        <form method="POST" action="{{ route('app.documents.approve', $doc) }}">@csrf<button class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold cursor-pointer">Setujui</button></form>
                                    @elseif ($doc->status === 'approved')
                                        <form method="POST" action="{{ route('app.documents.issue', $doc) }}">@csrf<button class="px-2 py-1 rounded bg-indigo-600 text-white font-semibold cursor-pointer">Terbitkan</button></form>
                                    @elseif ($doc->status === 'issued')
                                        <form method="POST" action="{{ route('app.documents.revise', $doc) }}">@csrf<button class="px-2 py-1 rounded bg-slate-600 text-white font-semibold cursor-pointer">Revisi</button></form>
                                        <form method="POST" action="{{ route('app.documents.void', $doc) }}">@csrf<button class="px-2 py-1 rounded bg-rose-600 text-white font-semibold cursor-pointer">Void</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-slate-400">Belum ada dokumen resmi tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($documents)
                <div>{{ $documents->links() }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
