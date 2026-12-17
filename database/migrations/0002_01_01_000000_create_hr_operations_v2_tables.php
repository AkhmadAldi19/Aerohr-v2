<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'work_shift_id')) {
                $table->foreignId('work_shift_id')->nullable()->after('department_id')->constrained('work_shifts')->nullOnDelete();
            }
        });

        Schema::create('attendance_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_shift_id')->nullable()->constrained('work_shifts')->nullOnDelete();
            $table->date('attendance_date');
            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->string('mood', 24)->nullable();
            $table->string('status', 32)->default('Hadir'); // Hadir | Terlambat | Izin
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'attendance_date']);
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->string('type', 40); // Cuti Tahunan | Sakit | Izin Khusus
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days_count')->default(1);
            $table->text('reason');
            $table->string('status', 40)->default('Menunggu Manager'); // Menunggu Manager | Menunggu HR | Disetujui | Ditolak
            $table->unsignedBigInteger('l1_reviewed_by')->nullable();
            $table->timestamp('l1_reviewed_at')->nullable();
            $table->string('l1_note', 255)->nullable();
            $table->unsignedBigInteger('final_reviewed_by')->nullable();
            $table->timestamp('final_reviewed_at')->nullable();
            $table->string('final_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('overtime_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->date('overtime_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('hours', 4, 1)->default(1.0);
            $table->text('reason');
            $table->string('status', 40)->default('Menunggu Manager'); // Menunggu Manager | Menunggu HR | Disetujui | Ditolak
            $table->unsignedBigInteger('l1_reviewed_by')->nullable();
            $table->timestamp('l1_reviewed_at')->nullable();
            $table->unsignedBigInteger('final_reviewed_by')->nullable();
            $table->timestamp('final_reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('claim_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->string('category', 50); // Transportasi | Makan Dinas | Kesehatan | Operasional
            $table->unsignedBigInteger('amount');
            $table->date('claim_date');
            $table->text('description');
            $table->string('status', 40)->default('Menunggu Manager'); // Menunggu Manager | Menunggu Finance | Disetujui | Dibayar | Ditolak
            $table->unsignedBigInteger('l1_reviewed_by')->nullable();
            $table->timestamp('l1_reviewed_at')->nullable();
            $table->unsignedBigInteger('final_reviewed_by')->nullable();
            $table->timestamp('final_reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('career_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 40); // Promosi | Mutasi | Penghargaan | Catatan HR
            $table->string('title', 160);
            $table->date('effective_date');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('career_logs');
        Schema::dropIfExists('claim_requests');
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('attendance_logs');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'work_shift_id')) {
                $table->dropConstrainedForeignId('work_shift_id');
            }
        });

        Schema::dropIfExists('work_shifts');
    }
};
