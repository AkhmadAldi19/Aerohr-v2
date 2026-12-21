<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 7H Additive Schema: Employee Digital Identity Cards, Attendance Devices,
     * Attendance Method Policies, Pending Two-Step Verifications, Official Photo & Smart Attendance columns.
     * Rehearsed on isolated databases only during Phase 7H — NEVER auto-applied to active DB without authorization.
     */
    public function up(): void
    {
        if (! Schema::hasTable('employee_identity_cards')) {
            Schema::create('employee_identity_cards', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('card_number', 64)->unique();
                $table->string('qr_token_hash', 128)->unique();
                $table->string('qr_token_prefix', 16)->index();
                $table->string('status', 24)->default('active'); // active, expired, revoked, replaced, pending
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('revocation_reason', 255)->nullable();
                $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('replaced_by_card_id')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'status'], 'p7h_cards_tenant_user_status_idx');
            });
        }

        if (! Schema::hasTable('attendance_devices')) {
            Schema::create('attendance_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
                $table->string('device_code', 64)->unique();
                $table->string('name', 120);
                $table->string('location_name', 120)->nullable();
                $table->string('secret_hash', 128);
                $table->string('secret_prefix', 16);
                $table->json('allowed_methods')->nullable();
                $table->json('allowed_actions')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('enrolled_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('rotated_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'is_active'], 'p7h_devices_tenant_active_idx');
            });
        }

        if (! Schema::hasTable('attendance_method_policies')) {
            Schema::create('attendance_method_policies', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('scope_type', 24)->default('company'); // company, department, location, shift, employee
                $table->unsignedBigInteger('scope_id')->nullable();
                $table->string('scope_value', 120)->nullable();
                $table->json('enabled_methods')->nullable();
                $table->string('required_method', 48)->nullable();
                $table->unsignedInteger('geofence_radius_m')->default(150);
                $table->unsignedInteger('max_gps_accuracy_m')->default(100);
                $table->unsignedSmallInteger('verification_timeout_min')->default(5);
                $table->unsignedSmallInteger('grace_period_min')->default(15);
                $table->string('effective_timestamp_policy', 24)->default('scan_time'); // scan_time, completion_time
                $table->boolean('allow_fallback')->default(false);
                $table->string('fallback_method', 48)->nullable();
                $table->json('public_qr_disclosure')->nullable();
                $table->json('id_card_branding')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'scope_type', 'scope_id'], 'p7h_policy_tenant_scope_idx');
            });
        }

        if (! Schema::hasTable('pending_attendance_verifications')) {
            Schema::create('pending_attendance_verifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('employee_identity_card_id')->nullable()->constrained('employee_identity_cards')->nullOnDelete();
                $table->foreignId('attendance_device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
                $table->string('token_hash', 128)->unique();
                $table->string('action', 24)->default('check_in'); // check_in, check_out
                $table->string('method', 48)->default('two_step_qr_selfie_gps');
                $table->string('status', 24)->default('pending'); // pending, completed, expired, rejected, cancelled, manual_review
                $table->timestamp('scanned_at');
                $table->timestamp('expires_at');
                $table->timestamp('completed_at')->nullable();
                $table->json('policy_snapshot')->nullable();
                $table->string('selfie_path', 255)->nullable();
                $table->decimal('gps_lat', 10, 7)->nullable();
                $table->decimal('gps_lng', 10, 7)->nullable();
                $table->unsignedInteger('gps_accuracy_m')->nullable();
                $table->unsignedInteger('distance_m')->nullable();
                $table->string('validation_outcome', 64)->nullable();
                $table->string('rejection_reason', 255)->nullable();
                $table->foreignId('attendance_log_id')->nullable()->constrained('attendance_logs')->nullOnDelete();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'status', 'expires_at'], 'p7h_pending_user_status_exp_idx');
                $table->index(['tenant_id', 'status', 'scanned_at'], 'p7h_pending_tenant_status_scan_idx');
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'official_photo_path')) {
                    $table->string('official_photo_path', 255)->nullable();
                }
                if (! Schema::hasColumn('users', 'official_photo_thumb_path')) {
                    $table->string('official_photo_thumb_path', 255)->nullable();
                }
                if (! Schema::hasColumn('users', 'official_photo_status')) {
                    $table->string('official_photo_status', 24)->default('approved');
                }
                if (! Schema::hasColumn('users', 'official_photo_updated_at')) {
                    $table->timestamp('official_photo_updated_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('attendance_logs', 'attendance_method')) {
                    $table->string('attendance_method', 48)->default('personal_selfie');
                }
                if (! Schema::hasColumn('attendance_logs', 'attendance_device_id')) {
                    $table->unsignedBigInteger('attendance_device_id')->nullable();
                }
                if (! Schema::hasColumn('attendance_logs', 'scanned_at')) {
                    $table->timestamp('scanned_at')->nullable();
                }
                if (! Schema::hasColumn('attendance_logs', 'verification_completed_at')) {
                    $table->timestamp('verification_completed_at')->nullable();
                }
                if (! Schema::hasColumn('attendance_logs', 'verification_status')) {
                    $table->string('verification_status', 32)->default('verified');
                }
                if (! Schema::hasColumn('attendance_logs', 'gps_accuracy_m')) {
                    $table->unsignedInteger('gps_accuracy_m')->nullable();
                }
                if (! Schema::hasColumn('attendance_logs', 'pending_verification_id')) {
                    $table->unsignedBigInteger('pending_verification_id')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table): void {
                foreach (['attendance_method', 'attendance_device_id', 'scanned_at', 'verification_completed_at', 'verification_status', 'gps_accuracy_m', 'pending_verification_id'] as $col) {
                    if (Schema::hasColumn('attendance_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                foreach (['official_photo_path', 'official_photo_thumb_path', 'official_photo_status', 'official_photo_updated_at'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('pending_attendance_verifications');
        Schema::dropIfExists('attendance_method_policies');
        Schema::dropIfExists('attendance_devices');
        Schema::dropIfExists('employee_identity_cards');
    }
};
