@extends('layouts.app')

@section('title', 'Website Management — SEO, Navigasi & Footer')
@section('page_title', 'Pengaturan Umum, Navigasi, SEO & Footer')

@section('content')
<div class="space-y-6">
    @if (session('status'))
        <div class="aero-card p-4 border-emerald-300 bg-emerald-50/70 text-emerald-800 text-sm font-medium">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="aero-card p-4 border-rose-300 bg-rose-50/70 text-rose-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-[var(--text-primary)]">Pengaturan Website (v{{ $setting->version }})</h2>
            <p class="text-xs text-[var(--text-muted)]">Simpan sebagai Draft terlebih dahulu untuk pratinjau aman sebelum dipublikasikan. Flag privasi & harga publik bersifat fail-closed.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('superadmin.website.preview') }}" target="_blank" rel="noopener noreferrer" class="aero-btn-secondary px-3 py-2 text-xs font-semibold rounded-xl">Pratinjau Draft</a>
            <form method="POST" action="{{ route('superadmin.website.settings.publish') }}">
                @csrf
                <input type="hidden" name="expected_version" value="{{ $setting->version }}">
                <button type="submit" class="aero-btn-primary px-4 py-2 text-xs font-semibold rounded-xl">Publikasikan Draft</button>
            </form>
            @if ($setting->previous_published_payload)
                <form method="POST" action="{{ route('superadmin.website.settings.restore') }}">
                    @csrf
                    <input type="hidden" name="expected_version" value="{{ $setting->version }}">
                    <button type="submit" class="aero-btn-secondary px-3 py-2 text-xs font-semibold rounded-xl">Pulihkan Versi Sebelumnya</button>
                </form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('superadmin.website.settings.update') }}" class="space-y-6">
        @csrf
        @method('PATCH')
        <input type="hidden" name="expected_version" value="{{ $setting->version }}">

        <div class="aero-card p-6 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">Identitas & Metadata SEO Publik</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Nama Website *</label>
                    <input type="text" name="site_name" value="{{ old('site_name', $setting->site_name) }}" required class="aero-input w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Tagline *</label>
                    <input type="text" name="tagline" value="{{ old('tagline', $setting->tagline) }}" required class="aero-input w-full text-xs">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold mb-1">Deskripsi Website</label>
                    <textarea name="description" rows="2" class="aero-input w-full text-xs">{{ old('description', $setting->description) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Default SEO Title *</label>
                    <input type="text" name="default_seo_title" value="{{ old('default_seo_title', $setting->default_seo_title) }}" required class="aero-input w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Robots Directive *</label>
                    <select name="robots_directive" class="aero-input w-full text-xs">
                        @foreach (['index, follow', 'noindex, nofollow', 'index, nofollow'] as $rd)
                            <option value="{{ $rd }}" @selected(old('robots_directive', $setting->robots_directive) === $rd)>{{ $rd }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-semibold mb-1">Default SEO Description</label>
                    <textarea name="default_seo_description" rows="2" class="aero-input w-full text-xs">{{ old('default_seo_description', $setting->default_seo_description) }}</textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                <div>
                    <label class="block text-xs font-semibold mb-1">Logo Media</label>
                    <select name="logo_media_id" class="aero-input w-full text-xs">
                        <option value="">Default AEROHR Mark</option>
                        @foreach ($mediaItems as $m)
                            <option value="{{ $m->id }}" @selected((int) old('logo_media_id', $setting->logo_media_id) === $m->id)>{{ $m->original_filename }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Favicon Media</label>
                    <select name="favicon_media_id" class="aero-input w-full text-xs">
                        <option value="">Default</option>
                        @foreach ($mediaItems as $m)
                            <option value="{{ $m->id }}" @selected((int) old('favicon_media_id', $setting->favicon_media_id) === $m->id)>{{ $m->original_filename }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Open Graph Image</label>
                    <select name="og_image_media_id" class="aero-input w-full text-xs">
                        <option value="">Belum dipilih</option>
                        @foreach ($mediaItems as $m)
                            <option value="{{ $m->id }}" @selected((int) old('og_image_media_id', $setting->og_image_media_id) === $m->id)>{{ $m->original_filename }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="aero-card p-6 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">Kontak Publik, Legal & Copyright</h2>
            <p class="text-xs text-[var(--text-muted)]">Kosongkan alamat/kontak atau URL legal apabila dokumen resminya belum final (tidak akan ditampilkan di footer publik).</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Email Kontak Publik</label>
                    <input type="email" name="contact_email" value="{{ old('contact_email', $setting->contact_email) }}" class="aero-input w-full text-xs" placeholder="Opsional">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Telepon Publik</label>
                    <input type="text" name="contact_phone" value="{{ old('contact_phone', $setting->contact_phone) }}" class="aero-input w-full text-xs" placeholder="Opsional">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Footer Copyright *</label>
                    <input type="text" name="footer_copyright" value="{{ old('footer_copyright', $setting->footer_copyright) }}" required class="aero-input w-full text-xs">
                </div>
                <div class="md:col-span-3">
                    <label class="block text-xs font-semibold mb-1">Alamat Kantor (Opsional)</label>
                    <input type="text" name="contact_address" value="{{ old('contact_address', $setting->contact_address) }}" class="aero-input w-full text-xs" placeholder="Kosongkan jika belum dipublikasikan">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">URL Kebijakan Privasi (Validasi URL Ketat)</label>
                    <input type="text" name="privacy_url" value="{{ old('privacy_url', $setting->privacy_url) }}" class="aero-input w-full text-xs" placeholder="/resources/privacy atau https://...">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">URL Syarat & Ketentuan (Validasi URL Ketat)</label>
                    <input type="text" name="terms_url" value="{{ old('terms_url', $setting->terms_url) }}" class="aero-input w-full text-xs" placeholder="/resources/terms atau https://...">
                </div>
            </div>
        </div>

        <div class="aero-card p-6 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">Konfigurasi Navigasi & Footer (JSON Tervalidasi)</h2>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Navigation Items JSON</label>
                    <textarea name="nav_items_json" rows="9" class="aero-input w-full font-mono text-xs">{{ json_encode($setting->nav_items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Footer Columns JSON</label>
                    <textarea name="footer_columns_json" rows="9" class="aero-input w-full font-mono text-xs">{{ json_encode($setting->footer_columns, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Social Links JSON</label>
                <textarea name="social_links_json" rows="3" class="aero-input w-full font-mono text-xs">{{ json_encode($setting->social_links ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
            </div>
        </div>

        <div class="aero-card p-6 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">Tata Kelola Privasi, Lead Publik & Persetujuan Harga</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <label class="flex items-start gap-2.5 p-3 rounded-xl border border-[var(--border-subtle)] cursor-pointer">
                    <input type="hidden" name="public_pricing_approved" value="0">
                    <input type="checkbox" name="public_pricing_approved" value="1" @checked($setting->public_pricing_approved) class="mt-0.5 rounded">
                    <span><strong>Setujui Harga Publik</strong><br><span class="text-[var(--text-muted)]">Nonaktif = hanya tampilkan "Hubungi Kami".</span></span>
                </label>
                <label class="flex items-start gap-2.5 p-3 rounded-xl border border-[var(--border-subtle)] cursor-pointer">
                    <input type="hidden" name="privacy_policy_approved" value="0">
                    <input type="checkbox" name="privacy_policy_approved" value="1" @checked($setting->privacy_policy_approved) class="mt-0.5 rounded">
                    <span><strong>Kebijakan Privasi Disetujui</strong><br><span class="text-[var(--text-muted)]">Wajib aktif + URL Privasi valid untuk lead publik.</span></span>
                </label>
                <label class="flex items-start gap-2.5 p-3 rounded-xl border border-[var(--border-subtle)] cursor-pointer">
                    <input type="hidden" name="is_public_lead_collection_enabled" value="0">
                    <input type="checkbox" name="is_public_lead_collection_enabled" value="1" @checked($setting->is_public_lead_collection_enabled) class="mt-0.5 rounded">
                    <span><strong>Aktifkan Form Request Demo</strong><br><span class="text-[var(--text-muted)]">Gagal-tertutup (fail-closed) jika privasi belum disetujui.</span></span>
                </label>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" name="save_mode" value="draft" class="aero-btn-secondary px-5 py-2.5 text-xs font-semibold rounded-xl">Simpan sebagai Draft</button>
            <button type="submit" name="save_mode" value="publish" class="aero-btn-primary px-6 py-2.5 text-xs font-semibold rounded-xl">Simpan & Publikasikan</button>
        </div>
    </form>
</div>
@endsection
