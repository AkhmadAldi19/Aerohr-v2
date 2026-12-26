@extends('layouts.app')

@section('title', 'Website Management — Homepage & Sections')
@section('page_title', 'Homepage & Section Configuration')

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
            <h1 class="text-xl font-bold text-[var(--text-primary)]">Konfigurasi Section Homepage</h1>
            <p class="text-sm text-[var(--text-secondary)]">Alur aman: <strong>DRAFT → PREVIEW → PUBLISHED → ARCHIVED</strong>. Menyimpan draft tidak mengubah halaman publik.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('superadmin.website.preview') }}" target="_blank" rel="noopener noreferrer" class="aero-btn-secondary px-4 py-2 text-xs font-semibold rounded-xl">Pratinjau Draft</a>
            <a href="{{ route('superadmin.settings') }}" class="aero-btn-secondary px-4 py-2 text-xs font-semibold rounded-xl">Kelola Harga Paket (Platform Settings)</a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 aero-card p-4 space-y-1.5">
            <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] px-2 mb-2">Daftar Section</h2>
            @foreach ($sections as $sec)
                <a href="{{ route('superadmin.website.sections', ['section' => $sec->section_key]) }}"
                   class="flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl text-xs font-semibold transition {{ $activeSection && $activeSection->id === $sec->id ? 'bg-blue-600 text-white' : 'hover:bg-[var(--bg-surface-muted)] text-[var(--text-primary)]' }}">
                    <span class="truncate">{{ $sec->sort_order }}. {{ ucwords(str_replace('_', ' ', $sec->section_key)) }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] {{ $sec->status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $sec->status }}
                    </span>
                </a>
            @endforeach
        </div>

        <div class="lg:col-span-8 space-y-4">
            @if ($activeSection)
                <div class="aero-card p-6 space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--divider-color)] pb-4">
                        <div>
                            <h2 class="text-lg font-bold text-[var(--text-primary)]">{{ ucwords(str_replace('_', ' ', $activeSection->section_key)) }}</h2>
                            <p class="text-xs text-[var(--text-muted)]">
                                Status: <strong>{{ strtoupper($activeSection->status) }}</strong> · Versi v{{ $activeSection->version }}
                                @if ($activeSection->hasUnpublishedChanges())
                                    · <span class="text-amber-600 font-semibold">Ada perubahan draft belum dipublikasikan</span>
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('superadmin.website.sections.publish', $activeSection) }}">
                                @csrf
                                <input type="hidden" name="expected_version" value="{{ $activeSection->version }}">
                                <button type="submit" class="aero-btn-primary px-4 py-2 text-xs font-semibold rounded-xl">Publikasikan Draft</button>
                            </form>
                            <form method="POST" action="{{ route('superadmin.website.sections.unpublish', $activeSection) }}">
                                @csrf
                                <button type="submit" class="aero-btn-secondary px-3 py-2 text-xs font-semibold rounded-xl">Arsipkan</button>
                            </form>
                            @if ($activeSection->previous_published_payload)
                                <form method="POST" action="{{ route('superadmin.website.sections.restore', $activeSection) }}">
                                    @csrf
                                    <button type="submit" class="aero-btn-secondary px-3 py-2 text-xs font-semibold rounded-xl">Pulihkan Versi Sebelumnya</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <form method="POST" action="{{ route('superadmin.website.sections.draft', $activeSection) }}" class="space-y-4">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="expected_version" value="{{ $activeSection->version }}">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold mb-1">Urutan Tampil</label>
                                <input type="number" name="sort_order" min="1" max="99" value="{{ $activeSection->sort_order }}" class="aero-input w-full" required>
                            </div>
                            <div class="flex items-end pb-2">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
                                    <input type="checkbox" name="is_visible" value="1" @checked($activeSection->is_visible) class="rounded">
                                    <span>Tampilkan section ini di website publik</span>
                                </label>
                            </div>
                        </div>

                        @if ($activeSection->section_key === 'hero')
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Eyebrow</label>
                                    <input type="text" name="eyebrow" value="{{ $activeSection->draft_payload['eyebrow'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Catatan Showcase Sintetis</label>
                                    <input type="text" name="demo_note" value="{{ $activeSection->draft_payload['demo_note'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Headline Baris 1</label>
                                    <input type="text" name="headline_line_1" value="{{ $activeSection->draft_payload['headline_line_1'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Headline Baris 2 (Aksen Biru)</label>
                                    <input type="text" name="headline_line_2" value="{{ $activeSection->draft_payload['headline_line_2'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold mb-1">Subjudul Hero</label>
                                    <textarea name="subtitle" rows="2" class="aero-input w-full">{{ $activeSection->draft_payload['subtitle'] ?? '' }}</textarea>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Label CTA Utama</label>
                                    <input type="text" name="primary_cta_label" value="{{ $activeSection->draft_payload['primary_cta_label'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">Label CTA Sekunder</label>
                                    <input type="text" name="secondary_cta_label" value="{{ $activeSection->draft_payload['secondary_cta_label'] ?? '' }}" class="aero-input w-full">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold mb-1">URL CTA Sekunder</label>
                                    <input type="text" name="secondary_cta_url" value="{{ $activeSection->draft_payload['secondary_cta_url'] ?? '#product' }}" class="aero-input w-full">
                                </div>
                            </div>
                        @else
                            <div>
                                <label class="block text-xs font-semibold mb-1">Structured Section JSON (Validasi Skema & URL Otomatis)</label>
                                <textarea name="payload_json" rows="14" class="aero-input w-full font-mono text-xs">{{ json_encode($activeSection->draft_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
                                <p class="text-[11px] text-[var(--text-muted)] mt-1">HTML/JavaScript mentah dan skema URL tidak aman (javascript:, data:, vbscript:, //) ditolak otomatis oleh server.</p>
                            </div>
                        @endif

                        <div class="flex justify-end">
                            <button type="submit" class="aero-btn-primary px-5 py-2.5 text-xs font-semibold rounded-xl">Simpan sebagai Draft</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
