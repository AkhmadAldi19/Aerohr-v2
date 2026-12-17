@extends('layouts.app')

@section('title', 'Portal Karir Pelamar — AEROHR v2')

@section('content')
<div class="space-y-6">
    <div class="rounded-2xl bg-gradient-to-br from-[#0066FF] to-[#0B132B] text-white p-6 shadow-lg">
        <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-[11px] font-bold uppercase">Portal Karir Pelamar</span>
        <h1 class="text-2xl font-extrabold mt-2">Halo, {{ $user->name }}!</h1>
        <p class="text-sm text-blue-100 mt-1">Lamar posisi impian dengan 1 klik dan pantau tahapan seleksi Anda secara transparan.</p>
    </div>

    {{-- Status Lamaran Saya --}}
    <div class="aero-card p-5 space-y-3">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Lamaran Saya ({{ $myApplications->count() }})</h2>
        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            @forelse ($myApplications as $app)
                <div class="py-3.5 space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $app->jobOpening?->title }}</p>
                            <p class="text-[#475569] dark:text-slate-400">{{ $app->jobOpening?->tenant?->name }} &bull; {{ $app->jobOpening?->department?->name }}</p>
                            @if ($app->interview_at)
                                <p class="text-[11px] font-semibold text-[#0066FF] dark:text-sky-300 mt-1">
                                    Jadwal Interview: {{ $app->interview_at->format('d M Y, H:i') }} {{ $app->interview_location ? '• '.$app->interview_location : '' }}
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold tabular-nums">{{ $app->ai_score }}% Match</span>
                            <span class="px-3 py-1 rounded-full bg-[#0066FF] text-white font-bold">{{ $app->stage }}</span>
                        </div>
                    </div>

                    @if (in_array($app->stage, ['Offering', 'Diterima'], true) && ! $app->onboarded_user_id)
                        <div class="p-3.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-[#0066FF]/20 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="font-bold text-[#0B132B] dark:text-white">Lengkapi Dokumen Onboarding &amp; Rekening Payroll</p>
                                @if ($app->onboarding_docs_validated)
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold">✓ Tervalidasi HR</span>
                                @elseif ($app->onboarding_docs_submitted)
                                    <span class="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-700 dark:text-[#FFA000] font-bold">Menunggu Validasi HR</span>
                                @endif
                            </div>
                            @if (! $app->onboarding_docs_submitted)
                                <form method="POST" action="{{ route('applicant.onboarding.submit', $app) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    @csrf
                                    <input type="text" name="bank_name" required placeholder="Nama Bank (cth. BCA)" class="aero-input px-3 py-2">
                                    <input type="text" name="bank_account" required placeholder="Nomor Rekening" class="aero-input px-3 py-2">
                                    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="text-[11px] text-[#475569] dark:text-slate-300 self-center">
                                    <button type="submit" class="sm:col-span-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer">
                                        Kirim Dokumen Onboarding ke HR &rarr;
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-slate-400 italic py-4 text-center">Anda belum mengirim lamaran. Pilih lowongan aktif di bawah!</p>
            @endforelse
        </div>
    </div>

    {{-- Lowongan Tersedia --}}
    <div class="space-y-3">
        <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Lowongan Aktif ({{ $openJobs->count() }})</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($openJobs as $job)
                @php $already = in_array($job->id, $appliedJobIds, true); @endphp
                <div class="aero-card p-5 flex flex-col justify-between gap-4 text-xs">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-[#FFA000] font-bold">{{ $job->tenant?->name }}</span>
                            <span class="text-[#475569] dark:text-slate-400 font-semibold">{{ $job->employment_type }}</span>
                        </div>
                        <h3 class="text-base font-bold text-[#0B132B] dark:text-white">{{ $job->title }}</h3>
                        <p class="text-[#475569] dark:text-slate-400">{{ $job->location }} &bull; {{ $job->salary_range ?? 'Gaji Kompetitif' }}</p>
                        <p class="text-[#475569] dark:text-slate-300 leading-relaxed pt-1">{{ $job->description }}</p>
                    </div>

                    @if ($already)
                        <span class="w-full py-2.5 rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold text-center">✓ Sudah Dilamar</span>
                    @else
                        <form method="POST" action="{{ route('applicant.apply', $job) }}" enctype="multipart/form-data" class="space-y-2">
                            @csrf
                            <input type="text" name="cover_note" placeholder="Catatan singkat pengalaman Anda..." class="aero-input w-full px-3 py-2">
                            <input type="file" name="cv" accept=".pdf,.doc,.docx" class="w-full text-[11px] text-[#475569] dark:text-slate-400">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">
                                Lamar 1-Klik &rarr;
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
