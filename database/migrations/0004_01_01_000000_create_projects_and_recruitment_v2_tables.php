<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180);
            $table->string('project_group', 80)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 32)->default('Belum Mulai'); // Belum Mulai | Dikerjakan | Review | Selesai
            $table->string('priority', 24)->default('Normal'); // Normal | Tinggi | Urgent
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->json('checklist')->nullable();
            $table->timestamps();
        });

        Schema::create('job_openings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('location', 120)->default('Jakarta / Hybrid');
            $table->string('employment_type', 32)->default('Full-time');
            $table->string('salary_range', 80)->nullable();
            $table->text('description');
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained('job_openings')->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('ai_score')->default(85);
            $table->string('stage', 32)->default('Screening'); // Screening | Interview | Offering | Diterima | Ditolak
            $table->text('cover_note')->nullable();
            $table->unsignedBigInteger('offering_salary')->nullable();
            $table->string('hr_note', 255)->nullable();
            $table->timestamps();

            $table->unique(['job_opening_id', 'applicant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_openings');
        Schema::dropIfExists('project_tasks');
    }
};
