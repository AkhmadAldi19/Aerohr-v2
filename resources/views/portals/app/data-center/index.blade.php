@extends('layouts.app')

@section('title', 'Enterprise Data Center — Impor, Ekspor & Privasi')
@section('page_title', 'Enterprise Data Center')

@section('content')
<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-900/20 dark:text-rose-200">
            <ul class="list-disc pl-5 space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">Enterprise Data Center</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Impor data tervalidasi (CSV &amp; XLSX), ekspor terotorisasi anti formula-injection, retensi &amp; privasi.</p>
        </div>
        <a href="{{ route('account.security') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
            Keamanan Akun, 2FA &amp; Sesi
        </a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Import Center --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">1. Impor Data (Upload &rarr; Validasi &rarr; Preview &rarr; Konfirmasi)</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Preview tidak mengubah data bisnis. Hanya format CSV &amp; XLSX yang diterima (XLS/XLSM/macro ditolak).</p>

            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($templates as $domain => $def)
                    <a href="{{ route('app.data-center.template', ['domain' => $domain, 'format' => 'xlsx']) }}" class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        Template {{ $domain }} (XLSX)
                    </a>
                @endforeach
            </div>

            <form method="POST" action="{{ route('app.data-center.import.preview') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Domain Impor</label>
                        <select name="domain" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                            @foreach ($templates as $domain => $def)
                                <option value="{{ $domain }}">{{ $def['label_id'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Kebijakan Konflik</label>
                        <select name="conflict_policy" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                            <option value="skip_existing">Lewati Data Existing (skip_existing)</option>
                            <option value="update_allowed">Perbarui Field Diizinkan (update_allowed)</option>
                            <option value="create_only">Hanya Buat Baru (create_only)</option>
                            <option value="reject_conflicts">Tolak Konflik (reject_conflicts)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Mode Eksekusi</label>
                        <select name="execution_mode" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                            <option value="atomic">Atomik (All-or-Nothing)</option>
                            <option value="partial">Partial Terkontrol</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">File CSV / XLSX (Maks 10 MB)</label>
                        <input type="file" name="file" accept=".csv,.xlsx" required class="mt-1 block w-full text-xs text-slate-600 dark:text-slate-300" />
                    </div>
                </div>
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Validasi &amp; Buat Preview</button>
            </form>
        </section>

        {{-- Export Center --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">2. Ekspor Data Terotorisasi (CSV &amp; XLSX)</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dilindungi RBAC, scope divisi, proteksi formula-injection, penyimpanan privat, dan kedaluwarsa 24 jam.</p>

            <form method="POST" action="{{ route('app.data-center.export.generate') }}" class="mt-4 space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Domain Laporan</label>
                        <select name="domain" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                            @foreach ($exportDomains as $domain => $meta)
                                <option value="{{ $domain }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Format</label>
                        <select name="format" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                            <option value="xlsx">Excel (.xlsx)</option>
                            <option value="csv">CSV (.csv)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Dari Tanggal</label>
                        <input type="date" name="date_from" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Sampai Tanggal</label>
                        <input type="date" name="date_to" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white" />
                    </div>
                </div>
                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-blue-600 dark:hover:bg-blue-700">Buat File Ekspor Privat</button>
            </form>
        </section>
    </div>

    {{-- Import History & Confirmation Queue --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Riwayat &amp; Konfirmasi Batch Impor</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-xs">
                <thead class="border-b border-slate-200 text-slate-500 dark:border-slate-800">
                    <tr><th class="py-2 pr-3">ID</th><th class="py-2 pr-3">Domain</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Baris (Valid/Inv/Dup)</th><th class="py-2 pr-3">Hasil (Buat/Ubah/Lewat/Gagal)</th><th class="py-2">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($batches as $b)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono">#{{ $b->id }}</td>
                            <td class="py-2.5 pr-3 font-semibold">{{ $b->domain }} <span class="text-slate-400">({{ $b->file_format }})</span></td>
                            <td class="py-2.5 pr-3"><span class="rounded-full bg-slate-100 px-2 py-0.5 font-semibold dark:bg-slate-800">{{ $b->status }}</span></td>
                            <td class="py-2.5 pr-3">{{ $b->total_rows }} ({{ $b->valid_rows }}/{{ $b->invalid_rows }}/{{ $b->duplicate_rows }})</td>
                            <td class="py-2.5 pr-3">{{ $b->created_rows }}/{{ $b->updated_rows }}/{{ $b->skipped_rows }}/{{ $b->failed_rows }}</td>
                            <td class="py-2.5 flex flex-wrap gap-2">
                                @if ($b->status === 'ready_for_confirmation')
                                    <form method="POST" action="{{ route('app.data-center.import.confirm', $b) }}">
                                        @csrf
                                        <input type="hidden" name="file_checksum" value="{{ $b->file_checksum }}" />
                                        <input type="hidden" name="validation_version" value="{{ $b->validation_version }}" />
                                        <button type="submit" class="rounded bg-emerald-600 px-2.5 py-1 text-white font-semibold hover:bg-emerald-700">Konfirmasi &amp; Proses</button>
                                    </form>
                                    <form method="POST" action="{{ route('app.data-center.import.cancel', $b) }}">
                                        @csrf
                                        <button type="submit" class="rounded bg-slate-200 px-2.5 py-1 text-slate-700 hover:bg-slate-300 dark:bg-slate-700 dark:text-slate-200">Batalkan</button>
                                    </form>
                                @endif
                                @if ($b->invalid_rows > 0 || $b->duplicate_rows > 0 || $b->failed_rows > 0)
                                    <a href="{{ route('app.data-center.import.errors', $b) }}" class="rounded border border-rose-300 px-2.5 py-1 text-rose-700 dark:border-rose-700 dark:text-rose-300">Error CSV</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-slate-400">Belum ada batch impor.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Export History & Privacy Retention --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Riwayat Ekspor Privat</h2>
            <div class="mt-3 space-y-2 text-xs">
                @forelse ($exports as $ex)
                    <div class="flex items-center justify-between rounded-lg border border-slate-100 p-3 dark:border-slate-800">
                        <div>
                            <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $ex->domain }} (.{{ $ex->format }}) — {{ $ex->row_count }} baris</div>
                            <div class="text-slate-400">Kedaluwarsa: {{ $ex->expires_at?->format('d M Y H:i') }}</div>
                        </div>
                        @if (! $ex->isExpired())
                            <a href="{{ route('app.data-center.export.download', $ex) }}" class="rounded-lg bg-blue-600 px-3 py-1.5 font-semibold text-white hover:bg-blue-700">Unduh</a>
                        @else
                            <span class="text-slate-400">Kedaluwarsa</span>
                        @endif
                    </div>
                @empty
                    <p class="text-slate-400">Belum ada riwayat ekspor.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Evaluasi Retensi Data (Dry-Run Only)</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Penghapusan otomatis dinonaktifkan secara permanen pada Phase 5 untuk menjaga integritas historis &amp; audit.</p>
            <div class="mt-3 space-y-1.5 text-xs">
                @foreach ($retentionReport as $cls => $info)
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60">
                        <span class="font-medium text-slate-700 dark:text-slate-200">{{ $info['label'] }} <span class="text-slate-400">({{ $info['classification'] }})</span></span>
                        <span class="font-mono text-slate-600 dark:text-slate-300">{{ $info['retention_days'] }}d &middot; Hold: {{ $info['legal_hold'] ? 'YA' : 'Tidak' }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</div>
@endsection
