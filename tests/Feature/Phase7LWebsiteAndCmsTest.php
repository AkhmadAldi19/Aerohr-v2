<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobOpening;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteArticle;
use App\Models\WebsiteFaq;
use App\Models\WebsiteLead;
use App\Models\WebsiteMedia;
use App\Models\WebsitePublishAudit;
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use App\Services\WebsiteContentService;
use App\Services\WebsiteUrlValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase7LWebsiteAndCmsTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Superadmin Platform',
            'email' => 'superadmin-7l-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'superadmin',
            'role' => 'superadmin',
            'tenant_id' => null,
            'is_active' => true,
        ]);
    }

    private function createTenantAndUser(string $role = 'owner', bool $active = true): array
    {
        $tenant = Tenant::create([
            'name' => 'PT Uji Phase 7L ' . uniqid(),
            'slug' => 'pt-uji-7l-' . uniqid(),
            'email' => 'tenant-' . uniqid() . '@aerohr.test',
            'is_active' => $active,
        ]);

        $user = User::create([
            'name' => 'User ' . $role,
            'email' => $role . '-' . uniqid() . '@tenant.test',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'company',
            'role' => $role,
            'tenant_id' => $tenant->id,
            'is_active' => true,
        ]);

        return [$tenant, $user];
    }

    public function test_public_landing_page_renders_prototype_v2_sections_without_external_cdn_or_placeholder_links(): void
    {
        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('Kelola tim lebih mudah.');
        $res->assertSee('Bertumbuh lebih jauh.');
        $res->assertSee('PRODUCT SHOWCASE');
        $res->assertSee('SOLUSI INDUSTRI');
        $res->assertSee('PORTAL KARIR AEROHR');
        $res->assertSee('PAKET &amp; SIMULASI HARGA', false);
        $res->assertSee('RESOURCE CENTER');
        $res->assertSee('Masuk');
        $res->assertSee('Request Demo');
        $res->assertDontSee('fonts.googleapis.com');
        $res->assertDontSee('href="#"', false);
    }

    public function test_url_validator_rejects_unsafe_schemes_and_obfuscated_destinations(): void
    {
        $this->assertTrue(WebsiteUrlValidator::isSafe('/careers'));
        $this->assertTrue(WebsiteUrlValidator::isSafe('#features'));
        $this->assertTrue(WebsiteUrlValidator::isSafe('https://aerohr.example.com/docs'));

        $this->assertFalse(WebsiteUrlValidator::isSafe('#'));
        $this->assertFalse(WebsiteUrlValidator::isSafe(''));
        $this->assertFalse(WebsiteUrlValidator::isSafe('javascript:alert(1)'));
        $this->assertFalse(WebsiteUrlValidator::isSafe("java\nscript:alert(1)"));
        $this->assertFalse(WebsiteUrlValidator::isSafe('data:text/html,<script>alert(1)</script>'));
        $this->assertFalse(WebsiteUrlValidator::isSafe('vbscript:msgbox(1)'));
        $this->assertFalse(WebsiteUrlValidator::isSafe('//evil.example.com/phish'));
        $this->assertFalse(WebsiteUrlValidator::isSafe('/\\evil.example.com'));
    }

    public function test_superadmin_website_routes_are_strictly_protected_against_anonymous_and_tenant_roles(): void
    {
        $this->get('/superadmin/website')->assertRedirect('/login');
        $this->get('/superadmin/website/preview')->assertRedirect('/login');
        $this->get('/superadmin/website/leads')->assertRedirect('/login');

        [, $owner] = $this->createTenantAndUser('owner');
        [, $hr] = $this->createTenantAndUser('hr_manager');

        foreach ([$owner, $hr] as $tenantUser) {
            $this->actingAs($tenantUser)->get('/superadmin/website')->assertForbidden();
            $this->actingAs($tenantUser)->get('/superadmin/website/sections')->assertForbidden();
            $this->actingAs($tenantUser)->get('/superadmin/website/preview')->assertForbidden();
            $this->actingAs($tenantUser)->get('/superadmin/website/leads')->assertForbidden();
            $this->actingAs($tenantUser)->get('/superadmin/website/settings')->assertForbidden();
        }

        $superadmin = $this->createSuperadmin();
        $this->actingAs($superadmin)->get('/superadmin/website')->assertOk()->assertSee('Website Management Engine');
        $this->actingAs($superadmin)->get('/superadmin/website/sections')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/website/articles')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/website/faqs')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/website/media')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/website/leads')->assertOk();
        $this->actingAs($superadmin)->get('/superadmin/website/settings')->assertOk();
    }

    public function test_section_draft_isolation_authenticated_preview_explicit_publish_and_restore_lifecycle(): void
    {
        $superadmin = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($superadmin->id);

        $hero = WebsiteSection::where('section_key', 'hero')->firstOrFail();

        // 1. Save draft — MUST NOT alter public '/'
        $this->actingAs($superadmin)->patch(route('superadmin.website.sections.draft', $hero), [
            'sort_order' => 1,
            'is_visible' => '1',
            'eyebrow' => 'HRIS Draft Preview Only',
            'headline_line_1' => 'Headline Draft Rahasia',
            'headline_line_2' => 'Belum Dipublikasikan',
            'subtitle' => 'Subjudul draft internal.',
            'primary_cta_label' => 'Jadwalkan Demo',
            'secondary_cta_label' => 'Lihat Demo Interaktif',
            'secondary_cta_url' => '#product',
            'demo_note' => 'Ilustrasi sintetis',
        ])->assertRedirect();

        $this->get('/')->assertOk()
            ->assertSee('Kelola tim lebih mudah.')
            ->assertDontSee('Headline Draft Rahasia');

        // 2. Superadmin authenticated preview DOES show draft
        $this->actingAs($superadmin)->get(route('superadmin.website.preview'))
            ->assertOk()
            ->assertSee('MODE PRATINJAU DRAFT')
            ->assertSee('Headline Draft Rahasia');

        // 3. Explicit publish updates public '/' and logs audit trail
        $this->actingAs($superadmin)->post(route('superadmin.website.sections.publish', $hero))->assertRedirect();

        $this->get('/')->assertOk()->assertSee('Headline Draft Rahasia');
        $this->assertTrue(
            WebsitePublishAudit::where('entity_type', 'section')
                ->where('entity_id', $hero->id)
                ->where('action', 'published')
                ->where('actor_id', $superadmin->id)
                ->exists()
        );

        // 4. Restore previous published version recovers original headline
        $this->actingAs($superadmin)->post(route('superadmin.website.sections.restore', $hero))->assertRedirect();
        $this->get('/')->assertOk()->assertSee('Kelola tim lebih mudah.');

        // 5. Reject unsafe URL in section draft
        $this->actingAs($superadmin)->patch(route('superadmin.website.sections.draft', $hero), [
            'sort_order' => 1,
            'is_visible' => '1',
            'secondary_cta_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('secondary_cta_url');
    }

    public function test_dynamic_public_pricing_reuses_subscription_plans_and_calculates_integer_totals_accurately(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        WebsiteSetting::firstOrFail()->update(['public_pricing_approved' => true]);
        SubscriptionPlan::where('code', 'basic')->update(['price_per_employee' => 4500, 'is_active' => true]);
        SubscriptionPlan::where('code', 'enterprise')->update(['is_active' => false]);

        $this->get('/')->assertOk()
            ->assertSee('Rp4.500')
            ->assertDontSee('Rp15.000'); // inactive plan hidden

        // Valid monthly & annual integer calculation (no fabricated discount)
        $monthly = $this->getJson('/api/public/pricing-estimate?employees=40&period=month');
        $monthly->assertOk()->assertJsonPath('employee_count', 40)->assertJsonPath('annual_discount_percent', 0);
        $basicMonthly = collect($monthly->json('estimates'))->firstWhere('code', 'basic');
        $this->assertSame(180000, $basicMonthly['monthly_total']);
        $this->assertSame(180000, $basicMonthly['period_total']);

        $yearly = $this->getJson('/api/public/pricing-estimate?employees=40&period=year');
        $yearly->assertOk();
        $basicYearly = collect($yearly->json('estimates'))->firstWhere('code', 'basic');
        $this->assertSame(2160000, $basicYearly['period_total']);

        // Invalid / zero / negative / excessive employee counts rejected with 422
        $this->getJson('/api/public/pricing-estimate?employees=0&period=month')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=-10&period=month')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=999999&period=month')->assertStatus(422);
    }

    public function test_public_career_portal_enforces_published_active_public_visibility_and_honest_empty_state(): void
    {
        // Honest empty state when zero public vacancies exist
        $this->get('/careers')->assertOk()->assertSee('Belum ada lowongan publik yang sesuai');

        [$activeTenant] = $this->createTenantAndUser('owner', true);
        [$suspendedTenant] = $this->createTenantAndUser('owner', false);
        $activeDept = Department::create(['tenant_id' => $activeTenant->id, 'name' => 'Engineering', 'workspace_mode' => 'office']);
        $suspendedDept = Department::create(['tenant_id' => $suspendedTenant->id, 'name' => 'Operations', 'workspace_mode' => 'office']);

        $publicJob = JobOpening::create([
            'tenant_id' => $activeTenant->id,
            'department_id' => $activeDept->id,
            'title' => 'Senior Laravel Engineer',
            'location' => 'Surabaya',
            'employment_type' => 'Full-time',
            'description' => 'Membangun aplikasi HRIS enterprise.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'public',
            'deadline_at' => now()->addDays(15)->toDateString(),
        ]);

        $internalJob = JobOpening::create([
            'tenant_id' => $activeTenant->id,
            'department_id' => $activeDept->id,
            'title' => 'Internal Audit Lead Secret',
            'location' => 'Jakarta',
            'employment_type' => 'Full-time',
            'description' => 'Lowongan internal tertutup.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'internal',
        ]);

        $draftJob = JobOpening::create([
            'tenant_id' => $activeTenant->id,
            'department_id' => $activeDept->id,
            'title' => 'Draft Vacancy Hidden',
            'location' => 'Bandung',
            'description' => 'Draft lowongan.',
            'is_open' => false,
            'status' => 'draft',
            'publication_scope' => 'public',
        ]);

        $suspendedJob = JobOpening::create([
            'tenant_id' => $suspendedTenant->id,
            'department_id' => $suspendedDept->id,
            'title' => 'Suspended Tenant Vacancy',
            'location' => 'Medan',
            'description' => 'Lowongan tenant nonaktif.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'public',
        ]);

        $this->get('/careers')->assertOk()
            ->assertSee('Senior Laravel Engineer')
            ->assertDontSee('Internal Audit Lead Secret')
            ->assertDontSee('Draft Vacancy Hidden')
            ->assertDontSee('Suspended Tenant Vacancy');

        $this->get('/careers/' . $publicJob->id)->assertOk()->assertSee('Senior Laravel Engineer');
        $this->get('/careers/' . $internalJob->id)->assertNotFound();
        $this->get('/careers/' . $draftJob->id)->assertNotFound();
        $this->get('/careers/' . $suspendedJob->id)->assertNotFound();
    }

    public function test_resource_center_hides_drafts_and_sanitizes_xss_payloads(): void
    {
        $superadmin = $this->createSuperadmin();

        $this->actingAs($superadmin)->post(route('superadmin.website.articles.store'), [
            'content_type' => 'blog',
            'category' => 'Keamanan',
            'title' => 'Artikel Draft Rahasia',
            'slug' => 'artikel-draft-rahasia',
            'excerpt' => 'Draft belum rilis.',
            'body' => 'Konten internal draft.',
            'status' => 'draft',
        ])->assertRedirect();

        $this->get('/resources/artikel-draft-rahasia')->assertNotFound();

        $this->actingAs($superadmin)->post(route('superadmin.website.articles.store'), [
            'content_type' => 'blog',
            'category' => 'Keamanan',
            'title' => 'Artikel Uji XSS',
            'slug' => 'artikel-uji-xss',
            'excerpt' => 'Ringkasan aman.',
            'body' => "## Subjudul\n<script>alert('xss')</script>\n- Item aman",
            'status' => 'published',
        ])->assertRedirect();

        $res = $this->get('/resources/artikel-uji-xss');
        $res->assertOk();
        $res->assertDontSee("<script>alert('xss')</script>", false);
        $res->assertSee('&lt;script&gt;', false);
    }

    public function test_request_demo_lead_workflow_validation_spam_dedup_and_superadmin_management(): void
    {
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        $st = WebsiteSetting::firstOrFail();
        $pub = is_array($st->published_payload) ? $st->published_payload : [];
        $pub['privacy_url'] = '/resources/kebijakan-privasi-uji';
        $st->update([
            'is_public_lead_collection_enabled' => true,
            'privacy_policy_approved' => true,
            'privacy_url' => '/resources/kebijakan-privasi-uji',
            'published_payload' => $pub,
        ]);

        $payload = [
            'contact_name' => 'Budi Santoso',
            'company_name' => 'PT Maju Bersama',
            'business_email' => 'budi@majubersama.co.id',
            'phone' => '+62 812-3456-7890',
            'industry' => 'Manufaktur',
            'employee_count' => 120,
            'package_interest' => 'Enterprise',
            'message' => 'Ingin demo modul pabrik dan payroll.',
            'privacy_acknowledged' => '1',
        ];

        // Honeypot spam rejected
        $this->postJson('/request-demo', array_merge($payload, ['website_hp' => 'http://spam.bot']))
            ->assertStatus(422);

        // Missing privacy acknowledgement rejected
        $noPrivacy = $payload;
        unset($noPrivacy['privacy_acknowledged']);
        $this->postJson('/request-demo', $noPrivacy)->assertStatus(422);

        // Valid lead saved with truthful confirmation
        $created = $this->postJson('/request-demo', $payload);
        $created->assertStatus(201)
            ->assertJsonPath('status', 'created');
        $this->assertStringContainsString('disimpan', (string) $created->json('message'));
        $this->assertDatabaseHas('website_leads', [
            'business_email' => 'budi@majubersama.co.id',
            'status' => 'new',
        ]);

        // Duplicate submission within 30 minutes blocked (409)
        $this->postJson('/request-demo', $payload)
            ->assertStatus(409)
            ->assertJsonPath('status', 'duplicate');

        // Superadmin updates lead status & exports CSV safely
        $superadmin = $this->createSuperadmin();
        $lead = WebsiteLead::firstOrFail();

        $this->actingAs($superadmin)->patch(route('superadmin.website.leads.update', $lead), [
            'status' => 'demo_scheduled',
            'internal_notes' => 'Jadwal demo Jumat 10:00 WIB.',
        ])->assertRedirect();

        $this->assertDatabaseHas('website_leads', [
            'id' => $lead->id,
            'status' => 'demo_scheduled',
        ]);

        $csv = $this->actingAs($superadmin)->get(route('superadmin.website.leads.export-csv'));
        $csv->assertOk();
        $this->assertStringContainsString('PT Maju Bersama', $csv->getContent());
    }

    public function test_media_library_validates_image_signature_rejects_svg_and_protects_referenced_assets(): void
    {
        Storage::fake('local');
        $superadmin = $this->createSuperadmin();

        // Reject SVG upload
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"></svg>');
        $this->actingAs($superadmin)->post(route('superadmin.website.media.upload'), [
            'file' => $svg,
            'alt_text' => 'Unsafe SVG',
        ])->assertSessionHasErrors('file');

        // Reject fake PNG with PHP payload
        $fakePng = UploadedFile::fake()->createWithContent('shell.png', '<?php echo 1; ?>');
        $this->actingAs($superadmin)->post(route('superadmin.website.media.upload'), [
            'file' => $fakePng,
            'alt_text' => 'Fake PNG',
        ])->assertSessionHasErrors('file');

        // Accept genuine PNG image (32x32)
        $im = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($im);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($im);

        $validPng = UploadedFile::fake()->createWithContent('hero-banner.png', $pngBytes);
        $this->actingAs($superadmin)->post(route('superadmin.website.media.upload'), [
            'file' => $validPng,
            'alt_text' => 'Banner Hero AEROHR',
            'approve_public' => '1',
        ])->assertRedirect();

        $media = WebsiteMedia::firstOrFail();
        $this->get($media->publicUrl())
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Reference in WebsiteSetting -> deletion blocked
        app(WebsiteContentService::class)->ensureDefaultsInitialized($superadmin->id);
        WebsiteSetting::firstOrFail()->update(['logo_media_id' => $media->id]);

        $this->actingAs($superadmin)->delete(route('superadmin.website.media.delete', $media))
            ->assertSessionHasErrors('media');
        $this->assertDatabaseHas('website_media', ['id' => $media->id]);
    }

    public function test_sitemap_includes_only_published_public_urls_and_excludes_private_or_draft_routes(): void
    {
        $superadmin = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($superadmin->id);

        WebsiteArticle::create([
            'content_type' => 'blog',
            'category' => 'Internal',
            'title' => 'Draft Should Not Be In Sitemap',
            'slug' => 'draft-excluded-sitemap',
            'excerpt' => 'Hidden',
            'body' => 'Hidden',
            'status' => 'draft',
        ]);

        $res = $this->get('/sitemap.xml');
        $res->assertOk();
        $xml = $res->getContent();

        $this->assertStringContainsString('/careers</loc>', $xml);
        $this->assertStringContainsString('/resources</loc>', $xml);
        $this->assertStringNotContainsString('draft-excluded-sitemap', $xml);
        $this->assertStringNotContainsString('/superadmin', $xml);
        $this->assertStringNotContainsString('/app/', $xml);
        $this->assertStringNotContainsString('/ess', $xml);
    }
}
