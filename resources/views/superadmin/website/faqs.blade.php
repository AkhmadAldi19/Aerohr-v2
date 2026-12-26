@extends('layouts.app')

@section('title', 'Website Management — FAQ Dinamis')
@section('page_title', 'Manajemen FAQ Dinamis')

@section('content')
<div class="space-y-6">
    @if (session('status'))
        <div class="aero-card p-4 border-emerald-300 bg-emerald-50/70 text-emerald-800 text-sm font-medium">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 aero-card p-5 space-y-4">
            <h2 class="text-base font-bold text-[var(--text-primary)]">Tambah FAQ Baru</h2>
            <form method="POST" action="{{ route('superadmin.website.faqs.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Kategori</label>
                        <input type="text" name="category" required value="Umum" class="aero-input w-full">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Urutan</label>
                        <input type="number" name="sort_order" min="0" max="999" value="{{ $faqs->count() + 1 }}" class="aero-input w-full">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Pertanyaan</label>
                    <input type="text" name="question" required class="aero-input w-full">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Jawaban</label>
                    <textarea name="answer" rows="4" required class="aero-input w-full"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3 items-center">
                    <select name="status" class="aero-input w-full">
                        <option value="draft">Draft</option>
                        <option value="published" selected>Published</option>
                        <option value="archived">Archived</option>
                    </select>
                    <label class="inline-flex items-center gap-2 text-xs font-semibold">
                        <input type="checkbox" name="is_visible" value="1" checked>
                        <span>Tampilkan</span>
                    </label>
                </div>
                <button type="submit" class="aero-btn-primary w-full py-2 text-xs font-semibold rounded-xl">Simpan FAQ</button>
            </form>
        </div>

        <div class="lg:col-span-8 space-y-3">
            @foreach ($faqs as $faq)
                <form method="POST" action="{{ route('superadmin.website.faqs.update', $faq) }}" class="aero-card p-4 space-y-3">
                    @csrf
                    @method('PATCH')
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <input type="text" name="category" value="{{ $faq->category }}" required class="aero-input text-xs">
                        <input type="number" name="sort_order" value="{{ $faq->sort_order }}" min="0" max="999" class="aero-input text-xs">
                        <select name="status" class="aero-input text-xs">
                            @foreach (['draft', 'published', 'archived'] as $st)
                                <option value="{{ $st }}" @selected($faq->status === $st)>{{ ucfirst($st) }}</option>
                            @endforeach
                        </select>
                        <label class="inline-flex items-center gap-2 text-xs font-semibold">
                            <input type="checkbox" name="is_visible" value="1" @checked($faq->is_visible)>
                            <span>Visible</span>
                        </label>
                    </div>
                    <input type="text" name="question" value="{{ $faq->question }}" required class="aero-input w-full text-xs font-semibold">
                    <textarea name="answer" rows="2" required class="aero-input w-full text-xs">{{ $faq->answer }}</textarea>
                    <div class="flex justify-end">
                        <button type="submit" class="aero-btn-secondary px-4 py-1.5 text-xs font-semibold rounded-lg">Perbarui FAQ</button>
                    </div>
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
