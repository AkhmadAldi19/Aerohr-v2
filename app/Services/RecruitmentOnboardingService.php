<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\CareerLog;
use App\Models\CompanyRole;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\OnboardingChecklist;
use App\Models\PayrollGroup;
use App\Models\RecruitmentEmployeeActivation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Phase 7J Onboarding Checklist, Employee Mapping Preview & Controlled Employee Activation Service
 * (Checkpoints 7J.34–7J.36).
 */
class RecruitmentOnboardingService
{
    /**
     * Create or return configurable onboarding checklist for an offer-accepted application (7J.34).
     */
    public static function initializeChecklist(User $actor, JobApplication $app, string $templateType = 'office'): OnboardingChecklist
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $existing = OnboardingChecklist::withoutTenantScope()->where('job_application_id', $app->id)->first();
        if ($existing) {
            return $existing;
        }

        $items = [
            ['key' => 'personal_info', 'label' => 'Data Pribadi & Kontak Darurat', 'actor' => 'candidate', 'required' => true, 'sensitive' => true, 'status' => 'pending', 'verified' => false],
            ['key' => 'identity_doc', 'label' => 'Dokumen Identitas (KTP / NPWP)', 'actor' => 'candidate', 'required' => true, 'sensitive' => true, 'status' => 'pending', 'verified' => false],
            ['key' => 'bank_info', 'label' => 'Informasi Rekening Bank Payroll', 'actor' => 'candidate', 'required' => true, 'sensitive' => true, 'status' => 'pending', 'verified' => false],
            ['key' => 'employment_agreement', 'label' => 'Tinjauan & Penandatanganan Perjanjian Kerja', 'actor' => 'hr', 'required' => true, 'sensitive' => true, 'status' => 'pending', 'verified' => false],
            ['key' => 'payroll_and_shift', 'label' => 'Penetapan Shift, Metode Absensi & Payroll Group', 'actor' => 'hr', 'required' => true, 'sensitive' => false, 'status' => 'pending', 'verified' => false],
        ];
        if ($templateType === 'factory') {
            $items[] = ['key' => 'safety_induction', 'label' => 'Induksi K3 & Keselamatan Pabrik', 'actor' => 'supervisor', 'required' => true, 'sensitive' => false, 'status' => 'pending', 'verified' => false];
        }
        if ($app->medical_status !== 'not_required') {
            $items[] = ['key' => 'medical_clearance', 'label' => 'Verifikasi Medical Clearance', 'actor' => 'hr', 'required' => true, 'sensitive' => true, 'status' => 'pending', 'verified' => false];
        }

        $checklist = OnboardingChecklist::create([
            'tenant_id' => $app->tenant_id,
            'job_application_id' => $app->id,
            'applicant_id' => $app->applicant_id,
            'template_type' => $templateType,
            'items' => $items,
            'progress_percent' => 0,
            'created_by' => $actor->id,
        ]);

        if ($app->ats_status === 'offer_accepted') {
            RecruitmentWorkflowService::transitionStatus($actor, $app, 'onboarding', "Checklist onboarding ({$templateType}) diterbitkan.");
        }

