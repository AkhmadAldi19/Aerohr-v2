<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 30);
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('Berjalan'); // Perencanaan | Berjalan | Review | Selesai | Ditunda
            $table->date('start_date')->nullable();
            $table->date('target_end_date')->nullable();
            $table->string('visibility', 20)->default('cross_division'); // cross_division | division | private
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('member_role', 40)->default('Member'); // Project Manager | Member | Viewer
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('department_id')->constrained('projects')->nullOnDelete();
            $table->foreignId('work_request_id')->nullable()->after('project_id')->constrained('work_requests')->nullOnDelete();
            $table->timestamp('last_reminded_at')->nullable()->after('due_date');
            $table->timestamp('escalated_at')->nullable()->after('last_reminded_at');
            $table->foreignId('escalated_to')->nullable()->after('escalated_at')->constrained('users')->nullOnDelete();
            $table->string('escalation_reason', 255)->nullable()->after('escalated_to');
        });

        Schema::table('project_assets', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('department_id')->constrained('projects')->nullOnDelete();
        });

        Schema::table('work_requests', function (Blueprint $table): void {
            $table->string('category', 60)->default('Operasional Umum')->after('title');
            $table->foreignId('approved_by')->nullable()->after('reviewer_id')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('deliverable_path')->nullable()->after('attachment_name');
            $table->string('deliverable_name')->nullable()->after('deliverable_path');
            $table->text('deliverable_note')->nullable()->after('deliverable_name');
        });
    }

    public function down(): void
    {
        Schema::table('work_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['category', 'approved_at', 'deliverable_path', 'deliverable_name', 'deliverable_note']);
        });

        Schema::table('project_assets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('work_request_id');
            $table->dropConstrainedForeignId('escalated_to');
            $table->dropColumn(['last_reminded_at', 'escalated_at', 'escalation_reason']);
        });

        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};
