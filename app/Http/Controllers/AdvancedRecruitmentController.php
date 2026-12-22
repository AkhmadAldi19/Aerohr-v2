<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestion;
use App\Models\Department;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\JobOpening;
use App\Models\ManpowerRequest;
use App\Models\OnboardingChecklist;
use App\Models\RecruitmentEmployeeActivation;
use App\Models\TalentPoolEntry;
use App\Models\User;
use App\Services\OnlineAssessmentService;
use App\Services\RecruitmentInterviewAndOfferService;
use App\Services\RecruitmentOnboardingService;
use App\Services\RecruitmentWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Phase 7J Enterprise ATS Controller:
 * Vacancy-Centered Workspace, Manpower Requests, Screening & Bulk Decisions,
 * Question Bank & Online Assessments, Interviews & Scorecards, Offering Integration,
 * Medical Clearance, Onboarding Checklists & Controlled Employee Activation.
 */
class AdvancedRecruitmentController extends Controller
{
    public function vacancyWorkspace(Request $request, JobOpening $vacancy): View
    {
        $actor = $request->user()->load('tenant', 'companyRole');
        abort_unless((int) $vacancy->tenant_id === (int) $actor->tenant_id, 403);

        $has7j = Schema::hasTable('manpower_requests');
        $tab = (string) $request->query('tab', 'overview');
        $applications = JobApplication::where('tenant_id', $actor->tenant_id)
            ->where('job_opening_id', $vacancy->id)
            ->with(['applicant', 'offers.officialDocument', 'assessmentInvitations.attempts', 'interviewSchedules.scorecards', 'onboardingChecklistRecord', 'activation'])
            ->latest()
            ->get();

        $assessments = $has7j ? Assessment::where('tenant_id', $actor->tenant_id)->where('status', 'published')->orderBy('title')->get() : collect();
        $comparison = $has7j ? RecruitmentInterviewAndOfferService::buildComparisonMatrix($actor, $vacancy) : [];
        $interviewers = User::where('tenant_id', $actor->tenant_id)->where('account_type', 'company')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position_title']);

        return view('portals.app.recruitment.vacancy', [
            'user' => $actor,
            'vacancy' => $vacancy->load('department'),
            'tab' => $tab,
            'has7j' => $has7j,
            'applications' => $applications,
            'assessments' => $assessments,
            'comparison' => $comparison,
            'interviewers' => $interviewers,
        ]);
    }

