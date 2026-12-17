@extends('layouts.app')

@section('title', 'Employee Feedback & Pulse Check — AEROHR v3')

@section('content')
<div class="space-y-5 max-w-4xl mx-auto">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Employee Voice &amp; Pulse Check</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Survei Internal &amp; Kanal Masukan Karyawan</h1>
        </div>
        <div class="aero-card px-4 py-2 text-xs">
            Rata-rata Mood: <strong class="text-[#0066FF] text-base">{{ $avgMood }} / 5</strong>
        </div>
    </div>

    <div class="aero-card p-5">
        <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Kirim Pulse Check atau Masukan</h2>
        <form method="POST" action="{{ route('feedback.store') }}" class="mt-3 space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <select name="category" class="aero-input px-3 py-2.5">
                    @foreach (['Pulse Check', 'Saran', 'Keluhan', 'Apresiasi'] as $c) <option value="{{ $c }}">{{ $c }}</option> @endforeach
                </select>
                <select name="mood_score" class="aero-input px-3 py-2.5">
                    <option value="5">5 — Sangat Puas / Semangat</option>
                    <option value="4" selected>4 — Baik</option>
                    <option value="3">3 — Cukup</option>
                    <option value="2">2 — Kurang Nyaman</option>
                    <option value="1">1 — Butuh Perhatian Segera</option>
                </select>
            </div>
            <textarea name="message" required rows="3" placeholder="Bagikan saran, aspirasi, atau kendala lingkungan kerja Anda..." class="aero-input w-full px-3 py-2.5"></textarea>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="inline-flex items-center gap-2 font-semibold text-[#475569] dark:text-slate-300 cursor-pointer">
                    <input type="checkbox" name="is_anonymous" value="1" class="rounded">
                    <span>Kirim sebagai Anonim (Identitas disembunyikan)</span>
                </label>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Kirim Masukan</button>
            </div>
        </form>
    </div>

    <div class="space-y-3">
        @forelse ($feedbacks as $fb)
            <div class="aero-card p-5 space-y-2 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold text-[#0B132B] dark:text-white">{{ $fb->is_anonymous ? 'Anonim' : ($fb->author?->name ?? 'Karyawan') }} &bull; {{ $fb->category }}</span>
                    <span class="px-2.5 py-0.5 rounded-full font-bold bg-[#0066FF]/10 text-[#0066FF]">Mood {{ $fb->mood_score }}/5</span>
                </div>
                <p class="text-[#334155] dark:text-slate-300">{{ $fb->message }}</p>
                @if ($fb->hr_response)
                    <p class="p-2.5 rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 font-semibold">Tanggapan HR: {{ $fb->hr_response }}</p>
                @elseif ($canReviewAll)
                    <form method="POST" action="{{ route('feedback.respond', $fb) }}" class="flex gap-2 pt-2">
                        @csrf @method('PATCH')
                        <input type="text" name="hr_response" required placeholder="Tulis tanggapan resmi HR..." class="aero-input px-3 py-1.5 flex-1">
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold cursor-pointer">Tanggapi</button>
                    </form>
                @endif
            </div>
        @empty
            <div class="aero-card p-6 text-center text-xs text-slate-400">Belum ada masukan yang dikirim.</div>
        @endforelse
    </div>
</div>
@endsection
