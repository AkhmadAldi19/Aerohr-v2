@extends('layouts.app')

@section('title', 'Rekrutmen & ATS — Daftar Lowongan — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#0066FF]">Applicant Tracking System (ATS)</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Rekrutmen — Pusat Lowongan Kerja</h1>
            <p class="text-xs text-slate-500 mt-1">Pilih lowongan untuk membuka workspace rekrutmen khusus posisi tersebut (Screening, Asesmen, Interview, Offering, Onboarding).</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('app.recruitment.assessments.index') }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">
                Manpower, Bank Soal &amp; Asesmen ({{ $assessmentCount ?? 0 }})
            </a>
            <button type="button" onclick="document.getElementById('modal-create-vacancy').classList.toggle('hidden')" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white text-xs font-bold cursor-pointer">
                + Buat Lowongan Baru
            </button>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('app.recruitment.index') }}" class="aero-card p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari posisi atau lokasi..." class="aero-input px-3 py-2 text-xs">
        <select name="department_id" class="aero-input px-3 py-2 text-xs">
            <option value="">Semua Departemen</option>
            @foreach ($departments as $d)
                <option value="{{ $d->id }}" @selected((string) request('department_id') === (string) $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        <select name="status" class="aero-input px-3 py-2 text-xs">
            <option value="">Semua Status</option>
            @foreach (['open' => 'Open', 'draft' => 'Draft', 'on_hold' => 'On Hold', 'closed' => 'Closed'] as $sk => $sl)
                <option value="{{ $sk }}" @selected(request('status') === $sk)>{{ $sl }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">Filter Lowongan</button>
    </form>

    {{-- Create Vacancy Drawer --}}
    <div id="modal-create-vacancy" class="hidden aero-card p-5 space-y-4">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Publikasikan Lowongan Kerja Baru</h2>
        <form method="POST" action="{{ route('app.recruitment.jobs.store') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            @csrf
            <div>
                <label class="block font-semibold mb-1">Judul Posisi</label>
                <input type="text" name="title" required class="aero-input w-full px-3 py-2 text-xs" placeholder="mis. Senior Laravel Engineer">
            </div>
            <div>
                <label class="block font-semibold mb-1">Departemen</label>
                <select name="department_id" required class="aero-input w-full px-3 py-2 text-xs">
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Lokasi Kerja</label>
                <input type="text" name="location" required class="aero-input w-full px-3 py-2 text-xs" placeholder="Jakarta / Hybrid">
            </div>
            <div>
                <label class="block font-semibold mb-1">Tipe Kontrak</label>
                <select name="employment_type" required class="aero-input w-full px-3 py-2 text-xs">
                    <option value="Full-time">Full-time</option>
                    <option value="Kontrak">Kontrak</option>
                    <option value="Magang">Magang</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold mb-1">Deskripsi Pekerjaan</label>
                <textarea name="description" rows="3" required class="aero-input w-full px-3 py-2 text-xs"></textarea>
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">Publikasikan Lowongan</button>
            </div>
        </form>
    </div>

    {{-- Vacancy-Centered Cards Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @forelse ($jobs as $job)
            @php
                $apps = $job->applications ?? collect();
                $shortlisted = $apps->filter(fn ($a) => in_array($a->ats_status ?? '', ['shortlisted', 'assessment_invited', 'assessment_in_progress', 'assessment_submitted', 'assessment_reviewed'], true))->count();
                $interviews = $apps->filter(fn ($a) => in_array($a->ats_status ?? '', ['interview_scheduled', 'interview_completed', 'final_review'], true) || $a->stage === 'Interview')->count();
                $offerings = $apps->filter(fn ($a) => in_array($a->ats_status ?? '', ['offering', 'offer_accepted', 'onboarding'], true) || $a->stage === 'Offering')->count();
                $reqHead = (int) ($job->required_headcount ?? 1);
                $fillHead = (int) ($job->filled_headcount ?? 0);
            @endphp
            <div class="aero-card p-5 flex flex-col justify-between gap-4">
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-base font-bold text-[#0B132B] dark:text-white">{{ $job->title }}</h3>
                            <p class="text-xs text-slate-500">{{ $job->department?->name ?? 'Umum' }} &bull; {{ $job->location }} &bull; {{ $job->employment_type }}</p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $job->is_open ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-600' }}">
                            {{ strtoupper($job->status ?? ($job->is_open ? 'OPEN' : 'CLOSED')) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-4 gap-2 pt-2 text-center">
                        <div class="rounded-lg bg-slate-50 dark:bg-slate-900/60 p-2">
                            <p class="text-sm font-extrabold text-[#0B132B] dark:text-white">{{ $apps->count() }}</p>
                            <p class="text-[10px] text-slate-500">Pelamar</p>
                        </div>
                        <div class="rounded-lg bg-blue-50/70 dark:bg-blue-950/30 p-2">
                            <p class="text-sm font-extrabold text-[#0066FF]">{{ $shortlisted }}</p>
                            <p class="text-[10px] text-slate-500">Shortlist</p>
                        </div>
                        <div class="rounded-lg bg-amber-50/70 dark:bg-amber-950/30 p-2">
                            <p class="text-sm font-extrabold text-amber-600">{{ $interviews }}</p>
                            <p class="text-[10px] text-slate-500">Interview</p>
                        </div>
                        <div class="rounded-lg bg-emerald-50/70 dark:bg-emerald-950/30 p-2">
                            <p class="text-sm font-extrabold text-emerald-600">{{ $offerings }}</p>
                            <p class="text-[10px] text-slate-500">Offering</p>
                        </div>
                    </div>
                    @if ($apps->count() > 0)
                        <div class="pt-1 text-[11px] text-slate-500 truncate">
                            Pelamar terbaru: {{ $apps->take(3)->map(fn ($a) => $a->applicant?->name)->filter()->implode(', ') }}
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-between pt-3 border-t border-slate-100 dark:border-slate-800 text-xs">
                    <span class="text-slate-500">Kuota: <strong class="text-[#0B132B] dark:text-white">{{ $fillHead }} / {{ $reqHead }}</strong></span>
                    <a href="{{ route('app.recruitment.vacancies.show', $job) }}" class="px-3.5 py-1.5 rounded-xl bg-[#0066FF] text-white font-bold hover:opacity-90">
                        Buka Workspace &rarr;
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full aero-card p-10 text-center text-sm text-slate-500">
                Belum ada lowongan kerja. Klik <strong>+ Buat Lowongan Baru</strong> untuk mulai merekrut.
            </div>
        @endforelse
    </div>
</div>
@endsection
