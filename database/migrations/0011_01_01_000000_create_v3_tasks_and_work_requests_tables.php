<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Evolve project_tasks into the Unified Shared Task Foundation (used by Daily Tasks, HR Staff Ops & Project Management)
        Schema::table('project_tasks', function (Blueprint $table): void {
            if (! Schema::hasColumn('project_tasks', 'task_kind')) {
                $table->string('task_kind', 24)->default('daily')->after('project_group'); // daily | project | hr_ops
            }
            if (! Schema::hasColumn('project_tasks', 'reviewer_id')) {
                $table->foreignId('reviewer_id')->nullable()->after('assigned_to')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('project_tasks', 'review_status')) {
                $table->string('review_status', 24)->nullable()->after('status'); // Pending Review | Approved | Revision
            }
            if (! Schema::hasColumn('project_tasks', 'review_note')) {
                $table->string('review_note', 255)->nullable()->after('review_status');
            }
            if (! Schema::hasColumn('project_tasks', 'recurrence_rule')) {
                $table->string('recurrence_rule', 24)->default('none')->after('due_date'); // none | daily | weekly | monthly
            }
            if (! Schema::hasColumn('project_tasks', 'visibility')) {
                $table->string('visibility', 24)->default('division')->after('recurrence_rule'); // private | division | involved
            }
            if (! Schema::hasColumn('project_tasks', 'linked_entity_type')) {
                $table->string('linked_entity_type', 40)->nullable()->after('visibility'); // employee | leave_request | payroll_run | department | office_location
            }
            if (! Schema::hasColumn('project_tasks', 'linked_entity_id')) {
                $table->unsignedBigInteger('linked_entity_id')->nullable()->after('linked_entity_type');
            }
            if (! Schema::hasColumn('project_tasks', 'linked_entity_label')) {
                $table->string('linked_entity_label', 160)->nullable()->after('linked_entity_id');
            }
            if (! Schema::hasColumn('project_tasks', 'attachment_path')) {
                $table->string('attachment_path', 255)->nullable()->after('checklist');
            }
            if (! Schema::hasColumn('project_tasks', 'attachment_name')) {
                $table->string('attachment_name', 180)->nullable()->after('attachment_path');
            }
        });

        // Mark existing project_tasks as 'project' kind
        DB::table('project_tasks')->whereNull('task_kind')->orWhere('task_kind', 'daily')->update(['task_kind' => 'project']);

        Schema::create('task_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_task_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->string('details', 255);
            $table->timestamps();
        });

        // 2. Cross-Division Work Requests (Permintaan Lintas Divisi)
        Schema::create('work_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('ticket_code', 32);
            $table->string('title', 180);
            $table->string('purpose', 255);
            $table->text('brief');
            $table->string('expected_output', 180);
            $table->string('priority', 24)->default('Normal'); // Rendah | Normal | Tinggi | Urgent
            $table->date('due_date')->nullable();

            $table->foreignId('requester_department_id')->constrained('departments')->cascadeOnDelete();
            $table->foreignId('target_department_id')->constrained('departments')->cascadeOnDelete();

            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('collaborator_ids')->nullable();

            $table->string('status', 32)->default('Submitted');
            // Submitted | Accepted | In Progress | Need Information | In Review | Revision | Completed | Rejected | Cancelled
            $table->string('status_reason', 255)->nullable();
            $table->string('visibility', 24)->default('involved'); // private | division | involved

            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_name', 180)->nullable();
            $table->foreignId('linked_task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'ticket_code']);
        });

        Schema::create('work_request_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_request_id')->constrained('work_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->string('attachment_path', 255)->nullable();
            $table->string('attachment_name', 180)->nullable();
            $table->timestamps();
        });

        Schema::create('work_request_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_request_id')->constrained('work_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->string('details', 255);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_request_activities');
        Schema::dropIfExists('work_request_comments');
        Schema::dropIfExists('work_requests');
        Schema::dropIfExists('task_activity_logs');

        Schema::table('project_tasks', function (Blueprint $table): void {
            if (Schema::hasColumn('project_tasks', 'reviewer_id')) {
                $table->dropConstrainedForeignId('reviewer_id');
            }
            foreach ([
                'task_kind', 'review_status', 'review_note', 'recurrence_rule', 'visibility',
                'linked_entity_type', 'linked_entity_id', 'linked_entity_label',
                'attachment_path', 'attachment_name',
            ] as $col) {
                if (Schema::hasColumn('project_tasks', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
