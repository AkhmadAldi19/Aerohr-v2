<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Expand job_applications for full Recruitment Pipeline + Interview + Offer + Onboarding Validation
        Schema::table('job_applications', function (Blueprint $table): void {
            if (! Schema::hasColumn('job_applications', 'interview_at')) {
                $table->timestamp('interview_at')->nullable()->after('stage');
            }
            if (! Schema::hasColumn('job_applications', 'interview_location')) {
                $table->string('interview_location', 160)->nullable()->after('interview_at');
            }
            if (! Schema::hasColumn('job_applications', 'interview_score')) {
                $table->unsignedTinyInteger('interview_score')->nullable()->after('interview_location');
            }
            if (! Schema::hasColumn('job_applications', 'interview_result')) {
                $table->string('interview_result', 32)->nullable()->after('interview_score'); // Belum Dinilai | Lulus | Pertimbangan | Tidak Lulus
            }
            if (! Schema::hasColumn('job_applications', 'interview_notes')) {
                $table->text('interview_notes')->nullable()->after('interview_result');
            }
            if (! Schema::hasColumn('job_applications', 'offer_status')) {
                $table->string('offer_status', 32)->nullable()->after('offering_salary'); // Draft | Dikirim | Diterima Kandidat | Ditolak Kandidat
            }
            if (! Schema::hasColumn('job_applications', 'onboarding_docs_submitted')) {
                $table->boolean('onboarding_docs_submitted')->default(false)->after('offer_status');
            }
            if (! Schema::hasColumn('job_applications', 'onboarding_docs_validated')) {
                $table->boolean('onboarding_docs_validated')->default(false)->after('onboarding_docs_submitted');
            }
            if (! Schema::hasColumn('job_applications', 'onboarding_validated_by')) {
                $table->foreignId('onboarding_validated_by')->nullable()->after('onboarding_docs_validated')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('job_applications', 'onboarding_checklist')) {
                $table->json('onboarding_checklist')->nullable()->after('onboarding_validated_by');
            }
            if (! Schema::hasColumn('job_applications', 'onboarded_user_id')) {
                $table->foreignId('onboarded_user_id')->nullable()->after('onboarding_checklist')->constrained('users')->nullOnDelete();
            }
        });

        // 2. Attendance Corrections (Employee submits correction -> Manager/HR approves -> updates AttendanceLog)
        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('attendance_log_id')->nullable()->constrained('attendance_logs')->nullOnDelete();
            $table->date('correction_date');
            $table->string('requested_clock_in', 5); // HH:MM
            $table->string('requested_clock_out', 5)->nullable(); // HH:MM
            $table->string('reason', 255);
            $table->string('status', 32)->default('Menunggu HR'); // Menunggu Manager | Menunggu HR | Disetujui | Ditolak
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');

        Schema::table('job_applications', function (Blueprint $table): void {
            foreach (['onboarded_user_id', 'onboarding_validated_by'] as $fk) {
                if (Schema::hasColumn('job_applications', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach ([
                'interview_at', 'interview_location', 'interview_score', 'interview_result',
                'interview_notes', 'offer_status', 'onboarding_docs_submitted',
                'onboarding_docs_validated', 'onboarding_checklist',
            ] as $col) {
                if (Schema::hasColumn('job_applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
