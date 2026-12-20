<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('domain', 40);
            $table->string('template_version', 20)->default('v1.0');
            $table->string('original_filename', 180);
            $table->string('storage_path', 255)->nullable();
            $table->string('file_checksum', 64);
            $table->string('file_format', 10)->default('csv');
            $table->string('conflict_policy', 30)->default('skip_existing');
            $table->string('execution_mode', 20)->default('atomic');
            $table->string('blank_policy', 20)->default('ignore');
            $table->string('status', 30)->default('uploaded');
            $table->unsignedInteger('validation_version')->default(1);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('warning_rows')->default(0);
            $table->unsignedInteger('created_rows')->default(0);
            $table->unsignedInteger('updated_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->string('correlation_id', 64)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('preview_summary')->nullable();
            $table->json('reconciliation_summary')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'domain', 'status'], 'import_batches_tenant_domain_status_idx');
            $table->index(['tenant_id', 'created_at'], 'import_batches_tenant_created_idx');
        });

        Schema::create('import_row_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('status', 25);
            $table->string('action', 20)->default('create');
            $table->string('target_type', 60)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('record_key', 120)->nullable();
            $table->json('normalized_data')->nullable();
            $table->json('messages')->nullable();
            $table->json('changed_fields')->nullable();
            $table->timestamps();

            $table->index(['import_batch_id', 'status'], 'import_rows_batch_status_idx');
            $table->index(['tenant_id', 'target_type', 'target_id'], 'import_rows_tenant_target_idx');
        });

        Schema::create('export_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('domain', 40);
            $table->string('format', 10)->default('csv');
            $table->string('status', 20)->default('completed');
            $table->json('filters')->nullable();
            $table->json('selected_columns')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->string('storage_path', 255)->nullable();
            $table->string('original_filename', 180);
            $table->string('file_checksum', 64)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'created_at'], 'export_requests_tenant_user_idx');
            $table->index(['expires_at'], 'export_requests_expires_idx');
        });

        Schema::create('user_security_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_id_hash', 64)->unique();
            $table->string('device_summary', 160)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at'], 'user_sec_sessions_user_revoked_idx');
        });

        Schema::create('data_retention_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('data_class', 50);
            $table->string('classification', 25)->default('internal');
            $table->unsignedInteger('retention_days')->default(365);
            $table->boolean('legal_hold')->default(false);
            $table->boolean('auto_purge_enabled')->default(false);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'data_class'], 'retention_tenant_class_unique');
        });

        Schema::create('privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_type', 30);
            $table->string('status', 25)->default('submitted');
            $table->text('reason')->nullable();
            $table->text('reviewer_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'privacy_requests_tenant_status_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            }
            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            }
            if (! Schema::hasColumn('users', 'two_factor_required')) {
                $table->boolean('two_factor_required')->default(false)->after('two_factor_confirmed_at');
            }
            if (! Schema::hasColumn('users', 'password_changed_at')) {
                $table->timestamp('password_changed_at')->nullable()->after('two_factor_required');
            }
        });

        Schema::table('integration_configs', function (Blueprint $table): void {
            if (! Schema::hasColumn('integration_configs', 'key_identifier')) {
                $table->string('key_identifier', 32)->nullable()->after('api_key');
            }
            if (! Schema::hasColumn('integration_configs', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('key_identifier');
            }
            if (! Schema::hasColumn('integration_configs', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('expires_at');
            }
            if (! Schema::hasColumn('integration_configs', 'rotated_at')) {
                $table->timestamp('rotated_at')->nullable()->after('revoked_at');
            }
            if (! Schema::hasColumn('integration_configs', 'last_used_at')) {
                $table->timestamp('last_used_at')->nullable()->after('rotated_at');
            }
        });

        Schema::table('employee_documents', function (Blueprint $table): void {
            if (! Schema::hasColumn('employee_documents', 'storage_checksum')) {
                $table->string('storage_checksum', 64)->nullable()->after('file_path');
            }
            if (! Schema::hasColumn('employee_documents', 'mime_type')) {
                $table->string('mime_type', 100)->nullable()->after('storage_checksum');
            }
            if (! Schema::hasColumn('employee_documents', 'file_size')) {
                $table->unsignedBigInteger('file_size')->default(0)->after('mime_type');
            }
            if (! Schema::hasColumn('employee_documents', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('file_size');
            }
            if (! Schema::hasColumn('employee_documents', 'classification')) {
                $table->string('classification', 30)->default('confidential')->after('version');
            }
            if (! Schema::hasColumn('employee_documents', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('classification');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('data_retention_policies');
        Schema::dropIfExists('user_security_sessions');
        Schema::dropIfExists('export_requests');
        Schema::dropIfExists('import_row_results');
        Schema::dropIfExists('import_batches');
    }
};
