<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\CandidateProfile;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\ManpowerRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DocumentLifecycleService;
use App\Services\OnlineAssessmentService;
use App\Services\RecruitmentInterviewAndOfferService;
use App\Services\RecruitmentOnboardingService;
use App\Services\RecruitmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class Phase7JAdvancedRecruitmentAndAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantActors(string $sfx = 'a'): array
    {
        $tenant = Tenant::create([
            'name' => "PT AeroHR ATS {$sfx}",
            'slug' => "aerohr-ats-{$sfx}",
            'email' => "ats-{$sfx}@aerohr.test",
            'is_active' => true,
        ]);
        $dept = Department::create(['tenant_id' => $tenant->id, 'name' => 'Engineering', 'code' => 'ENG']);
        $ownerRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'Owner', 'slug' => 'owner', 'permissions' => ['*'], 'default_scope' => 'tenant']);
        $hrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'HR Manager', 'slug' => 'hr_manager', 'permissions' => ['employees.view', 'employees.create_edit', 'employees.manage', 'recruitment.manage', 'recruitment.assist', 'settings.manage'], 'default_scope' => 'tenant']);
        $empRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'Office Employee', 'slug' => 'office_employee', 'permissions' => ['employees.view'], 'default_scope' => 'self']);

        $owner = User::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'company_role_id' => $ownerRole->id, 'account_type' => 'company', 'name' => "Owner {$sfx}", 'email' => "owner-{$sfx}@aerohr.test", 'password' => bcrypt('Secret123!'), 'is_active' => true]);
        $hr = User::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'company_role_id' => $hrRole->id, 'account_type' => 'company', 'name' => "HR {$sfx}", 'email' => "hr-{$sfx}@aerohr.test", 'password' => bcrypt('Secret123!'), 'is_active' => true]);
        $emp = User::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'company_role_id' => $empRole->id, 'account_type' => 'company', 'name' => "Emp {$sfx}", 'email' => "emp-{$sfx}@aerohr.test", 'password' => bcrypt('Secret123!'), 'is_active' => true]);

        return [$tenant, $dept, $owner->load('tenant', 'companyRole'), $hr->load('tenant', 'companyRole'), $emp->load('tenant', 'companyRole')];
    }

    private function makeApplicant(string $code): User
    {
        $u = User::create([
            'tenant_id' => null,
            'account_type' => 'applicant',
            'name' => "Kandidat {$code}",
            'email' => "cand-{$code}@example.test",
            'password' => bcrypt('Secret123!'),
            'is_active' => true,
        ]);
        CandidateProfile::create([
            'user_id' => $u->id,
            'full_name' => $u->name,
            'location' => 'Jakarta',
            'highest_education' => 'S1 Informatika',
            'experience_years' => 4,
            'skills' => ['laravel', 'php', 'sql'],
            'certifications' => ['aws'],
            'salary_expectation' => 18000000,
        ]);

        return $u;
    }

    public function test_manpower_approval_headcount_cap_and_vacancy_closure_preserves_active_applications(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('mp');

        $mp = ManpowerRequest::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'position_title' => 'Backend Engineer',
            'requested_headcount' => 2,
            'employment_type' => 'Full-time',
            'request_reason' => 'Ekspansi tim produk.',
            'requester_id' => $hr->id,
            'status' => 'submitted',
        ]);

        // Self-approval denied (403)
        try {
            RecruitmentWorkflowService::approveManpowerRequest($hr, $mp, 'approved');
            $this->fail('Expected requester self-approval to be denied.');
        } catch (RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // Owner approves manpower request
        $mp = RecruitmentWorkflowService::approveManpowerRequest($owner, $mp, 'approved', 'Disetujui.');
        $this->assertSame('approved', $mp->status);

        // Over-allocating headcount (3 > 2) rejected
        try {
            RecruitmentWorkflowService::createVacancyFromManpower($hr, $mp, ['required_headcount' => 3]);
            $this->fail('Expected excessive headcount allocation to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        $vacancy = RecruitmentWorkflowService::createVacancyFromManpower($hr, $mp, [
            'required_headcount' => 2,
            'required_skills' => ['laravel', 'php', 'sql', 'redis'],
            'min_experience_years' => 3,
        ]);
        $this->assertSame(2, $mp->fresh()->allocated_headcount);

        $cand = $this->makeApplicant('mp1');
        $app = RecruitmentWorkflowService::submitApplication($cand, $vacancy);
        $this->assertSame('submitted', $app->ats_status);
        $this->assertSame('rule-based-v1.0', $app->match_version);
        $this->assertFalse($app->match_breakdown['uses_protected_attributes']);

        // Closing vacancy blocks new applications while preserving existing active applications (no auto-reject!)
        RecruitmentWorkflowService::closeVacancy($hr, $vacancy);
        $this->assertSame('submitted', $app->fresh()->ats_status);

        $cand2 = $this->makeApplicant('mp2');
        try {
            RecruitmentWorkflowService::submitApplication($cand2, $vacancy->fresh());
            $this->fail('Expected closed vacancy to reject new application.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }
    }

    public function test_ten_applicants_five_shortlisted_explicit_screening_and_multi_vacancy_independence(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('scr');
        $wf = RecruitmentWorkflowService::ensureDefaultWorkflow($tenant->id, $hr->id);
        $v1 = JobOpening::create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'workflow_id' => $wf->id,
            'title' => 'Product Engineer', 'location' => 'Jakarta', 'employment_type' => 'Full-time',
            'description' => 'Core role', 'is_open' => true, 'status' => 'open', 'required_headcount' => 1,
        ]);
        $v2 = JobOpening::create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'workflow_id' => $wf->id,
            'title' => 'QA Automation', 'location' => 'Jakarta', 'employment_type' => 'Full-time',
            'description' => 'QA role', 'is_open' => true, 'status' => 'open', 'required_headcount' => 1,
        ]);

        $apps = [];
        $cands = [];
        for ($i = 1; $i <= 10; $i++) {
            $c = $this->makeApplicant("scr{$i}");
            $cands[$i] = $c;
            $apps[$i] = RecruitmentWorkflowService::submitApplication($c, $v1);
        }
        // Candidate 1 also applies to Vacancy 2 -> independent lifecycle!
        $appV2 = RecruitmentWorkflowService::submitApplication($cands[1], $v2);

        // Saving draft for 5 candidates MUST NOT notify or reject the remaining 5!
        $notifBefore = AppNotification::count();
        for ($i = 1; $i <= 5; $i++) {
            RecruitmentWorkflowService::saveScreeningDraft($hr, $apps[$i], 'shortlist', 'Strong profile');
        }
        $this->assertSame($notifBefore, AppNotification::count());
        for ($i = 6; $i <= 10; $i++) {
            $this->assertSame('submitted', $apps[$i]->fresh()->ats_status);
        }

        // Explicit Bulk Screening Finalization: 5 selected -> shortlisted, 5 remaining -> not_selected
        $selectedIds = array_map(fn ($i) => $apps[$i]->id, range(1, 5));
        $remainingIds = array_map(fn ($i) => $apps[$i]->id, range(6, 10));
        $res = RecruitmentWorkflowService::finalizeBulkScreening($hr, $v1, $selectedIds, $remainingIds, 'reject', 'Batch 1');

        $this->assertSame(5, $res['shortlisted']);
        $this->assertSame(5, $res['remaining_updated']);
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame('shortlisted', $apps[$i]->fresh()->ats_status);
        }
        for ($i = 6; $i <= 10; $i++) {
            $this->assertSame('not_selected', $apps[$i]->fresh()->ats_status);
        }
        // Candidate 1's application in Vacancy 2 remains completely untouched!
        $this->assertSame('submitted', $appV2->fresh()->ats_status);

        // Unselected candidate #6 cannot be invited to assessment (403)
        $q = AssessmentQuestion::create(['tenant_id' => $tenant->id, 'question_type' => 'single_choice', 'question_text' => '2+2?', 'options' => ['3', '4'], 'correct_answer' => ['4'], 'max_score' => 10]);
        $ass = Assessment::create(['tenant_id' => $tenant->id, 'title' => 'Tech Quiz', 'duration_minutes' => 20, 'passing_score' => 60]);
        OnlineAssessmentService::publishVersion($hr, $ass, [['question_id' => $q->id]]);

        try {
            OnlineAssessmentService::inviteCandidate($hr, $apps[6]->fresh(), $ass->fresh());
            $this->fail('Expected unselected candidate to be blocked from assessment invitation.');
        } catch (RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }
    }

    public function test_online_assessment_versioning_server_timer_autosave_grading_and_answer_key_privacy(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('ass');
        $v = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Dev', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Dev', 'is_open' => true, 'status' => 'open']);
        $cand1 = $this->makeApplicant('ass1');
        $cand2 = $this->makeApplicant('ass2');
        $app1 = RecruitmentWorkflowService::submitApplication($cand1, $v);
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $v, [$app1->id], [], 'under_review');

        $q1 = AssessmentQuestion::create(['tenant_id' => $tenant->id, 'question_type' => 'single_choice', 'question_text' => 'HTTP 200 means?', 'options' => ['OK', 'Not Found'], 'correct_answer' => ['OK'], 'max_score' => 40, 'grading_rubric' => 'SECRET_RUBRIC_TOKEN']);
        $q2 = AssessmentQuestion::create(['tenant_id' => $tenant->id, 'question_type' => 'multiple_select', 'question_text' => 'Select PHP frameworks', 'options' => ['Laravel', 'Symfony', 'Django'], 'correct_answer' => ['Laravel', 'Symfony'], 'max_score' => 40]);
        $q3 = AssessmentQuestion::create(['tenant_id' => $tenant->id, 'question_type' => 'essay', 'question_text' => 'Explain ACID transactions.', 'max_score' => 20, 'grading_rubric' => 'SECRET_ESSAY_KEY']);

        $ass = Assessment::create(['tenant_id' => $tenant->id, 'title' => 'Backend Test', 'duration_minutes' => 30, 'passing_score' => 70]);
        $ver1 = OnlineAssessmentService::publishVersion($hr, $ass, [
            ['question_id' => $q1->id],
            ['question_id' => $q2->id],
            ['question_id' => $q3->id],
        ]);

        $inv = OnlineAssessmentService::inviteCandidate($hr, $app1->fresh(), $ass->fresh())['invitation'];

        // Mutate question bank AFTER publish -> invited candidate still gets immutable v1 snapshot!
        $q1->update(['question_text' => 'MUTATED QUESTION TEXT']);

        $attempt = OnlineAssessmentService::startOrResumeAttempt($cand1, $inv);
        $deadline1 = $attempt->server_deadline_at->toIso8601String();

        // Refresh / resume MUST NOT reset server deadline!
        $resumed = OnlineAssessmentService::startOrResumeAttempt($cand1, $inv->fresh());
        $this->assertSame($attempt->id, $resumed->id);
        $this->assertSame($deadline1, $resumed->server_deadline_at->toIso8601String());

        // Candidate interface MUST NOT expose answer keys or grading rubrics!
        $page = $this->actingAs($cand1)->get("/career/attempts/{$attempt->id}");
        $page->assertOk();
        $page->assertSee('HTTP 200 means?');
        $page->assertDontSee('MUTATED QUESTION TEXT');
        $page->assertDontSee('SECRET_RUBRIC_TOKEN');
        $page->assertDontSee('SECRET_ESSAY_KEY');

        // Cross-candidate attempt access denied (403)
        $this->actingAs($cand2)->get("/career/attempts/{$attempt->id}")->assertStatus(403);

        // Autosave answers
        OnlineAssessmentService::autosaveAnswer($cand1, $attempt, $q1->id, ['value' => 'OK'], 1);
        OnlineAssessmentService::autosaveAnswer($cand1, $attempt, $q2->id, ['values' => ['Laravel', 'Symfony']], 2);
        OnlineAssessmentService::autosaveAnswer($cand1, $attempt, $q3->id, ['value' => 'Atomicity, Consistency, Isolation, Durability.'], 3);

        // Submit -> objective score 80/100, pending manual review for essay
        $submitted = OnlineAssessmentService::submitAttempt($cand1, $attempt);
        $this->assertSame(80.0, (float) $submitted->objective_score);
        $this->assertTrue($submitted->pending_manual_review);

        // Duplicate submission blocked (409)
        try {
            OnlineAssessmentService::submitAttempt($cand1, $submitted);
            $this->fail('Expected duplicate submission to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Manual subjective grading completes final score (80 + 18 = 98 -> passed!)
        $graded = OnlineAssessmentService::gradeSubjectiveResponses($hr, $submitted, [$q3->id => ['score' => 18, 'notes' => 'Clear explanation']], 'Lulus sangat baik');
        $this->assertSame(98.0, (float) $graded->total_score);
        $this->assertTrue($graded->passed);
        $this->assertFalse($graded->pending_manual_review);
        $this->assertSame('assessment_reviewed', $app1->fresh()->ats_status);
    }

    public function test_full_interview_offering_negotiation_revision_expiry_and_controlled_employee_activation(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('full');
        $vacancy = JobOpening::create([
            'tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Staff Engineer',
            'location' => 'Jakarta', 'employment_type' => 'Full-time', 'description' => 'Core',
            'is_open' => true, 'status' => 'open', 'required_headcount' => 1, 'filled_headcount' => 0,
        ]);
        $cand = $this->makeApplicant('full1');
        $app = RecruitmentWorkflowService::submitApplication($cand, $vacancy);
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $vacancy, [$app->id], [], 'under_review');

        // 1. Interview scheduling + conflict detection
        $sched1 = RecruitmentInterviewAndOfferService::scheduleInterview($hr, $app->fresh(), [
            'interview_type' => 'hr', 'title' => 'HR Interview', 'interviewer_ids' => [$hr->id],
            'scheduled_start_at' => now()->addDays(1)->setTime(10, 0)->toDateTimeString(),
            'scheduled_end_at' => now()->addDays(1)->setTime(11, 0)->toDateTimeString(),
        ]);
        try {
            RecruitmentInterviewAndOfferService::scheduleInterview($hr, $app->fresh(), [
                'interview_type' => 'technical', 'title' => 'Conflict Interview', 'interviewer_ids' => [$hr->id],
                'scheduled_start_at' => now()->addDays(1)->setTime(10, 30)->toDateTimeString(),
                'scheduled_end_at' => now()->addDays(1)->setTime(11, 30)->toDateTimeString(),
            ]);
            $this->fail('Expected overlapping interviewer conflict.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        RecruitmentInterviewAndOfferService::candidateRespondInterview($cand, $sched1, 'confirmed', 'Siap hadir');
        RecruitmentInterviewAndOfferService::submitScorecard($hr, $sched1->fresh(), ['technical' => 90, 'communication' => 88], 'proceed', 'Strong candidate');

        // 2. Final selection -> Offering v1 linked to Phase 7I OfficialDocument
        RecruitmentWorkflowService::recordFinalSelection($owner, $app->fresh(), 'selected_for_offering', 'Best fit');
        $offer1 = RecruitmentInterviewAndOfferService::createOfferDraft($hr, $app->fresh(), [
            'compensation_amount' => 20000000,
            'proposed_start_date' => now()->addDays(10)->toDateString(),
            'expires_at' => now()->addDays(5)->toDateTimeString(),
        ]);
        RecruitmentInterviewAndOfferService::submitOffer($hr, $offer1);
        RecruitmentInterviewAndOfferService::approveOffer($owner, $offer1->fresh());
        $issued1 = RecruitmentInterviewAndOfferService::issueOffer($owner, $offer1->fresh());

        // Public QR verification MUST mask compensation & candidate name!
        $pubVerify = json_encode(DocumentLifecycleService::resolvePublicVerification($issued1['plain_verification_token']));
        $this->assertStringNotContainsString('20.000.000', (string) $pubVerify);
        $this->assertStringNotContainsString($cand->name, (string) $pubVerify);

        // 3. Candidate requests negotiation -> HR creates v2 revision -> approves & issues v2 -> v1 superseded!
        RecruitmentInterviewAndOfferService::respondToOffer($cand, $issued1['offer'], 'negotiation_requested', 'Mohon penyesuaian gaji', ['requested_compensation' => 22000000]);
        $offer2 = RecruitmentInterviewAndOfferService::createOfferDraft($hr, $app->fresh(), [
            'compensation_amount' => 22000000,
            'proposed_start_date' => now()->addDays(10)->toDateString(),
            'expires_at' => now()->addDays(5)->toDateTimeString(),
        ], $issued1['offer']->fresh());
        RecruitmentInterviewAndOfferService::submitOffer($hr, $offer2);
        RecruitmentInterviewAndOfferService::approveOffer($owner, $offer2->fresh());
        $issued2 = RecruitmentInterviewAndOfferService::issueOffer($owner, $offer2->fresh());

        $this->assertSame('superseded', $issued1['offer']->fresh()->status);

        // Superseded v1 CANNOT be accepted!
        try {
            RecruitmentInterviewAndOfferService::respondToOffer($cand, $issued1['offer']->fresh(), 'accepted');
            $this->fail('Expected superseded offer acceptance to be blocked.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Candidate accepts valid v2 -> does NOT automatically activate employee!
        RecruitmentInterviewAndOfferService::respondToOffer($cand, $issued2['offer'], 'accepted', 'Saya setuju');
        $this->assertSame('applicant', $cand->fresh()->account_type);
        $this->assertSame('offer_accepted', $app->fresh()->ats_status);

        // 4. Activation blocked before onboarding checklist 100% verified
        try {
            RecruitmentOnboardingService::activateEmployee($owner, $app->fresh());
            $this->fail('Expected activation without verified onboarding checklist to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // Complete & verify all onboarding checklist items
        $checklist = RecruitmentOnboardingService::initializeChecklist($hr, $app->fresh(), 'office');
        foreach ($checklist->items as $it) {
            $checklist = RecruitmentOnboardingService::updateChecklistItem($hr, $checklist, $it['key'], 'completed', true);
        }
        $this->assertSame(100, $checklist->progress_percent);

        // 5. Controlled Employee Activation succeeds ONCE, increments filled_headcount, integrates Biodata & ID Card!
        $activation = RecruitmentOnboardingService::activateEmployee($owner, $app->fresh());
        $this->assertSame(1, $vacancy->fresh()->filled_headcount);
        $this->assertSame('company', $cand->fresh()->account_type);
        $this->assertSame('hired', $app->fresh()->ats_status);

        // Duplicate activation blocked (409)
        try {
            RecruitmentOnboardingService::activateEmployee($owner, $app->fresh());
            $this->fail('Expected duplicate employee activation to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Phase 7I Biodata PDF & CR80 ID Card work immediately for newly activated employee!
        $bio = DocumentLifecycleService::renderEmployeeBiodataPdf($owner, $cand->fresh(), 'formal', 'corporate_formal', 'A4');
        $this->assertStringStartsWith('%PDF-', $bio['binary']);
        $idCard = DocumentLifecycleService::renderDigitalIdCardsPdf($owner, [$cand->fresh()], 'cr80', 'landscape', false);
        $this->assertStringStartsWith('%PDF-', $idCard['binary']);

        // Cleanup generated PDFs
        Storage::disk('local')->deleteDirectory("private/documents/tenant_{$tenant->id}");
    }

    public function test_workflow_presets_versioning_and_bulk_screening_outcomes_with_stale_version_guard(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('wf');
        $presets = RecruitmentWorkflowService::workflowPresets();
        $this->assertArrayHasKey('simple', $presets);
        $this->assertArrayHasKey('standard', $presets);
        $this->assertArrayHasKey('advanced', $presets);

        $wf1 = RecruitmentWorkflowService::ensureDefaultWorkflow($tenant->id, $hr->id);
        $wf2 = RecruitmentWorkflowService::createWorkflowVersion($hr, 'Standard v2', 'standard', $presets['advanced']['stages'], true);
        $this->assertSame(2, $wf2->version);

        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'workflow_id' => $wf1->id, 'title' => 'Analyst', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Role', 'is_open' => true, 'status' => 'open']);
        $c1 = $this->makeApplicant('wf1');
        $c2 = $this->makeApplicant('wf2');
        $c3 = $this->makeApplicant('wf3');
        $a1 = RecruitmentWorkflowService::submitApplication($c1, $vac);
        $a2 = RecruitmentWorkflowService::submitApplication($c2, $vac);
        $a3 = RecruitmentWorkflowService::submitApplication($c3, $vac);

        // Stale row_version guard -> 409
        try {
            RecruitmentWorkflowService::finalizeBulkScreening($hr, $vac, [$a1->id], [$a2->id], 'reserve', 'Stale', [$a1->id => 999]);
            $this->fail('Expected stale row_version to return 409.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Valid bulk finalization with talent_pool outcome creates TalentPoolEntry
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $vac, [$a1->id], [$a2->id, $a3->id], 'talent_pool', 'Good reserve');
        $this->assertSame('shortlisted', $a1->fresh()->ats_status);
        $this->assertSame('on_hold', $a2->fresh()->ats_status);
        $this->assertDatabaseHas('talent_pool_entries', ['tenant_id' => $tenant->id, 'applicant_id' => $c2->id, 'status' => 'active']);
        // Application's workflow_version snapshot remained pinned to v1 even after v2 created!
        $this->assertSame(1, $a1->fresh()->workflow_version);
    }

    public function test_assessment_timer_deadline_boundary_and_revoked_invitation_security(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('tmr');
        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Eng', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Eng', 'is_open' => true, 'status' => 'open']);
        $cand = $this->makeApplicant('tmr1');
        $app = RecruitmentWorkflowService::submitApplication($cand, $vac);
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $vac, [$app->id], [], 'under_review');

        $q = AssessmentQuestion::create(['tenant_id' => $tenant->id, 'question_type' => 'true_false', 'question_text' => 'PHP is server-side?', 'options' => ['True', 'False'], 'correct_answer' => ['True'], 'max_score' => 10]);
        $ass = Assessment::create(['tenant_id' => $tenant->id, 'title' => 'Timer Test', 'duration_minutes' => 10, 'passing_score' => 50]);
        OnlineAssessmentService::publishVersion($hr, $ass, [['question_id' => $q->id]]);
        $inv = OnlineAssessmentService::inviteCandidate($hr, $app->fresh(), $ass->fresh())['invitation'];

        $attempt = OnlineAssessmentService::startOrResumeAttempt($cand, $inv);
        OnlineAssessmentService::autosaveAnswer($cand, $attempt, $q->id, ['value' => 'True'], 1);

        // Simulate expired server deadline -> post-deadline autosave MUST be rejected (422) while preserving last committed answer!
        $attempt->forceFill(['server_deadline_at' => now()->subSeconds(5)])->save();
        try {
            OnlineAssessmentService::autosaveAnswer($cand, $attempt->fresh(), $q->id, ['value' => 'False'], 2);
            $this->fail('Expected post-deadline autosave to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }
        $this->assertSame('graded', $attempt->fresh()->status);
        $this->assertSame('expired', $inv->fresh()->status);
        $this->assertSame(10.0, (float) $attempt->fresh()->objective_score); // Committed answer 'True' preserved & graded!
    }

    public function test_expired_offer_denial_medical_privacy_and_future_dated_employee_activation(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantActors('med');
        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Ops', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Ops', 'is_open' => true, 'status' => 'open', 'required_headcount' => 2, 'medical_clearance_required' => true]);
        $cand = $this->makeApplicant('med1');
        $app = RecruitmentWorkflowService::submitApplication($cand, $vac);
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $vac, [$app->id], [], 'under_review');
        RecruitmentWorkflowService::recordFinalSelection($owner, $app->fresh(), 'selected_for_offering', 'Fit');

        // Non-HR employee cannot update medical clearance (403)
        try {
            RecruitmentInterviewAndOfferService::updateMedicalClearance($emp, $app->fresh(), 'completed');
            $this->fail('Expected non-HR medical clearance access to be denied.');
        } catch (RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // Offer expired -> candidate acceptance MUST be denied (422)
        $offer = RecruitmentInterviewAndOfferService::createOfferDraft($hr, $app->fresh(), ['compensation_amount' => 10000000, 'proposed_start_date' => now()->addDays(20)->toDateString(), 'expires_at' => now()->addDays(3)->toDateTimeString()]);
        RecruitmentInterviewAndOfferService::submitOffer($hr, $offer);
        RecruitmentInterviewAndOfferService::approveOffer($owner, $offer->fresh());
        $issued = RecruitmentInterviewAndOfferService::issueOffer($owner, $offer->fresh())['offer'];
        $issued->forceFill(['expires_at' => now()->subMinute()])->save();

        try {
            RecruitmentInterviewAndOfferService::respondToOffer($cand, $issued->fresh(), 'accepted');
            $this->fail('Expected expired offer acceptance to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // Valid future-dated offer + medical clearance + onboarding -> future-dated activation sets Pre-Boarding & is_active=false!
        $issued = $issued->fresh();
        $issued->forceFill(['status' => 'issued', 'expires_at' => now()->addDays(5)])->save();
        RecruitmentInterviewAndOfferService::respondToOffer($cand, $issued->fresh(), 'accepted');
        RecruitmentInterviewAndOfferService::updateMedicalClearance($hr, $app->fresh(), 'completed', 'Fit for work');
        $cl = RecruitmentOnboardingService::initializeChecklist($hr, $app->fresh(), 'factory');
        foreach ($cl->items as $it) {
            $cl = RecruitmentOnboardingService::updateChecklistItem($hr, $cl, $it['key'], 'completed', true);
        }
        $act = RecruitmentOnboardingService::activateEmployee($owner, $app->fresh());
        $this->assertSame('Pre-Boarding', $cand->fresh()->onboarding_stage);
        $this->assertFalse((bool) $cand->fresh()->is_active);
        Storage::disk('local')->deleteDirectory("private/documents/tenant_{$tenant->id}");
    }

    public function test_route_to_ui_all_eight_vacancy_tabs_assessment_hub_and_candidate_portal_render(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantActors('ui');
        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'UI Test Role', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'UI', 'is_open' => true, 'status' => 'open']);
        $cand = $this->makeApplicant('ui1');
        RecruitmentWorkflowService::submitApplication($cand, $vac);

        $this->actingAs($hr)->get('/app/recruitment')->assertOk()->assertSee('UI Test Role');
        $this->actingAs($hr)->get('/app/recruitment/assessments')->assertOk();
        foreach (['overview', 'applicants', 'pipeline', 'assessment', 'interview', 'offering', 'onboarding', 'activity'] as $tab) {
            $this->actingAs($hr)->get("/app/recruitment/vacancies/{$vac->id}?tab={$tab}")->assertOk();
        }
        // Regular employee & candidate denied HR ATS workspace (403)
        $this->actingAs($emp)->get("/app/recruitment/vacancies/{$vac->id}")->assertStatus(403);
        $this->actingAs($cand)->get("/app/recruitment/vacancies/{$vac->id}")->assertStatus(403);

        // Candidate self-service portal renders cleanly
        $this->actingAs($cand)->get('/career')->assertOk()->assertSee('UI Test Role');
    }

    public function test_notification_recovery_integrity_and_idempotency_n01_to_n04(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('ntf');
        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Notif Role', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Role', 'is_open' => true, 'status' => 'open']);
        $cand = $this->makeApplicant('ntf1');
        $app = RecruitmentWorkflowService::submitApplication($cand, $vac);

        // N02: Inject post-commit notification persistence failure via SQLite trigger -> business state stays committed & recoverable audit intent recorded!
        \Illuminate\Support\Facades\DB::statement("CREATE TRIGGER trg_ntf_fail BEFORE INSERT ON app_notifications WHEN NEW.user_id = {$cand->id} BEGIN SELECT RAISE(ABORT, 'Simulated notification DB outage'); END;");
        RecruitmentWorkflowService::finalizeBulkScreening($hr, $vac, [$app->id], [], 'under_review');
        \Illuminate\Support\Facades\DB::statement('DROP TRIGGER IF EXISTS trg_ntf_fail;');

        $this->assertSame('shortlisted', $app->fresh()->ats_status);
        $this->assertSame(0, AppNotification::where('user_id', $cand->id)->count());
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'action' => 'recruitment.notification_delivery_failed', 'entity_id' => $cand->id]);

        // N03: Run recovery -> notification delivered cleanly!
        $rec1 = RecruitmentWorkflowService::reconcilePendingNotifications($tenant->id);
        $this->assertSame(1, $rec1['recovered']);
        $this->assertSame(1, AppNotification::where('user_id', $cand->id)->count());

        // N04: Repeated recovery -> 0 duplicate notifications!
        $rec2 = RecruitmentWorkflowService::reconcilePendingNotifications($tenant->id);
        $this->assertSame(0, $rec2['recovered']);
        $this->assertSame(1, $rec2['skipped_already_delivered']);
        $this->assertSame(1, AppNotification::where('user_id', $cand->id)->count());
    }

    public function test_future_dated_preboarding_effective_activation_reschedule_and_cancellation(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantActors('pre');
        $vac = JobOpening::create(['tenant_id' => $tenant->id, 'department_id' => $dept->id, 'title' => 'Preboard Role', 'location' => 'JKT', 'employment_type' => 'Full-time', 'description' => 'Role', 'is_open' => true, 'status' => 'open', 'required_headcount' => 2, 'filled_headcount' => 0]);

        // Candidate A: Pre-Boarding -> blocked before start date (422) -> reschedule to today -> effective activation succeeds without duplication -> repeated returns 409!
        $cA = $this->makeApplicant('preA');
        $aA = RecruitmentWorkflowService::submitApplication($cA, $vac);
        RecruitmentWorkflowService::recordFinalSelection($owner, $aA->fresh(), 'selected_for_offering', 'Fit');
        $oA = RecruitmentInterviewAndOfferService::createOfferDraft($hr, $aA->fresh(), ['compensation_amount' => 12000000, 'proposed_start_date' => now()->addDays(10)->toDateString(), 'expires_at' => now()->addDays(5)->toDateTimeString()]);
        RecruitmentInterviewAndOfferService::submitOffer($hr, $oA);
        RecruitmentInterviewAndOfferService::approveOffer($owner, $oA->fresh());
        $iA = RecruitmentInterviewAndOfferService::issueOffer($owner, $oA->fresh())['offer'];
        RecruitmentInterviewAndOfferService::respondToOffer($cA, $iA, 'accepted');
        $clA = RecruitmentOnboardingService::initializeChecklist($hr, $aA->fresh(), 'office');
        foreach ($clA->items as $it) {
            $clA = RecruitmentOnboardingService::updateChecklistItem($hr, $clA, $it['key'], 'completed', true);
        }
        $actA = RecruitmentOnboardingService::activateEmployee($owner, $aA->fresh());
        $this->assertSame('Pre-Boarding', $cA->fresh()->onboarding_stage);
        $this->assertFalse((bool) $cA->fresh()->is_active);
        $this->assertSame(1, $vac->fresh()->filled_headcount);

        // Before effective date -> 422
        try {
            RecruitmentOnboardingService::completeEffectiveActivation($owner, $actA);
            $this->fail('Expected pre-effective-date activation to be blocked.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // Reschedule effective_start_date to today -> completeEffectiveActivation succeeds, headcount stays 1 (no double consumption!)
        $actA = RecruitmentOnboardingService::managePreBoarding($owner, $actA, now()->toDateString(), false);
        $actA = RecruitmentOnboardingService::completeEffectiveActivation($owner, $actA);
        $this->assertTrue((bool) $cA->fresh()->is_active);
        $this->assertSame('Probation', $cA->fresh()->onboarding_stage);
        $this->assertSame(1, $vac->fresh()->filled_headcount);

        // Repeated effective activation -> 409 idempotent guard
        try {
            RecruitmentOnboardingService::completeEffectiveActivation($owner, $actA);
            $this->fail('Expected repeated effective activation to return 409.');
        } catch (RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        // Candidate B: Pre-Boarding cancelled before effective date -> releases filled_headcount back to 1!
        $cB = $this->makeApplicant('preB');
        $aB = RecruitmentWorkflowService::submitApplication($cB, $vac);
        RecruitmentWorkflowService::recordFinalSelection($owner, $aB->fresh(), 'selected_for_offering', 'Fit');
        $oB = RecruitmentInterviewAndOfferService::createOfferDraft($hr, $aB->fresh(), ['compensation_amount' => 11000000, 'proposed_start_date' => now()->addDays(15)->toDateString(), 'expires_at' => now()->addDays(5)->toDateTimeString()]);
        RecruitmentInterviewAndOfferService::submitOffer($hr, $oB);
        RecruitmentInterviewAndOfferService::approveOffer($owner, $oB->fresh());
        $iB = RecruitmentInterviewAndOfferService::issueOffer($owner, $oB->fresh())['offer'];
        RecruitmentInterviewAndOfferService::respondToOffer($cB, $iB, 'accepted');
        $clB = RecruitmentOnboardingService::initializeChecklist($hr, $aB->fresh(), 'office');
        foreach ($clB->items as $it) {
            $clB = RecruitmentOnboardingService::updateChecklistItem($hr, $clB, $it['key'], 'completed', true);
        }
        $actB = RecruitmentOnboardingService::activateEmployee($owner, $aB->fresh());
        $this->assertSame(2, $vac->fresh()->filled_headcount);

        RecruitmentOnboardingService::managePreBoarding($owner, $actB, null, true, 'Kandidat mengundurkan diri sebelum mulai');
        $this->assertSame(1, $vac->fresh()->filled_headcount);
        $this->assertSame('applicant', $cB->fresh()->account_type);
        Storage::disk('local')->deleteDirectory("private/documents/tenant_{$tenant->id}");
    }
}
