<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\CompanyDocumentSetting;
use App\Models\InterviewSchedule;
use App\Models\InterviewScorecard;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\OfficialDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 7J Interview, Candidate Comparison, Offering Letter (Phase 7I Reuse) & Medical Clearance Service
 * (Checkpoints 7J.18–7J.20, 7J.23–7J.27).
 */
class RecruitmentInterviewAndOfferService
{
    // ==================== INTERVIEW SCHEDULING & SCORECARDS (7J.18–7J.20) ====================

    /**
     * Schedule interview with interviewer conflict detection and safe date validation (7J.18).
     *
     * @param  array<string, mixed>  $data
     */
    public static function scheduleInterview(User $actor, JobApplication $app, array $data): InterviewSchedule
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $start = now()->parse((string) $data['scheduled_start_at']);
        $end = now()->parse((string) $data['scheduled_end_at']);
        if ($end->lte($start)) {
            throw new RuntimeException('Waktu selesai interview harus lebih besar dari waktu mulai.', 422);
        }
        $interviewerIds = array_values(array_unique(array_map('intval', (array) ($data['interviewer_ids'] ?? [$actor->id]))));
        if (count($interviewerIds) === 0) {
            throw new RuntimeException('Minimal satu pewawancara wajib dipilih.', 422);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."interview_tenant_{$app->tenant_id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            // Detect overlapping interviewer schedule conflicts
            $existing = InterviewSchedule::withoutTenantScope()
                ->where('tenant_id', $app->tenant_id)
                ->whereIn('status', ['scheduled', 'confirmed', 'rescheduled'])
                ->where('scheduled_start_at', '<', $end)
                ->where('scheduled_end_at', '>', $start)
                ->get();

            foreach ($existing as $ex) {
                $overlap = array_intersect($interviewerIds, array_map('intval', (array) ($ex->interviewer_ids ?? [])));
                if (count($overlap) > 0) {
                    throw new RuntimeException('Jadwal bentrok: pewawancara sudah memiliki jadwal interview lain pada rentang waktu tersebut.', 409);
                }
            }

            $schedule = InterviewSchedule::create([
                'tenant_id' => $app->tenant_id,
                'job_opening_id' => $app->job_opening_id,
                'job_application_id' => $app->id,
                'applicant_id' => $app->applicant_id,
                'interview_type' => (string) ($data['interview_type'] ?? 'hr'),
                'title' => mb_substr(trim(strip_tags((string) ($data['title'] ?? 'Wawancara Rekrutmen'))), 0, 160),
                'interviewer_ids' => $interviewerIds,
                'scheduled_start_at' => $start,
                'scheduled_end_at' => $end,
                'timezone' => (string) ($data['timezone'] ?? 'Asia/Jakarta'),
                'location' => isset($data['location']) ? mb_substr(trim(strip_tags((string) $data['location'])), 0, 180) : null,
                'meeting_method' => (string) ($data['meeting_method'] ?? 'online'),
                'meeting_link' => isset($data['meeting_link']) ? mb_substr(trim((string) $data['meeting_link']), 0, 255) : null,
                'candidate_instructions' => isset($data['candidate_instructions']) ? mb_substr(trim(strip_tags((string) $data['candidate_instructions'])), 0, 1000) : null,
                'status' => 'scheduled',
                'created_by' => $actor->id,
            ]);

            if (! in_array($app->ats_status, ['interview_scheduled', 'interview_completed', 'final_review', 'offering', 'offer_accepted', 'onboarding', 'hired'], true)) {
                RecruitmentWorkflowService::transitionStatus($actor, $app, 'interview_scheduled', "Jadwal interview #{$schedule->id} dibuat.");
            }

            AppNotification::create([
                'tenant_id' => $app->tenant_id,
                'user_id' => $app->applicant_id,
                'category' => 'recruitment',
                'title' => "Jadwal Wawancara: {$schedule->title}",
                'message' => 'Anda dijadwalkan wawancara pada '.$start->format('d M Y H:i')." ({$schedule->timezone}). Silakan konfirmasi di Portal Pelamar.",
                'action_url' => route('applicant.dashboard'),
            ]);

            return $schedule;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    public static function candidateRespondInterview(User $candidate, InterviewSchedule $schedule, string $action, ?string $note = null): InterviewSchedule
    {
        if ((int) $schedule->applicant_id !== (int) $candidate->id) {
            throw new RuntimeException('Akses lintas kandidat ditolak.', 403);
        }
        if (! in_array($action, ['confirmed', 'reschedule_requested'], true)) {
            throw new RuntimeException('Aksi konfirmasi interview tidak valid.', 422);
        }
        $schedule->forceFill([
            'status' => $action,
            'candidate_note' => $note ? mb_substr(trim(strip_tags($note)), 0, 400) : null,
        ])->save();

        return $schedule->fresh();
    }

    /**
     * Submit independent panel scorecard (7J.19).
     *
     * @param  array<string, float|int>  $criteriaScores
     */
    public static function submitScorecard(User $interviewer, InterviewSchedule $schedule, array $criteriaScores, string $recommendation, ?string $notes = null): InterviewScorecard
    {
        if ((int) $schedule->tenant_id !== (int) $interviewer->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($recommendation, ['proceed', 'hold', 'additional_review', 'do_not_proceed'], true)) {
            throw new RuntimeException('Rekomendasi interview tidak valid.', 422);
        }
        $vals = array_map(fn ($v) => max(0.0, min(100.0, (float) $v)), $criteriaScores);
        $avg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 2) : 0.0;

        $card = InterviewScorecard::updateOrCreate(
            ['interview_schedule_id' => $schedule->id, 'interviewer_id' => $interviewer->id],
            [
                'tenant_id' => $schedule->tenant_id,
                'job_application_id' => $schedule->job_application_id,
                'criteria_scores' => $vals,
                'total_score' => $avg,
                'notes' => $notes ? mb_substr(trim(strip_tags($notes)), 0, 1000) : null,
                'recommendation' => $recommendation,
                'status' => 'submitted',
                'submitted_at' => now(),
            ]
        );

        $schedule->forceFill(['status' => 'completed'])->save();
        JobApplication::where('id', $schedule->job_application_id)
            ->where('ats_status', 'interview_scheduled')
            ->update(['ats_status' => 'interview_completed']);

        ActivityNotificationService::audit($interviewer, 'recruitment.scorecard_submitted', "Schedule #{$schedule->id}", "Scorecard interview dikirim (skor: {$avg}, rekomendasi: {$recommendation}).", InterviewScorecard::class, $card->id);

        return $card;
    }

