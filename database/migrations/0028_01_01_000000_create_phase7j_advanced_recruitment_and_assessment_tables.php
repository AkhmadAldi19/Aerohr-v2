<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Manpower Requests
        Schema::create('manpower_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('position_title', 160);
            $table->unsignedInteger('requested_headcount')->default(1);
            $table->unsignedInteger('allocated_headcount')->default(0);
            $table->string('employment_type', 40)->default('Full-time');
            $table->string('work_location', 140)->nullable();
            $table->date('target_start_date')->nullable();
            $table->string('request_type', 30)->default('new'); // new, replacement
            $table->text('request_reason');
            $table->text('job_requirements')->nullable();
            $table->unsignedBigInteger('budget_min')->nullable();
            $table->unsignedBigInteger('budget_max')->nullable();
            $table->string('supporting_document_path', 255)->nullable();
            $table->string('status', 30)->default('draft'); // draft, submitted, under_review, approved, rejected, returned, cancelled
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('decision_notes', 400)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        // 2. Configurable & Versioned Recruitment Workflows
        Schema::create('recruitment_workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('preset_key', 30)->default('standard'); // simple, standard, advanced, custom
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('stages');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'preset_key', 'is_active']);
        });

        // 3. Extend existing job_openings (100% additive, backward-compatible)
        Schema::table('job_openings', function (Blueprint $table): void {
            $table->foreignId('manpower_request_id')->nullable()->after('department_id')->constrained('manpower_requests')->nullOnDelete();
            $table->foreignId('workflow_id')->nullable()->after('manpower_request_id')->constrained('recruitment_workflows')->nullOnDelete();
            $table->string('status', 30)->default('open')->after('is_open'); // draft, open, on_hold, closed, cancelled, archived
            $table->string('publication_scope', 30)->default('public')->after('status'); // public, internal, invitation_only
            $table->string('work_arrangement', 30)->default('onsite')->after('employment_type'); // onsite, hybrid, remote
            $table->unsignedInteger('required_headcount')->default(1)->after('work_arrangement');
            $table->unsignedInteger('filled_headcount')->default(0)->after('required_headcount');
            $table->date('opens_at')->nullable()->after('filled_headcount');
            $table->date('deadline_at')->nullable()->after('opens_at');
            $table->foreignId('recruiter_id')->nullable()->after('deadline_at')->constrained('users')->nullOnDelete();
            $table->foreignId('hiring_manager_id')->nullable()->after('recruiter_id')->constrained('users')->nullOnDelete();
            $table->text('requirements')->nullable()->after('description');
            $table->json('required_skills')->nullable()->after('requirements');
            $table->unsignedInteger('min_experience_years')->default(0)->after('required_skills');
            $table->string('required_education', 80)->nullable()->after('min_experience_years');
            $table->json('required_certifications')->nullable()->after('required_education');
            $table->boolean('publish_salary')->default(false)->after('salary_range');
            $table->boolean('assessment_required')->default(false)->after('publish_salary');
            $table->boolean('medical_clearance_required')->default(false)->after('assessment_required');
            $table->index(['tenant_id', 'status', 'publication_scope'], 'job_openings_tenant_status_scope_idx');
        });

        // 4. Candidate Profiles (Candidate-owned identity, separate from vacancy applications)
        Schema::create('candidate_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('full_name', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('location', 140)->nullable();
            $table->text('summary')->nullable();
            $table->string('highest_education', 80)->nullable();
            $table->json('education')->nullable();
            $table->json('experience')->nullable();
            $table->unsignedInteger('experience_years')->default(0);
            $table->json('skills')->nullable();
            $table->json('certifications')->nullable();
            $table->string('portfolio_url', 255)->nullable();
            $table->string('cv_path', 255)->nullable();
            $table->json('supporting_docs')->nullable();
            $table->unsignedBigInteger('salary_expectation')->nullable();
            $table->date('availability_date')->nullable();
            $table->string('photo_path', 255)->nullable();
            $table->timestamps();
        });

        // 5. Extend existing job_applications (100% additive, preserves legacy stage column!)
        Schema::table('job_applications', function (Blueprint $table): void {
            $table->foreignId('workflow_id')->nullable()->after('applicant_id')->constrained('recruitment_workflows')->nullOnDelete();
            $table->unsignedInteger('workflow_version')->default(1)->after('workflow_id');
            $table->string('ats_status', 40)->default('submitted')->after('stage');
            $table->string('screening_draft_decision', 30)->nullable()->after('ats_status'); // shortlist, reject, under_review, reserve, talent_pool
            $table->text('screening_draft_notes')->nullable()->after('screening_draft_decision');
            $table->json('screening_draft_criteria')->nullable()->after('screening_draft_notes');
            $table->foreignId('screening_draft_by')->nullable()->after('screening_draft_criteria')->constrained('users')->nullOnDelete();
            $table->string('screening_outcome', 30)->nullable()->after('screening_draft_by');
            $table->timestamp('screening_committed_at')->nullable()->after('screening_outcome');
            $table->foreignId('screening_committed_by')->nullable()->after('screening_committed_at')->constrained('users')->nullOnDelete();
            $table->decimal('match_score', 5, 2)->nullable()->after('ai_score');
            $table->json('match_breakdown')->nullable()->after('match_score');
            $table->string('match_version', 30)->nullable()->after('match_breakdown');
            $table->string('final_decision', 30)->nullable()->after('match_version'); // selected_for_offering, additional_interview, hold, reserve, not_selected
            $table->text('final_decision_reason')->nullable()->after('final_decision');
            $table->foreignId('final_decided_by')->nullable()->after('final_decision_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('final_decided_at')->nullable()->after('final_decided_by');
            $table->string('medical_status', 30)->default('not_required')->after('final_decided_at');
            $table->string('medical_notes', 400)->nullable()->after('medical_status');
            $table->string('medical_document_path', 255)->nullable()->after('medical_notes');
            $table->foreignId('medical_updated_by')->nullable()->after('medical_document_path')->constrained('users')->nullOnDelete();
            $table->timestamp('medical_updated_at')->nullable()->after('medical_updated_by');
            $table->json('candidate_profile_snapshot')->nullable()->after('medical_updated_at');
            $table->unsignedInteger('row_version')->default(1)->after('candidate_profile_snapshot');
            $table->index(['tenant_id', 'job_opening_id', 'ats_status'], 'job_apps_tenant_opening_status_idx');
        });

        // 6. Application Stage Transition History
        Schema::create('application_stage_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 400)->nullable();
            $table->boolean('is_override')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'job_application_id', 'created_at'], 'app_stage_hist_idx');
        });

        // 7. Question Bank
        Schema::create('assessment_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('category', 60)->default('job_knowledge');
            $table->string('topic', 100)->nullable();
            $table->string('difficulty', 20)->default('medium'); // easy, medium, hard
            $table->string('question_type', 30); // single_choice, multiple_select, true_false, short_answer, essay, case_study, file_submission
            $table->text('question_text');
            $table->json('options')->nullable();
            $table->json('correct_answer')->nullable(); // Strictly private to authorized evaluators!
            $table->decimal('max_score', 6, 2)->default(10.00);
            $table->text('explanation')->nullable();
            $table->text('grading_rubric')->nullable();
            $table->json('tags')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'category', 'is_active']);
        });

        // 8. Assessment Definitions
        Schema::create('assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->string('category', 60)->default('job_knowledge');
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->timestamp('availability_start')->nullable();
            $table->timestamp('availability_end')->nullable();
            $table->unsignedInteger('max_attempts')->default(1);
            $table->decimal('passing_score', 5, 2)->default(70.00);
            $table->boolean('randomize_questions')->default(false);
            $table->boolean('randomize_options')->default(false);
            $table->boolean('require_manual_review')->default(false);
            $table->boolean('show_result_to_candidate')->default(false);
            $table->string('status', 20)->default('draft'); // draft, published, archived
            $table->unsignedInteger('current_version')->default(0);
            $table->json('draft_config')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        // 9. Immutable Published Assessment Versions (stable snapshot for candidates!)
        Schema::create('assessment_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->unsignedInteger('duration_minutes');
            $table->decimal('passing_score', 5, 2);
            $table->decimal('max_score', 6, 2);
            $table->json('snapshot_payload'); // Immutable sections, questions, options, weights, answer keys
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamps();
            $table->unique(['assessment_id', 'version_number']);
        });

        // 10. Assessment Invitations (Eligible candidates only!)
        Schema::create('assessment_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->foreignId('assessment_version_id')->constrained('assessment_versions')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('available_from')->nullable();
            $table->timestamp('deadline_at');
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('max_attempts')->default(1);
            $table->string('status', 30)->default('invited'); // invited, in_progress, submitted, expired, revoked
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->useCurrent();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'job_application_id', 'status'], 'assess_inv_app_status_idx');
        });

        // 11. Assessment Attempts (Server-authoritative timer & sequence guard!)
        Schema::create('assessment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_invitation_id')->constrained('assessment_invitations')->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assessment_version_id')->constrained('assessment_versions')->cascadeOnDelete();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->json('question_order')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('server_deadline_at');
            $table->timestamp('submitted_at')->nullable();
            $table->string('status', 30)->default('in_progress'); // in_progress, submitted, expired, graded
            $table->decimal('objective_score', 6, 2)->default(0.00);
            $table->decimal('subjective_score', 6, 2)->default(0.00);
            $table->decimal('total_score', 6, 2)->default(0.00);
            $table->decimal('max_score', 6, 2)->default(0.00);
            $table->boolean('passed')->nullable();
            $table->boolean('pending_manual_review')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reviewer_notes')->nullable();
            $table->json('integrity_events')->nullable();
            $table->unsignedInteger('response_seq')->default(0);
            $table->timestamps();
            $table->unique(['assessment_invitation_id', 'attempt_number'], 'assess_attempt_inv_num_uniq');
        });

        // 12. Assessment Responses (Idempotent autosave per question)
        Schema::create('assessment_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_attempt_id')->constrained('assessment_attempts')->cascadeOnDelete();
            $table->unsignedBigInteger('question_id');
            $table->json('answer_payload')->nullable();
            $table->string('file_path', 255)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->decimal('max_score', 6, 2)->default(0.00);
            $table->foreignId('grader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('grader_notes')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->unsignedInteger('seq')->default(1);
            $table->timestamps();
            $table->unique(['assessment_attempt_id', 'question_id'], 'assess_resp_attempt_q_uniq');
        });

        // 13. Interview Schedules
        Schema::create('interview_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->string('interview_type', 40)->default('hr'); // hr, hiring_manager, technical, panel, custom
            $table->string('title', 160);
            $table->json('interviewer_ids');
            $table->timestamp('scheduled_start_at');
            $table->timestamp('scheduled_end_at');
            $table->string('timezone', 60)->default('Asia/Jakarta');
            $table->string('location', 180)->nullable();
            $table->string('meeting_method', 30)->default('online'); // online, onsite, phone
            $table->string('meeting_link', 255)->nullable();
            $table->text('candidate_instructions')->nullable();
            $table->string('status', 30)->default('scheduled'); // scheduled, confirmed, reschedule_requested, rescheduled, completed, cancelled, no_show
            $table->string('candidate_note', 400)->nullable();
            $table->unsignedBigInteger('calendar_event_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'job_application_id', 'status'], 'int_sched_app_status_idx');
        });

        // 14. Interview Scorecards
        Schema::create('interview_scorecards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('interview_schedule_id')->constrained('interview_schedules')->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('interviewer_id')->constrained('users')->cascadeOnDelete();
            $table->json('criteria_scores');
            $table->decimal('total_score', 5, 2)->default(0.00);
            $table->text('notes')->nullable();
            $table->string('recommendation', 30)->default('hold'); // proceed, hold, additional_review, do_not_proceed
            $table->string('status', 20)->default('draft'); // draft, submitted, reviewed
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['interview_schedule_id', 'interviewer_id'], 'int_scorecard_uniq');
        });

        // 15. Job Offers (Linked directly to Phase 7I official_documents!)
        Schema::create('job_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('official_document_id')->nullable()->constrained('official_documents')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('parent_offer_id')->nullable()->constrained('job_offers')->nullOnDelete();
            $table->string('position_title', 160);
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('employment_type', 40)->default('Full-time');
            $table->string('work_location', 140)->nullable();
            $table->date('proposed_start_date');
            $table->string('salary_basis', 30)->default('monthly'); // monthly, daily, hourly, weekly
            $table->unsignedBigInteger('compensation_amount');
            $table->json('allowances')->nullable();
            $table->text('benefits_summary')->nullable();
            $table->string('probation_terms', 200)->nullable();
            $table->text('offer_conditions')->nullable();
            $table->timestamp('expires_at');
            $table->string('status', 30)->default('draft'); // draft, submitted, approved, rejected, returned, issued, superseded, withdrawn, expired, accepted, declined, negotiation_requested
            $table->foreignId('prepared_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->string('candidate_response', 30)->nullable(); // accepted, declined, negotiation_requested, clarification_requested
            $table->timestamp('candidate_response_at')->nullable();
            $table->text('candidate_response_note')->nullable();
            $table->json('negotiation_payload')->nullable();
            $table->timestamps();
            $table->unique(['job_application_id', 'version'], 'job_offers_app_ver_uniq');
            $table->index(['tenant_id', 'job_application_id', 'status'], 'job_offers_tenant_app_status_idx');
        });

        // 16. Configurable Onboarding Checklists
        Schema::create('onboarding_checklists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->unique()->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->string('template_type', 30)->default('office'); // office, factory, custom
            $table->json('items');
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 17. Tenant-Scoped Talent Pool
        Schema::create('talent_pool_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_application_id')->nullable()->constrained('job_applications')->nullOnDelete();
            $table->string('status', 30)->default('active'); // active, contacted, withdrawn, archived
            $table->json('tags')->nullable();
            $table->json('skills')->nullable();
            $table->text('recruiter_notes')->nullable();
            $table->string('consent_basis', 80)->default('explicit_candidate_consent');
            $table->timestamp('consent_recorded_at')->nullable();
            $table->date('retention_expires_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'applicant_id'], 'talent_pool_tenant_app_uniq');
        });

        // 18. Controlled Employee Activations (Unique per application -> zero duplicate activations!)
        Schema::create('recruitment_employee_activations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->unique()->constrained('job_applications')->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->foreignId('job_offer_id')->constrained('job_offers')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('activated_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('employee_code', 40);
            $table->date('effective_start_date');
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_role_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('payroll_group_id')->nullable();
            $table->string('shift_name', 60)->nullable();
            $table->foreignId('activated_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('activated_at')->useCurrent();
            $table->json('preview_snapshot')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'job_opening_id'], 'rec_emp_act_tenant_open_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_employee_activations');
        Schema::dropIfExists('talent_pool_entries');
        Schema::dropIfExists('onboarding_checklists');
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('interview_scorecards');
        Schema::dropIfExists('interview_schedules');
        Schema::dropIfExists('assessment_responses');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessment_invitations');
        Schema::dropIfExists('assessment_versions');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('assessment_questions');
        Schema::dropIfExists('application_stage_histories');
        Schema::dropIfExists('candidate_profiles');

        Schema::table('job_applications', function (Blueprint $table): void {
            $table->dropIndex('job_apps_tenant_opening_status_idx');
            $table->dropForeign(['workflow_id']);
            $table->dropForeign(['screening_draft_by']);
            $table->dropForeign(['screening_committed_by']);
            $table->dropForeign(['final_decided_by']);
            $table->dropForeign(['medical_updated_by']);
            $table->dropColumn([
                'workflow_id', 'workflow_version', 'ats_status',
                'screening_draft_decision', 'screening_draft_notes', 'screening_draft_criteria',
                'screening_draft_by', 'screening_outcome', 'screening_committed_at', 'screening_committed_by',
                'match_score', 'match_breakdown', 'match_version',
                'final_decision', 'final_decision_reason', 'final_decided_by', 'final_decided_at',
                'medical_status', 'medical_notes', 'medical_document_path', 'medical_updated_by', 'medical_updated_at',
                'candidate_profile_snapshot', 'row_version',
            ]);
        });

        Schema::table('job_openings', function (Blueprint $table): void {
            $table->dropIndex('job_openings_tenant_status_scope_idx');
            $table->dropForeign(['manpower_request_id']);
            $table->dropForeign(['workflow_id']);
            $table->dropForeign(['recruiter_id']);
            $table->dropForeign(['hiring_manager_id']);
            $table->dropColumn([
                'manpower_request_id', 'workflow_id', 'status', 'publication_scope',
                'work_arrangement', 'required_headcount', 'filled_headcount', 'opens_at', 'deadline_at',
                'recruiter_id', 'hiring_manager_id', 'requirements', 'required_skills',
                'min_experience_years', 'required_education', 'required_certifications',
                'publish_salary', 'assessment_required', 'medical_clearance_required',
            ]);
        });

        Schema::dropIfExists('recruitment_workflows');
        Schema::dropIfExists('manpower_requests');
    }
};
