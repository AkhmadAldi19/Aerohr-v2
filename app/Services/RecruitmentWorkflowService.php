<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\ApplicationStageHistory;
use App\Models\CandidateProfile;
use App\Models\CompanyDocumentSetting;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\ManpowerRequest;
use App\Models\RecruitmentWorkflow;
use App\Models\TalentPoolEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Centralized Phase 7J Recruitment Domain Service:
 * - Manpower Request & Separation-of-Duties Approval (7J.02)
 * - Vacancy Publication & Closure Rules (7J.03)
 * - Configurable & Versioned Recruitment Workflows (7J.06)
 * - Candidate Application Lifecycle & Multi-Vacancy Independence (7J.07)
 * - Screening Draft vs Committed Bulk Decision Engine — 10-to-5 Scenario (7J.08–7J.09)
 * - Centralized Pipeline Transition Enforcement (7J.10)
 * - Explainable Rule-Based Candidate Matching (7J.21)
 * - Human-Controlled Final Selection & Talent Pool (7J.22, 7J.32)
 */
class RecruitmentWorkflowService
{
    public const MATCH_ENGINE_VERSION = 'rule-based-v1.0';

    public const ATS_STATUSES = [
        'submitted', 'under_review', 'shortlisted',
        'assessment_invited', 'assessment_in_progress', 'assessment_submitted', 'assessment_reviewed',
        'interview_scheduled', 'interview_completed', 'final_review',
        'offering', 'offer_accepted', 'offer_rejected',
        'onboarding', 'hired', 'not_selected', 'withdrawn', 'on_hold',
    ];

    /**
     * Candidate-facing status labels (never reveals internal HR notes, ranking, or uncommitted drafts).
     *
     * @return array{id: string, en: string}
     */
    public static function candidateFacingStatus(string $atsStatus): array
    {
        return match ($atsStatus) {
            'submitted' => ['id' => 'Lamaran Diterima', 'en' => 'Application Received'],
            'under_review' => ['id' => 'Sedang Ditinjau', 'en' => 'Under Review'],
            'shortlisted' => ['id' => 'Lolos Seleksi Berkas', 'en' => 'Passed Screening'],
            'assessment_invited' => ['id' => 'Undangan Asesmen Online', 'en' => 'Assessment Invitation'],
            'assessment_in_progress' => ['id' => 'Asesmen Sedang Berlangsung', 'en' => 'Assessment In Progress'],
            'assessment_submitted', 'assessment_reviewed' => ['id' => 'Asesmen Selesai Dikirim', 'en' => 'Assessment Submitted'],
            'interview_scheduled' => ['id' => 'Jadwal Wawancara', 'en' => 'Interview Scheduled'],
            'interview_completed', 'final_review' => ['id' => 'Dalam Peninjauan Akhir', 'en' => 'Under Final Review'],
            'offering' => ['id' => 'Penawaran Kerja Tersedia', 'en' => 'Offer Available'],
            'offer_accepted' => ['id' => 'Penawaran Diterima', 'en' => 'Offer Accepted'],
            'offer_rejected' => ['id' => 'Penawaran Ditolak', 'en' => 'Offer Declined'],
            'onboarding' => ['id' => 'Proses Onboarding', 'en' => 'Onboarding In Progress'],
            'hired' => ['id' => 'Rekrutmen Selesai', 'en' => 'Recruitment Completed'],
            'not_selected' => ['id' => 'Belum Terpilih', 'en' => 'Not Selected'],
            'withdrawn' => ['id' => 'Lamaran Dibatalkan', 'en' => 'Withdrawn'],
            'on_hold' => ['id' => 'Ditangguhkan Sementara', 'en' => 'On Hold'],
            default => ['id' => 'Sedang Ditinjau', 'en' => 'Under Review'],
        };
    }

