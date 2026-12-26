<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Authoritative employee employment agreements (normalized, history-preserving)
        Schema::create('employee_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('contract_number', 80);
            $table->string('agreement_type', 40)->default('fixed_term'); // fixed_term, permanent, internship, custom
            $table->string('agreement_label', 120)->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable(); // Null for open-ended / permanent agreements
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained('positions')->nullOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('previous_contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
            $table->string('status', 32)->default('draft'); // draft, under_review, approved, active, superseded, expired, terminated, cancelled
            $table->json('employment_terms')->nullable();
            $table->string('document_path', 255)->nullable(); // Strictly private local disk
            $table->string('document_original_name', 240)->nullable();
            $table->string('document_mime', 100)->nullable();
            $table->unsignedInteger('document_size')->nullable();
            $table->text('internal_notes')->nullable(); // HR/Manager confidential; NEVER exposed in ESS
            $table->text('employee_visible_notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'contract_number'], 'emp_contracts_tenant_number_unique');
            $table->index(['tenant_id', 'user_id', 'status'], 'emp_contracts_tenant_user_status_idx');
            $table->index(['tenant_id', 'status', 'end_date'], 'emp_contracts_tenant_status_end_idx');
            $table->index(['tenant_id', 'agreement_type'], 'emp_contracts_tenant_type_idx');
            $table->index(['tenant_id', 'reviewer_id'], 'emp_contracts_tenant_reviewer_idx');
        });

        // 2. Append-only contract status transition history
        Schema::create('contract_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('employee_contract_id')->constrained('employee_contracts')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'employee_contract_id', 'created_at'], 'contract_hist_tenant_contract_idx');
        });

        // 3. Training & probation lifecycle monitoring periods (independent of contract agreement status, future Phase 7O LMS boundary)
        Schema::create('employee_lifecycle_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employee_contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
            $table->string('period_type', 24)->default('probation'); // training, probation
            $table->string('title', 160);
            $table->date('start_date');
            $table->date('planned_end_date');
            $table->date('review_deadline')->nullable();
            $table->date('completion_date')->nullable();
            $table->foreignId('hr_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 40)->default('planned'); // planned, in_progress, review_required, completed, additional_evaluation_required, closed
            $table->text('evaluation_notes')->nullable(); // Confidential HR/Manager notes
            $table->text('employee_visible_summary')->nullable();
            $table->string('final_decision', 64)->nullable();
            $table->string('lms_source_type', 32)->default('manual'); // manual | phase_7o_lms (future)
            $table->string('lms_external_ref', 120)->nullable();
            $table->json('lms_metadata')->nullable(); // Structured boundary for Phase 7O LMS signals
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'period_type'], 'lifecycle_periods_tenant_user_type_idx');
            $table->index(['tenant_id', 'status', 'planned_end_date'], 'lifecycle_periods_tenant_status_end_idx');
            $table->index(['tenant_id', 'review_deadline'], 'lifecycle_periods_tenant_deadline_idx');
        });

        // 4. Configurable weighted employee evaluations for training, probation, and contract review
        Schema::create('contract_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employee_contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
            $table->foreignId('lifecycle_period_id')->nullable()->constrained('employee_lifecycle_periods')->nullOnDelete();
            $table->string('evaluation_type', 32)->default('contract_review'); // training, probation, contract_review
            $table->string('period_label', 120);
            $table->foreignId('evaluator_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 24)->default('draft'); // draft, finalized
            $table->string('missing_data_policy', 24)->default('exclude_missing'); // exclude_missing, require_all, zero_if_missing
            $table->json('criteria_snapshot'); // [{key,label,weight,score,evidence,source}]
            $table->decimal('total_weight', 5, 2)->default(100.00);
            $table->decimal('weighted_score', 5, 2)->nullable();
            $table->text('confidential_comments')->nullable(); // Strictly hidden from employee self-service
            $table->text('employee_visible_summary')->nullable();
            $table->boolean('is_visible_to_employee')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->json('lms_payload_snapshot')->nullable(); // Future Phase 7O LMS verified result snapshot
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'status'], 'contract_evals_tenant_user_status_idx');
            $table->index(['tenant_id', 'employee_contract_id'], 'contract_evals_tenant_contract_idx');
            $table->index(['tenant_id', 'lifecycle_period_id'], 'contract_evals_tenant_period_idx');
        });

        // 5. Controlled contract renewal and employment transition requests
        Schema::create('contract_renewal_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('employee_contract_id')->constrained('employee_contracts')->cascadeOnDelete();
            $table->foreignId('evaluation_id')->nullable()->constrained('contract_evaluations')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_type', 40)->default('renew'); // renew, transition_permanent, transition_other, confirm_training, continue_evaluation, do_not_renew, defer
            $table->string('proposed_agreement_type', 40)->nullable();
            $table->date('proposed_start_date')->nullable();
            $table->date('proposed_end_date')->nullable();
            $table->unsignedSmallInteger('proposed_duration_months')->nullable();
            $table->json('proposed_terms')->nullable();
            $table->string('status', 32)->default('pending_review'); // pending_review, evaluation_completed, recommended, approved, rejected, cancelled, deferred, superseded
            $table->text('hr_recommendation')->nullable();
            $table->text('decision_reason')->nullable();
            $table->json('evaluation_snapshot')->nullable(); // Immutable snapshot at approval time
            $table->foreignId('resulting_contract_id')->nullable()->constrained('employee_contracts')->nullOnDelete();
            $table->date('follow_up_date')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'contract_renewals_tenant_status_idx');
            $table->index(['tenant_id', 'employee_contract_id', 'status'], 'contract_renewals_tenant_contract_status_idx');
            $table->index(['tenant_id', 'user_id'], 'contract_renewals_tenant_user_idx');
        });

        // 6. Tenant-configurable contract reminder & evaluation criteria settings
        Schema::create('contract_reminder_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('is_enabled')->default(true);
            $table->json('contract_offsets')->nullable(); // e.g. [90, 60, 30, 14, 7, 1, 0]
            $table->json('training_offsets')->nullable(); // e.g. [14, 7, 3, 1, 0]
            $table->json('probation_offsets')->nullable(); // e.g. [30, 14, 7, 1, 0]
            $table->unsignedTinyInteger('catch_up_window_days')->default(7); // Prevents flooding old alerts after missed cron
            $table->json('recipient_roles')->nullable(); // e.g. ["hr_manager", "hr_staff", "manager"]
            $table->boolean('notify_employee')->default(false);
            $table->boolean('email_enabled')->default(false);
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->json('default_evaluation_criteria')->nullable(); // Sum of weights = 100
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 7. Strict multi-process idempotency ledger for contract/training/probation alerts
        Schema::create('contract_reminder_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('dedup_hash', 64)->unique('contract_rem_deliv_dedup_unique');
            $table->string('event_type', 40); // contract_expiry, training_review, probation_review, renewal_followup
            $table->string('subject_type', 40); // employee_contract, employee_lifecycle_period, contract_renewal_request
            $table->unsignedBigInteger('subject_id');
            $table->date('effective_date');
            $table->integer('offset_days');
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('app_notification_id')->nullable()->constrained('app_notifications')->nullOnDelete();
            $table->string('channel', 24)->default('in_app');
            $table->string('status', 24)->default('sent'); // sent, failed_email_fallback_in_app, skipped
            $table->string('triggered_by', 32)->default('scheduler'); // scheduler, manual
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();

            $table->index(['tenant_id', 'event_type', 'effective_date'], 'contract_rem_deliv_tenant_event_idx');
            $table->index(['tenant_id', 'subject_type', 'subject_id'], 'contract_rem_deliv_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_reminder_deliveries');
        Schema::dropIfExists('contract_reminder_settings');
        Schema::dropIfExists('contract_renewal_requests');
        Schema::dropIfExists('contract_evaluations');
        Schema::dropIfExists('employee_lifecycle_periods');
        Schema::dropIfExists('contract_status_histories');
        Schema::dropIfExists('employee_contracts');
    }
};
