<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_media', function (Blueprint $table): void {
            $table->id();
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 255)->unique();
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('sha256', 64)->index();
            $table->string('alt_text', 255);
            $table->string('caption', 255)->nullable();
            $table->boolean('is_approved_public')->default(false)->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('site_name', 120)->default('AEROHR');
            $table->string('tagline', 200)->default('HRIS untuk bisnis Indonesia');
            $table->text('description')->nullable();
            $table->string('default_seo_title', 160)->default('AEROHR — Platform HRIS Enterprise Multi-Tenant');
            $table->string('default_seo_description', 320)->nullable();
            $table->string('robots_directive', 80)->default('index, follow');
            $table->foreignId('logo_media_id')->nullable()->constrained('website_media')->nullOnDelete();
            $table->foreignId('favicon_media_id')->nullable()->constrained('website_media')->nullOnDelete();
            $table->foreignId('og_image_media_id')->nullable()->constrained('website_media')->nullOnDelete();
            $table->string('contact_email', 160)->nullable();
            $table->string('contact_phone', 60)->nullable();
            $table->string('contact_address', 255)->nullable();
            $table->json('social_links')->nullable();
            $table->json('nav_items')->nullable();
            $table->json('footer_columns')->nullable();
            $table->string('footer_copyright', 160)->default('© 2026 AEROHR');
            $table->string('privacy_url', 255)->nullable();
            $table->string('terms_url', 255)->nullable();
            $table->json('pricing_display_config')->nullable();
            $table->json('career_portal_config')->nullable();
            $table->boolean('is_public_lead_collection_enabled')->default(false);
            $table->boolean('privacy_policy_approved')->default(false);
            $table->boolean('public_pricing_approved')->default(false);
            $table->string('status', 32)->default('published');
            $table->json('draft_payload')->nullable();
            $table->json('published_payload')->nullable();
            $table->json('previous_published_payload')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_sections', function (Blueprint $table): void {
            $table->id();
            $table->string('section_key', 64)->unique();
            $table->string('section_type', 64)->index();
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->boolean('is_visible')->default(true)->index();
            $table->string('status', 32)->default('draft')->index(); // draft, published, archived
            $table->json('draft_payload');
            $table->json('published_payload')->nullable();
            $table->json('previous_published_payload')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 32)->default('blog')->index(); // blog, documentation, guide
            $table->string('category', 80)->index();
            $table->string('title', 200);
            $table->string('slug', 160)->unique();
            $table->string('excerpt', 400);
            $table->longText('body');
            $table->foreignId('cover_media_id')->nullable()->constrained('website_media')->nullOnDelete();
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('status', 32)->default('draft')->index(); // draft, published, archived
            $table->json('draft_payload')->nullable();
            $table->json('published_payload')->nullable();
            $table->json('previous_published_payload')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_faqs', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 80)->default('Umum')->index();
            $table->string('question', 255);
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->string('status', 32)->default('draft')->index(); // draft, published, archived
            $table->boolean('is_visible')->default(true)->index();
            $table->json('draft_payload')->nullable();
            $table->json('published_payload')->nullable();
            $table->json('previous_published_payload')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_leads', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_code', 40)->unique();
            $table->string('contact_name', 120);
            $table->string('company_name', 160);
            $table->string('business_email', 160)->index();
            $table->string('phone', 40)->nullable();
            $table->string('industry', 80)->default('Perkantoran')->index();
            $table->unsignedInteger('employee_count')->default(50);
            $table->string('package_interest', 80)->default('Belum menentukan')->index();
            $table->text('message')->nullable();
            $table->boolean('privacy_acknowledged')->default(false);
            $table->string('status', 32)->default('new')->index(); // new, contacted, demo_scheduled, follow_up, converted, closed
            $table->text('internal_notes')->nullable();
            $table->string('dedup_hash', 64)->index();
            $table->unsignedBigInteger('dedup_bucket')->default(0);
            $table->string('source_page', 160)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_status_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'website_leads_status_created_idx');
        });

        // Atomic rolling 30-minute deduplication reservation table (eliminates fixed-bucket boundary gaps)
        Schema::create('website_lead_dedup_locks', function (Blueprint $table): void {
            $table->string('dedup_hash', 64)->primary();
            $table->timestamp('expires_at')->index();
            $table->foreignId('lead_id')->nullable()->constrained('website_leads')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('website_publish_audits', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 40)->index();
            $table->unsignedBigInteger('entity_id')->index();
            $table->string('action', 40)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('summary', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_publish_audits');
        Schema::dropIfExists('website_lead_dedup_locks');
        Schema::dropIfExists('website_leads');
        Schema::dropIfExists('website_faqs');
        Schema::dropIfExists('website_articles');
        Schema::dropIfExists('website_sections');
        Schema::dropIfExists('website_settings');
        Schema::dropIfExists('website_media');
    }
};
