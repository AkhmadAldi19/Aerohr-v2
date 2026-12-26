@extends('layouts.app')

@section('title', 'Website Management — Blog & Documentation')
@section('page_title', 'Blog, Dokumentasi & Panduan')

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

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-5 aero-card p-5 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">{{ $editing ? 'Edit Konten' : 'Tambah Artikel / Dokumentasi' }}</h2>
            <form method="POST" action="{{ $editing ? route('superadmin.website.articles.update', $editing) : route('superadmin.website.articles.store') }}" class="space-y-3">
                @csrf
                @if ($editing) @method('PATCH') @endif

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Jenis Konten</label>
                        <select name="content_type" class="aero-input w-full" required>
                            @foreach (['blog' => 'Blog', 'documentation' => 'Dokumentasi', 'guide' => 'Panduan Pengguna'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(old('content_type', $editing?->content_type ?? 'blog') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Kategori</label>
                        <input type="text" name="category" value="{{ old('category', $editing?->category) }}" required class="aero-input w-full" placeholder="Absensi / HR / Rekrutmen">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Judul</label>
                    <input type="text" name="title" value="{{ old('title', $editing?->title) }}" required class="aero-input w-full">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Slug (opsional saat buat)</label>
                        <input type="text" name="slug" value="{{ old('slug', $editing?->slug) }}" @if ($editing) required @endif class="aero-input w-full" placeholder="otomatis-dari-judul">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Status Publikasi</label>
                        <select name="status" class="aero-input w-full" required>
                            @foreach (['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(old('status', $editing?->status ?? 'draft') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Ringkasan (Excerpt)</label>
                    <textarea name="excerpt" rows="2" required class="aero-input w-full">{{ old('excerpt', $editing?->excerpt) }}</textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Isi Konten (Teks Terstruktur Aman — gunakan ## untuk subjudul, - atau 1. untuk daftar)</label>
                    <textarea name="body" rows="6" required class="aero-input w-full">{{ old('body', $editing?->body) }}</textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Cover Media</label>
                        <select name="cover_media_id" class="aero-input w-full">
                            <option value="">Tanpa cover</option>
                            @foreach ($mediaItems as $m)
                                <option value="{{ $m->id }}" @selected((int) old('cover_media_id', $editing?->cover_media_id) === $m->id)>{{ $m->original_filename }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Urutan</label>
                        <input type="number" name="sort_order" min="0" max="999" value="{{ old('sort_order', $editing?->sort_order ?? 0) }}" class="aero-input w-full">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">SEO Title</label>
                        <input type="text" name="seo_title" value="{{ old('seo_title', $editing?->seo_title) }}" class="aero-input w-full">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">SEO Description</label>
                        <input type="text" name="seo_description" value="{{ old('seo_description', $editing?->seo_description) }}" class="aero-input w-full">
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    @if ($editing)
                        <a href="{{ route('superadmin.website.articles') }}" class="text-xs font-semibold text-[var(--text-muted)] hover:underline">Batal Edit</a>
                    @else
                        <span></span>
                    @endif
                    <button type="submit" class="aero-btn-primary px-5 py-2 text-xs font-semibold rounded-xl">{{ $editing ? 'Simpan Perubahan' : 'Simpan Konten' }}</button>
                </div>
            </form>
        </div>

        <div class="lg:col-span-7 aero-card p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-[var(--text-primary)]">Daftar Konten Resource Center</h2>
                <div class="flex gap-1.5 text-xs">
                    @foreach (['all' => 'Semua', 'blog' => 'Blog', 'documentation' => 'Dokumentasi', 'guide' => 'Panduan'] as $tk => $tl)
                        <a href="{{ route('superadmin.website.articles', ['type' => $tk]) }}"
                           class="px-3 py-1 rounded-lg font-semibold {{ $activeType === $tk ? 'bg-blue-600 text-white' : 'bg-[var(--bg-surface-muted)] text-[var(--text-secondary)]' }}">{{ $tl }}</a>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[var(--text-muted)] border-b border-[var(--divider-color)]">
                        <tr>
                            <th class="py-2 pr-3">Judul & Slug</th>
                            <th class="py-2 pr-3">Jenis</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--divider-color)]">
                        @foreach ($articles as $art)
                            <tr>
                                <td class="py-2.5 pr-3">
                                    <p class="font-semibold text-[var(--text-primary)]">{{ $art->title }}</p>
                                    <p class="text-[11px] text-[var(--text-muted)]">/resources/{{ $art->slug }} · {{ $art->category }}</p>
                                </td>
                                <td class="py-2.5 pr-3">{{ ucfirst($art->content_type) }}</td>
                                <td class="py-2.5 pr-3">
                                    <span class="px-2 py-0.5 rounded-full font-semibold {{ $art->status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $art->status }}</span>
                                </td>
                                <td class="py-2.5 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('superadmin.website.articles', ['edit' => $art->id]) }}" class="text-blue-600 font-semibold hover:underline">Edit</a>
                                    @if ($art->status === 'published')
                                        <a href="{{ route('public.resources.show', ['slug' => $art->slug]) }}" target="_blank" rel="noopener noreferrer" class="text-[var(--text-secondary)] hover:underline">Lihat</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $articles->links() }}</div>
        </div>
    </div>
</div>
@endsection
