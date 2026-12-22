@extends('layouts.app')

@section('title', 'Workspace Lowongan: '.$vacancy->title.' — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('app.recruitment.index') }}" class="text-xs font-semibold text-[#0066FF]">&larr; Daftar Lowongan</a>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">{{ $vacancy->title }}</h1>
            <p class="text-xs text-slate-500">{{ $vacancy->department?->name }} &bull; {{ $vacancy->location }} &bull; Kuota: {{ $vacancy->filled_headcount ?? 0 }}/{{ $vacancy->required_headcount ?? 1 }} &bull; Status: {{ strtoupper($vacancy->status ?? 'OPEN') }}</p>
        </div>
        @if ($vacancy->is_open && ($user->roleSlug() === 'owner' || $user->hasPermission('recruitment.manage')))
            <form method="POST" action="{{ route('app.recruitment.vacancies.close', $vacancy) }}">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl border border-rose-300 text-rose-600 text-xs font-bold cursor-pointer">Tutup Lowongan</button>
            </form>
        @endif
    </div>

    {{-- 8-Tab Navigation (All 8 tabs 100% functional) --}}
    <div class="flex flex-wrap gap-1.5 border-b border-slate-200 dark:border-slate-800 pb-2 text-xs font-semibold">
        @foreach (['overview' => 'Overview', 'applicants' => 'Pelamar & Screening', 'pipeline' => 'Kanban Pipeline', 'assessment' => 'Asesmen', 'interview' => 'Interview & Perbandingan', 'offering' => 'Offering & Medical', 'onboarding' => 'Onboarding & Aktivasi', 'activity' => 'Aktivitas'] as $tk => $tl)
            <a href="{{ route('app.recruitment.vacancies.show', ['vacancy' => $vacancy, 'tab' => $tk]) }}"
               class="px-3.5 py-1.5 rounded-xl {{ $tab === $tk ? 'bg-[#0066FF] text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' }}">
                {{ $tl }}
            </a>
        @endforeach
    </div>

    @if (! $has7j)
        <x-ui.alert tone="warning">Tabel ATS Phase 7J (migration 0028) belum dimigrasi pada database aktif.</x-ui.alert>
    @endif

    @if ($tab === 'overview')
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
            <div class="aero-card p-5 md:col-span-2 space-y-2">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Deskripsi &amp; Persyaratan Posisi</h2>
                <p class="text-slate-600 dark:text-slate-300 whitespace-pre-line">{{ $vacancy->description }}</p>
                @if ($vacancy->requirements)
                    <p class="text-slate-500 pt-2 border-t border-slate-100 dark:border-slate-800">{{ $vacancy->requirements }}</p>
                @endif
            </div>
            <div class="aero-card p-5 space-y-2">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Ringkasan Pelamar</h2>
                <p>Total Pelamar: <strong>{{ $applications->count() }}</strong></p>
                <p>Shortlisted: <strong>{{ $applications->where('ats_status', 'shortlisted')->count() }}</strong></p>
                <p>Interview: <strong>{{ $applications->whereIn('ats_status', ['interview_scheduled', 'interview_completed', 'final_review'])->count() }}</strong></p>
                <p>Offering: <strong>{{ $applications->whereIn('ats_status', ['offering', 'offer_accepted'])->count() }}</strong></p>
                <p>Hired / Aktif: <strong>{{ $applications->where('ats_status', 'hired')->count() }}</strong></p>
            </div>
        </div>

    @elseif ($tab === 'applicants')
        <div class="aero-card p-5 space-y-4 text-xs">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Daftar Pelamar &amp; Finalisasi Bulk Screening</h2>
                <p class="text-[11px] text-slate-500">Kandidat yang tidak dipilih TIDAK otomatis ditolak sebelum HR mengonfirmasi outcome secara eksplisit.</p>
            </div>
            <form method="POST" action="{{ route('app.recruitment.screening.bulk', $vacancy) }}" class="space-y-3">
                @csrf
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase text-slate-500">
                                <th class="py-2 pr-2">Pilih Shortlist</th>
                                <th class="py-2 pr-3">Kandidat</th>
                                <th class="py-2 pr-3">Candidate Match (Rule-Based)</th>
                                <th class="py-2 pr-3">Status ATS</th>
                                <th class="py-2">Draft / Keputusan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($applications as $app)
                                <tr>
                                    <td class="py-2.5 pr-2">
                                        <input type="checkbox" name="selected_ids[]" value="{{ $app->id }}" class="rounded border-slate-300">
                                        <input type="hidden" name="remaining_ids[]" value="{{ $app->id }}">
                                    </td>
                                    <td class="py-2.5 pr-3 font-semibold text-[#0B132B] dark:text-white">
                                        {{ $app->applicant?->name ?? '-' }}
                                        <span class="block text-[11px] font-normal text-slate-400">{{ $app->applicant?->email }}</span>
                                    </td>
                                    <td class="py-2.5 pr-3">
                                        @if ($app->match_score !== null)
                                            <span class="font-bold text-[#0066FF]">{{ number_format((float) $app->match_score, 1) }}%</span>
                                            <span class="block text-[10px] text-slate-400">Rule-Based Advisory</span>
                                        @else
                                            <span class="text-slate-400">Data belum lengkap</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-3"><span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 font-semibold">{{ $app->ats_status ?? $app->stage }}</span></td>
                                    <td class="py-2.5">{{ $app->screening_outcome ?? $app->screening_draft_decision ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-6 text-center text-slate-400">Belum ada pelamar pada lowongan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($applications->count() > 0)
                    <div class="flex flex-wrap items-center gap-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <label class="font-semibold">Outcome kandidat tidak dipilih:</label>
                        <select name="remaining_outcome" class="aero-input px-3 py-1.5 text-xs">
                            <option value="under_review">Tetap Under Review</option>
                            <option value="reserve">Simpan Cadangan (Reserve)</option>
                            <option value="talent_pool">Masukkan Talent Pool</option>
                            <option value="reject">Tolak Eksplisit (Not Selected)</option>
                        </select>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">Finalisasi Keputusan Screening</button>
                    </div>
                @endif
            </form>
        </div>

    @elseif ($tab === 'pipeline')
        @php
            $cols = [
                'Screening' => $applications->whereIn('ats_status', ['submitted', 'under_review', null]),
                'Shortlisted & Assessment' => $applications->whereIn('ats_status', ['shortlisted', 'assessment_invited', 'assessment_in_progress', 'assessment_submitted', 'assessment_reviewed']),
                'Interview & Final' => $applications->whereIn('ats_status', ['interview_scheduled', 'interview_completed', 'final_review']),
                'Offering & Onboarding' => $applications->whereIn('ats_status', ['offering', 'offer_accepted', 'onboarding', 'hired']),
            ];
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
            @foreach ($cols as $colName => $colApps)
                <div class="aero-card p-3.5 space-y-2.5">
                    <div class="flex items-center justify-between font-bold text-[#0B132B] dark:text-white border-b border-slate-100 dark:border-slate-800 pb-2">
                        <span>{{ $colName }}</span>
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800">{{ $colApps->count() }}</span>
                    </div>
                    @forelse ($colApps as $ca)
                        <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800">
                            <p class="font-bold">{{ $ca->applicant?->name }}</p>
                            <p class="text-[10px] text-slate-500">{{ $ca->ats_status ?? $ca->stage }}</p>
                        </div>
                    @empty
                        <p class="text-[11px] text-slate-400 italic">Kosong</p>
                    @endforelse
                </div>
            @endforeach
        </div>

    @elseif ($tab === 'assessment')
        <div class="aero-card p-5 space-y-4 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Undangan Asesmen &amp; Penilaian Manual</h2>
            @forelse ($applications as $app)
                <div class="p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold">{{ $app->applicant?->name }} ({{ $app->ats_status }})</span>
                        @if (in_array($app->ats_status, ['shortlisted', 'assessment_invited'], true) && $assessments->count() > 0)
                            <form method="POST" action="{{ route('app.recruitment.assessments.invite', $app) }}" class="flex gap-2">
                                @csrf
                                <select name="assessment_id" class="aero-input px-2 py-1 text-xs">
                                    @foreach ($assessments as $as)
                                        <option value="{{ $as->id }}">{{ $as->title }} (v{{ $as->current_version }})</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-3 py-1 rounded-lg bg-[#0066FF] text-white font-bold cursor-pointer">Kirim Undangan</button>
                            </form>
                        @endif
                    </div>
                    @foreach (($app->assessmentInvitations ?? collect()) as $inv)
                        @foreach (($inv->attempts ?? collect()) as $att)
                            <div class="text-[11px] text-slate-600 dark:text-slate-300">
                                Attempt #{{ $att->attempt_number }} — Status: <strong>{{ $att->status }}</strong> | Skor: <strong>{{ $att->total_score }} / {{ $att->max_score }}</strong>
                                @if ($att->pending_manual_review) <span class="text-amber-600 font-bold">(Menunggu Review Manual)</span> @endif
                            </div>
                        @endforeach
                    @endforeach
                </div>
            @empty
                <p class="text-slate-400">Belum ada kandidat.</p>
            @endforelse
        </div>

    @elseif ($tab === 'interview')
        <div class="space-y-4 text-xs">
            <div class="aero-card p-5 space-y-4">
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Perbandingan Kandidat &amp; Seleksi Akhir (Human-Controlled)</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase text-slate-500">
                                <th class="py-2 pr-3">Kandidat</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Match (Rule-Based)</th>
                                <th class="py-2 pr-3">Asesmen</th>
                                <th class="py-2 pr-3">Interview</th>
                                <th class="py-2">Keputusan Akhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($comparison as $row)
                                <tr>
                                    <td class="py-2.5 pr-3 font-semibold">{{ $row['candidate_name'] }}</td>
                                    <td class="py-2.5 pr-3">{{ $row['ats_status'] }}</td>
                                    <td class="py-2.5 pr-3">{{ $row['match_score'] !== null ? $row['match_score'].'%' : 'N/A' }}</td>
                                    <td class="py-2.5 pr-3">{{ $row['assessment_score'] !== null ? $row['assessment_score'].'/'.$row['assessment_max'] : 'N/A' }}</td>
                                    <td class="py-2.5 pr-3">{{ $row['interview_avg_score'] !== null ? $row['interview_avg_score'] : 'N/A' }}</td>
                                    <td class="py-2.5">
                                        <form method="POST" action="{{ route('app.recruitment.final-selection', $row['application_id']) }}" class="flex flex-wrap gap-1.5">
                                            @csrf
                                            <select name="decision" class="aero-input px-2 py-1 text-[11px]">
                                                <option value="selected_for_offering" @selected($row['final_decision'] === 'selected_for_offering')>Selected for Offering</option>
                                                <option value="hold" @selected($row['final_decision'] === 'hold')>Hold</option>
                                                <option value="reserve" @selected($row['final_decision'] === 'reserve')>Reserve</option>
                                                <option value="not_selected" @selected($row['final_decision'] === 'not_selected')>Not Selected</option>
                                            </select>
                                            <input type="text" name="reason" required placeholder="Alasan keputusan..." class="aero-input px-2 py-1 text-[11px] w-36">
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#0066FF] text-white font-bold cursor-pointer">Tetapkan</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    @elseif ($tab === 'offering')
        <div class="aero-card p-5 space-y-4 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Offering Letter (Phase 7I Integration) &amp; Medical Clearance</h2>
            @forelse ($applications->whereIn('final_decision', ['selected_for_offering']) as $app)
                <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 space-y-3">
                    <div class="flex items-center justify-between">
                        <p class="font-bold text-sm">{{ $app->applicant?->name }} — Medical: <span class="uppercase text-[#0066FF]">{{ $app->medical_status }}</span></p>
                    </div>
                    <form method="POST" action="{{ route('app.recruitment.offers.store', $app) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                        @csrf
                        <input type="number" name="compensation_amount" required min="1" placeholder="Gaji Pokok (IDR)" class="aero-input px-2.5 py-1.5">
                        <input type="date" name="proposed_start_date" required value="{{ now()->addDays(14)->toDateString() }}" class="aero-input px-2.5 py-1.5">
                        <input type="date" name="expires_at" required value="{{ now()->addDays(7)->toDateString() }}" class="aero-input px-2.5 py-1.5">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white font-bold cursor-pointer">+ Buat Draft Offering</button>
                    </form>
                    @foreach (($app->offers ?? collect()) as $off)
                        <div class="p-3 rounded-lg bg-slate-50 dark:bg-slate-900/50 flex flex-wrap items-center justify-between gap-2">
                            <span>Offer v{{ $off->version }} — Rp {{ number_format($off->compensation_amount, 0, ',', '.') }} — <strong>{{ strtoupper($off->status) }}</strong></span>
                            <div class="flex gap-1.5">
                                @if ($off->status === 'draft')
                                    <form method="POST" action="{{ route('app.recruitment.offers.transition', ['offer' => $off, 'action' => 'submit']) }}">@csrf<button class="px-2.5 py-1 rounded bg-amber-500 text-white font-bold cursor-pointer">Ajukan</button></form>
                                @elseif ($off->status === 'submitted')
                                    <form method="POST" action="{{ route('app.recruitment.offers.transition', ['offer' => $off, 'action' => 'approve']) }}">@csrf<button class="px-2.5 py-1 rounded bg-emerald-600 text-white font-bold cursor-pointer">Approve</button></form>
                                @elseif ($off->status === 'approved')
                                    <form method="POST" action="{{ route('app.recruitment.offers.transition', ['offer' => $off, 'action' => 'issue']) }}">@csrf<button class="px-2.5 py-1 rounded bg-[#0066FF] text-white font-bold cursor-pointer">Terbitkan PDF Resmi</button></form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="text-slate-400">Belum ada kandidat berstatus Selected for Offering. Tetapkan keputusan akhir pada tab Interview &amp; Perbandingan.</p>
            @endforelse
        </div>

    @elseif ($tab === 'onboarding')
        <div class="aero-card p-5 space-y-4 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Onboarding Checklist &amp; Aktivasi Karyawan Terkontrol</h2>
            @forelse ($applications->whereIn('ats_status', ['offer_accepted', 'onboarding', 'hired']) as $app)
                <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-bold text-sm">{{ $app->applicant?->name }} — Status: {{ strtoupper($app->ats_status) }}</p>
                        @if (! $app->onboardingChecklistRecord)
                            <form method="POST" action="{{ route('app.recruitment.onboarding.init', $app) }}">
                                @csrf
                                <input type="hidden" name="template_type" value="office">
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white font-bold cursor-pointer">Siapkan Checklist Onboarding</button>
                            </form>
                        @elseif (! $app->activation)
                            <form method="POST" action="{{ route('app.recruitment.activate', $app) }}">
                                @csrf
                                <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white font-bold cursor-pointer">Aktifkan Karyawan (Controlled)</button>
                            </form>
                        @else
                            <span class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold">✓ Aktif ({{ $app->activation->employee_code }})</span>
                        @endif
                    </div>
                    @if ($app->onboardingChecklistRecord)
                        <p class="text-[11px] text-slate-500">Progres Checklist Terverifikasi: <strong>{{ $app->onboardingChecklistRecord->progress_percent }}%</strong></p>
                    @endif
                </div>
            @empty
                <p class="text-slate-400">Belum ada kandidat dengan status Offer Accepted / Onboarding.</p>
            @endforelse
        </div>

    @else
        <div class="aero-card p-5 space-y-3 text-xs">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Riwayat Aktivitas &amp; Transisi Lowongan</h2>
            <p class="text-slate-500">Total lamaran tercatat: <strong>{{ $applications->count() }}</strong>. Seluruh perubahan stage, screening, asesmen, interview, offering, dan aktivasi tercatat pada tabel `application_stage_histories` &amp; `audit_logs`.</p>
        </div>
    @endif
</div>
@endsection
