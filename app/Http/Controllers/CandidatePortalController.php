<?php

namespace App\Http\Controllers;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentInvitation;
use App\Models\CandidateProfile;
use App\Models\InterviewSchedule;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\OnboardingChecklist;
use App\Services\OnlineAssessmentService;
use App\Services\RecruitmentInterviewAndOfferService;
use App\Services\RecruitmentOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Phase 7J Candidate Self-Service Portal Controller (Checkpoints 7J.14–7J.15, 7J.25–7J.26, 7J.28–7J.33):
 * Strictly scoped to authenticated Pelamar's own records — NEVER exposes internal HR notes,
 * other candidates, salary budget, or assessment answer keys.
 */
class CandidatePortalController extends Controller
{
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:140'],
            'summary' => ['nullable', 'string', 'max:1500'],
            'highest_education' => ['nullable', 'string', 'max:80'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'skills_text' => ['nullable', 'string', 'max:500'],
            'certifications_text' => ['nullable', 'string', 'max:500'],
            'portfolio_url' => ['nullable', 'url', 'max:255'],
            'salary_expectation' => ['nullable', 'integer', 'min:0'],
            'cv' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx'],
        ]);

        $skills = ! empty($validated['skills_text'])
            ? array_values(array_filter(array_map('trim', explode(',', strip_tags($validated['skills_text'])))))
            : [];
        $certs = ! empty($validated['certifications_text'])
            ? array_values(array_filter(array_map('trim', explode(',', strip_tags($validated['certifications_text'])))))
            : [];

        $existing = CandidateProfile::where('user_id', $user->id)->first();
        $cvPath = $existing?->cv_path;
        if ($request->hasFile('cv')) {
            $cvPath = $request->file('cv')->store("private/candidates/{$user->id}/cv", 'local');
        }

        CandidateProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => trim(strip_tags($validated['full_name'])),
                'phone' => isset($validated['phone']) ? trim(strip_tags($validated['phone'])) : null,
                'location' => isset($validated['location']) ? trim(strip_tags($validated['location'])) : null,
                'summary' => isset($validated['summary']) ? trim(strip_tags($validated['summary'])) : null,
                'highest_education' => isset($validated['highest_education']) ? trim(strip_tags($validated['highest_education'])) : null,
                'experience_years' => (int) ($validated['experience_years'] ?? 0),
                'skills' => $skills,
                'certifications' => $certs,
                'portfolio_url' => $validated['portfolio_url'] ?? null,
                'salary_expectation' => $validated['salary_expectation'] ?? null,
                'cv_path' => $cvPath,
            ]
        );

        return back()->with('success', 'Profil kandidat berhasil diperbarui.');
    }

    public function startAssessment(Request $request, AssessmentInvitation $invitation): RedirectResponse
    {
        try {
            $attempt = OnlineAssessmentService::startOrResumeAttempt($request->user(), $invitation);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['assessment' => $e->getMessage()]);
        }

        return redirect()->route('applicant.assessments.take', $attempt);
    }

    public function takeAssessment(Request $request, AssessmentAttempt $attempt): View
    {
        $candidate = $request->user();
        abort_unless((int) $attempt->applicant_id === (int) $candidate->id, 403);

        $version = $attempt->version()->with('assessment')->firstOrFail();
        // Candidate-safe question projection: ZERO answer keys, ZERO grading rubrics!
        $questions = $version->candidateSafeQuestions($attempt->question_order);
        $savedResponses = $attempt->responses()->get()->keyBy('question_id');

        return view('portals.applicant.assessment-take', [
            'user' => $candidate,
            'attempt' => $attempt,
            'assessment' => $version->assessment,
            'questions' => $questions,
            'savedResponses' => $savedResponses,
            'remainingSeconds' => $attempt->remainingSeconds(),
        ]);
    }

    public function autosaveAnswer(Request $request, AssessmentAttempt $attempt): JsonResponse
    {
        $validated = $request->validate([
            'question_id' => ['required', 'integer'],
            'answer' => ['nullable'],
            'seq' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $resp = OnlineAssessmentService::autosaveAnswer(
                $request->user(),
                $attempt,
                (int) $validated['question_id'],
                $validated['answer'] ?? null,
                isset($validated['seq']) ? (int) $validated['seq'] : null
            );
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], in_array((int) $e->getCode(), [403, 409, 422], true) ? (int) $e->getCode() : 422);
        }

        return response()->json([
            'ok' => true,
            'question_id' => $resp->question_id,
            'seq' => $resp->seq,
            'remaining_seconds' => $attempt->fresh()->remainingSeconds(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function submitAssessment(Request $request, AssessmentAttempt $attempt): RedirectResponse
    {
        try {
            OnlineAssessmentService::submitAttempt($request->user(), $attempt);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['assessment' => $e->getMessage()]);
        }

        return redirect()->route('applicant.dashboard')->with('success', 'Asesmen online berhasil dikirim! Terima kasih atas partisipasi Anda.');
    }

    public function respondInterview(Request $request, InterviewSchedule $schedule): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['confirmed', 'reschedule_requested'])],
            'note' => ['nullable', 'string', 'max:400'],
        ]);
        try {
            RecruitmentInterviewAndOfferService::candidateRespondInterview($request->user(), $schedule, $validated['action'], $validated['note'] ?? null);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['interview' => $e->getMessage()]);
        }

        return back()->with('success', 'Konfirmasi jadwal wawancara berhasil dikirim.');
    }

    public function respondOffer(Request $request, JobOffer $offer): RedirectResponse
    {
        $validated = $request->validate([
            'response' => ['required', Rule::in(['accepted', 'declined', 'negotiation_requested', 'clarification_requested'])],
            'note' => ['nullable', 'string', 'max:1000'],
            'requested_compensation' => ['nullable', 'integer', 'min:0'],
            'requested_start_date' => ['nullable', 'date'],
        ]);
        $neg = array_filter([
            'requested_compensation' => $validated['requested_compensation'] ?? null,
            'requested_start_date' => $validated['requested_start_date'] ?? null,
        ], fn ($v) => $v !== null);

        try {
            RecruitmentInterviewAndOfferService::respondToOffer($request->user(), $offer, $validated['response'], $validated['note'] ?? null, $neg);
        } catch (RuntimeException $e) {
            abort_if((int) $e->getCode() === 403, 403, $e->getMessage());

            return back()->withErrors(['offer' => $e->getMessage()]);
        }

        return back()->with('success', 'Respons penawaran kerja Anda telah tercatat.');
    }

    public function downloadOfferPdf(Request $request, JobOffer $offer): Response
    {
        abort_unless((int) $offer->applicant_id === (int) $request->user()->id, 403);
        abort_unless(in_array($offer->status, ['issued', 'accepted', 'declined', 'negotiation_requested', 'superseded', 'expired'], true), 403);

        $doc = $offer->officialDocument;
        if (! $doc || ! $doc->pdf_path || ! Storage::disk('local')->exists($doc->pdf_path)) {
            abort(409, 'Artefak Offering Letter resmi tidak tersedia.');
        }
        $binary = (string) Storage::disk('local')->get($doc->pdf_path);
        if ($doc->pdf_sha256 && ! hash_equals((string) $doc->pdf_sha256, hash('sha256', $binary))) {
            abort(409, 'Verifikasi integritas SHA-256 Offering Letter gagal.');
        }

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"aerohr-offering-v{$offer->version}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function updateOnboardingItem(Request $request, OnboardingChecklist $checklist): RedirectResponse
    {
        $validated = $request->validate([
            'item_key' => ['required', 'string', 'max:60'],
            'status' => ['required', Rule::in(['pending', 'submitted'])],
        ]);
        RecruitmentOnboardingService::updateChecklistItem($request->user(), $checklist, $validated['item_key'], $validated['status'], false);

        return back()->with('success', 'Progres checklist onboarding berhasil disimpan.');
    }
}
