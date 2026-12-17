<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Project Management Enhancements on Shared Task Foundation (Milestones & Dependencies)
        Schema::table('project_tasks', function (Blueprint $table): void {
            if (! Schema::hasColumn('project_tasks', 'is_milestone')) {
                $table->boolean('is_milestone')->default(false)->after('task_kind');
            }
            if (! Schema::hasColumn('project_tasks', 'depends_on_task_id')) {
                $table->foreignId('depends_on_task_id')->nullable()->after('is_milestone')->constrained('project_tasks')->nullOnDelete();
            }
        });

        // 2. Factory Operational Work — Stage 1 & 2: Shift Plans & Work Instructions (SOP)
        Schema::create('factory_shift_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
            $table->foreignId('work_shift_id')->nullable()->constrained('work_shifts')->nullOnDelete();
            $table->foreignId('supervisor_id')->constrained('users')->cascadeOnDelete();
            $table->date('plan_date');
            $table->string('line_area', 120);
            $table->json('assigned_operator_ids')->nullable();
            $table->string('sop_title', 180);
            $table->text('work_instructions');
            $table->unsignedInteger('target_output')->default(100);
            $table->string('output_unit', 40)->default('Unit');
            $table->string('status', 24)->default('Aktif'); // Aktif | Selesai
            $table->timestamps();
        });

        // 3. Factory Operational Work — Stage 3 & 4: Operator Production Log, Checklist, Issue + Photo & Mandor Review
        Schema::create('factory_shift_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('factory_shift_plan_id')->constrained('factory_shift_plans')->cascadeOnDelete();
            $table->foreignId('operator_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('actual_output')->default(0);
            $table->json('checklist_items')->nullable(); // Production, Quality, K3 checklist
            $table->string('issue_category', 40)->nullable(); // Mesin | Material | Kualitas | K3 | Lainnya
            $table->text('issue_description')->nullable();
            $table->string('issue_photo_path', 255)->nullable();
            $table->string('issue_photo_name', 180)->nullable();
            $table->string('issue_status', 32)->default('Tidak Ada'); // Tidak Ada | Terbuka | Ditindaklanjuti | Eskalasi | Selesai
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('supervisor_review_note', 255)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // 4. Factory Operational Work — Stage 5: Structured Shift Handover
        Schema::create('factory_shift_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
            $table->foreignId('from_shift_id')->nullable()->constrained('work_shifts')->nullOnDelete();
            $table->foreignId('to_shift_id')->nullable()->constrained('work_shifts')->nullOnDelete();
            $table->date('handover_date');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('completed_summary');
            $table->text('pending_tasks')->nullable();
            $table->text('unresolved_issues')->nullable();
            $table->string('status', 32)->default('Dikirim'); // Dikirim | Diterima Shift Berikutnya
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_shift_handovers');
        Schema::dropIfExists('factory_shift_logs');
        Schema::dropIfExists('factory_shift_plans');

        Schema::table('project_tasks', function (Blueprint $table): void {
            if (Schema::hasColumn('project_tasks', 'depends_on_task_id')) {
                $table->dropConstrainedForeignId('depends_on_task_id');
            }
            if (Schema::hasColumn('project_tasks', 'is_milestone')) {
                $table->dropColumn('is_milestone');
            }
        });
    }
};