    /**
     * Three built-in workflow presets (Simple, Standard [default], Advanced).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function workflowPresets(): array
    {
        return [
            'simple' => [
                'name' => 'Simple Recruitment Workflow',
                'stages' => [
                    ['key' => 'submitted', 'label' => 'Application', 'order' => 1, 'required' => true],
                    ['key' => 'under_review', 'label' => 'Screening', 'order' => 2, 'required' => true],
                    ['key' => 'shortlisted', 'label' => 'Shortlist', 'order' => 3, 'required' => true],
                    ['key' => 'interview_scheduled', 'label' => 'Interview', 'order' => 4, 'required' => true],
                    ['key' => 'final_review', 'label' => 'Final Selection', 'order' => 5, 'required' => true],
                    ['key' => 'offering', 'label' => 'Offering', 'order' => 6, 'required' => true],
                    ['key' => 'onboarding', 'label' => 'Onboarding', 'order' => 7, 'required' => true],
                    ['key' => 'hired', 'label' => 'Hired', 'order' => 8, 'required' => true],
                ],
            ],
            'standard' => [
                'name' => 'Standard Recruitment Workflow',
                'stages' => [
                    ['key' => 'submitted', 'label' => 'Application', 'order' => 1, 'required' => true],
                    ['key' => 'under_review', 'label' => 'CV Screening', 'order' => 2, 'required' => true],
                    ['key' => 'shortlisted', 'label' => 'Shortlist', 'order' => 3, 'required' => true],
                    ['key' => 'assessment_invited', 'label' => 'Online Assessment', 'order' => 4, 'required' => false],
                    ['key' => 'assessment_reviewed', 'label' => 'Assessment Review', 'order' => 5, 'required' => false],
                    ['key' => 'interview_scheduled', 'label' => 'HR & Manager Interview', 'order' => 6, 'required' => true],
                    ['key' => 'final_review', 'label' => 'Final Selection', 'order' => 7, 'required' => true],
                    ['key' => 'offering', 'label' => 'Offering', 'order' => 8, 'required' => true],
                    ['key' => 'onboarding', 'label' => 'Onboarding', 'order' => 9, 'required' => true],
                    ['key' => 'hired', 'label' => 'Hired', 'order' => 10, 'required' => true],
                ],
            ],
            'advanced' => [
                'name' => 'Advanced Enterprise Workflow',
                'stages' => [
                    ['key' => 'submitted', 'label' => 'Application', 'order' => 1, 'required' => true],
                    ['key' => 'under_review', 'label' => 'CV Screening', 'order' => 2, 'required' => true],
                    ['key' => 'shortlisted', 'label' => 'Shortlist', 'order' => 3, 'required' => true],
                    ['key' => 'assessment_invited', 'label' => 'Online Assessment', 'order' => 4, 'required' => true],
                    ['key' => 'assessment_reviewed', 'label' => 'Assessment Review', 'order' => 5, 'required' => true],
                    ['key' => 'interview_scheduled', 'label' => 'Multi-Stage Interview', 'order' => 6, 'required' => true],
                    ['key' => 'final_review', 'label' => 'Final Selection & Approval', 'order' => 7, 'required' => true],
                    ['key' => 'offering', 'label' => 'Offering & Negotiation', 'order' => 8, 'required' => true],
                    ['key' => 'onboarding', 'label' => 'Medical & Onboarding', 'order' => 9, 'required' => true],
                    ['key' => 'hired', 'label' => 'Employee Activation', 'order' => 10, 'required' => true],
                ],
            ],
        ];
    }

    public static function ensureDefaultWorkflow(int $tenantId, ?int $createdBy = null): RecruitmentWorkflow
    {
        $existing = RecruitmentWorkflow::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('is_default', true)
            ->where('is_active', true)
            ->orderByDesc('version')
            ->first();

        if ($existing) {
            return $existing;
        }

        $preset = self::workflowPresets()['standard'];

        return RecruitmentWorkflow::create([
            'tenant_id' => $tenantId,
            'name' => $preset['name'],
            'preset_key' => 'standard',
            'version' => 1,
            'is_default' => true,
            'is_active' => true,
            'stages' => $preset['stages'],
            'created_by' => $createdBy,
        ]);
    }

    /**
     * Create a new immutable version of a tenant workflow without rewriting existing application history.
     *
     * @param  list<array<string, mixed>>  $stages
     */
    public static function createWorkflowVersion(User $actor, string $name, string $presetKey, array $stages, bool $makeDefault = false): RecruitmentWorkflow
    {
        $maxVer = (int) RecruitmentWorkflow::withoutTenantScope()
            ->where('tenant_id', $actor->tenant_id)
            ->where('preset_key', $presetKey)
            ->max('version');

        if ($makeDefault) {
            RecruitmentWorkflow::withoutTenantScope()
                ->where('tenant_id', $actor->tenant_id)
                ->update(['is_default' => false]);
        }

        return RecruitmentWorkflow::create([
            'tenant_id' => $actor->tenant_id,
            'name' => trim(strip_tags($name)),
            'preset_key' => $presetKey,
            'version' => $maxVer + 1,
            'is_default' => $makeDefault,
            'is_active' => true,
            'stages' => $stages,
            'created_by' => $actor->id,
        ]);
    }

    // ==================== MANPOWER REQUEST (7J.02) ====================

    public static function approveManpowerRequest(User $approver, ManpowerRequest $req, string $decision, ?string $notes = null): ManpowerRequest
    {
        if ((int) $req->tenant_id !== (int) $approver->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($req->status, ['submitted', 'under_review'], true)) {
            throw new RuntimeException("Manpower request berstatus {$req->status} tidak dapat diproses.", 422);
        }
        $setting = CompanyDocumentSetting::withoutTenantScope()->where('tenant_id', $req->tenant_id)->first();
        $ownerSelfAllowed = (bool) ($setting?->allow_owner_self_approval ?? false);
        if ((int) $req->requester_id === (int) $approver->id && ! ($approver->roleSlug() === 'owner' && $ownerSelfAllowed)) {
            throw new RuntimeException('Anti-self-approval: pemohon manpower tidak dapat menyetujui permintaannya sendiri.', 403);
        }
        if ($approver->roleSlug() !== 'owner' && ! $approver->hasAnyPermission(['recruitment.manage', 'settings.manage', 'payroll.approve_final'])) {
            throw new RuntimeException('Anda tidak berwenang menyetujui manpower request.', 403);
        }
        if (! in_array($decision, ['approved', 'rejected', 'returned'], true)) {
            throw new RuntimeException('Keputusan approval tidak valid.', 422);
        }

        $req->forceFill([
            'status' => $decision,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'decision_notes' => $notes ? mb_substr(trim(strip_tags($notes)), 0, 400) : null,
        ])->save();

        ActivityNotificationService::audit($approver, "recruitment.manpower_{$decision}", $req->position_title, "Manpower request #{$req->id} -> {$decision}.", ManpowerRequest::class, $req->id);

        return $req->fresh();
    }

