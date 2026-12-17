@extends('layouts.app')

@section('title', 'Rekrutmen AI (ATS) — AEROHR v2')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Rekrutmen AI (ATS) &amp; Onboarding</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola lowongan aktif, saring pelamar dengan AI Match Score, hingga <strong>1-Klik Onboard jadi Karyawan Aktif</strong>.</p>
    </div>
    <button type="button" onclick="document.getElementById('newJobModal').classList.remove('hidden')"
        class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition cursor-pointer self-start sm:self-auto">
        + Buka Lowongan Baru
    </button>
</div>

{{-- Active Job Openings --}}
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    @foreach ($jobs as $job)
        <div class="aero-card p-5 space-y-2.5 text-xs">
            <div class="flex items-center justify-between">
                <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-sky-300 font-bold">{{ $job->department?->name }}</span>
                <span class="font-semibold text-[#FFA000] tabular-nums">{{ $job->applications_count }} Pelamar</span>
            </div>
            <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">{{ $job->title }}</h2>
            <p class="text-[#475569] dark:text-slate-400">{{ $job->location }} &bull; {{ $job->employment_type }} &bull; {{ $job->salary_range ?? 'Kompetitif' }}</p>
        </div>
    @endforeach
</div>

{{-- Candidate Pipeline --}}
<div class="aero-card overflow-hidden">
    <div class="p-5 border-b border-slate-100 dark:border-slate-800">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Pipeline Kandidat ({{ $applications->count() }})</h2>
    </div>
    <div class="divide-y divide-slate-100 dark:divide-slate-800">
        @forelse ($applications as $app)
            <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $app->applicant?->name }}</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold tabular-nums">{{ $app->ai_score }}% AI Match</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-[#0066FF]/10 text-[#0066FF] dark:text-sky-300 font-bold">{{ $app->stage }}</span>
                    </div>
                    <p class="font-semibold text-[#475569] dark:text-slate-300">Melamar: {{ $app->jobOpening?->title }} ({{ $app->jobOpening?->department?->name }})</p>
                    <p class="text-[#475569] dark:text-slate-400">{{ $app->cover_note }}</p>
                    <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px]">
                        @if ($app->interview_at)
                            <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-[#0B132B] dark:text-slate-200 font-semibold">Interview: {{ $app->interview_at->format('d M Y H:i') }}</span>
                        @endif
                        @if ($app->interview_result)
                            <span class="px-2 py-0.5 rounded-md bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 font-semibold">Hasil: {{ $app->interview_result }} {{ $app->interview_score ? '('.$app->interview_score.')' : '' }}</span>
                        @endif
                        @if ($app->onboarding_docs_submitted)
                            <span class="px-2 py-0.5 rounded-md {{ $app->onboarding_docs_validated ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400' : 'bg-amber-500/15 text-amber-700 dark:text-[#FFA000]' }} font-semibold">
                                {{ $app->onboarding_docs_validated ? '✓ Dokumen Onboarding Tervalidasi' : 'Dokumen Onboarding Menunggu Validasi' }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if (! $app->onboarded_user_id)
                        <form method="POST" action="{{ route('app.recruitment.applications.stage', $app) }}" class="flex flex-wrap items-center gap-1.5">
                            @csrf @method('PATCH')
                            <select name="stage" class="aero-input px-2.5 py-1.5 text-xs font-semibold">
                                @foreach (['Screening', 'Interview', 'Offering', 'Diterima', 'Ditolak'] as $st)
                                    <option value="{{ $st }}" @selected($app->stage === $st)>{{ $st }}</option>
                                @endforeach
                            </select>
                            <select name="interview_result" class="aero-input px-2 py-1.5 text-xs">
                                <option value="">Hasil Interview</option>
                                @foreach (['Menunggu', 'Lulus', 'Cadangan', 'Tidak Lulus'] as $res)
                                    <option value="{{ $res }}" @selected($app->interview_result === $res)>{{ $res }}</option>
                                @endforeach
                            </select>
                            <input type="datetime-local" name="interview_at" value="{{ $app->interview_at?->format('Y-m-d\TH:i') }}" class="aero-input px-2 py-1.5 text-xs dark:[color-scheme:dark]">
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">Update</button>
                        </form>

                        @if ($app->onboarding_docs_submitted && ! $app->onboarding_docs_validated)
                            <form method="POST" action="{{ route('app.recruitment.applications.validate-onboarding', $app) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#FFA000] hover:bg-amber-600 text-white font-bold cursor-pointer">
                                    Validasi Dokumen
                                </button>
                            </form>
                        @endif

                        @if ($user->hasPermission('recruitment.manage'))
                            <form method="POST" action="{{ route('app.recruitment.applications.onboard', $app) }}" onsubmit="return confirm('Konversi pelamar ini menjadi Karyawan Aktif (tanpa duplikasi akun) sekarang?')">
                                @csrf
                                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-sm cursor-pointer">
                                    ✓ 1-Klik Onboard
                                </button>
                            </form>
                        @endif
                    @else
                        <span class="px-3 py-1.5 rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold">Sudah Menjadi Karyawan (Akun Terhubung)</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-8 text-center text-xs text-slate-400">Belum ada pelamar masuk.</p>
        @endforelse
    </div>
</div>

{{-- Modal Buka Lowongan --}}
<div id="newJobModal" class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="aero-card w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#0B132B] dark:text-white">Buka Lowongan Baru</h3>
            <button type="button" onclick="document.getElementById('newJobModal').classList.add('hidden')" class="text-slate-400 cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="{{ route('app.recruitment.jobs.store') }}" class="p-5 space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2">
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Posisi / Judul Lowongan *</label>
                    <input type="text" name="title" required placeholder="cth. Backend Laravel Developer" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Divisi *</label>
                    <select name="department_id" required class="aero-input w-full px-3 py-2 mt-1">
                        @foreach ($departments as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Tipe Kerja</label>
                    <select name="employment_type" class="aero-input w-full px-3 py-2 mt-1">
                        <option value="Full-time">Full-time</option>
                        <option value="Kontrak">Kontrak</option>
                        <option value="Magang">Magang</option>
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Lokasi *</label>
                    <input type="text" name="location" required value="Jakarta / Hybrid" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div>
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Kisaran Gaji</label>
                    <input type="text" name="salary_range" placeholder="Rp 8 Jt – Rp 12 Jt" class="aero-input w-full px-3 py-2 mt-1">
                </div>
                <div class="col-span-2">
                    <label class="font-semibold text-[#475569] dark:text-slate-300">Deskripsi Pekerjaan *</label>
                    <textarea name="description" rows="3" required class="aero-input w-full px-3 py-2 mt-1"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('newJobModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0066FF] text-white font-semibold cursor-pointer">Publikasikan</button>
            </div>
        </form>
    </div>
</div>
@endsection
