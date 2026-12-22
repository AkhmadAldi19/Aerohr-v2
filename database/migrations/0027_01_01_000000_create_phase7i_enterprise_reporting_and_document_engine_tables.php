<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_document_settings')) {
            Schema::create('company_document_settings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('legal_name', 160)->nullable();
                $table->string('company_code', 24)->default('AERO');
                $table->string('logo_path', 255)->nullable();
                $table->text('address')->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('email', 120)->nullable();
                $table->string('website', 160)->nullable();
                $table->string('registration_number', 80)->nullable();
                $table->string('letterhead_style', 40)->default('corporate_formal');
                $table->string('primary_color', 16)->default('#0B132B');
                $table->string('secondary_color', 16)->default('#0066FF');
                $table->string('footer_text', 180)->default('Dokumen resmi dihasilkan melalui AEROHR Enterprise HRIS');
                $table->string('default_preset', 40)->default('corporate_formal');
                $table->string('default_paper_size', 16)->default('A4');
                $table->string('default_orientation', 16)->default('portrait');
                $table->string('default_language', 8)->default('id');
                $table->string('date_format', 24)->default('d M Y');
                $table->string('currency_code', 8)->default('IDR');
                $table->boolean('show_page_numbers')->default(true);
                $table->boolean('enable_watermark')->default(true);
                $table->string('default_classification', 24)->default('internal');
                $table->boolean('show_signature_block')->default(true);
                $table->boolean('allow_owner_self_approval')->default(false);
                $table->string('number_format', 120)->default('{SEQ}/{TYPE}/{COMPANY_CODE}/{ROMAN_MONTH}/{YEAR}');
                $table->string('number_reset_policy', 20)->default('annual'); // never, annual, monthly
                $table->unsignedTinyInteger('sequence_padding')->default(4);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique('tenant_id', 'cds_tenant_unique');
            });
        }

        if (! Schema::hasTable('document_number_sequences')) {
            Schema::create('document_number_sequences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('document_type', 60);
                $table->string('period_key', 20); // ALL, YYYY, YYYY-MM
                $table->string('scope_key', 40)->default('GLOBAL');
                $table->unsignedBigInteger('last_sequence')->default(0);
                $table->timestamps();

                $table->unique(['tenant_id', 'document_type', 'period_key', 'scope_key'], 'dns_atomic_unique');
            });
        }

        if (! Schema::hasTable('document_signatories')) {
            Schema::create('document_signatories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('document_type', 60)->default('*');
                $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
                $table->foreignId('office_location_id')->nullable()->constrained('office_locations')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('role_slug', 60)->nullable();
                $table->string('signatory_role', 32)->default('approved_by'); // prepared_by, reviewed_by, approved_by, authorized_signatory
                $table->string('display_title', 120)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(1);
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['tenant_id', 'document_type', 'is_active'], 'dsig_tenant_type_idx');
            });
        }

        if (! Schema::hasTable('official_documents')) {
            Schema::create('official_documents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('document_type', 60);
                $table->string('category', 40)->default('hr_letter'); // hr_letter, offering_letter, report_snapshot, employee_biodata, id_card_batch
                $table->string('document_number', 120)->nullable();
                $table->unsignedSmallInteger('version')->default(1);
                $table->foreignId('parent_document_id')->nullable()->constrained('official_documents')->nullOnDelete();
                $table->string('title', 180);
                $table->string('subject', 200)->nullable();
                $table->string('classification', 24)->default('internal'); // public, internal, confidential, restricted
                $table->string('status', 24)->default('draft'); // draft, pending_approval, approved, issued, rejected, voided, superseded
                $table->string('template_preset', 40)->default('corporate_formal');
                $table->string('paper_size', 16)->default('A4');
                $table->string('orientation', 16)->default('portrait');
                $table->string('related_type', 80)->nullable();
                $table->unsignedBigInteger('related_id')->nullable();
                $table->foreignId('employee_id')->nullable()->constrained('users')->nullOnDelete();
                $table->json('branding_snapshot')->nullable();
                $table->json('content_snapshot')->nullable();
                $table->json('signatory_snapshot')->nullable();
                $table->string('watermark_override', 32)->nullable();
                $table->string('pdf_path', 255)->nullable();
                $table->string('pdf_sha256', 64)->nullable();
                $table->string('verification_token_hash', 64)->nullable();
                $table->string('verification_token_prefix', 18)->nullable();
                $table->timestamp('verification_revoked_at')->nullable();
                $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->string('void_reason', 255)->nullable();
                $table->timestamp('retention_until')->nullable();
                $table->boolean('legal_hold')->default(false);
                $table->timestamps();

                $table->unique(['tenant_id', 'document_number'], 'odoc_tenant_number_unique');
                $table->unique('verification_token_hash', 'odoc_token_hash_unique');
                $table->index(['tenant_id', 'document_type', 'status'], 'odoc_tenant_type_status_idx');
                $table->index(['tenant_id', 'employee_id', 'created_at'], 'odoc_tenant_emp_idx');
                $table->index(['tenant_id', 'related_type', 'related_id'], 'odoc_tenant_related_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('official_documents');
        Schema::dropIfExists('document_signatories');
        Schema::dropIfExists('document_number_sequences');
        Schema::dropIfExists('company_document_settings');
    }
};
