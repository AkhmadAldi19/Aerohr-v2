<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 32)->default('hr'); // hr | approval | payroll | project | system
            $table->string('title', 160);
            $table->text('message');
            $table->string('action_url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });

        Schema::create('office_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters')->default(150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80);
            $table->string('target_label', 180)->nullable();
            $table->text('details')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('category', 32)->default('Agenda'); // Agenda | Libur | Meeting | Shift | Training
            $table->date('event_date');
            $table->time('start_time')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'event_date']);
        });

        Schema::table('attendance_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendance_logs', 'office_location_id')) {
                $table->foreignId('office_location_id')->nullable()->after('work_shift_id')->constrained('office_locations')->nullOnDelete();
            }
            if (! Schema::hasColumn('attendance_logs', 'selfie_path')) {
                $table->string('selfie_path', 255)->nullable()->after('lng');
            }
            if (! Schema::hasColumn('attendance_logs', 'distance_meters')) {
                $table->unsignedInteger('distance_meters')->nullable()->after('selfie_path');
            }
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('leave_requests', 'attachment_path')) {
                $table->string('attachment_path', 255)->nullable()->after('reason');
            }
        });

        Schema::table('claim_requests', function (Blueprint $table): void {
            if (! Schema::hasColumn('claim_requests', 'receipt_path')) {
                $table->string('receipt_path', 255)->nullable()->after('description');
            }
        });

        Schema::table('job_applications', function (Blueprint $table): void {
            if (! Schema::hasColumn('job_applications', 'cv_path')) {
                $table->string('cv_path', 255)->nullable()->after('cover_note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table): void {
            if (Schema::hasColumn('job_applications', 'cv_path')) {
                $table->dropColumn('cv_path');
            }
        });
        Schema::table('claim_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('claim_requests', 'receipt_path')) {
                $table->dropColumn('receipt_path');
            }
        });
        Schema::table('leave_requests', function (Blueprint $table): void {
            if (Schema::hasColumn('leave_requests', 'attachment_path')) {
                $table->dropColumn('attachment_path');
            }
        });
        Schema::table('attendance_logs', function (Blueprint $table): void {
            if (Schema::hasColumn('attendance_logs', 'distance_meters')) {
                $table->dropColumn('distance_meters');
            }
            if (Schema::hasColumn('attendance_logs', 'selfie_path')) {
                $table->dropColumn('selfie_path');
            }
            if (Schema::hasColumn('attendance_logs', 'office_location_id')) {
                $table->dropConstrainedForeignId('office_location_id');
            }
        });

        Schema::dropIfExists('calendar_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('office_locations');
        Schema::dropIfExists('app_notifications');
    }
};