    /**
     * Vacancy-scoped Candidate Comparison Matrix (7J.20) — distinguishes missing data (null) from 0!
     *
     * @return list<array<string, mixed>>
     */
    public static function buildComparisonMatrix(User $actor, JobOpening $vacancy): array
    {
        if ((int) $vacancy->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $canViewSalary = $actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['payroll.view', 'payroll.manage', 'recruitment.manage']);

        $apps = JobApplication::where('tenant_id', $vacancy->tenant_id)
            ->where('job_opening_id', $vacancy->id)
            ->with(['applicant', 'interviewSchedules.scorecards', 'assessmentInvitations.attempts'])
            ->get();

        $rows = [];
        foreach ($apps as $app) {
            $attempts = $app->assessmentInvitations->flatMap->attempts->whereIn('status', ['submitted', 'graded', 'expired']);
            $latestAttempt = $attempts->sortByDesc('id')->first();
            $scorecards = $app->interviewSchedules->flatMap->scorecards->where('status', 'submitted');
            $avgInterview = $scorecards->count() > 0 ? round((float) $scorecards->avg('total_score'), 2) : null;

            $rows[] = [
                'application_id' => $app->id,
                'candidate_name' => $app->applicant?->name ?? '-',
                'ats_status' => $app->ats_status ?: 'submitted',
                'screening_outcome' => $app->screening_outcome,
                'match_score' => $app->match_score, // null if missing criteria, never fabricated 0
                'match_label' => 'Candidate Match — Rule-Based',
                'assessment_score' => $latestAttempt ? (float) $latestAttempt->total_score : null,
                'assessment_max' => $latestAttempt ? (float) $latestAttempt->max_score : null,
                'assessment_pending_review' => $latestAttempt ? (bool) $latestAttempt->pending_manual_review : false,
                'interview_avg_score' => $avgInterview,
                'interview_recommendations' => $scorecards->pluck('recommendation')->values()->all(),
                'salary_expectation' => $canViewSalary ? ($app->candidate_profile_snapshot['salary_expectation'] ?? null) : null,
                'final_decision' => $app->final_decision,
            ];
        }

        return $rows;
    }

    // ==================== OFFERING LETTER INTEGRATION (REUSING PHASE 7I, 7J.23–7J.26) ====================