    public function storeManpower(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $actor->tenant_id)],
            'position_title' => ['required', 'string', 'max:160'],
            'requested_headcount' => ['required', 'integer', 'min:1', 'max:100'],
            'employment_type' => ['required', 'string', 'max:40'],
            'work_location' => ['nullable', 'string', 'max:140'],
            'target_start_date' => ['nullable', 'date'],
            'request_type' => ['nullable', Rule::in(['new', 'replacement'])],
            'request_reason' => ['required', 'string', 'max:1500'],
            'job_requirements' => ['nullable', 'string', 'max:2000'],
            'budget_min' => ['nullable', 'integer', 'min:0'],
            'budget_max' => ['nullable', 'integer', 'min:0'],
        ]);

        ManpowerRequest::create([
            ...$validated,
            'tenant_id' => $actor->tenant_id,
            'requester_id' => $actor->id,
            'request_type' => $validated['request_type'] ?? 'new',
            'status' => 'submitted',
        ]);

        return back()->with('success', 'Manpower Request berhasil diajukan untuk persetujuan.');
    }

    public function approveManpower(Request $request, ManpowerRequest $manpowerRequest): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'returned'])],
            'decision_notes' => ['nullable', 'string', 'max:400'],
        ]);
        try {
            RecruitmentWorkflowService::approveManpowerRequest($request->user(), $manpowerRequest, $validated['decision'], $validated['decision_notes'] ?? null);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['manpower' => $e->getMessage()]);
        }

        return back()->with('success', "Manpower Request berhasil diproses ({$validated['decision']}).");
    }

    public function createVacancyFromManpower(Request $request, ManpowerRequest $manpowerRequest): RedirectResponse
    {
        try {
            $vacancy = RecruitmentWorkflowService::createVacancyFromManpower($request->user(), $manpowerRequest, $request->all());
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['vacancy' => $e->getMessage()]);
        }

        return redirect()->route('app.recruitment.vacancies.show', $vacancy)->with('success', "Lowongan \"{$vacancy->title}\" berhasil dibuat dari Manpower Request.");
    }

    public function closeVacancy(Request $request, JobOpening $vacancy): RedirectResponse
    {
        RecruitmentWorkflowService::closeVacancy($request->user(), $vacancy);

        return back()->with('success', 'Lowongan ditutup. Lamaran aktif tetap dipertahankan untuk resolusi eksplisit.');
    }

    public function saveScreeningDraft(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'draft_decision' => ['required', Rule::in(['shortlist', 'reject', 'under_review', 'reserve', 'talent_pool'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        RecruitmentWorkflowService::saveScreeningDraft($request->user(), $application, $validated['draft_decision'], $validated['notes'] ?? null);

        return back()->with('success', 'Draft keputusan screening tersimpan (kandidat belum dinotifikasi sampai finalisasi).');
    }

    public function finalizeBulkScreening(Request $request, JobOpening $vacancy): RedirectResponse
    {
        $validated = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1'],
            'selected_ids.*' => ['integer'],
            'remaining_ids' => ['nullable', 'array'],
            'remaining_ids.*' => ['integer'],
            'remaining_outcome' => ['required', Rule::in(['reject', 'under_review', 'reserve', 'talent_pool'])],
            'reason' => ['nullable', 'string', 'max:400'],
        ]);
        try {
            $res = RecruitmentWorkflowService::finalizeBulkScreening(
                $request->user(),
                $vacancy,
                $validated['selected_ids'],
                $validated['remaining_ids'] ?? [],
                $validated['remaining_outcome'],
                $validated['reason'] ?? null
            );
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['screening' => $e->getMessage()]);
        }

        return back()->with('success', "Finalisasi screening selesai: {$res['shortlisted']} Shortlisted, {$res['remaining_updated']} diproses ({$res['remaining_outcome']}).");
    }

    public function assessmentsIndex(Request $request): View
    {
        $actor = $request->user();
        $has7j = Schema::hasTable('assessments');

        return view('portals.app.recruitment.assessments', [
            'user' => $actor,
            'has7j' => $has7j,
            'questions' => $has7j ? AssessmentQuestion::where('tenant_id', $actor->tenant_id)->latest()->get() : collect(),
            'assessments' => $has7j ? Assessment::where('tenant_id', $actor->tenant_id)->with('versions')->latest()->get() : collect(),
            'talentPool' => $has7j ? TalentPoolEntry::where('tenant_id', $actor->tenant_id)->with('applicant')->latest()->get() : collect(),
            'manpowerRequests' => $has7j ? ManpowerRequest::where('tenant_id', $actor->tenant_id)->with(['department', 'requester'])->latest()->get() : collect(),
            'departments' => Department::where('tenant_id', $actor->tenant_id)->orderBy('name')->get(),
        ]);
    }

    public function storeQuestion(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:60'],
            'topic' => ['nullable', 'string', 'max:100'],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'question_type' => ['required', Rule::in(AssessmentQuestion::TYPES)],
            'question_text' => ['required', 'string', 'max:2000'],
            'options_text' => ['nullable', 'string', 'max:2000'],
            'correct_answer_text' => ['nullable', 'string', 'max:500'],
            'max_score' => ['required', 'numeric', 'min:1', 'max:100'],
            'grading_rubric' => ['nullable', 'string', 'max:1000'],
        ]);

        $options = ! empty($validated['options_text'])
            ? array_values(array_filter(array_map('trim', explode("\n", strip_tags($validated['options_text'])))))
            : [];
        $correct = ! empty($validated['correct_answer_text'])
            ? array_values(array_filter(array_map('trim', explode(',', strip_tags($validated['correct_answer_text'])))))
            : [];

        AssessmentQuestion::create([
            'tenant_id' => $actor->tenant_id,
            'category' => strip_tags($validated['category']),
            'topic' => isset($validated['topic']) ? strip_tags($validated['topic']) : null,
            'difficulty' => $validated['difficulty'],
            'question_type' => $validated['question_type'],
            'question_text' => trim(strip_tags($validated['question_text'])),
            'options' => $options,
            'correct_answer' => $correct,
            'max_score' => round((float) $validated['max_score'], 2),
            'grading_rubric' => isset($validated['grading_rubric']) ? trim(strip_tags($validated['grading_rubric'])) : null,
            'author_id' => $actor->id,
        ]);

        return back()->with('success', 'Pertanyaan berhasil ditambahkan ke Bank Soal privat.');
    }

    public function storeAssessment(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:60'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:180'],
            'passing_score' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:3'],
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['integer'],
            'instructions' => ['nullable', 'string', 'max:1500'],
        ]);

        $assessment = Assessment::create([
            'tenant_id' => $actor->tenant_id,
            'title' => trim(strip_tags($validated['title'])),
            'category' => trim(strip_tags($validated['category'])),
            'instructions' => isset($validated['instructions']) ? trim(strip_tags($validated['instructions'])) : null,
            'duration_minutes' => (int) $validated['duration_minutes'],
            'passing_score' => (float) $validated['passing_score'],
            'max_attempts' => (int) $validated['max_attempts'],
            'randomize_questions' => $request->boolean('randomize_questions'),
            'require_manual_review' => $request->boolean('require_manual_review'),
            'show_result_to_candidate' => $request->boolean('show_result_to_candidate'),
            'created_by' => $actor->id,
        ]);

        $items = array_map(fn ($id) => ['question_id' => (int) $id], $validated['question_ids']);
        OnlineAssessmentService::publishVersion($actor, $assessment, $items);

        return back()->with('success', "Asesmen \"{$assessment->title}\" berhasil dibuat dan dipublikasikan (v1).");
    }

    public function inviteAssessment(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'assessment_id' => ['required', 'integer'],
            'deadline_at' => ['nullable', 'date'],
        ]);
        $assessment = Assessment::where('tenant_id', $request->user()->tenant_id)->findOrFail((int) $validated['assessment_id']);
        try {
            OnlineAssessmentService::inviteCandidate($request->user(), $application, $assessment, isset($validated['deadline_at']) ? now()->parse($validated['deadline_at']) : null);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['assessment' => $e->getMessage()]);
        }

        return back()->with('success', 'Undangan asesmen online berhasil dikirim ke kandidat.');
    }

    public function gradeAttempt(Request $request, AssessmentAttempt $attempt): RedirectResponse
    {
        $validated = $request->validate([
            'grades' => ['required', 'array'],
            'reviewer_notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            OnlineAssessmentService::gradeSubjectiveResponses($request->user(), $attempt, $validated['grades'], $validated['reviewer_notes'] ?? null);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['grading' => $e->getMessage()]);
        }

        return back()->with('success', 'Penilaian manual asesmen berhasil disimpan.');
    }

    public function scheduleInterview(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'interview_type' => ['required', Rule::in(['hr', 'hiring_manager', 'technical', 'panel', 'custom'])],
            'title' => ['required', 'string', 'max:160'],
            'interviewer_ids' => ['required', 'array', 'min:1'],
            'interviewer_ids.*' => ['integer'],
            'scheduled_start_at' => ['required', 'date'],
            'scheduled_end_at' => ['required', 'date'],
            'meeting_method' => ['nullable', Rule::in(['online', 'onsite', 'phone'])],
            'location' => ['nullable', 'string', 'max:180'],
            'meeting_link' => ['nullable', 'string', 'max:255'],
        ]);
        try {
            RecruitmentInterviewAndOfferService::scheduleInterview($request->user(), $application, $validated);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['interview' => $e->getMessage()]);
        }

        return back()->with('success', 'Jadwal wawancara berhasil dibuat dan dinotifikasikan ke kandidat.');
    }

    public function submitScorecard(Request $request, InterviewSchedule $schedule): RedirectResponse
    {
        $validated = $request->validate([
            'criteria_scores' => ['required', 'array', 'min:1'],
            'recommendation' => ['required', Rule::in(['proceed', 'hold', 'additional_review', 'do_not_proceed'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        RecruitmentInterviewAndOfferService::submitScorecard($request->user(), $schedule, $validated['criteria_scores'], $validated['recommendation'], $validated['notes'] ?? null);

        return back()->with('success', 'Interview scorecard berhasil disimpan.');
    }

    public function recordFinalSelection(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['selected_for_offering', 'additional_interview', 'hold', 'reserve', 'not_selected'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        try {
            RecruitmentWorkflowService::recordFinalSelection($request->user(), $application, $validated['decision'], $validated['reason']);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['selection' => $e->getMessage()]);
        }

        return back()->with('success', "Keputusan seleksi akhir ({$validated['decision']}) berhasil dicatat.");
    }

    public function createOffer(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'compensation_amount' => ['required', 'integer', 'min:1'],
            'proposed_start_date' => ['required', 'date'],
            'expires_at' => ['required', 'date'],
            'salary_basis' => ['nullable', Rule::in(['monthly', 'daily', 'hourly', 'weekly'])],
            'benefits_summary' => ['nullable', 'string', 'max:500'],
            'probation_terms' => ['nullable', 'string', 'max:200'],
            'parent_offer_id' => ['nullable', 'integer'],
        ]);
        $parent = ! empty($validated['parent_offer_id'])
            ? JobOffer::where('tenant_id', $request->user()->tenant_id)->find((int) $validated['parent_offer_id'])
            : null;
        try {
            $offer = RecruitmentInterviewAndOfferService::createOfferDraft($request->user(), $application, $validated, $parent);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('success', "Draft Offering Letter v{$offer->version} berhasil dibuat (terintegrasi OfficialDocument Phase 7I).");
    }

    public function transitionOffer(Request $request, JobOffer $offer, string $action): RedirectResponse
    {
        $actor = $request->user()->load('tenant');
        try {
            match ($action) {
                'submit' => RecruitmentInterviewAndOfferService::submitOffer($actor, $offer),
                'approve' => RecruitmentInterviewAndOfferService::approveOffer($actor, $offer),
                'issue' => RecruitmentInterviewAndOfferService::issueOffer($actor, $offer),
                'withdraw' => RecruitmentInterviewAndOfferService::withdrawOffer($actor, $offer, (string) $request->input('reason', 'Ditarik kembali oleh HR')),
                default => throw new RuntimeException('Aksi offering tidak dikenal.', 422),
            };
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('success', "Aksi offering ({$action}) berhasil dijalankan.");
    }

    public function updateMedical(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'medical_status' => ['required', Rule::in(['not_required', 'required', 'pending', 'scheduled', 'clearance_received', 'additional_review', 'completed'])],
            'medical_notes' => ['nullable', 'string', 'max:400'],
        ]);
        RecruitmentInterviewAndOfferService::updateMedicalClearance($request->user(), $application, $validated['medical_status'], $validated['medical_notes'] ?? null);

        return back()->with('success', 'Status operasional medical clearance berhasil diperbarui.');
    }

    public function initOnboarding(Request $request, JobApplication $application): RedirectResponse
    {
        $type = in_array($request->input('template_type'), ['office', 'factory', 'custom'], true) ? (string) $request->input('template_type') : 'office';
        RecruitmentOnboardingService::initializeChecklist($request->user(), $application, $type);

        return back()->with('success', "Checklist onboarding ({$type}) berhasil disiapkan.");
    }

    public function updateOnboardingItem(Request $request, OnboardingChecklist $checklist): RedirectResponse
    {
        $validated = $request->validate([
            'item_key' => ['required', 'string', 'max:60'],
            'status' => ['required', Rule::in(['pending', 'submitted', 'completed'])],
            'verified' => ['nullable', 'boolean'],
        ]);
        RecruitmentOnboardingService::updateChecklistItem($request->user(), $checklist, $validated['item_key'], $validated['status'], (bool) ($validated['verified'] ?? false));

        return back()->with('success', 'Status checklist onboarding berhasil diperbarui.');
    }

    public function activateEmployee(Request $request, JobApplication $application): RedirectResponse
    {
        try {
            $act = RecruitmentOnboardingService::activateEmployee($request->user(), $application, $request->all());
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['activation' => $e->getMessage()]);
        }

        return back()->with('success', "Aktivasi karyawan terkontrol berhasil (NIP: {$act->employee_code}).");
    }

    public function completeEffectiveActivation(Request $request, RecruitmentEmployeeActivation $activation): RedirectResponse
    {
        try {
            $act = RecruitmentOnboardingService::completeEffectiveActivation($request->user(), $activation);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['activation' => $e->getMessage()]);
        }

        return back()->with('success', "Aktivasi efektif karyawan selesai (NIP: {$act->employee_code}, status: Probation).");
    }

    public function managePreBoarding(Request $request, RecruitmentEmployeeActivation $activation): RedirectResponse
    {
        $validated = $request->validate([
            'new_start_date' => ['nullable', 'date'],
            'cancel' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:400'],
        ]);
        try {
            $res = RecruitmentOnboardingService::managePreBoarding(
                $request->user(),
                $activation,
                $validated['new_start_date'] ?? null,
                (bool) ($validated['cancel'] ?? false),
                $validated['reason'] ?? null
            );
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['activation' => $e->getMessage()]);
        }

        return back()->with('success', $res ? 'Tanggal efektif pre-boarding berhasil diperbarui.' : 'Pre-boarding dibatalkan dan kuota headcount dilepaskan.');
    }

    public function reconcileNotifications(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $stats = RecruitmentWorkflowService::reconcilePendingNotifications((int) $actor->tenant_id);

        return back()->with('success', "Rekonsiliasi notifikasi selesai: {$stats['recovered']} dipulihkan, {$stats['skipped_already_delivered']} sudah terkirim.");
    }
}