    /**
     * Create a vacancy linked to an approved Manpower Request while enforcing headcount budget!
     *
     * @param  array<string, mixed>  $data
     */
    public static function createVacancyFromManpower(User $actor, ManpowerRequest $req, array $data): JobOpening
    {
        if ((int) $req->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $headcount = max(1, (int) ($data['required_headcount'] ?? $req->remainingHeadcount()));

        return DB::transaction(function () use ($actor, $req, $data, $headcount): JobOpening {
            $fresh = ManpowerRequest::withoutTenantScope()->findOrFail($req->id);
            if ($fresh->status !== 'approved') {
                throw new RuntimeException('Lowongan hanya dapat dibuat dari manpower request berstatus approved.', 422);
            }
            if ($headcount > $fresh->remainingHeadcount()) {
                throw new RuntimeException("Jumlah headcount ({$headcount}) melebihi sisa kuota manpower yang disetujui ({$fresh->remainingHeadcount()}).", 422);
            }

            $workflow = ! empty($data['workflow_id'])
                ? RecruitmentWorkflow::where('tenant_id', $actor->tenant_id)->findOrFail((int) $data['workflow_id'])
                : self::ensureDefaultWorkflow((int) $actor->tenant_id, (int) $actor->id);

            $vacancy = JobOpening::create([
                'tenant_id' => $actor->tenant_id,
                'department_id' => $fresh->department_id,
                'manpower_request_id' => $fresh->id,
                'workflow_id' => $workflow->id,
                'title' => $data['title'] ?? $fresh->position_title,
                'location' => $data['location'] ?? ($fresh->work_location ?: 'Jakarta'),
                'employment_type' => $data['employment_type'] ?? $fresh->employment_type,
                'work_arrangement' => $data['work_arrangement'] ?? 'onsite',
                'required_headcount' => $headcount,
                'filled_headcount' => 0,
                'opens_at' => $data['opens_at'] ?? now()->toDateString(),
                'deadline_at' => $data['deadline_at'] ?? now()->addDays(30)->toDateString(),
                'recruiter_id' => $data['recruiter_id'] ?? $actor->id,
                'hiring_manager_id' => $data['hiring_manager_id'] ?? $fresh->requester_id,
                'salary_range' => $data['salary_range'] ?? null,
                'publish_salary' => (bool) ($data['publish_salary'] ?? false),
                'assessment_required' => (bool) ($data['assessment_required'] ?? false),
                'medical_clearance_required' => (bool) ($data['medical_clearance_required'] ?? false),
                'description' => $data['description'] ?? $fresh->request_reason,
                'requirements' => $data['requirements'] ?? $fresh->job_requirements,
                'required_skills' => $data['required_skills'] ?? [],
                'min_experience_years' => (int) ($data['min_experience_years'] ?? 0),
                'required_education' => $data['required_education'] ?? null,
                'required_certifications' => $data['required_certifications'] ?? [],
                'is_open' => ($data['status'] ?? 'open') === 'open',
                'status' => $data['status'] ?? 'open',
                'publication_scope' => $data['publication_scope'] ?? 'public',
            ]);

            $fresh->increment('allocated_headcount', $headcount);
            ActivityNotificationService::audit($actor, 'recruitment.vacancy_created', $vacancy->title, "Lowongan #{$vacancy->id} dibuat dari manpower #{$fresh->id} (kuota {$headcount}).", JobOpening::class, $vacancy->id);

            return $vacancy;
        });
    }

    /**
     * Close vacancy without automatically rejecting active applications (7J.03).
     */
    public static function closeVacancy(User $actor, JobOpening $vacancy): JobOpening
    {
        if ((int) $vacancy->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $vacancy->forceFill(['status' => 'closed', 'is_open' => false])->save();
        ActivityNotificationService::audit($actor, 'recruitment.vacancy_closed', $vacancy->title, "Lowongan #{$vacancy->id} ditutup (lamaran aktif dipertahankan untuk resolusi eksplisit).", JobOpening::class, $vacancy->id);

        return $vacancy->fresh();
    }

    // ==================== CANDIDATE APPLICATION & EXPLAINABLE MATCHING (7J.07, 7J.21) ====================

    /**
     * Submit a vacancy-scoped application with duplicate protection & rule-based matching.
     *
     * @param  array<string, mixed>  $input
     */
    public static function submitApplication(User $applicant, JobOpening $vacancy, array $input = []): JobApplication
    {
        if (! $vacancy->isAcceptingApplications()) {
            throw new RuntimeException('Lowongan sudah ditutup atau melewati batas waktu pendaftaran.', 422);
        }
        if ($vacancy->publication_scope === 'internal' && (int) $applicant->tenant_id !== (int) $vacancy->tenant_id) {
            throw new RuntimeException('Lowongan ini khusus pelamar internal perusahaan.', 403);
        }
        if ($vacancy->publication_scope === 'invitation_only' && empty($input['invitation_verified'])) {
            throw new RuntimeException('Lowongan ini hanya terbuka melalui undangan resmi.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."apply_v{$vacancy->id}_u{$applicant->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            $existing = JobApplication::where('job_opening_id', $vacancy->id)
                ->where('applicant_id', $applicant->id)
                ->first();
            if ($existing) {
                throw new RuntimeException('Anda sudah mengirimkan lamaran untuk lowongan ini.', 409);
            }

            $profile = CandidateProfile::where('user_id', $applicant->id)->first();
            $workflow = $vacancy->workflow_id
                ? RecruitmentWorkflow::withoutTenantScope()->find($vacancy->workflow_id)
                : self::ensureDefaultWorkflow((int) $vacancy->tenant_id);

            $match = self::computeExplainableMatch($vacancy, $profile);

            $app = JobApplication::create([
                'tenant_id' => $vacancy->tenant_id,
                'job_opening_id' => $vacancy->id,
                'applicant_id' => $applicant->id,
                'workflow_id' => $workflow?->id,
                'workflow_version' => (int) ($workflow?->version ?? 1),
                'stage' => 'Screening',
                'ats_status' => 'submitted',
                'ai_score' => $match['score'] !== null ? (int) round($match['score']) : 0,
                'match_score' => $match['score'],
                'match_breakdown' => $match,
                'match_version' => self::MATCH_ENGINE_VERSION,
                'cover_note' => mb_substr(trim(strip_tags((string) ($input['cover_note'] ?? ''))), 0, 1000) ?: 'Tertarik bergabung pada posisi ini.',
                'cv_path' => $input['cv_path'] ?? $profile?->cv_path,
                'medical_status' => $vacancy->medical_clearance_required ? 'required' : 'not_required',
                'candidate_profile_snapshot' => $profile ? [
                    'full_name' => $profile->full_name ?: $applicant->name,
                    'location' => $profile->location,
                    'experience_years' => $profile->experience_years,
                    'highest_education' => $profile->highest_education,
                    'skills' => $profile->skills ?? [],
                    'certifications' => $profile->certifications ?? [],
                ] : ['full_name' => $applicant->name],
                'row_version' => 1,
            ]);

            ApplicationStageHistory::create([
                'tenant_id' => $vacancy->tenant_id,
                'job_application_id' => $app->id,
                'job_opening_id' => $vacancy->id,
                'from_status' => null,
                'to_status' => 'submitted',
                'actor_id' => $applicant->id,
                'reason' => 'Candidate submitted application.',
                'is_override' => false,
            ]);

            return $app;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Explainable Rule-Based Candidate Matching (7J.21):
     * Uses ONLY structured job-relevant criteria (skills, experience years, certifications, education).
     * NEVER uses candidate photo, gender, age, religion, race, disability, or protected traits.
     * Clearly distinguishes missing data from zero score; NEVER auto-rejects or auto-hires.
     *
     * @return array<string, mixed>
     */
    public static function computeExplainableMatch(JobOpening $vacancy, ?CandidateProfile $profile, ?float $assessmentPercent = null): array
    {
        $reqSkills = array_values(array_filter(array_map(fn ($s) => strtolower(trim((string) $s)), (array) ($vacancy->required_skills ?? []))));
        $reqCerts = array_values(array_filter(array_map(fn ($c) => strtolower(trim((string) $c)), (array) ($vacancy->required_certifications ?? []))));
        $minExp = max(0, (int) ($vacancy->min_experience_years ?? 0));
        $reqEdu = trim((string) ($vacancy->required_education ?? ''));

        $candSkills = $profile ? array_values(array_filter(array_map(fn ($s) => strtolower(trim((string) $s)), (array) ($profile->skills ?? [])))) : [];
        $candCerts = $profile ? array_values(array_filter(array_map(fn ($c) => strtolower(trim((string) $c)), (array) ($profile->certifications ?? [])))) : [];
        $candExp = $profile ? (int) $profile->experience_years : null;
        $candEdu = $profile ? trim((string) ($profile->highest_education ?? '')) : '';

        $matched = [];
        $unmatched = [];
        $missing = [];
        $weights = [];
        $earned = 0.0;
        $possible = 0.0;

        if (count($reqSkills) > 0) {
            $weights['skills'] = 50;
            $possible += 50;
            if (count($candSkills) === 0) {
                $missing[] = 'skills (candidate profile has no listed skills)';
            } else {
                $hit = array_values(array_intersect($reqSkills, $candSkills));
                $miss = array_values(array_diff($reqSkills, $candSkills));
                $earned += 50 * (count($hit) / count($reqSkills));
                if ($hit) {
                    $matched[] = 'skills: '.implode(', ', $hit);
                }
                if ($miss) {
                    $unmatched[] = 'skills: '.implode(', ', $miss);
                }
            }
        }

        if ($minExp > 0) {
            $weights['experience_years'] = 30;
            $possible += 30;
            if ($candExp === null) {
                $missing[] = 'experience_years';
            } elseif ($candExp >= $minExp) {
                $earned += 30;
                $matched[] = "experience: {$candExp} yrs >= {$minExp} yrs";
            } else {
                $earned += 30 * ($candExp / $minExp);
                $unmatched[] = "experience: {$candExp} yrs < {$minExp} yrs";
            }
        }

        if (count($reqCerts) > 0) {
            $weights['certifications'] = 10;
            $possible += 10;
            if (count($candCerts) === 0) {
                $missing[] = 'certifications';
            } else {
                $hitC = array_values(array_intersect($reqCerts, $candCerts));
                $missC = array_values(array_diff($reqCerts, $candCerts));
                $earned += 10 * (count($hitC) / count($reqCerts));
                if ($hitC) {
                    $matched[] = 'certifications: '.implode(', ', $hitC);
                }
                if ($missC) {
                    $unmatched[] = 'certifications: '.implode(', ', $missC);
                }
            }
        }

        if ($reqEdu !== '') {
            $weights['education'] = 10;
            $possible += 10;
            if ($candEdu === '') {
                $missing[] = 'education';
            } elseif (stripos($candEdu, $reqEdu) !== false || stripos($reqEdu, $candEdu) !== false) {
                $earned += 10;
                $matched[] = "education: {$candEdu}";
            } else {
                $unmatched[] = "education: {$candEdu} (required: {$reqEdu})";
            }
        }

        if ($assessmentPercent !== null) {
            $weights['assessment'] = 25;
            $possible += 25;
            $earned += 25 * (max(0.0, min(100.0, $assessmentPercent)) / 100.0);
            $matched[] = 'assessment: '.round($assessmentPercent, 1).'%';
        }

        $score = $possible > 0 ? round(($earned / $possible) * 100, 2) : null;

        return [
            'label' => 'Candidate Match — Rule-Based',
            'version' => self::MATCH_ENGINE_VERSION,
            'score' => $score,
            'is_advisory_only' => true,
            'uses_protected_attributes' => false,
            'weights' => $weights,
            'matched_criteria' => $matched,
            'unmatched_criteria' => $unmatched,
            'missing_data' => $missing,
        ];
    }

    // ==================== SCREENING DRAFT & BULK DECISION ENGINE (7J.08, 7J.09) ====================

    /**
     * Save recruiter screening draft (NEVER notifies candidate or alters candidate-facing status!).
     */
    public static function saveScreeningDraft(User $reviewer, JobApplication $app, string $draftDecision, ?string $notes = null, array $criteria = []): JobApplication
    {
        if ((int) $app->tenant_id !== (int) $reviewer->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($draftDecision, ['shortlist', 'reject', 'under_review', 'reserve', 'talent_pool'], true)) {
            throw new RuntimeException('Keputusan draft screening tidak valid.', 422);
        }

        $app->forceFill([
            'screening_draft_decision' => $draftDecision,
            'screening_draft_notes' => $notes ? mb_substr(trim(strip_tags($notes)), 0, 1000) : null,
            'screening_draft_criteria' => $criteria,
            'screening_draft_by' => $reviewer->id,
        ])->save();

        return $app->fresh();
    }

    /**
     * Explicit Bulk Screening Finalization (7J.09 — 10-to-5 Scenario):
     * - Revalidates vacancy & tenant scope server-side.
     * - Uses per-vacancy flock() + DB transaction + optimistic row_version check.
     * - Commits selected IDs to `shortlisted` and applies explicit outcome to remaining IDs (`reject`, `under_review`, `reserve`, `talent_pool`).
     * - Dispatches candidate notifications ONLY after DB commit.
     *
     * @param  list<int>  $selectedIds
     * @param  list<int>  $remainingIds
     * @return array{shortlisted: int, remaining_updated: int, remaining_outcome: string}
     */
    public static function finalizeBulkScreening(
        User $actor,
        JobOpening $vacancy,
        array $selectedIds,
        array $remainingIds,
        string $remainingOutcome = 'under_review',
        ?string $reason = null,
        array $expectedVersions = []
    ): array {
        if ((int) $vacancy->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($remainingOutcome, ['reject', 'under_review', 'reserve', 'talent_pool'], true)) {
            throw new RuntimeException('Outcome kandidat tersisa tidak valid.', 422);
        }
        $selectedIds = array_values(array_unique(array_map('intval', $selectedIds)));
        $remainingIds = array_values(array_diff(array_unique(array_map('intval', $remainingIds)), $selectedIds));
        $allIds = array_merge($selectedIds, $remainingIds);
        if (count($allIds) === 0) {
            throw new RuntimeException('Tidak ada kandidat yang dipilih untuk finalisasi screening.', 422);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."screening_vacancy_{$vacancy->id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        $notificationsToSend = [];
        try {
            $result = SmartAttendanceService::runWithTransientLockRetry(function () use ($actor, $vacancy, $selectedIds, $remainingIds, $allIds, $remainingOutcome, $reason, $expectedVersions, &$notificationsToSend): array {
                return DB::transaction(function () use ($actor, $vacancy, $selectedIds, $remainingIds, $allIds, $remainingOutcome, $reason, $expectedVersions, &$notificationsToSend): array {
                    $apps = JobApplication::where('tenant_id', $vacancy->tenant_id)
                        ->where('job_opening_id', $vacancy->id)
                        ->whereIn('id', $allIds)
                        ->get()
                        ->keyBy('id');

                    if ($apps->count() !== count($allIds)) {
                        throw new RuntimeException('Sebagian ID lamaran tidak ditemukan pada lowongan/tenant ini (cross-vacancy/cross-tenant ditolak).', 403);
                    }

                    // Optimistic concurrency guard: reject stale selections if another reviewer already updated a candidate
                    foreach ($expectedVersions as $appId => $ver) {
                        $a = $apps->get((int) $appId);
                        if ($a && (int) $a->row_version !== (int) $ver) {
                            throw new RuntimeException("Data kandidat #{$appId} telah diubah oleh reviewer lain. Muat ulang sebelum finalisasi.", 409);
                        }
                    }

                    $shortlistedCount = 0;
                    $remainingCount = 0;
                    $now = now();

                    foreach ($selectedIds as $sid) {
                        $app = $apps->get($sid);
                        $prev = (string) ($app->ats_status ?: 'submitted');
                        if (! in_array($prev, ['submitted', 'under_review', 'on_hold'], true)) {
                            continue; // Idempotent: skip already-advanced candidates
                        }
                        $app->forceFill([
                            'ats_status' => 'shortlisted',
                            'stage' => 'Screening',
                            'screening_outcome' => 'shortlist',
                            'screening_committed_at' => $now,
                            'screening_committed_by' => $actor->id,
                            'row_version' => (int) $app->row_version + 1,
                        ])->save();

                        ApplicationStageHistory::create([
                            'tenant_id' => $vacancy->tenant_id,
                            'job_application_id' => $app->id,
                            'job_opening_id' => $vacancy->id,
                            'from_status' => $prev,
                            'to_status' => 'shortlisted',
                            'actor_id' => $actor->id,
                            'reason' => $reason ?: 'Finalisasi bulk screening: Shortlisted.',
                        ]);
                        $notificationsToSend[] = [
                            'user_id' => $app->applicant_id,
                            'title' => "Lolos Seleksi Berkas — {$vacancy->title}",
                            'message' => "Selamat! Lamaran Anda untuk posisi {$vacancy->title} telah lolos seleksi berkas (Shortlisted).",
                        ];
                        $shortlistedCount++;
                    }

                    $targetRemainingStatus = match ($remainingOutcome) {
                        'reject' => 'not_selected',
                        'reserve', 'talent_pool' => 'on_hold',
                        default => 'under_review',
                    };

                    foreach ($remainingIds as $rid) {
                        $app = $apps->get($rid);
                        $prev = (string) ($app->ats_status ?: 'submitted');
                        if (! in_array($prev, ['submitted', 'under_review', 'on_hold'], true)) {
                            continue;
                        }
                        $app->forceFill([
                            'ats_status' => $targetRemainingStatus,
                            'stage' => $remainingOutcome === 'reject' ? 'Ditolak' : 'Screening',
                            'screening_outcome' => $remainingOutcome,
                            'screening_committed_at' => $now,
                            'screening_committed_by' => $actor->id,
                            'row_version' => (int) $app->row_version + 1,
                        ])->save();

                        ApplicationStageHistory::create([
                            'tenant_id' => $vacancy->tenant_id,
                            'job_application_id' => $app->id,
                            'job_opening_id' => $vacancy->id,
                            'from_status' => $prev,
                            'to_status' => $targetRemainingStatus,
                            'actor_id' => $actor->id,
                            'reason' => $reason ?: "Finalisasi bulk screening: {$remainingOutcome}.",
                        ]);

                        if ($remainingOutcome === 'talent_pool') {
                            TalentPoolEntry::updateOrCreate(
                                ['tenant_id' => $vacancy->tenant_id, 'applicant_id' => $app->applicant_id],
                                [
                                    'source_application_id' => $app->id,
                                    'status' => 'active',
                                    'skills' => $app->candidate_profile_snapshot['skills'] ?? [],
                                    'consent_basis' => 'explicit_screening_pool',
                                    'consent_recorded_at' => $now,
                                    'retention_expires_at' => now()->addMonths(12)->toDateString(),
                                    'added_by' => $actor->id,
                                ]
                            );
                        }

                        if ($remainingOutcome === 'reject') {
                            $notificationsToSend[] = [
                                'user_id' => $app->applicant_id,
                                'title' => "Update Lamaran — {$vacancy->title}",
                                'message' => "Terima kasih telah melamar posisi {$vacancy->title}. Saat ini kami belum dapat melanjutkan lamaran Anda ke tahap berikutnya.",
                            ];
                        }
                        $remainingCount++;
                    }

                    return [
                        'shortlisted' => $shortlistedCount,
                        'remaining_updated' => $remainingCount,
                        'remaining_outcome' => $remainingOutcome,
                    ];
                });
            });

            // Post-commit notifications with durable idempotent recovery on delivery failure (7J-F-A.04)
            foreach ($notificationsToSend as $n) {
                self::dispatchNotificationWithRecovery(
                    (int) $vacancy->tenant_id,
                    (int) $n['user_id'],
                    'recruitment',
                    "screening_v{$vacancy->id}_u{$n['user_id']}_{$result['remaining_outcome']}",
                    (string) $n['title'],
                    (string) $n['message'],
                    route('applicant.dashboard'),
                    $actor
                );
            }

            ActivityNotificationService::audit(
                $actor,
                'recruitment.bulk_screening_finalized',
                $vacancy->title,
                "Bulk screening lowongan #{$vacancy->id}: {$result['shortlisted']} shortlisted, {$result['remaining_updated']} -> {$result['remaining_outcome']}.",
                JobOpening::class,
                $vacancy->id,
                $result
            );

            return $result;
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    // ==================== CENTRALIZED PIPELINE TRANSITION ENFORCEMENT (7J.10, 7J.22) ====================

    public static function transitionStatus(User $actor, JobApplication $app, string $toStatus, ?string $reason = null, bool $isOverride = false): JobApplication
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($toStatus, self::ATS_STATUSES, true)) {
            throw new RuntimeException("Status rekrutmen tidak dikenal: {$toStatus}", 422);
        }
        $from = (string) ($app->ats_status ?: 'submitted');
        if ($from === 'hired' && $toStatus !== 'hired') {
            throw new RuntimeException('Kandidat yang sudah aktif sebagai karyawan (hired) tidak dapat dikembalikan ke tahap rekrutmen.', 422);
        }

        // Prevent illegal skipping straight to hired/offering without explicit prerequisites unless authorized override
        if ($toStatus === 'hired') {
            throw new RuntimeException('Status hired hanya boleh dicapai melalui RecruitmentOnboardingService::activateEmployee().', 422);
        }
        if ($toStatus === 'offering' && ! in_array($from, ['final_review', 'interview_completed', 'offering', 'offer_rejected'], true) && ! $isOverride) {
            throw new RuntimeException("Tidak dapat melompat langsung dari {$from} ke offering tanpa melalui seleksi/interview.", 422);
        }
        if ($isOverride && trim((string) $reason) === '') {
            throw new RuntimeException('Alasan override wajib diisi untuk audit trail.', 422);
        }

        $legacyStage = match ($toStatus) {
            'interview_scheduled', 'interview_completed', 'final_review' => 'Interview',
            'offering', 'offer_accepted', 'onboarding' => 'Offering',
            'hired' => 'Diterima',
            'not_selected', 'offer_rejected', 'withdrawn' => 'Ditolak',
            default => 'Screening',
        };

        $app->forceFill([
            'ats_status' => $toStatus,
            'stage' => $legacyStage,
            'row_version' => (int) $app->row_version + 1,
        ])->save();

        ApplicationStageHistory::create([
            'tenant_id' => $app->tenant_id,
            'job_application_id' => $app->id,
            'job_opening_id' => $app->job_opening_id,
            'from_status' => $from,
            'to_status' => $toStatus,
            'actor_id' => $actor->id,
            'reason' => $reason ? mb_substr(trim(strip_tags($reason)), 0, 400) : null,
            'is_override' => $isOverride,
        ]);

        ActivityNotificationService::audit($actor, 'recruitment.status_transitioned', "App #{$app->id}", "{$from} -> {$toStatus}".($isOverride ? ' [OVERRIDE]' : ''), JobApplication::class, $app->id);

        return $app->fresh();
    }

    /**
     * Human-controlled final selection decision (7J.22) — validates headcount before marking selected_for_offering.
     */
    public static function recordFinalSelection(User $actor, JobApplication $app, string $decision, string $reason): JobApplication
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if (! in_array($decision, ['selected_for_offering', 'additional_interview', 'hold', 'reserve', 'not_selected'], true)) {
            throw new RuntimeException('Keputusan seleksi akhir tidak valid.', 422);
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['recruitment.manage', 'employees.manage'])) {
            throw new RuntimeException('Anda tidak berwenang menetapkan keputusan seleksi akhir.', 403);
        }

        $lockDir = storage_path('framework/locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR.'final_selection_vacancy_'.$app->job_opening_id.'.lock', 'c+');
        if ($lockFp) {
            flock($lockFp, LOCK_EX);
        }

        try {
            return SmartAttendanceService::runWithTransientLockRetry(function () use ($actor, $app, $decision, $reason): JobApplication {
                return DB::transaction(function () use ($actor, $app, $decision, $reason): JobApplication {
                    $freshApp = JobApplication::findOrFail($app->id);
                    $vacancy = JobOpening::findOrFail($freshApp->job_opening_id);
                    if ($decision === 'selected_for_offering') {
                        $activeSelected = JobApplication::where('tenant_id', $freshApp->tenant_id)
                            ->where('job_opening_id', $freshApp->job_opening_id)
                            ->where('id', '!=', $freshApp->id)
                            ->whereIn('final_decision', ['selected_for_offering'])
                            ->whereNotIn('ats_status', ['not_selected', 'withdrawn', 'offer_rejected', 'hired'])
                            ->count();
                        $remainingCap = max(0, (int) $vacancy->required_headcount - (int) $vacancy->filled_headcount);
                        if ($activeSelected >= $remainingCap) {
                            throw new RuntimeException("Kuota headcount lowongan ({$vacancy->required_headcount}) sudah penuh; tidak dapat memilih kandidat tambahan untuk offering.", 422);
                        }
                    }

                    $targetStatus = match ($decision) {
                        'selected_for_offering' => 'final_review',
                        'additional_interview' => 'interview_scheduled',
                        'not_selected' => 'not_selected',
                        default => 'on_hold',
                    };

                    $freshApp->forceFill([
                        'final_decision' => $decision,
                        'final_decision_reason' => mb_substr(trim(strip_tags($reason)), 0, 500),
                        'final_decided_by' => $actor->id,
                        'final_decided_at' => now(),
                    ])->save();

                    return self::transitionStatus($actor, $freshApp->fresh(), $targetStatus, "Final selection: {$decision} — {$reason}", true);
                });
            });
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Durable, idempotent post-commit notification dispatch with failure recording for recovery (7J-F-A.04).
     * Never rolls back the already-committed business transaction and never duplicates on retry!
     */
    public static function dispatchNotificationWithRecovery(
        int $tenantId,
        int $userId,
        string $category,
        string $dedupeKey,
        string $title,
        string $message,
        string $actionUrl,
        ?User $actor = null
    ): bool {
        $alreadyDelivered = AppNotification::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('category', $category)
            ->where('title', $title)
            ->exists();
        if ($alreadyDelivered) {
            return true;
        }

        try {
            AppNotification::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'category' => $category,
                'title' => $title,
                'message' => $message,
                'action_url' => $actionUrl,
            ]);

            return true;
        } catch (\Throwable $e) {
            // Record recoverable intent in append-only audit trail without rolling back business state
            \App\Models\AuditLog::create([
                'tenant_id' => $tenantId,
                'user_id' => $actor?->id ?? $userId,
                'action' => 'recruitment.notification_delivery_failed',
                'entity_type' => 'notification_intent',
                'entity_id' => $userId,
                'target_label' => $dedupeKey,
                'details' => json_encode([
                    'dedupe_key' => $dedupeKey,
                    'user_id' => $userId,
                    'category' => $category,
                    'title' => $title,
                    'message' => $message,
                    'action_url' => $actionUrl,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ], JSON_UNESCAPED_SLASHES),
            ]);

            return false;
        }
    }

    /**
     * Reconcile & recover failed post-commit recruitment notifications idempotently (N03 / N04).
     *
     * @return array{recovered: int, skipped_already_delivered: int, failed: int}
     */
    public static function reconcilePendingNotifications(int $tenantId): array
    {
        $lockDir = storage_path('framework/locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR.'recruitment_notify_reconcile_'.$tenantId.'.lock', 'c+');
        if ($lockFp) {
            flock($lockFp, LOCK_EX);
        }

        try {
            $failedLogs = \App\Models\AuditLog::where('tenant_id', $tenantId)
                ->where('action', 'recruitment.notification_delivery_failed')
                ->orderBy('id')
                ->get();

            $recovered = 0;
            $skipped = 0;
            $failed = 0;

            foreach ($failedLogs as $log) {
                $payload = json_decode((string) $log->details, true);
                if (! is_array($payload) || empty($payload['user_id']) || empty($payload['title'])) {
                    continue;
                }
                $exists = AppNotification::where('tenant_id', $tenantId)
                    ->where('user_id', (int) $payload['user_id'])
                    ->where('category', (string) ($payload['category'] ?? 'recruitment'))
                    ->where('title', (string) $payload['title'])
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }
                try {
                    AppNotification::create([
                        'tenant_id' => $tenantId,
                        'user_id' => (int) $payload['user_id'],
                        'category' => (string) ($payload['category'] ?? 'recruitment'),
                        'title' => (string) $payload['title'],
                        'message' => (string) ($payload['message'] ?? ''),
                        'action_url' => (string) ($payload['action_url'] ?? '/career'),
                    ]);
                    $recovered++;
                } catch (\Throwable) {
                    $failed++;
                }
            }

            return ['recovered' => $recovered, 'skipped_already_delivered' => $skipped, 'failed' => $failed];
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }
}
