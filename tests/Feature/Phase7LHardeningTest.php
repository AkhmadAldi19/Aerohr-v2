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
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use App\Services\WebsiteContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase7LHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Superadmin Hardening',
            'email' => 'sa-7lh-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'superadmin',
            'role' => 'superadmin',
            'tenant_id' => null,
            'is_active' => true,
        ]);
    }

    private function createValidPngBytes(): string
    {
        $im = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    public function test_internal_and_private_subscription_plans_are_never_auto_published_across_landing_calculator_and_demo(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();

        // Active internal-only plan (not in public_plan_codes allowlist)
        SubscriptionPlan::create([
            'code' => 'internal_vip',
            'name' => 'Internal VIP Rahasia',
            'description' => 'Paket khusus internal.',
            'is_active' => true,
            'currency' => 'IDR',
            'price_per_employee' => 999,
            'minimum_monthly_charge' => 10000,
            'default_employee_quota' => 50,
            'module_entitlements' => ['employees'],
            'feature_entitlements' => [],
            'pricing_metadata' => ['billing_cycles' => ['monthly']],
        ]);

        // Active private negotiated plan even if code were considered
        SubscriptionPlan::create([
            'code' => 'private_deal',
            'name' => 'Private Negotiated Deal',
            'description' => 'Harga negosiasi privat.',
            'is_active' => true,
            'currency' => 'IDR',
            'price_per_employee' => 1234,
            'minimum_monthly_charge' => 10000,
            'default_employee_quota' => 50,
            'module_entitlements' => ['employees'],
            'feature_entitlements' => [],
            'pricing_metadata' => ['is_private' => true, 'billing_cycles' => ['monthly']],
        ]);

        // Landing must NOT expose internal or private plans
        $this->get('/')->assertOk()
            ->assertDontSee('Internal VIP Rahasia')
            ->assertDontSee('Private Negotiated Deal')
            ->assertDontSee('Rp999')
            ->assertDontSee('Rp1.234');

        // Calculator API must reject internal/private/unknown package identifiers with 422
        $this->getJson('/api/public/pricing-estimate?employees=50&period=month&package=internal_vip')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=50&period=month&package=private_deal')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=50&period=month&package=nonexistent')->assertStatus(422);

        // Request Demo must reject internal/hidden package_interest
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        $st = WebsiteSetting::firstOrFail();
        $pub = is_array($st->published_payload) ? $st->published_payload : [];
        $pub['privacy_url'] = '/resources/privacy-uji';
        $st->update([
            'is_public_lead_collection_enabled' => true,
            'privacy_policy_approved' => true,
            'public_pricing_approved' => true,
            'privacy_url' => '/resources/privacy-uji',
            'published_payload' => $pub,
        ]);
        $this->postJson('/request-demo', [
            'contact_name' => 'Andi',
            'company_name' => 'PT Uji',
            'business_email' => 'andi@uji.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 30,
            'package_interest' => 'Internal VIP Rahasia',
            'privacy_acknowledged' => '1',
        ])->assertStatus(422)->assertJsonValidationErrors('package_interest');
    }

    public function test_calculator_enforces_billing_cycles_contact_sales_and_non_integer_rejection(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        WebsiteSetting::firstOrFail()->update(['public_pricing_approved' => true]);
        SubscriptionPlan::where('code', 'basic')->update([
            'pricing_metadata' => ['billing_cycles' => ['monthly']],
        ]);
        SubscriptionPlan::where('code', 'enterprise')->update([
            'price_per_employee' => 0,
        ]);

        // Non-integer employee count rejected with 422
        $this->getJson('/api/public/pricing-estimate?employees=12.5&period=month')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=abc&period=month')->assertStatus(422);
        $this->getJson('/api/public/pricing-estimate?employees=50&period=quarterly')->assertStatus(422);

        // Annual query respects monthly-only Basic plan (no invented annual price) & Contact Sales Enterprise (no Rp0)
        $res = $this->getJson('/api/public/pricing-estimate?employees=50&period=year');
        $res->assertOk();
        $estimates = collect($res->json('estimates'));

        $basic = $estimates->firstWhere('code', 'basic');
        $this->assertFalse($basic['annual_supported']);
        $this->assertNull($basic['period_total']);

        $ent = $estimates->firstWhere('code', 'enterprise');
        $this->assertSame('contact_sales', $ent['pricing_mode']);
        $this->assertNull($ent['period_total']);
        $this->assertSame('Hubungi Kami', $ent['display_label']);
    }

    public function test_published_article_and_faq_draft_edits_do_not_overwrite_live_public_content(): void
    {
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);

        $article = WebsiteArticle::published()->firstOrFail();
        $origTitle = $article->title;

        // Editing an already-published article with status=draft keeps live title untouched
        $this->actingAs($sa)->patch(route('superadmin.website.articles.update', $article), [
            'content_type' => $article->content_type,
            'category' => $article->category,
            'title' => 'JUDUL DRAFT BELUM RILIS',
            'slug' => $article->slug,
            'excerpt' => $article->excerpt,
            'body' => 'Body draft rahasia.',
            'status' => 'draft',
            'expected_version' => $article->version,
        ])->assertRedirect();

        $this->get('/resources/' . $article->slug)->assertOk()
            ->assertSee($origTitle)
            ->assertDontSee('JUDUL DRAFT BELUM RILIS');

        $faq = WebsiteFaq::publishedVisible()->firstOrFail();
        $origQ = $faq->question;

        $this->actingAs($sa)->patch(route('superadmin.website.faqs.update', $faq), [
            'category' => $faq->category,
            'question' => 'PERTANYAAN DRAFT BELUM RILIS',
            'answer' => 'Jawaban draft.',
            'sort_order' => $faq->sort_order,
            'status' => 'draft',
            'is_visible' => '1',
            'expected_version' => $faq->version,
        ])->assertRedirect();

        $this->get('/')->assertOk()
            ->assertSee($origQ)
            ->assertDontSee('PERTANYAAN DRAFT BELUM RILIS');
    }

    public function test_optimistic_concurrency_returns_409_conflict_on_stale_version_updates(): void
    {
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);

        $hero = WebsiteSection::where('section_key', 'hero')->firstOrFail();
        $staleVersion = $hero->version;

        // First admin saves draft -> version increments
        $this->actingAs($sa)->patch(route('superadmin.website.sections.draft', $hero), [
            'sort_order' => 1,
            'is_visible' => '1',
            'eyebrow' => 'Admin A Update',
            'expected_version' => $staleVersion,
        ])->assertRedirect();

        // Second admin submits stale version -> 409 Conflict (prevents silent lost update!)
        $this->actingAs($sa)->patch(route('superadmin.website.sections.draft', $hero), [
            'sort_order' => 1,
            'is_visible' => '1',
            'eyebrow' => 'Admin B Stale Overwrite',
            'expected_version' => $staleVersion,
        ])->assertStatus(409);

        // Stale publish also returns 409 Conflict
        $this->actingAs($sa)->post(route('superadmin.website.sections.publish', $hero), [
            'expected_version' => $staleVersion,
        ])->assertStatus(409);
    }

    public function test_media_upload_reencodes_strips_polyglot_rejects_corrupt_and_protects_draft_and_section_references(): void
    {
        Storage::fake('local');
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);

        // 1. Corrupt PNG (valid PNG magic bytes + garbage truncated body) -> rejected
        $corruptPng = UploadedFile::fake()->createWithContent('corrupt.png', "\x89PNG\r\n\x1A\nCORRUPT_GARBAGE");
        $this->actingAs($sa)->post(route('superadmin.website.media.upload'), [
            'file' => $corruptPng,
            'alt_text' => 'Corrupt PNG',
        ])->assertSessionHasErrors('file');

        // 2. Polyglot PNG (valid PNG + appended PHP payload) -> accepted ONLY after clean GD re-encode stripping payload, and starts as DRAFT!
        $polyglotBytes = $this->createValidPngBytes() . '<?php system($_GET["x"]); ?>';
        $polyPng = UploadedFile::fake()->createWithContent('polyglot.png', $polyglotBytes);
        $this->actingAs($sa)->post(route('superadmin.website.media.upload'), [
            'file' => $polyPng,
            'alt_text' => 'Draft Banner',
        ])->assertRedirect();

        $media = WebsiteMedia::firstOrFail();
        $this->assertFalse($media->is_approved_public);
        $storedBytes = Storage::disk('local')->get($media->storage_path);
        $this->assertStringNotContainsString('<?php', $storedBytes);

        // 3. Draft-only media is 404 publicly, 200 (no-store) for Superadmin preview
        $this->get($media->publicUrl())->assertNotFound();
        $this->actingAs($sa)->get(route('superadmin.website.media.preview', $media))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // 4. Explicit approval makes it accessible publicly
        $this->actingAs($sa)->post(route('superadmin.website.media.approve', $media), ['approve' => '1'])->assertRedirect();
        $this->get($media->publicUrl())->assertOk();

        // 5. Referenced inside section previous_published_payload -> deletion blocked!
        $hero = WebsiteSection::where('section_key', 'hero')->firstOrFail();
        $hero->update(['previous_published_payload' => ['hero_media_id' => $media->id]]);

        $this->actingAs($sa)->delete(route('superadmin.website.media.delete', $media))
            ->assertSessionHasErrors('media');
        $this->assertDatabaseHas('website_media', ['id' => $media->id]);
    }

    public function test_lead_atomic_dedup_non_leaking_response_csv_formula_neutralization_and_privacy_toggle(): void
    {
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);
        $st = WebsiteSetting::firstOrFail();
        $pub = is_array($st->published_payload) ? $st->published_payload : [];
        $pub['privacy_url'] = '/resources/privacy-uji';
        $st->update([
            'is_public_lead_collection_enabled' => true,
            'privacy_policy_approved' => true,
            'privacy_url' => '/resources/privacy-uji',
            'published_payload' => $pub,
        ]);

        // Whitespace-only name rejected
        $this->postJson('/request-demo', [
            'contact_name' => '    ',
            'company_name' => 'PT Uji',
            'business_email' => 'test@uji.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 25,
            'package_interest' => 'Basic',
            'privacy_acknowledged' => '1',
        ])->assertStatus(422);

        // Formula-injection attempt in lead fields
        $leadPayload = [
            'contact_name' => '  =CMD|calc',
            'company_name' => '+SUM(A1:A2)',
            'business_email' => 'formula@uji.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 30,
            'package_interest' => 'Basic',
            'privacy_acknowledged' => '1',
        ];
        $created = $this->postJson('/request-demo', $leadPayload)->assertStatus(201);
        $ref = $created->json('reference_code');

        // Duplicate returns 409 WITHOUT leaking existing reference_code
        $dup = $this->postJson('/request-demo', $leadPayload)->assertStatus(409);
        $this->assertStringNotContainsString($ref, (string) $dup->getContent());

        // CSV export neutralizes leading-whitespace & formula triggers
        $csv = $this->actingAs($sa)->get(route('superadmin.website.leads.export-csv'))->assertOk()->getContent();
        $this->assertStringContainsString("\"'=CMD|calc\"", $csv);
        $this->assertStringContainsString("\"'+SUM(A1:A2)\"", $csv);

        // Disabling public lead collection blocks new submissions with 503
        WebsiteSetting::firstOrFail()->update(['is_public_lead_collection_enabled' => false]);
        $this->postJson('/request-demo', [
            'contact_name' => 'Siti',
            'company_name' => 'PT Baru',
            'business_email' => 'siti@baru.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 40,
            'package_interest' => 'Basic',
            'privacy_acknowledged' => '1',
        ])->assertStatus(503);
    }

    public function test_authenticated_tenant_user_does_not_leak_company_data_into_public_showcase_and_preview_is_nostore(): void
    {
        $tenant = Tenant::create([
            'name' => 'PT RAHASIA TENANT TERISOLASI 999',
            'slug' => 'pt-rahasia-999',
            'email' => 'secret@tenant999.test',
            'is_active' => true,
        ]);
        $owner = User::create([
            'name' => 'Owner Rahasia 999',
            'email' => 'owner999@tenant999.test',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'company',
            'role' => 'owner',
            'tenant_id' => $tenant->id,
            'is_active' => true,
        ]);

        // Visiting public '/' while authenticated as a company user must NOT leak tenant name into showcase
        $this->actingAs($owner)->get('/')->assertOk()
            ->assertSee('PT Contoh Nusantara')
            ->assertDontSee('PT RAHASIA TENANT TERISOLASI 999');

        // Superadmin preview sends no-store and noindex headers
        $sa = $this->createSuperadmin();
        $preview = $this->actingAs($sa)->get(route('superadmin.website.preview'));
        $preview->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', (string) $preview->headers->get('Cache-Control'));
    }

    public function test_public_career_time_boundaries_enforce_opens_at_and_deadline_at(): void
    {
        $tenant = Tenant::create([
            'name' => 'PT Karir Boundary',
            'slug' => 'pt-karir-boundary',
            'email' => 'hr@karir-boundary.test',
            'is_active' => true,
        ]);
        $dept = Department::create(['tenant_id' => $tenant->id, 'name' => 'HR', 'workspace_mode' => 'office']);

        $futureJob = JobOpening::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'title' => 'Future Opening Hidden',
            'location' => 'Jakarta',
            'description' => 'Belum dibuka.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'public',
            'opens_at' => now()->addDays(5)->toDateString(),
        ]);

        $expiredJob = JobOpening::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'title' => 'Expired Opening Hidden',
            'location' => 'Jakarta',
            'description' => 'Sudah lewat batas.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'public',
            'deadline_at' => now()->subDay()->toDateString(),
        ]);

        $this->get('/careers')->assertOk()
            ->assertDontSee('Future Opening Hidden')
            ->assertDontSee('Expired Opening Hidden');

        $this->get('/careers/' . $futureJob->id)->assertNotFound();
        $this->get('/careers/' . $expiredJob->id)->assertNotFound();
    }
}