        return $checklist;
    }

    public static function updateChecklistItem(User $actor, OnboardingChecklist $checklist, string $itemKey, string $status, bool $verified = false): OnboardingChecklist
    {
        $isCandidate = (int) $actor->id === (int) $checklist->applicant_id && $actor->account_type === 'applicant';
        if (! $isCandidate && (int) $checklist->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }

        $items = (array) $checklist->items;
        $found = false;
        $doneReq = 0;
        $totalReq = 0;
        foreach ($items as &$it) {
            if (($it['key'] ?? '') === $itemKey) {
                $found = true;
                $it['status'] = in_array($status, ['pending', 'submitted', 'completed'], true) ? $status : 'pending';
                if (! $isCandidate && $verified) {
                    $it['verified'] = true;
                    $it['verified_by'] = $actor->id;
                    $it['status'] = 'completed';
                }
            }
            if (! empty($it['required'])) {
                $totalReq++;
                if (($it['status'] ?? '') === 'completed' && ! empty($it['verified'])) {
                    $doneReq++;
                }
            }
        }
        unset($it);

        if (! $found) {
            throw new RuntimeException("Item checklist tidak ditemukan: {$itemKey}", 404);
        }

        $pct = $totalReq > 0 ? (int) round(($doneReq / $totalReq) * 100) : 100;
        $checklist->forceFill([
            'items' => $items,
            'progress_percent' => $pct,
            'completed_at' => $pct === 100 ? now() : null,
        ])->save();

        return $checklist->fresh();
    }

    /**
     * Build Employee Activation Preview without mutating any data (7J.35).
     * Never copies internal recruitment notes or assessment keys!
     *
     * @return array<string, mixed>
     */
    public static function buildActivationPreview(User $actor, JobApplication $app): array
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        $vacancy = $app->jobOpening()->with('department')->firstOrFail();
        $candidate = $app->applicant()->firstOrFail();
        $acceptedOffer = JobOffer::withoutTenantScope()
            ->where('job_application_id', $app->id)
            ->where('status', 'accepted')
            ->orderByDesc('version')
            ->first();
        $checklist = OnboardingChecklist::withoutTenantScope()->where('job_application_id', $app->id)->first();
        $missing = [];

        if (! $acceptedOffer) {
            $missing[] = 'Offering Letter yang diterima kandidat (status accepted) belum tersedia.';
        }
        if (! $checklist || (int) $checklist->progress_percent < 100) {
            $missing[] = 'Checklist onboarding wajib belum 100% terverifikasi HR.';
        }
        if ($vacancy->medical_clearance_required && ! in_array($app->medical_status, ['clearance_received', 'completed'], true)) {
            $missing[] = 'Medical clearance wajib belum selesai diverifikasi.';
        }
        if ((int) $vacancy->filled_headcount >= (int) $vacancy->required_headcount) {
            $missing[] = 'Kuota headcount lowongan sudah terpenuhi.';
        }

        $targetSlug = $vacancy->department?->isFieldMode() ? 'factory_operator' : 'office_employee';
        $role = CompanyRole::where('tenant_id', $app->tenant_id)->where('slug', $targetSlug)->first()
            ?? CompanyRole::where('tenant_id', $app->tenant_id)->orderBy('id')->first();
        $payrollGroup = PayrollGroup::withoutTenantScope()->where('tenant_id', $app->tenant_id)->first();
        $nextEmpSeq = User::where('tenant_id', $app->tenant_id)->where('account_type', 'company')->count() + 1;

        return [
            'ready' => count($missing) === 0,
            'missing_requirements' => $missing,
            'application_id' => $app->id,
            'candidate_id' => $candidate->id,
            'employee_name' => $candidate->name,
            'suggested_employee_code' => $candidate->employee_code ?: 'EMP-'.str_pad((string) $nextEmpSeq, 4, '0', STR_PAD_LEFT),
            'department_id' => $vacancy->department_id,
            'department_name' => $vacancy->department?->name ?? '-',
            'position_title' => $acceptedOffer?->position_title ?? $vacancy->title,
            'employment_type' => $acceptedOffer?->employment_type ?? $vacancy->employment_type,
            'effective_start_date' => $acceptedOffer?->proposed_start_date?->toDateString() ?? now()->toDateString(),
            'company_role_id' => $role?->id,
            'company_role_name' => $role?->name ?? '-',
            'payroll_group_id' => $payrollGroup?->id,
            'offer_id' => $acceptedOffer?->id,
            'offer_version' => $acceptedOffer?->version,
            'compensation_amount' => ($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['payroll.view', 'payroll.manage', 'recruitment.manage']))
                ? $acceptedOffer?->compensation_amount
                : null,
        ];
    }

    /**
     * Controlled, Concurrency-Safe Employee Activation (7J.36):
     * - Per-vacancy OS flock() prevents concurrent activations from exceeding required_headcount!
     * - Unique constraint on recruitment_employee_activations.job_application_id prevents duplicate activation!
     * - Requires valid accepted offer + 100% verified onboarding checklist + authorized actor.
     */
    public static function activateEmployee(User $actor, JobApplication $app, array $overrides = []): RecruitmentEmployeeActivation
    {
        if ((int) $app->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['recruitment.manage', 'employees.manage'])) {
            throw new RuntimeException('Anda tidak berwenang mengaktifkan karyawan baru.', 403);
        }

        $lockDir = storage_path('app/private/pdf_locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0750, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR."activate_vacancy_{$app->job_opening_id}.lock", 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        try {
            return SmartAttendanceService::runWithTransientLockRetry(function () use ($actor, $app, $overrides): RecruitmentEmployeeActivation {
                return DB::transaction(function () use ($actor, $app, $overrides): RecruitmentEmployeeActivation {
                    $freshApp = JobApplication::findOrFail($app->id);
                    if (RecruitmentEmployeeActivation::withoutTenantScope()->where('job_application_id', $freshApp->id)->exists()) {
                        throw new RuntimeException('Kandidat dari lamaran ini sudah diaktifkan sebagai karyawan sebelumnya.', 409);
                    }

                    $preview = self::buildActivationPreview($actor, $freshApp);
                    if (! $preview['ready']) {
                        throw new RuntimeException('Aktivasi karyawan ditolak: '.implode(' ', $preview['missing_requirements']), 422);
                    }

                    $vacancy = JobOpening::findOrFail($freshApp->job_opening_id);
                    if ((int) $vacancy->filled_headcount >= (int) $vacancy->required_headcount) {
                        throw new RuntimeException('Kuota headcount lowongan sudah penuh (concurrent headcount guard).', 409);
                    }

                    $offer = JobOffer::withoutTenantScope()->findOrFail((int) $preview['offer_id']);
                    $candidate = User::findOrFail($freshApp->applicant_id);
                    $roleId = (int) ($overrides['company_role_id'] ?? $preview['company_role_id']);
                    $deptId = (int) ($overrides['department_id'] ?? $preview['department_id']);
                    $empCode = (string) ($overrides['employee_code'] ?? $preview['suggested_employee_code']);
                    $startDate = (string) ($overrides['effective_start_date'] ?? $preview['effective_start_date']);
                    $isFutureStart = now()->parse($startDate)->isFuture();

                    // Convert candidate safely into tenant employee (prevent cross-tenant hijack if already active in another tenant!)
                    if ($candidate->account_type === 'company' && (int) $candidate->tenant_id !== (int) $freshApp->tenant_id) {
                        throw new RuntimeException('Akun sudah terdaftar sebagai karyawan aktif pada tenant lain; buat akun terpisah untuk mencegah eskalasi lintas tenant.', 409);
                    }

                    $candidate->forceFill([
                        'tenant_id' => $freshApp->tenant_id,
                        'company_role_id' => $roleId,
                        'department_id' => $deptId,
                        'account_type' => 'company',
                        'access_scope' => 'self',
                        'employee_code' => $empCode,
                        'position_title' => $preview['position_title'],
                        'base_salary' => $offer->compensation_amount,
                        'onboarding_stage' => $isFutureStart ? 'Pre-Boarding' : 'Probation',
                        'is_active' => ! $isFutureStart,
                    ])->save();

                    $activation = RecruitmentEmployeeActivation::create([
                        'tenant_id' => $freshApp->tenant_id,
                        'job_application_id' => $freshApp->id,
                        'job_opening_id' => $vacancy->id,
                        'job_offer_id' => $offer->id,
                        'applicant_id' => $candidate->id,
                        'activated_user_id' => $candidate->id,
                        'employee_code' => $empCode,
                        'effective_start_date' => $startDate,
                        'department_id' => $deptId,
                        'company_role_id' => $roleId,
                        'payroll_group_id' => $preview['payroll_group_id'],
                        'shift_name' => $overrides['shift_name'] ?? 'Regular',
                        'activated_by' => $actor->id,
                        'activated_at' => now(),
                        'preview_snapshot' => $preview,
                    ]);

                    $vacancy->increment('filled_headcount');
                    $freshApp->forceFill([
                        'ats_status' => 'hired',
                        'stage' => 'Diterima',
                        'onboarded_user_id' => $candidate->id,
                        'onboarding_docs_validated' => true,
                        'onboarding_validated_by' => $actor->id,
                    ])->save();

                    CareerLog::create([
                        'tenant_id' => $freshApp->tenant_id,
                        'user_id' => $candidate->id,
                        'recorded_by' => $actor->id,
                        'category' => 'Onboarding',
                        'title' => "Bergabung sebagai {$preview['position_title']}",
                        'effective_date' => $startDate,
                        'notes' => "Aktivasi karyawan terkontrol dari Offer v{$offer->version} (NIP: {$empCode}).",
                    ]);

                    AppNotification::create([
                        'tenant_id' => $freshApp->tenant_id,
                        'user_id' => $candidate->id,
                        'category' => 'onboarding',
                        'title' => 'Selamat Bergabung! Aktivasi Karyawan Selesai',
                        'message' => "Akun karyawan Anda ({$empCode}) telah diproses untuk posisi {$preview['position_title']} efektif {$startDate}.",
                        'action_url' => route('ess.dashboard'),
                    ]);

                    ActivityNotificationService::audit($actor, 'recruitment.employee_activated', "{$candidate->name} ({$empCode})", "Aktivasi karyawan terkontrol selesai dari aplikasi #{$freshApp->id} & offer #{$offer->id}.", RecruitmentEmployeeActivation::class, $activation->id);

                    return $activation;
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
     * Complete effective-date activation for a future-dated Pre-Boarding employee (7J-F-A.05):
     * - Reuses existing User & RecruitmentEmployeeActivation (ZERO duplicate employee or headcount consumption!).
     * - Enforces server-authoritative effective_start_date boundary.
     * - Revokes stale candidate sessions so old sessions cannot inherit employee permissions.
     * - Idempotent: already-active employee returns 409 without duplicating welcome notification.
     */
    public static function completeEffectiveActivation(User $actor, RecruitmentEmployeeActivation $activation): RecruitmentEmployeeActivation
    {
        if ((int) $activation->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['recruitment.manage', 'employees.manage'])) {
            throw new RuntimeException('Anda tidak berwenang menyelesaikan aktivasi efektif karyawan.', 403);
        }

        $lockDir = storage_path('framework/locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR.'recruitment_effective_activation_'.$activation->id.'.lock', 'c+');
        if ($lockFp) {
            flock($lockFp, LOCK_EX);
        }

        try {
            return DB::transaction(function () use ($actor, $activation): RecruitmentEmployeeActivation {
                $fresh = RecruitmentEmployeeActivation::withoutTenantScope()->find($activation->id);
                if (! $fresh) {
                    throw new RuntimeException('Aktivasi pre-boarding sudah dibatalkan atau tidak ditemukan.', 409);
                }
                $user = User::findOrFail($fresh->activated_user_id);

                if ($user->is_active && $user->onboarding_stage !== 'Pre-Boarding') {
                    throw new RuntimeException('Karyawan sudah berstatus aktif (idempotency guard).', 409);
                }
                if ($fresh->effective_start_date && now()->startOfDay()->lt($fresh->effective_start_date->startOfDay())) {
                    throw new RuntimeException("Belum mencapai tanggal mulai efektif ({$fresh->effective_start_date->toDateString()}).", 422);
                }

                $user->forceFill([
                    'is_active' => true,
                    'onboarding_stage' => 'Probation',
                ])->save();

                // Revoke any stale candidate sessions in DB session store if present
                if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                ActivityNotificationService::audit(
                    $actor,
                    'recruitment.effective_activation_completed',
                    "{$user->name} ({$fresh->employee_code})",
                    'Aktivasi efektif Pre-Boarding -> Probation selesai (tanpa duplikasi karyawan/headcount).',
                    RecruitmentEmployeeActivation::class,
                    $fresh->id
                );

                return $fresh->fresh();
            });
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * Authorized start-date reschedule or pre-boarding cancellation before effective activation (7J-F-A.05.D).
     */
    public static function managePreBoarding(User $actor, RecruitmentEmployeeActivation $activation, ?string $newStartDate = null, bool $cancel = false, ?string $reason = null): ?RecruitmentEmployeeActivation
    {
        if ((int) $activation->tenant_id !== (int) $actor->tenant_id) {
            throw new RuntimeException('Akses lintas tenant ditolak.', 403);
        }
        if ($actor->roleSlug() !== 'owner' && ! $actor->hasAnyPermission(['recruitment.manage', 'employees.manage'])) {
            throw new RuntimeException('Anda tidak berwenang mengubah status pre-boarding.', 403);
        }

        $lockDir = storage_path('framework/locks');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFp = @fopen($lockDir.DIRECTORY_SEPARATOR.'recruitment_effective_activation_'.$activation->id.'.lock', 'c+');
        if ($lockFp) {
            flock($lockFp, LOCK_EX);
        }

        try {
            return DB::transaction(function () use ($actor, $activation, $newStartDate, $cancel, $reason): ?RecruitmentEmployeeActivation {
                $fresh = RecruitmentEmployeeActivation::withoutTenantScope()->find($activation->id);
                if (! $fresh) {
                    throw new RuntimeException('Aktivasi pre-boarding sudah dibatalkan atau tidak ditemukan.', 409);
                }
                $user = User::findOrFail($fresh->activated_user_id);
                if ($user->is_active && $user->onboarding_stage !== 'Pre-Boarding') {
                    throw new RuntimeException('Karyawan sudah aktif; gunakan proses offboarding resmi.', 422);
                }

                if ($cancel) {
                    $vacancy = JobOpening::findOrFail($fresh->job_opening_id);
                    if ((int) $vacancy->filled_headcount > 0) {
                        $vacancy->decrement('filled_headcount');
                    }
                    JobApplication::where('id', $fresh->job_application_id)->update([
                        'ats_status' => 'withdrawn',
                        'stage' => 'Ditolak',
                        'onboarded_user_id' => null,
                    ]);
                    $user->forceFill([
                        'account_type' => 'applicant',
                        'tenant_id' => null,
                        'company_role_id' => null,
                        'department_id' => null,
                        'is_active' => true,
                        'onboarding_stage' => 'Cancelled',
                    ])->save();
                    $fresh->delete();

                    ActivityNotificationService::audit($actor, 'recruitment.preboarding_cancelled', $user->name, 'Pre-boarding dibatalkan & kuota headcount dilepaskan: '.($reason ?: '-'), User::class, $user->id);

                    return null;
                }

                if ($newStartDate) {
                    $fresh->forceFill(['effective_start_date' => $newStartDate])->save();
                    ActivityNotificationService::audit($actor, 'recruitment.preboarding_rescheduled', $user->name, "Tanggal mulai efektif diperbarui ke {$newStartDate}.", RecruitmentEmployeeActivation::class, $fresh->id);
                }

                return $fresh->fresh();
            });
        } finally {
            if ($lockFp) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }
}
