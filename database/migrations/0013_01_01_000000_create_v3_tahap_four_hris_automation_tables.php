<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Employee Lifecycle columns on users
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'contract_type')) {
                $table->string('contract_type', 32)->default('PKWTT')->after('employment_status'); // PKWT | PKWTT | Magang | Kontrak
            }
            if (! Schema::hasColumn('users', 'contract_end_date')) {
                $table->date('contract_end_date')->nullable()->after('contract_type');
            }
            if (! Schema::hasColumn('users', 'onboarding_stage')) {
                $table->string('onboarding_stage', 32)->default('Aktif')->after('contract_end_date'); // Pre-Boarding | Probation | Aktif | Offboarding
            }
        });

        // 2. Document Management (with sensitivity privacy flag & expiry tracking)
        Schema::create('employee_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('category', 40)->default('Kontrak'); // Kontrak | KTP/NPWP | Surat Resmi | Sertifikat | Paklaring | Lainnya
            $table->string('file_path', 255);
            $table->string('original_name', 200);
            $table->date('expires_at')->nullable();
            $table->boolean('is_sensitive')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // 3. Leave Policy & Holiday Calendar
        Schema::create('leave_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('annual_quota')->default(12);
            $table->string('accrual_type', 24)->default('Tahunan'); // Tahunan | Bulanan
            $table->boolean('requires_attachment')->default(false);
            $table->string('approval_flow', 60)->default('Manager L1 -> HR Final');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('holiday_date');
            $table->boolean('is_national')->default(true);
            $table->timestamps();
        });

        // 4. Learning & Certification
        Schema::create('employee_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('provider', 120)->nullable();
            $table->string('category', 40)->default('Teknis'); // Teknis | K3 | Kepemimpinan | Sertifikasi Profesi
            $table->string('credential_code', 80)->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        // 5. Factory Safety & Near-Miss Incident Tracking
        Schema::create('factory_safety_incidents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('incident_type', 40)->default('Near Miss'); // Near Miss | Kecelakaan Ringan | Bahaya K3 | Kerusakan APD
            $table->string('severity', 24)->default('Sedang'); // Rendah | Sedang | Tinggi | Kritis
            $table->string('location_detail', 140);
            $table->text('description');
            $table->string('immediate_action', 255)->nullable();
            $table->string('status', 32)->default('Dilaporkan'); // Dilaporkan | Investigasi | Tindak Lanjut | Ditutup
            $table->string('follow_up_note', 255)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // 6. Employee Feedback & Pulse Check
        Schema::create('employee_feedbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 40)->default('Pulse Check'); // Pulse Check | Saran | Keluhan | Apresiasi
            $table->unsignedTinyInteger('mood_score')->default(4); // 1-5
            $table->text('message');
            $table->boolean('is_anonymous')->default(false);
            $table->string('hr_response', 255)->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 7. Integration & Automation Hub
        Schema::create('integration_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 50); // fingerprint_machine | bank_transfer | email_smtp | calendar_ics | webhook_automation
            $table->string('label', 120);
            $table->string('endpoint_url', 255)->nullable();
            $table->string('api_key', 120)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_configs');
        Schema::dropIfExists('employee_feedbacks');
        Schema::dropIfExists('factory_safety_incidents');
        Schema::dropIfExists('employee_certifications');
        Schema::dropIfExists('company_holidays');
        Schema::dropIfExists('leave_policies');
        Schema::dropIfExists('employee_documents');

        Schema::table('users', function (Blueprint $table): void {
            foreach (['onboarding_stage', 'contract_end_date', 'contract_type'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
