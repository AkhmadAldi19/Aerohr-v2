<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentInvitation;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentResponse;
use App\Models\AssessmentVersion;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 7J Online Assessment Engine (Checkpoints 7J.11–7J.17):
 * - Reusable tenant-scoped Question Bank (private answer keys & rubrics)
 * - Assessment Builder & Immutable Versioning (edits never affect ongoing/completed attempts)
 * - Eligible-only Invitation (opaque HMAC-SHA256 token, duplicate-active guard)
 * - Server-Authoritative Timer, Debounced/Idempotent Autosave & Deadline Enforcement
 * - Deterministic Objective Grading + Manual Subjective Review
 */
class OnlineAssessmentService
{
    public const OBJECTIVE_TYPES = ['single_choice', 'multiple_select', 'true_false'];

    public const SUBJECTIVE_TYPES = ['short_answer', 'essay', 'case_study', 'file_submission'];

    /**
     * Publish an immutable AssessmentVersion snapshot from selected question IDs & weights.
     *
     * @param  list<array{question_id: int, section?: string, weight?: float}>  $items
     */
    public static function publishVersion(User $actor, Assessment $assessment, array $items): AssessmentVersion
    {
        if ((int) $assessment->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (count($items) === 0) {
            throw new RuntimeException('Asesmen minimal harus memiliki 1 pertanyaan sebelum dipublikasikan.', 422);
        }

        $qIds = array_map(fn ($i) => (int) $i['question_id'], $items);
        $questions = AssessmentQuestion::where('tenant_id', $actor->tenant_id)
            ->whereIn('id', $qIds)
            ->get()
            ->keyBy('id');

        if ($questions->count() !== count(array_unique($qIds))) {
            throw new RuntimeException('Sebagian pertanyaan tidak ditemukan pada bank soal tenant ini.', 422);
        }

        $snapshotQuestions = [];
        $totalMaxScore = 0.0;
        foreach ($items as $item) {
            $q = $questions->get((int) $item['question_id']);
            $maxScore = isset($item['weight']) && (float) $item['weight'] > 0
                ? round((float) $item['weight'], 2)
                : round((float) $q->max_score, 2);
            $totalMaxScore += $maxScore;

            $snapshotQuestions[] = [
                'id' => (int) $q->id,
                'section' => trim(strip_tags((string) ($item['section'] ?? $q->category ?? 'General'))),
                'question_type' => $q->question_type,
                'question_text' => $q->question_text,
                'options' => $q->options ?? [],
                'correct_answer' => $q->correct_answer ?? [],
                'max_score' => $maxScore,
                'grading_rubric' => $q->grading_rubric,
                'question_version' => (int) $q->version,
            ];
        }

        return DB::transaction(function () use ($actor, $assessment, $snapshotQuestions, $totalMaxScore): AssessmentVersion {
            $nextVer = (int) AssessmentVersion::withoutTenantScope()
                ->where('assessment_id', $assessment->id)
                ->max('version_number') + 1;

            $version = AssessmentVersion::create([
                'tenant_id' => $actor->tenant_id,
                'assessment_id' => $assessment->id,
                'version_number' => $nextVer,
                'duration_minutes' => (int) $assessment->duration_minutes,
                'passing_score' => (float) $assessment->passing_score,
                'max_score' => round($totalMaxScore, 2),
                'snapshot_payload' => ['questions' => $snapshotQuestions],
                'published_by' => $actor->id,
                'published_at' => now(),
            ]);

            $assessment->forceFill([
                'status' => 'published',
                'current_version' => $nextVer,
            ])->save();

            ActivityNotificationService::audit($actor, 'recruitment.assessment_published', $assessment->title, "Asesmen #{$assessment->id} dipublikasikan sebagai v{$nextVer} ({$totalMaxScore} poin).", Assessment::class, $assessment->id);

            return $version;
        });
    }

    /**
     * Invite an eligible shortlisted candidate to an immutable published AssessmentVersion (7J.13).
     *
     * @return array{invitation: AssessmentInvitation, plain_token: string}
     */
    public static function inviteCandidate(User $actor, JobApplication $app, Assessment $assessment, ?\DateTimeInterface $deadline = null): array
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id || (int) $assessment->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($app->ats_status, ['shortlisted', 'assessment_invited'], true)) {
            throw new RuntimeException("Hanya kandidat berstatus shortlisted yang berhak diundang asesmen (status saat ini: {$app->ats_status}).", 403);
        }
        $version = $assessment->latestVersion();
        if (! $version || $assessment->status !== 'published') {
            throw new RuntimeException('Asesmen harus dipublikasikan terlebih dahulu sebelum dikirim ke kandidat.', 422);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."assess_inv_app{$app->id}_a{$assessment->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $activeInv = AssessmentInvitation::withoutTenantScope()
                ->where('job_application_id', $app->id)
                ->where('assessment_id', $assessment->id)
                ->whereIn('status', ['invited', 'in_progress'])
                ->first();
            if ($activeInv) {
                throw new RuntimeException('Kandidat sudah memiliki undangan asesmen aktif untuk asesmen ini.', 409);
            }

            $plainToken = 'AEROASSESS-'.bin2hex(random_bytes(24));
            $tokenHash = hash_hmac('sha256', $plainToken, (string) config('app.key'));
            $effectiveDeadline = $deadline ?: now()->addDays(3);

            $inv = AssessmentInvitation::create([
                'tenant_id' => $app->tenant_id,
                'job_opening_id' => $app->job_opening_id,
                'job_application_id' => $app->id,
                'applicant_id' => $app->applicant_id,
                'assessment_id' => $assessment->id,
                'assessment_version_id' => $version->id,
                'token_hash' => $tokenHash,
                'available_from' => now(),
                'deadline_at' => $effectiveDeadline,
                'duration_minutes' => (int) $version->duration_minutes,
                'max_attempts' => (int) $assessment->max_attempts,
                'status' => 'invited',
                'invited_by' => $actor->id,
                'invited_at' => now(),
            ]);

            if ($app->ats_status === 'shortlisted') {
                RecruitmentWorkflowService::transitionStatus($actor, $app, 'assessment_invited', "Undangan asesmen {$assessment->title} v{$version->version_number} dikirim.");
            }

            AppNotification::create([
                'tenant_id' => $app->tenant_id,
                'user_id' => $app->applicant_id,
                'category' => 'recruitment',
                'title' => "Undangan Asesmen Online: {$assessment->title}",
                'message' => "Anda diundang mengerjakan asesmen online ({$version->duration_minutes} menit) sebelum ".now()->parse($effectiveDeadline)->format('d M Y H:i').'.',
                'action_url' => route('applicant.dashboard'),
            ]);

            return ['invitation' => $inv, 'plain_token' => $plainToken];
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Start or resume an assessment attempt with server-authoritative deadline (7J.15).
     * Refreshing page or opening another tab NEVER resets server_deadline_at!
     */
    public static function startOrResumeAttempt(User $candidate, AssessmentInvitation $invitation): AssessmentAttempt
    {
        if ((int) $invitation->applicant_id !== (int) $candidate->id) {
            throw new RuntimeException('Anda tidak berhak mengakses asesmen kandidat lain.', 403);
        }
        if ($invitation->status === 'revoked') {
            throw new RuntimeException('Undangan asesmen ini telah dicabut.', 403);
        }
        if ($invitation->deadline_at->isPast()) {
            $invitation->forceFill(['status' => 'expired'])->save();
            throw new RuntimeException('Batas waktu pengerjaan asesmen telah berakhir.', 422);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."assess_start_inv{$invitation->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $existingActive = AssessmentAttempt::withoutTenantScope()
                ->where('assessment_invitation_id', $invitation->id)
                ->where('status', 'in_progress')
                ->first();

            if ($existingActive) {
                if ($existingActive->server_deadline_at->isPast()) {
                    return self::finalizeExpiredAttempt($existingActive);
                }

                return $existingActive;
            }

            $priorCount = AssessmentAttempt::withoutTenantScope()
                ->where('assessment_invitation_id', $invitation->id)
                ->count();
            if ($priorCount >= (int) $invitation->max_attempts) {
                throw new RuntimeException('Batas maksimum percobaan asesmen telah tercapai.', 409);
            }

            $version = AssessmentVersion::withoutTenantScope()->findOrFail($invitation->assessment_version_id);
            $assessment = Assessment::withoutTenantScope()->findOrFail($invitation->assessment_id);
            $qIds = array_map(fn ($q) => (int) $q['id'], (array) ($version->snapshot_payload['questions'] ?? []));
            if ($assessment->randomize_questions) {
                shuffle($qIds);
            }

            $startedAt = now();
            $byDuration = $startedAt->copy()->addMinutes((int) $invitation->duration_minutes);
            $serverDeadline = $byDuration->lt($invitation->deadline_at) ? $byDuration : $invitation->deadline_at->copy();

            $attempt = AssessmentAttempt::create([
                'tenant_id' => $invitation->tenant_id,
                'assessment_invitation_id' => $invitation->id,
                'job_application_id' => $invitation->job_application_id,
                'applicant_id' => $candidate->id,
                'assessment_version_id' => $version->id,
                'attempt_number' => $priorCount + 1,
                'question_order' => $qIds,
                'started_at' => $startedAt,
                'server_deadline_at' => $serverDeadline,
                'status' => 'in_progress',
                'max_score' => (float) $version->max_score,
                'response_seq' => 0,
            ]);

            $invitation->forceFill(['status' => 'in_progress'])->save();
            JobApplication::where('id', $invitation->job_application_id)
                ->where('ats_status', 'assessment_invited')
                ->update(['ats_status' => 'assessment_in_progress']);

            return $attempt;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Idempotent, server-deadline-enforced autosave per question (7J.15).
     * Ignores any client-side score/timer values!
     */
    public static function autosaveAnswer(User $candidate, AssessmentAttempt $attempt, int $questionId, mixed $answerPayload, ?int $clientSeq = null): AssessmentResponse
    {
        if ((int) $attempt->applicant_id !== (int) $candidate->id) {
            throw new RuntimeException('Akses lintas kandidat ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."assess_attempt_{$attempt->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = AssessmentAttempt::withoutTenantScope()->findOrFail($attempt->id);
            if ($fresh->status !== 'in_progress') {
                throw new RuntimeException("Asesmen berstatus {$fresh->status} tidak dapat menerima perubahan jawaban.", 409);
            }
            if ($fresh->server_deadline_at->isPast()) {
                self::finalizeExpiredAttempt($fresh);
                throw new RuntimeException('Waktu pengerjaan asesmen telah habis. Jawaban terakhir yang tersimpan telah diamankan.', 422);
            }

            $version = AssessmentVersion::withoutTenantScope()->findOrFail($fresh->assessment_version_id);
            $qSnap = collect((array) ($version->snapshot_payload['questions'] ?? []))->firstWhere('id', $questionId);
            if (! $qSnap) {
                throw new RuntimeException('Pertanyaan tidak termasuk dalam versi asesmen ini.', 422);
            }

            $existing = AssessmentResponse::withoutTenantScope()
                ->where('assessment_attempt_id', $fresh->id)
                ->where('question_id', $questionId)
                ->first();

            if ($existing && $clientSeq !== null && $clientSeq < (int) $existing->seq) {
                return $existing; // Idempotent: ignore out-of-order stale autosave
            }

            $nextSeq = max((int) ($existing?->seq ?? 0) + 1, (int) ($clientSeq ?? 1));
            $normalizedPayload = is_array($answerPayload) ? $answerPayload : ['value' => is_string($answerPayload) ? trim(strip_tags($answerPayload)) : $answerPayload];

            $resp = AssessmentResponse::updateOrCreate(
                ['assessment_attempt_id' => $fresh->id, 'question_id' => $questionId],
                [
                    'tenant_id' => $fresh->tenant_id,
                    'answer_payload' => $normalizedPayload,
                    'max_score' => (float) ($qSnap['max_score'] ?? 0),
                    'seq' => $nextSeq,
                ]
            );

            $fresh->increment('response_seq');

            return $resp;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Submit attempt and run deterministic objective grading (7J.16).
     * Duplicate submissions are strictly blocked (409).
     */
    public static function submitAttempt(User $candidate, AssessmentAttempt $attempt): AssessmentAttempt
    {
        if ((int) $attempt->applicant_id !== (int) $candidate->id) {
            throw new RuntimeException('Akses lintas kandidat ditolak.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."assess_attempt_{$attempt->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $fresh = AssessmentAttempt::withoutTenantScope()->findOrFail($attempt->id);
            if ($fresh->status !== 'in_progress') {
                throw new RuntimeException('Asesmen ini sudah disubmit sebelumnya.', 409);
            }
            $isExpired = $fresh->server_deadline_at->isPast();

            return self::gradeAndFinalize($fresh, $isExpired ? 'expired' : 'submitted');
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    private static function finalizeExpiredAttempt(AssessmentAttempt $attempt): AssessmentAttempt
    {
        return self::gradeAndFinalize($attempt, 'expired');
    }

    private static function gradeAndFinalize(AssessmentAttempt $attempt, string $finalStatus): AssessmentAttempt
    {
        $version = AssessmentVersion::withoutTenantScope()->findOrFail($attempt->assessment_version_id);
        $assessment = Assessment::withoutTenantScope()->findOrFail($attempt->assessment_id ?? $version->assessment_id);
        $responses = AssessmentResponse::withoutTenantScope()
            ->where('assessment_attempt_id', $attempt->id)
            ->get()
            ->keyBy('question_id');

        $objectiveScore = 0.0;
        $hasSubjective = (bool) $assessment->require_manual_review;

        foreach ((array) ($version->snapshot_payload['questions'] ?? []) as $q) {
            $qid = (int) $q['id'];
            $qType = (string) $q['question_type'];
            $max = (float) ($q['max_score'] ?? 0);
            $correct = (array) ($q['correct_answer'] ?? []);
            $resp = $responses->get($qid);

            if (in_array($qType, self::OBJECTIVE_TYPES, true)) {
                $given = $resp ? (array) ($resp->answer_payload ?? []) : [];
                $givenVals = isset($given['values']) && is_array($given['values'])
                    ? array_values(array_map('strval', $given['values']))
                    : (isset($given['value']) ? [(string) $given['value']] : []);
                $correctVals = array_values(array_map('strval', $correct));
                sort($givenVals);
                sort($correctVals);

                $score = 0.0;
                $isCorrect = false;
                if ($qType === 'multiple_select' && count($correctVals) > 0) {
                    // Explicit partial-credit policy: (hits - wrong_picks) / total_correct, floored at 0
                    $hits = count(array_intersect($givenVals, $correctVals));
                    $wrong = count(array_diff($givenVals, $correctVals));
                    $ratio = max(0.0, ($hits - $wrong) / count($correctVals));
                    $score = round($max * $ratio, 2);
                    $isCorrect = ($givenVals === $correctVals);
                } else {
                    $isCorrect = count($correctVals) > 0 && ($givenVals === $correctVals);
                    $score = $isCorrect ? round($max, 2) : 0.0;
                }

                $objectiveScore += $score;
                if ($resp) {
                    $resp->forceFill(['is_correct' => $isCorrect, 'score' => $score, 'graded_at' => now()])->save();
                }
            } else {
                $hasSubjective = true;
            }
        }

        $totalScore = round($objectiveScore, 2);
        $maxScore = max(0.01, (float) $version->max_score);
        $pct = round(($totalScore / $maxScore) * 100, 2);
        $passed = $hasSubjective ? null : ($pct >= (float) $version->passing_score);

        $attempt->forceFill([
            'status' => $hasSubjective ? $finalStatus : 'graded',
            'submitted_at' => now(),
            'objective_score' => round($objectiveScore, 2),
            'total_score' => $totalScore,
            'max_score' => (float) $version->max_score,
            'passed' => $passed,
            'pending_manual_review' => $hasSubjective,
        ])->save();

        AssessmentInvitation::withoutTenantScope()
            ->where('id', $attempt->assessment_invitation_id)
            ->update(['status' => $finalStatus === 'expired' ? 'expired' : 'submitted']);

        JobApplication::where('id', $attempt->job_application_id)
            ->whereIn('ats_status', ['assessment_invited', 'assessment_in_progress'])
            ->update(['ats_status' => $hasSubjective ? 'assessment_submitted' : 'assessment_reviewed']);

        return $attempt->fresh();
    }

    /**
     * Manual subjective grading by authorized evaluator (7J.16).
     *
     * @param  array<int, array{score: float, notes?: string}>  $grades
     */
    public static function gradeSubjectiveResponses(User $grader, AssessmentAttempt $attempt, array $grades, ?string $reviewerNotes = null): AssessmentAttempt
    {
        if ((int) $attempt->tenant_id !== (int) $grader->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($grader->roleSlug() !== 'owner' && ! $grader->hasAnyPermission(['recruitment.manage', 'recruitment.assist'])) {
            throw new RuntimeException('Anda tidak berwenang menilai jawaban asesmen.', 403);
        }

        $version = AssessmentVersion::withoutTenantScope()->findOrFail($attempt->assessment_version_id);
        $qMap = collect((array) ($version->snapshot_payload['questions'] ?? []))->keyBy('id');

        return DB::transaction(function () use ($grader, $attempt, $grades, $reviewerNotes, $version, $qMap): AssessmentAttempt {
            foreach ($grades as $qid => $g) {
                $qSnap = $qMap->get((int) $qid);
                if (! $qSnap) {
                    continue;
                }
                $max = (float) ($qSnap['max_score'] ?? 0);
                $score = round((float) ($g['score'] ?? 0), 2);
                if ($score < 0 || $score > $max) {
                    throw new RuntimeException("Skor untuk soal #{$qid} harus antara 0 dan {$max}.", 422);
                }

                AssessmentResponse::updateOrCreate(
                    ['assessment_attempt_id' => $attempt->id, 'question_id' => (int) $qid],
                    [
                        'tenant_id' => $attempt->tenant_id,
                        'score' => $score,
                        'max_score' => $max,
                        'grader_id' => $grader->id,
                        'grader_notes' => isset($g['notes']) ? mb_substr(trim(strip_tags((string) $g['notes'])), 0, 500) : null,
                        'graded_at' => now(),
                    ]
                );
            }

            $allResps = AssessmentResponse::withoutTenantScope()->where('assessment_attempt_id', $attempt->id)->get();
            $subjScore = 0.0;
            $objScore = 0.0;
            foreach ($allResps as $r) {
                $qSnap = $qMap->get((int) $r->question_id);
                if ($qSnap && in_array($qSnap['question_type'], self::OBJECTIVE_TYPES, true)) {
                    $objScore += (float) ($r->score ?? 0);
                } else {
                    $subjScore += (float) ($r->score ?? 0);
                }
            }

            $total = round($objScore + $subjScore, 2);
            $pct = round(($total / max(0.01, (float) $version->max_score)) * 100, 2);

            $attempt->forceFill([
                'objective_score' => round($objScore, 2),
                'subjective_score' => round($subjScore, 2),
                'total_score' => $total,
                'passed' => $pct >= (float) $version->passing_score,
                'pending_manual_review' => false,
                'status' => 'graded',
                'reviewed_by' => $grader->id,
                'reviewed_at' => now(),
                'reviewer_notes' => $reviewerNotes ? mb_substr(trim(strip_tags($reviewerNotes)), 0, 500) : null,
            ])->save();

            JobApplication::where('id', $attempt->job_application_id)
                ->whereIn('ats_status', ['assessment_submitted', 'assessment_in_progress'])
                ->update(['ats_status' => 'assessment_reviewed']);

            ActivityNotificationService::audit($grader, 'recruitment.assessment_graded', "Attempt #{$attempt->id}", "Penilaian manual selesai: total {$total}/{$version->max_score} ({$pct}%).", AssessmentAttempt::class, $attempt->id);

            return $attempt->fresh();
        });
    }
}
