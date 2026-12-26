@extends('layouts.app')

@section('title', 'Website Management — Media Library')
@section('page_title', 'Public Website Media Library')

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

    <div class="aero-card p-5 space-y-4">
        <div>
            <h2 class="text-base font-bold text-[var(--text-primary)]">Unggah Aset Gambar Publik</h2>
            <p class="text-xs text-[var(--text-muted)]">Hanya format PNG, JPG, atau WEBP valid (maks 3 MB, 16×16–4096×4096 px). SVG & skrip ditolak. Penyimpanan terpisah sepenuhnya dari dokumen privat karyawan/absensi/payroll.</p>
        </div>

        <form method="POST" action="{{ route('superadmin.website.media.upload') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-xs font-semibold mb-1">File Gambar *</label>
                <input type="file" name="file" accept="image/png,image/jpeg,image/webp" required class="aero-input w-full text-xs">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Alt Text (Aksesibilitas) *</label>
                <input type="text" name="alt_text" required maxlength="255" placeholder="Deskripsi singkat gambar" class="aero-input w-full text-xs">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Caption (Opsional)</label>
                <input type="text" name="caption" maxlength="255" placeholder="Catatan opsional" class="aero-input w-full text-xs">
            </div>
            <button type="submit" class="aero-btn-primary py-2.5 px-4 text-xs font-semibold rounded-xl">Unggah & Verifikasi</button>
        </form>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @forelse ($items as $m)
            <div class="aero-card overflow-hidden flex flex-col">
            <div class="h-36 bg-slate-100 dark:bg-slate-800 flex items-center justify-center overflow-hidden relative">
                    <img src="{{ route('superadmin.website.media.preview', $m) }}" alt="{{ $m->alt_text }}" class="w-full h-full object-cover" loading="lazy">
                    <span class="absolute top-2 right-2 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $m->is_approved_public ? 'bg-emerald-600 text-white' : 'bg-amber-600 text-white' }}">
                        {{ $m->is_approved_public ? 'PUBLIK' : 'DRAFT' }}
                    </span>
                </div>
                <div class="p-3.5 text-xs space-y-1 flex-1 flex flex-col">
                    <p class="font-semibold text-[var(--text-primary)] truncate">{{ $m->original_filename }}</p>
                    <p class="text-[11px] text-[var(--text-muted)]">{{ $m->mime_type }} · {{ $m->width }}×{{ $m->height }} · {{ number_format($m->file_size / 1024, 1) }} KB</p>
                    <p class="text-[11px] text-[var(--text-secondary)] truncate">Alt: {{ $m->alt_text }}</p>
                    <div class="pt-2 mt-auto flex items-center justify-between gap-2 flex-wrap">
                        <form method="POST" action="{{ route('superadmin.website.media.approve', $m) }}">
                            @csrf
                            <input type="hidden" name="approve" value="{{ $m->is_approved_public ? '0' : '1' }}">
                            <button type="submit" class="text-blue-600 font-semibold hover:underline">
                                {{ $m->is_approved_public ? 'Tarik ke Draft' : 'Setujui Publik' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('superadmin.website.media.delete', $m) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-600 font-semibold hover:underline">Hapus</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="aero-card p-8 text-center text-sm text-[var(--text-muted)] sm:col-span-2 lg:col-span-4">
                Belum ada aset media publik yang diunggah.
            </div>
        @endforelse
    </div>

    <div>{{ $items->links() }}</div>
</div>
@endsection
