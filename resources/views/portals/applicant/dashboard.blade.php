@extends('layouts.app')

@section('title', 'Portal Karir & Self-Service Pelamar — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div class="rounded-2xl bg-gradient-to-br from-[#0066FF] to-[#0B132B] text-white p-6 shadow-lg flex flex-wrap items-center justify-between gap-4">
        <div>
            <span class="px-2.5 py-0.5 rounded-full bg-white/15 text-[11px] font-bold uppercase">Portal Karir Pelamar — Candidate Self-Service</span>
            <h1 class="text-2xl font-extrabold mt-2">Halo, {{ $user->name }}!</h1>
            <p class="text-sm text-blue-100 mt-1">Pantau lamaran, kerjakan asesmen online, konfirmasi jadwal wawancara, dan tinjau penawaran kerja Anda di satu tempat.</p>
        </div>
        @if (! empty($has7j))
            <button type="button" onclick="document.getElementById('candidate-profile-drawer').classList.toggle('hidden')" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white text-xs font-bold cursor-pointer">
                Kelola Profil &amp; CV Saya
            </button>
        @endif
    </div>

    @if (! empty($selectedVacancy))
        <div class="aero-card p-5 border-blue-300 dark:border-blue-700 bg-blue-50/60 dark:bg-blue-950/30 flex flex-wrap items-center justify-between gap-4">
            <div>
                <span class="px-2.5 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold uppercase">Lowongan Dipilih dari Portal Karir</span>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white mt-1.5">{{ $selectedVacancy->title }}</h2>
                <p class="text-xs text-[#475569] dark:text-slate-300">
                    {{ $selectedVacancy->tenant?->name }} &bull; {{ $selectedVacancy->location ?: 'Indonesia' }}
                    @if ($selectedVacancy->employment_type) &bull; {{ $selectedVacancy->employment_type }} @endif
                </p>
            </div>
            @if (in_array($selectedVacancy->id, $appliedJobIds, true))
                <span class="px-4 py-2 rounded-xl bg-emerald-100 text-emerald-800 text-xs font-bold">Sudah Dilamar</span>
            @else
                <form method="POST" action="{{ route('applicant.apply', $selectedVacancy) }}">
                    @csrf
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066FF] hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">
                        Lamar Posisi Ini Sekarang &rarr;
                    </button>
                </form>
            @endif
        </div>
    @endif

    {{-- Candidate Profile Drawer (7J.05 & 7J.28) --}}
    @if (! empty($has7j))
        <div id="candidate-profile-drawer" class="hidden aero-card p-5 space-y-3 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Profil Kandidat &amp; Dokumen Privat</h2>
            <form method="POST" action="{{ route('applicant.profile.update') }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <input type="text" name="full_name" required value="{{ $profile?->full_name ?? $user->name }}" placeholder="Nama Lengkap" class="aero-input px-3 py-2">
                <input type="text" name="phone" value="{{ $profile?->phone }}" placeholder="Nomor Telepon" class="aero-input px-3 py-2">
                <input type="text" name="location" value="{{ $profile?->location }}" placeholder="Domisili / Kota" class="aero-input px-3 py-2">
                <input type="text" name="highest_education" value="{{ $profile?->highest_education }}" placeholder="Pendidikan Terakhir (cth. S1 Teknik Informatika)" class="aero-input px-3 py-2">
                <input type="number" name="experience_years" min="0" value="{{ $profile?->experience_years ?? 0 }}" placeholder="Pengalaman Kerja (Tahun)" class="aero-input px-3 py-2">
                <input type="number" name="salary_expectation" min="0" value="{{ $profile?->salary_expectation }}" placeholder="Ekspektasi Gaji (IDR)" class="aero-input px-3 py-2">
                <input type="text" name="skills_text" value="{{ implode(', ', (array) ($profile?->skills ?? [])) }}" placeholder="Keahlian (pisahkan koma: laravel, php, sql)" class="aero-input px-3 py-2 sm:col-span-2">
                <input type="file" name="cv" accept=".pdf,.doc,.docx" class="text-[11px] sm:col-span-2">
                <button type="submit" class="sm:col-span-2 py-2 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">Simpan Profil Kandidat</button>
            </form>
        </div>
    @endif

    @php
        $candPendingAssessments = ! empty($has7j)
            ? $myApplications->sum(fn ($a) => ($a->assessmentInvitations ?? collect())->whereIn('status', ['invited', 'in_progress'])->count())
            : 0;
        $candUpcomingInterviews = ! empty($has7j)
            ? $myApplications->sum(fn ($a) => ($a->interviewSchedules ?? collect())->whereIn('status', ['scheduled', 'confirmed', 'rescheduled'])->count())
            : 0;
        $candActiveOffers = ! empty($has7j)
            ? $myApplications->sum(fn ($a) => ($a->offers ?? collect())->whereIn('status', ['issued', 'accepted', 'negotiation_requested'])->count())
            : 0;
    @endphp

    <x-dashboard.kpi-grid :cols="4">
        <x-dashboard.kpi-primary
            label="Lamaran Saya"
            :value="$myApplications->count()"
            icon="briefcase"
            accent="blue"
            description="Status independen per lowongan"
        />
        <x-dashboard.kpi-standard
            label="Asesmen Menunggu"
            :value="$candPendingAssessments"
            icon="clipboard-check"
            :accent="$candPendingAssessments > 0 ? 'purple' : 'slate'"
            description="Undangan tes online aktif"
        />
        <x-dashboard.kpi-standard
            label="Jadwal Interview"
            :value="$candUpcomingInterviews"
            icon="calendar-clock"
            :accent="$candUpcomingInterviews > 0 ? 'orange' : 'slate'"
            description="Konfirmasi atau hadir wawancara"
        />
        <x-dashboard.kpi-standard
            label="Penawaran / Offering"
            :value="$candActiveOffers"
            icon="award"
            :accent="$candActiveOffers > 0 ? 'green' : 'slate'"
            description="Dokumen offering resmi"
        />
    </x-dashboard.kpi-grid>

    {{-- Candidate Action Center & Independent Multi-Application Timeline (7J.29 & 7J.30) --}}
    <div class="aero-card p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Lamaran &amp; Action Center Saya ({{ $myApplications->count() }})</h2>
            <span class="text-[11px] text-slate-500">Status independen per lowongan</span>
        </div>

        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            @forelse ($myApplications as $app)
                @php
                    $committedLabel = ! empty($has7j)
                        ? \App\Services\RecruitmentWorkflowService::candidateFacingStatus((string) ($app->ats_status ?? 'submitted'))['id']
                        : $app->stage;
                    $invitations = ! empty($has7j) ? ($app->assessmentInvitations ?? collect()) : collect();
                    $interviews = ! empty($has7j) ? ($app->interviewSchedules ?? collect()) : collect();
                    $offers = ! empty($has7j) ? ($app->offers ?? collect()) : collect();
                    $cl = ! empty($has7j) ? $app->onboardingChecklistRecord : null;
                @endphp
                <div class="py-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-sm text-[#0B132B] dark:text-white">{{ $app->jobOpening?->title }}</p>
                            <p class="text-[#475569] dark:text-slate-400">{{ $app->jobOpening?->tenant?->name }} &bull; {{ $app->jobOpening?->department?->name }}</p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-[#0066FF] text-white font-bold self-start sm:self-auto">{{ $committedLabel }}</span>
                    </div>

                    {{-- Active Online Assessment Invitations --}}
                    @foreach ($invitations->whereIn('status', ['invited', 'in_progress']) as $inv)
                        <div class="p-3.5 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-900 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-bold text-indigo-900 dark:text-indigo-200">Asesmen Online: {{ $inv->assessment?->title }}</p>
                                <p class="text-[11px] text-indigo-700 dark:text-indigo-300">Durasi {{ $inv->duration_minutes }} menit &bull; Batas: {{ $inv->deadline_at->format('d M Y H:i') }}</p>
                            </div>
                            <form method="POST" action="{{ route('applicant.assessments.start', $inv) }}">
                                @csrf
                                <button type="submit" class="px-4 py-1.5 rounded-xl bg-indigo-600 text-white font-bold cursor-pointer">
                                    {{ $inv->status === 'in_progress' ? 'Lanjutkan Asesmen' : 'Mulai Asesmen' }} &rarr;
                                </button>
                            </form>
                        </div>
                    @endforeach

                    {{-- Scheduled Interviews --}}
                    @foreach ($interviews->whereIn('status', ['scheduled', 'confirmed', 'rescheduled']) as $int)
                        <div class="p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-bold text-amber-900 dark:text-amber-200">{{ $int->title }} ({{ strtoupper($int->interview_type) }})</p>
                                    <p class="text-[11px] text-amber-800 dark:text-amber-300">{{ $int->scheduled_start_at->format('d M Y H:i') }} ({{ $int->timezone }}) &bull; {{ $int->location ?: $int->meeting_method }}</p>
                                </div>
                                <span class="px-2 py-0.5 rounded-full bg-white/80 dark:bg-slate-900 font-bold">{{ strtoupper($int->status) }}</span>
                            </div>
                            @if ($int->status === 'scheduled')
                                <div class="flex flex-wrap gap-2">
                                    <form method="POST" action="{{ route('applicant.interviews.respond', $int) }}">
                                        @csrf
                                        <input type="hidden" name="action" value="confirmed">
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-bold cursor-pointer">Konfirmasi Hadir</button>
                                    </form>
                                    <form method="POST" action="{{ route('applicant.interviews.respond', $int) }}" class="flex gap-1.5">
                                        @csrf
                                        <input type="hidden" name="action" value="reschedule_requested">
                                        <input type="text" name="note" placeholder="Alasan reschedule..." class="aero-input px-2 py-1 text-[11px]">
                                        <button type="submit" class="px-3 py-1 rounded-lg border border-amber-500 text-amber-700 font-bold cursor-pointer">Minta Reschedule</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    {{-- Issued Official Offering Letters --}}
                    @foreach ($offers->whereIn('status', ['issued', 'accepted', 'negotiation_requested']) as $off)
                        <div class="p-4 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-bold text-emerald-900 dark:text-emerald-200">Offering Letter v{{ $off->version }} — {{ $off->position_title }}</p>
                                    <p class="text-[11px] text-emerald-800 dark:text-emerald-300">Kompensasi: Rp {{ number_format($off->compensation_amount, 0, ',', '.') }} / {{ $off->salary_basis }} &bull; Mulai: {{ $off->proposed_start_date->format('d M Y') }} &bull; Berlaku s.d. {{ $off->expires_at->format('d M Y H:i') }}</p>
                                </div>
                                <a href="{{ route('applicant.offers.download', $off) }}" class="px-3 py-1.5 rounded-lg bg-[#0B132B] text-white font-bold">Unduh PDF Resmi</a>
                            </div>
                            @if ($off->status === 'issued' && ! $off->isExpired())
                                <div class="flex flex-wrap gap-2 pt-1">
                                    <form method="POST" action="{{ route('applicant.offers.respond', $off) }}">
                                        @csrf
                                        <input type="hidden" name="response" value="accepted">
                                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 text-white font-bold cursor-pointer">Terima Penawaran</button>
                                    </form>
                                    <form method="POST" action="{{ route('applicant.offers.respond', $off) }}" class="flex flex-wrap gap-1.5">
                                        @csrf
                                        <input type="hidden" name="response" value="negotiation_requested">
                                        <input type="number" name="requested_compensation" placeholder="Usulan gaji (IDR)" class="aero-input px-2 py-1 text-[11px] w-36">
                                        <input type="text" name="note" placeholder="Catatan negosiasi..." class="aero-input px-2 py-1 text-[11px]">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white font-bold cursor-pointer">Ajukan Negosiasi</button>
                                    </form>
                                    <form method="POST" action="{{ route('applicant.offers.respond', $off) }}">
                                        @csrf
                                        <input type="hidden" name="response" value="declined">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-rose-400 text-rose-600 font-bold cursor-pointer">Tolak</button>
                                    </form>
                                </div>
                            @else
                                <p class="text-[11px] font-bold uppercase text-emerald-700">Status Penawaran: {{ $off->isExpired() && $off->status === 'issued' ? 'EXPIRED' : strtoupper($off->status) }}</p>
                            @endif
                        </div>
                    @endforeach

                    {{-- Phase 7J Onboarding Checklist --}}
                    @if ($cl)
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-800 space-y-2">
                            <p class="font-bold">Checklist Onboarding ({{ $cl->progress_percent }}% terverifikasi)</p>
                            @foreach ((array) $cl->items as $it)
                                <div class="flex items-center justify-between gap-2 text-[11px]">
                                    <span>{{ $it['label'] }}</span>
                                    @if (($it['actor'] ?? '') === 'candidate' && ($it['status'] ?? 'pending') === 'pending')
                                        <form method="POST" action="{{ route('applicant.onboarding.item', $cl) }}">
                                            @csrf
                                            <input type="hidden" name="item_key" value="{{ $it['key'] }}">
                                            <input type="hidden" name="status" value="submitted">
                                            <button type="submit" class="px-2.5 py-0.5 rounded bg-[#0066FF] text-white font-bold cursor-pointer">Tandai Selesai</button>
                                        </form>
                                    @else
                                        <span class="font-semibold">{{ ! empty($it['verified']) ? '✓ Terverifikasi' : strtoupper($it['status'] ?? 'pending') }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Legacy Onboarding Form (Preserved for backward compatibility) --}}
                    @if (in_array($app->stage, ['Offering', 'Diterima'], true) && ! $app->onboarded_user_id && ! $app->onboarding_docs_submitted)
                        <div class="p-3.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-[#0066FF]/20 space-y-2.5">
                            <p class="font-bold text-[#0B132B] dark:text-white">Lengkapi Dokumen Onboarding &amp; Rekening Payroll</p>
                            <form method="POST" action="{{ route('applicant.onboarding.submit', $app) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                @csrf
                                <input type="text" name="bank_name" required placeholder="Nama Bank (cth. BCA)" class="aero-input px-3 py-2">
                                <input type="text" name="bank_account" required placeholder="Nomor Rekening" class="aero-input px-3 py-2">
                                <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="text-[11px] self-center">
                                <button type="submit" class="sm:col-span-3 py-2 rounded-xl bg-emerald-600 text-white font-bold cursor-pointer">Kirim Dokumen Onboarding ke HR &rarr;</button>
                            </form>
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
                        <p class="text-[#475569] dark:text-slate-400">{{ $job->location }} @if (! empty($job->publish_salary) && $job->salary_range) &bull; {{ $job->salary_range }} @endif</p>
                        <p class="text-[#475569] dark:text-slate-300 leading-relaxed pt-1">{{ $job->description }}</p>
                    </div>
                    @if ($already)
                        <span class="w-full py-2.5 rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold text-center">✓ Sudah Dilamar</span>
                    @else
                        <form method="POST" action="{{ route('applicant.apply', $job) }}" enctype="multipart/form-data" class="space-y-2">
                            @csrf
                            <input type="text" name="cover_note" placeholder="Catatan singkat pengalaman Anda..." class="aero-input w-full px-3 py-2">
                            <input type="file" name="cv" accept=".pdf,.doc,.docx" class="w-full text-[11px] text-[#475569] dark:text-slate-400">
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-bold cursor-pointer">Lamar Sekarang &rarr;</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