    /**
     * Create Offering Draft linked directly to Phase 7I OfficialDocument (`offering_letter`).
     * Requires prior authorized final selection (`selected_for_offering`) unless revision!
     *
     * @param  array<string, mixed>  $data
     */
    public static function createOfferDraft(User $actor, JobApplication $app, array $data, ?JobOffer $parentOffer = null): JobOffer
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! $parentOffer && $app->final_decision !== 'selected_for_offering') {
            throw new RuntimeException('Offering Letter hanya dapat dibuat setelah keputusan seleksi akhir (selected_for_offering) disetujui.', 422);
        }

        $vacancy = $app->jobOpening()->with('department')->firstOrFail();
        $candidate = $app->applicant()->firstOrFail();
        $comp = max(0, (int) ($data['compensation_amount'] ?? 0));
        $startDate = (string) ($data['proposed_start_date'] ?? now()->addDays(14)->toDateString());
        $expiresAt = now()->parse((string) ($data['expires_at'] ?? now()->addDays(7)->toDateTimeString()));
        if ($expiresAt->isPast()) {
            throw new RuntimeException('Batas waktu berlaku offering harus di masa depan.', 422);
        }

        return DB::transaction(function () use ($actor, $app, $vacancy, $candidate, $data, $parentOffer, $comp, $startDate, $expiresAt): JobOffer {
            $nextVer = (int) JobOffer::withoutTenantScope()
                ->where('job_application_id', $app->id)
                ->max('version') + 1;

            // Reuse Phase 7I DocumentLifecycleService — ZERO duplicate PDF/numbering engine!
            $docInput = [
                'document_type' => 'offering_letter',
                'title' => "Offering Letter — {$vacancy->title} (v{$nextVer})",
                'subject' => "Penawaran Kerja Resmi — {$vacancy->title}",
                'classification' => 'confidential',
                'candidate_name' => $candidate->name,
                'vacancy_title' => $vacancy->title,
                'compensation' => 'Rp '.number_format($comp, 0, ',', '.').' / '.($data['salary_basis'] ?? 'monthly'),
                'benefits' => (string) ($data['benefits_summary'] ?? 'BPJS Kesehatan & Ketenagakerjaan'),
                'start_date' => $startDate,
                'offer_valid_until' => $expiresAt->format('d M Y H:i'),
                'related_type' => JobApplication::class,
                'related_id' => $app->id,
            ];

            $officialDoc = $parentOffer && $parentOffer->officialDocument
                ? DocumentLifecycleService::createRevision($actor, $parentOffer->officialDocument)
                : DocumentLifecycleService::createDraft($actor, $docInput);

            if ($parentOffer && $parentOffer->officialDocument) {
                $snap = $officialDoc->content_snapshot ?? [];
                $snap['compensation'] = $docInput['compensation'];
                $snap['start_date'] = $startDate;
                $snap['offer_valid_until'] = $docInput['offer_valid_until'];
                $officialDoc->forceFill(['content_snapshot' => $snap, 'title' => $docInput['title']])->save();
            }

            $offer = JobOffer::create([
                'tenant_id' => $app->tenant_id,
                'job_opening_id' => $vacancy->id,
                'job_application_id' => $app->id,
                'applicant_id' => $candidate->id,
                'official_document_id' => $officialDoc->id,
                'version' => $nextVer,
                'parent_offer_id' => $parentOffer?->id,
                'position_title' => $data['position_title'] ?? $vacancy->title,
                'department_id' => (int) ($data['department_id'] ?? $vacancy->department_id),
                'employment_type' => (string) ($data['employment_type'] ?? $vacancy->employment_type),
                'work_location' => (string) ($data['work_location'] ?? $vacancy->location),
                'proposed_start_date' => $startDate,
                'salary_basis' => (string) ($data['salary_basis'] ?? 'monthly'),
                'compensation_amount' => $comp,
                'allowances' => $data['allowances'] ?? [],
                'benefits_summary' => isset($data['benefits_summary']) ? mb_substr(trim(strip_tags((string) $data['benefits_summary'])), 0, 500) : null,
                'probation_terms' => isset($data['probation_terms']) ? mb_substr(trim(strip_tags((string) $data['probation_terms'])), 0, 200) : 'Masa percobaan 3 bulan sesuai ketentuan perusahaan.',
                'offer_conditions' => isset($data['offer_conditions']) ? mb_substr(trim(strip_tags((string) $data['offer_conditions'])), 0, 500) : null,
                'expires_at' => $expiresAt,
                'status' => 'draft',
                'prepared_by' => $actor->id,
            ]);

            ActivityNotificationService::audit($actor, 'recruitment.offer_draft_created', "Offer #{$offer->id} v{$nextVer}", "Draft offering dibuat & ditautkan ke OfficialDocument #{$officialDoc->id}.", JobOffer::class, $offer->id);

            return $offer;
        });
    }

    public static function submitOffer(User $actor, JobOffer $offer): JobOffer
    {
        if ((int) $offer->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($offer->status !== 'draft') {
            throw new RuntimeException("Offer berstatus {$offer->status} tidak dapat diajukan.", 422);
        }
        if ($offer->officialDocument) {
            DocumentLifecycleService::submitForApproval($actor, $offer->officialDocument);
        }
        $offer->forceFill(['status' => 'submitted'])->save();

        return $offer->fresh();
    }

    public static function approveOffer(User $approver, JobOffer $offer): JobOffer
    {
        if ((int) $offer->tenant_id !== (int) $approver->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($offer->status !== 'submitted') {
            throw new RuntimeException("Offer berstatus {$offer->status} tidak dalam antrean approval.", 422);
        }

        // Delegate separation-of-duties & explicit allow_owner_self_approval policy directly to Phase 7I!
        if ($offer->officialDocument) {
            DocumentLifecycleService::approve($approver, $offer->officialDocument);
        } else {
            $setting = CompanyDocumentSetting::withoutTenantScope()->where('tenant_id', $offer->tenant_id)->first();
            $ownerSelf = (bool) ($setting?->allow_owner_self_approval ?? false);
            if ((int) $offer->prepared_by === (int) $approver->id && ! ($approver->roleSlug() === 'owner' && $ownerSelf)) {
                throw new RuntimeException('Anti-self-approval: penyusun offering tidak dapat menyetujui offering-nya sendiri.', 403);
            }
        }

        $offer->forceFill([
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ])->save();

        return $offer->fresh();
    }

    /**
     * Issue official Offering Letter PDF via Phase 7I DocumentLifecycleService::issue() (7J.24).
     * Automatically supersedes prior issued offer versions upon valid issuance!
     *
     * @return array{offer: JobOffer, official_document: OfficialDocument, plain_verification_token: string}
     */
    public static function issueOffer(User $issuer, JobOffer $offer): array
    {
        if ((int) $offer->tenant_id !== (int) $issuer->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."offer_app_{$offer->job_application_id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = JobOffer::withoutTenantScope()->with('officialDocument')->findOrFail($offer->id);
            if ($fresh->status !== 'approved') {
                throw new RuntimeException("Hanya offering berstatus approved yang dapat diterbitkan (saat ini: {$fresh->status}).", 422);
            }
            if (! $fresh->officialDocument) {
                throw new RuntimeException('OfficialDocument tertaut tidak ditemukan.', 500);
            }

            $issuedDoc = DocumentLifecycleService::issue($issuer, $fresh->officialDocument);

            DB::transaction(function () use ($fresh): void {
                // Supersede any previously issued offer for this application
                JobOffer::withoutTenantScope()
                    ->where('job_application_id', $fresh->job_application_id)
                    ->where('id', '!=', $fresh->id)
                    ->whereIn('status', ['issued', 'negotiation_requested'])
                    ->update(['status' => 'superseded', 'updated_at' => now()]);

                $fresh->forceFill([
                    'status' => 'issued',
                    'issued_at' => now(),
                ])->save();

                JobApplication::where('id', $fresh->job_application_id)->update([
                    'ats_status' => 'offering',
                    'stage' => 'Offering',
                    'offering_salary' => $fresh->compensation_amount,
                    'offer_status' => 'Dikirim',
                ]);
            });

            AppNotification::create([
                'tenant_id' => $fresh->tenant_id,
                'user_id' => $fresh->applicant_id,
                'category' => 'recruitment',
                'title' => "Penawaran Kerja Resmi (v{$fresh->version}): {$fresh->position_title}",
                'message' => "Offering Letter resmi telah diterbitkan. Silakan tinjau dan berikan respons Anda sebelum {$fresh->expires_at->format('d M Y H:i')}.",
                'action_url' => route('applicant.dashboard'),
            ]);

            return [
                'offer' => $fresh->fresh(),
                'official_document' => $issuedDoc['document'],
                'plain_verification_token' => $issuedDoc['plain_verification_token'],
            ];
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Candidate response to an issued offer (7J.25–7J.26):
     * Enforces server-authoritative expiry, blocks superseded/withdrawn/expired offers, NEVER auto-activates employee!
     */
    public static function respondToOffer(User $candidate, JobOffer $offer, string $response, ?string $note = null, array $negotiation = []): JobOffer
    {
        if ((int) $offer->applicant_id !== (int) $candidate->id) {
            throw new RuntimeException('Akses lintas kandidat ditolak.', 403);
        }
        if (! in_array($response, ['accepted', 'declined', 'negotiation_requested', 'clarification_requested'], true)) {
            throw new RuntimeException('Respons penawaran tidak valid.', 422);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."offer_app_{$offer->job_application_id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = JobOffer::withoutTenantScope()->findOrFail($offer->id);
            if ($fresh->status !== 'issued') {
                throw new RuntimeException("Penawaran berstatus {$fresh->status} tidak dapat direspons lagi.", 409);
            }
            if ($fresh->expires_at->isPast()) {
                $fresh->forceFill(['status' => 'expired'])->save();
                throw new RuntimeException('Penawaran ini telah melewati batas waktu berlaku (expired) dan tidak dapat diterima.', 422);
            }

            $newStatus = match ($response) {
                'accepted' => 'accepted',
                'declined' => 'declined',
                'negotiation_requested', 'clarification_requested' => 'negotiation_requested',
            };

            $fresh->forceFill([
                'status' => $newStatus,
                'candidate_response' => $response,
                'candidate_response_at' => now(),
                'candidate_response_note' => $note ? mb_substr(trim(strip_tags($note)), 0, 1000) : null,
                'negotiation_payload' => count($negotiation) > 0 ? $negotiation : null,
            ])->save();

            if ($response === 'accepted') {
                JobApplication::where('id', $fresh->job_application_id)->update([
                    'ats_status' => 'offer_accepted',
                    'offer_status' => 'Diterima',
                ]);
            } elseif ($response === 'declined') {
                JobApplication::where('id', $fresh->job_application_id)->update([
                    'ats_status' => 'offer_rejected',
                    'offer_status' => 'Ditolak',
                ]);
            }

            ActivityNotificationService::audit($candidate, "recruitment.offer_{$response}", "Offer #{$fresh->id} v{$fresh->version}", "Kandidat merespons penawaran: {$response}.", JobOffer::class, $fresh->id);

            return $fresh->fresh();
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    public static function withdrawOffer(User $actor, JobOffer $offer, string $reason): JobOffer
    {
        if ((int) $offer->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."offer_app_{$offer->job_application_id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = JobOffer::withoutTenantScope()->with('officialDocument')->findOrFail($offer->id);
            if (! in_array($fresh->status, ['issued', 'approved', 'draft', 'negotiation_requested'], true)) {
                throw new RuntimeException("Penawaran berstatus {$fresh->status} tidak dapat ditarik kembali.", 409);
            }
            if ($fresh->officialDocument && $fresh->officialDocument->status === 'issued') {
                DocumentLifecycleService::voidDocument($actor, $fresh->officialDocument, $reason);
            }
            $fresh->forceFill(['status' => 'withdrawn'])->save();

            return $fresh->fresh();
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    // ==================== OPTIONAL MEDICAL CLEARANCE (7J.27) ====================

    public static function updateMedicalClearance(User $actor, JobApplication $app, string $status, ?string $notes = null, ?string $docPath = null): JobApplication
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['recruitment.manage', 'employees.manage'])) {
            throw new RuntimeException('Akses data medical clearance dibatasi khusus HR/Owner berwenang.', 403);
        }
        if (! in_array($status, ['not_required', 'required', 'pending', 'scheduled', 'clearance_received', 'additional_review', 'completed'], true)) {
            throw new RuntimeException('Status medical clearance tidak valid.', 422);
        }

        $app->forceFill([
            'medical_status' => $status,
            'medical_notes' => $notes ? mb_substr(trim(strip_tags($notes)), 0, 400) : $app->medical_notes,
            'medical_document_path' => $docPath ?? $app->medical_document_path,
            'medical_updated_by' => $actor->id,
            'medical_updated_at' => now(),
        ])->save();

        ActivityNotificationService::audit($actor, 'recruitment.medical_clearance_updated', "App #{$app->id}", "Status operasional medical clearance -> {$status} (tanpa detail diagnosis).", JobApplication::class, $app->id);

        return $app->fresh();
    }
}
