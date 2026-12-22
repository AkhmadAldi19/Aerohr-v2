@extends('layouts.app')

@section('title', 'Pengaturan Branding, Kop Surat & Penomoran Dokumen — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Company Document Configuration</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Branding, Kop Surat &amp; Penomoran Dokumen</h1>
        </div>
        <a href="{{ route('app.documents.index') }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">&larr; Arsip Dokumen</a>
    </div>

    @if (! $hasTables)
        <x-ui.alert tone="warning">Tabel pengaturan dokumen Phase 7I (migration 0027) belum dimigrasi pada database aktif.</x-ui.alert>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <form method="POST" action="{{ route('app.documents.settings.save') }}" enctype="multipart/form-data" class="lg:col-span-2 aero-card p-5 space-y-4 text-xs">
                @csrf
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Identitas Kop Surat &amp; Format Nomor</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold mb-1">Nama Legal Perusahaan</label>
                        <input type="text" name="legal_name" value="{{ $branding['legal_name'] }}" required class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Kode Perusahaan ({COMPANY_CODE})</label>
                        <input type="text" name="company_code" value="{{ $branding['company_code'] }}" required class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold mb-1">Alamat Kop Surat</label>
                        <input type="text" name="address" value="{{ $branding['address'] }}" class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Telepon</label>
                        <input type="text" name="phone" value="{{ $branding['phone'] }}" class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Email Resmi</label>
                        <input type="email" name="email" value="{{ $branding['email'] }}" class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Warna Utama</label>
                        <input type="color" name="primary_color" value="{{ $branding['primary_color'] }}" class="aero-input w-full h-9 px-2 py-1">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Warna Aksen</label>
                        <input type="color" name="secondary_color" value="{{ $branding['secondary_color'] }}" class="aero-input w-full h-9 px-2 py-1">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Preset Default</label>
                        <select name="default_preset" class="aero-input w-full px-3 py-2 text-xs">
                            @foreach ($presets as $p)
                                <option value="{{ $p }}" @selected($branding['default_preset'] === $p)>{{ ucwords(str_replace('_', ' ', $p)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Ukuran Kertas Default</label>
                        <select name="default_paper_size" class="aero-input w-full px-3 py-2 text-xs">
                            @foreach ($paperSizes as $ps)
                                <option value="{{ $ps }}" @selected($branding['default_paper_size'] === $ps)>{{ $ps }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Orientasi Default</label>
                        <select name="default_orientation" class="aero-input w-full px-3 py-2 text-xs">
                            <option value="portrait" @selected($branding['default_orientation'] === 'portrait')>Portrait</option>
                            <option value="landscape" @selected($branding['default_orientation'] === 'landscape')>Landscape</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Bahasa Default</label>
                        <select name="default_language" class="aero-input w-full px-3 py-2 text-xs">
                            <option value="id" @selected($branding['default_language'] === 'id')>Bahasa Indonesia</option>
                            <option value="en" @selected($branding['default_language'] === 'en')>English</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold mb-1">Format Penomoran ({TYPE}, {SEQ}, {YEAR}, {MONTH}, {ROMAN_MONTH}, {COMPANY_CODE})</label>
                        <input type="text" name="number_format" value="{{ $branding['number_format'] }}" required class="aero-input w-full px-3 py-2 text-xs font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Kebijakan Reset Nomor</label>
                        <select name="number_reset_policy" class="aero-input w-full px-3 py-2 text-xs">
                            <option value="annual" @selected($branding['number_reset_policy'] === 'annual')>Tahunan (Annual)</option>
                            <option value="monthly" @selected($branding['number_reset_policy'] === 'monthly')>Bulanan (Monthly)</option>
                            <option value="never" @selected($branding['number_reset_policy'] === 'never')>Tidak Direset (Never)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Digit Urutan (Padding)</label>
                        <input type="number" name="sequence_padding" min="2" max="8" value="{{ $branding['sequence_padding'] }}" class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Klasifikasi Default</label>
                        <select name="default_classification" class="aero-input w-full px-3 py-2 text-xs">
                            @foreach (['public', 'internal', 'confidential', 'restricted'] as $cl)
                                <option value="{{ $cl }}" @selected($branding['default_classification'] === $cl)>{{ strtoupper($cl) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Logo Kop Surat (PNG/JPG/WebP, maks 1MB)</label>
                        <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="aero-input w-full px-2 py-1.5 text-xs">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold mb-1">Teks Footer Dokumen</label>
                        <input type="text" name="footer_text" value="{{ $branding['footer_text'] }}" class="aero-input w-full px-3 py-2 text-xs">
                    </div>
                    <div class="sm:col-span-2 rounded-xl border border-slate-200 dark:border-slate-700 p-3 bg-slate-50/70 dark:bg-slate-900/40">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="allow_owner_self_approval" value="1" @checked(! empty($branding['allow_owner_self_approval'])) @disabled($user->roleSlug() !== 'owner') class="mt-0.5 rounded border-slate-300 text-[#0066FF]">
                            <span>
                                <span class="block font-semibold text-[#0B132B] dark:text-white">Izinkan Owner Self-Approval (Kebijakan Khusus Perusahaan)</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5">Default: <strong>NONAKTIF</strong> (pemisahan tugas ketat: penyusun tidak dapat menyetujui dokumennya sendiri, termasuk Owner). Hanya Owner yang dapat mengaktifkan pengecualian ini, dan setiap keputusan dicatat pada audit log.</span>
                            </span>
                        </label>
                    </div>
                </div>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">Simpan Pengaturan Dokumen</button>
            </form>

            {{-- Authorized Signatories --}}
            <div class="aero-card p-5 space-y-4 text-xs">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Penandatangan Resmi ({{ $signatories->count() }})</h2>
                <form method="POST" action="{{ route('app.documents.signatories.store') }}" class="space-y-2.5">
                    @csrf
                    <select name="document_type" class="aero-input w-full px-3 py-2 text-xs">
                        <option value="*">Semua Jenis Dokumen (*)</option>
                        @foreach ($templates as $tk => $tm)
                            <option value="{{ $tk }}">{{ $tm['label'] }}</option>
                        @endforeach
                    </select>
                    <select name="user_id" required class="aero-input w-full px-3 py-2 text-xs">
                        @foreach ($staffUsers as $su)
                            <option value="{{ $su->id }}">{{ $su->name }} ({{ $su->position_title ?? 'Staff' }})</option>
                        @endforeach
                    </select>
                    <select name="signatory_role" class="aero-input w-full px-3 py-2 text-xs">
                        <option value="approved_by">Approved By</option>
                        <option value="authorized_signatory">Authorized Signatory</option>
                        <option value="reviewed_by">Reviewed By</option>
                        <option value="prepared_by">Prepared By</option>
                    </select>
                    <input type="text" name="display_title" placeholder="Jabatan pada tanda tangan" class="aero-input w-full px-3 py-2 text-xs">
                    <button type="submit" class="w-full py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">+ Tambah Penandatangan</button>
                </form>

                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($signatories as $s)
                        <div class="py-2">
                            <p class="font-bold">{{ $s->user?->name ?? '-' }}</p>
                            <p class="text-[11px] text-slate-400">{{ $s->signatory_role }} &bull; {{ $s->document_type }} &bull; {{ $s->display_title ?: '-' }}</p>
                        </div>
                    @empty
                        <p class="text-slate-400 py-3">Belum ada penandatangan khusus dikonfigurasi.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
