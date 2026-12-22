@extends('layouts.app')

@section('title', 'Manpower, Bank Soal, Asesmen & Talent Pool — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <a href="{{ route('app.recruitment.index') }}" class="text-xs font-semibold text-[#0066FF]">&larr; Daftar Lowongan</a>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Manpower Request, Bank Soal, Asesmen Online &amp; Talent Pool</h1>
        </div>
    </div>

    @if (! $has7j)
        <x-ui.alert tone="warning">Tabel Phase 7J (migration 0028) belum dimigrasi pada database aktif.</x-ui.alert>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
            {{-- Manpower Requests --}}
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Manpower Request ({{ $manpowerRequests->count() }})</h2>
                <form method="POST" action="{{ route('app.recruitment.manpower.store') }}" class="space-y-2.5">
                    @csrf
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="position_title" required placeholder="Posisi yang dibutuhkan" class="aero-input px-3 py-2 text-xs">
                        <select name="department_id" required class="aero-input px-3 py-2 text-xs">
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}">{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <input type="number" name="requested_headcount" min="1" value="1" required class="aero-input px-3 py-2 text-xs">
                        <select name="employment_type" class="aero-input px-3 py-2 text-xs">
                            <option value="Full-time">Full-time</option>
                            <option value="Kontrak">Kontrak</option>
                        </select>
                    </div>
                    <textarea name="request_reason" rows="2" required placeholder="Alasan kebutuhan tenaga kerja..." class="aero-input w-full px-3 py-2 text-xs"></textarea>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">+ Ajukan Manpower Request</button>
                </form>

                <div class="divide-y divide-slate-100 dark:divide-slate-800 pt-2">
                    @foreach ($manpowerRequests as $mp)
                        <div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $mp->position_title }} ({{ $mp->allocated_headcount }}/{{ $mp->requested_headcount }})</p>
                                <p class="text-[11px] text-slate-400">{{ $mp->department?->name }} &bull; Status: {{ strtoupper($mp->status) }}</p>
                            </div>
                            <div class="flex gap-1.5">
                                @if ($mp->status === 'submitted')
                                    <form method="POST" action="{{ route('app.recruitment.manpower.approve', $mp) }}">@csrf<input type="hidden" name="decision" value="approved"><button class="px-2.5 py-1 rounded bg-emerald-600 text-white font-bold cursor-pointer">Approve</button></form>
                                @elseif ($mp->status === 'approved' && $mp->remainingHeadcount() > 0)
                                    <form method="POST" action="{{ route('app.recruitment.manpower.create-vacancy', $mp) }}">@csrf<button class="px-2.5 py-1 rounded bg-[#0066FF] text-white font-bold cursor-pointer">+ Buat Lowongan</button></form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Question Bank & Assessment Builder --}}
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Bank Soal Privat ({{ $questions->count() }}) &amp; Assessment Builder ({{ $assessments->count() }})</h2>
                <form method="POST" action="{{ route('app.recruitment.questions.store') }}" class="space-y-2.5">
                    @csrf
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="category" value="job_knowledge" required class="aero-input px-3 py-2 text-xs">
                        <select name="question_type" class="aero-input px-3 py-2 text-xs">
                            <option value="single_choice">Pilihan Ganda (Single)</option>
                            <option value="multiple_select">Pilihan Ganda (Multi)</option>
                            <option value="true_false">Benar / Salah</option>
                            <option value="essay">Esai (Penilaian Manual)</option>
                            <option value="case_study">Studi Kasus</option>
                        </select>
                        <select name="difficulty" class="aero-input px-3 py-2 text-xs">
                            <option value="easy">Easy</option>
                            <option value="medium" selected>Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                        <input type="number" name="max_score" value="10" min="1" required class="aero-input px-3 py-2 text-xs">
                    </div>
                    <textarea name="question_text" rows="2" required placeholder="Teks pertanyaan..." class="aero-input w-full px-3 py-2 text-xs"></textarea>
                    <textarea name="options_text" rows="2" placeholder="Opsi jawaban (1 per baris)" class="aero-input w-full px-3 py-2 text-xs"></textarea>
                    <input type="text" name="correct_answer_text" placeholder="Kunci jawaban (privat)" class="aero-input w-full px-3 py-2 text-xs">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-bold cursor-pointer">+ Tambah ke Bank Soal</button>
                </form>

                @if ($questions->count() > 0)
                    <form method="POST" action="{{ route('app.recruitment.assessments.store') }}" class="space-y-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                        @csrf
                        <p class="font-bold">Buat &amp; Publikasikan Asesmen Baru</p>
                        <div class="grid grid-cols-3 gap-2">
                            <input type="text" name="title" required placeholder="Judul Asesmen" class="aero-input px-2.5 py-1.5 col-span-2">
                            <input type="number" name="duration_minutes" value="30" min="5" required class="aero-input px-2.5 py-1.5">
                            <input type="hidden" name="category" value="job_knowledge">
                            <input type="hidden" name="passing_score" value="70">
                            <input type="hidden" name="max_attempts" value="1">
                        </div>
                        <div class="max-h-28 overflow-y-auto space-y-1">
                            @foreach ($questions as $q)
                                <label class="flex items-center gap-2"><input type="checkbox" name="question_ids[]" value="{{ $q->id }}" checked> <span class="truncate">{{ $q->question_text }}</span></label>
                            @endforeach
                        </div>
                        <button type="submit" class="px-4 py-1.5 rounded-xl bg-emerald-600 text-white font-bold cursor-pointer">Publikasikan Asesmen (v1)</button>
                    </form>
                @endif
            </div>

            {{-- Talent Pool --}}
            <div class="aero-card p-5 lg:col-span-2 space-y-2">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Tenant Talent Pool ({{ $talentPool->count() }})</h2>
                @forelse ($talentPool as $tp)
                    <p>{{ $tp->applicant?->name }} — Status: <strong>{{ strtoupper($tp->status) }}</strong> &bull; Retensi s.d. {{ $tp->retention_expires_at?->format('d M Y') ?? '-' }}</p>
                @empty
                    <p class="text-slate-400">Belum ada kandidat pada Talent Pool.</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
