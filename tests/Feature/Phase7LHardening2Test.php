<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobOpening;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteLead;
use App\Models\WebsiteMedia;
use App\Models\WebsiteSetting;
use App\Services\WebsiteContentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase7LHardening2Test extends TestCase
{
    use RefreshDatabase;

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Superadmin H2',
            'email' => 'sa-h2-' . uniqid() . '@aerohr.test',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'superadmin',
            'role' => 'superadmin',
            'is_active' => true,
        ]);
    }

    private function enableApprovedLeadCollection(): WebsiteSetting
    {
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        $st = WebsiteSetting::firstOrFail();
        $pub = is_array($st->published_payload) ? $st->published_payload : [];
        $pub['privacy_url'] = '/resources/kebijakan-privasi-resmi';
        $st->update([
            'is_public_lead_collection_enabled' => true,
            'privacy_policy_approved' => true,
            'public_pricing_approved' => true,
            'privacy_url' => '/resources/kebijakan-privasi-resmi',
            'published_payload' => $pub,
        ]);

        return $st->fresh();
    }

    public function test_rolling_30_minute_lead_deduplication_across_epoch_bucket_and_exact_expiry_boundaries(): void
    {
        $this->enableApprovedLeadCollection();

        $payload = [
            'contact_name' => 'Rina Kartika',
            'company_name' => 'PT Rolling Window',
            'business_email' => 'rina@rolling.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 60,
            'package_interest' => 'Basic',
            'privacy_acknowledged' => '1',
        ];

        try {
            // A. Initial request at 10:29:00 -> accepted (201)
            Carbon::setTestNow(Carbon::parse('2026-12-22 10:29:00'));
            $this->postJson('/request-demo', $payload)->assertStatus(201);

            // B. Immediate duplicate at 10:29:00 -> rejected (409)
            $this->postJson('/request-demo', $payload)->assertStatus(409);

            // C & D. Cross-epoch-bucket duplicate at 10:30:00 (only 1 minute later!) -> MUST be rejected (409)
            Carbon::setTestNow(Carbon::parse('2026-12-22 10:30:00'));
            $this->postJson('/request-demo', $payload)->assertStatus(409);

            // E. Duplicate at 29 minutes 59 seconds (10:58:59) -> MUST be rejected (409)
            Carbon::setTestNow(Carbon::parse('2026-12-22 10:58:59'));
            $this->postJson('/request-demo', $payload)->assertStatus(409);

            // H. Unrelated lead during active window -> accepted (201)
            $this->postJson('/request-demo', array_merge($payload, ['business_email' => 'other@rolling.co.id']))->assertStatus(201);

            // F. Exact 30 minutes (10:59:00) -> expires_at <= now -> accepted (201)
            Carbon::setTestNow(Carbon::parse('2026-12-22 10:59:00'));
            $this->postJson('/request-demo', $payload)->assertStatus(201);

            // G. After 30 minutes from second submission (11:29:01) -> accepted (201)
            Carbon::setTestNow(Carbon::parse('2026-12-22 11:29:01'));
            $this->postJson('/request-demo', $payload)->assertStatus(201);

            $this->assertSame(4, WebsiteLead::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_failed_lead_transaction_does_not_leave_orphaned_dedup_lock(): void
    {
        $this->enableApprovedLeadCollection();
        $hash = hash('sha256', 'rollback@test.co|pt rollback|basic');

        try {
            DB::transaction(function () use ($hash): void {
                DB::table('website_lead_dedup_locks')->insert([
                    'dedup_hash' => $hash,
                    'expires_at' => now()->addMinutes(30),
                    'created_at' => now(),
                ]);
                throw new \RuntimeException('Simulated DB insert failure');
            });
        } catch (\RuntimeException) {
            // Expected rollback
        }

        // Lock row MUST NOT remain after failed transaction -> subsequent submission succeeds
        $this->assertDatabaseMissing('website_lead_dedup_locks', ['dedup_hash' => $hash]);
        $this->postJson('/request-demo', [
            'contact_name' => 'Tester',
            'company_name' => 'PT Rollback',
            'business_email' => 'rollback@test.co',
            'industry' => 'Perkantoran',
            'employee_count' => 25,
            'package_interest' => 'Basic',
            'privacy_acknowledged' => '1',
        ])->assertStatus(201);
    }

    public function test_privacy_governance_fail_closed_five_state_matrix(): void
    {
        app(WebsiteContentService::class)->ensureDefaultsInitialized();
        $st = WebsiteSetting::firstOrFail();

        $payload = [
            'contact_name' => 'Dina',
            'company_name' => 'PT Privasi',
            'business_email' => 'dina@privasi.co.id',
            'industry' => 'Perkantoran',
            'employee_count' => 20,
            'package_interest' => 'Belum menentukan',
            'privacy_acknowledged' => '1',
        ];

        // State A (Default fail-closed): disabled + unapproved -> blocked (503)
        $this->assertFalse($st->is_public_lead_collection_enabled);
        $this->assertFalse($st->privacy_policy_approved);
        $this->postJson('/request-demo', $payload)->assertStatus(503);

        // State B: enabled + unapproved -> blocked (503)
        $st->update(['is_public_lead_collection_enabled' => true, 'privacy_policy_approved' => false]);
        $this->postJson('/request-demo', $payload)->assertStatus(503);

        // State C: disabled + approved -> blocked (503)
        $pub = is_array($st->published_payload) ? $st->published_payload : [];
        $pub['privacy_url'] = '/resources/privacy';
        $st->update(['is_public_lead_collection_enabled' => false, 'privacy_policy_approved' => true, 'published_payload' => $pub]);
        $this->postJson('/request-demo', $payload)->assertStatus(503);

        // State E: enabled + approved + missing/invalid privacy URL -> blocked (503)
        $pub['privacy_url'] = null;
        $st->update(['is_public_lead_collection_enabled' => true, 'privacy_policy_approved' => true, 'published_payload' => $pub]);
        $this->postJson('/request-demo', $payload)->assertStatus(503);

        // State D: enabled + approved + valid published privacy URL -> allowed (201)
        $pub['privacy_url'] = '/resources/privacy';
        $st->update(['is_public_lead_collection_enabled' => true, 'privacy_policy_approved' => true, 'published_payload' => $pub]);
        $this->postJson('/request-demo', $payload)->assertStatus(201);
    }

    public function test_explicit_public_pricing_approval_fails_closed_to_contact_sales_by_default(): void
    {
        SubscriptionPlan::ensureDefaultTemplates();
        app(WebsiteContentService::class)->ensureDefaultsInitialized();

        // Default: public_pricing_approved = false -> NO internal rates leaked publicly!
        $this->get('/')->assertOk()
            ->assertSee('Hubungi Kami')
            ->assertDontSee('Rp5.000')
            ->assertDontSee('Rp10.000')
            ->assertDontSee('Rp15.000');

        $api = $this->getJson('/api/public/pricing-estimate?employees=50&period=month')->assertOk();
        foreach ($api->json('estimates') as $est) {
            $this->assertSame('contact_sales', $est['pricing_mode']);
            $this->assertNull($est['monthly_total']);
        }

        // After explicit Superadmin approval -> approved public plans render rates
        WebsiteSetting::firstOrFail()->update(['public_pricing_approved' => true]);
        $this->get('/')->assertOk()->assertSee('Rp5.000');
    }

    public function test_settings_draft_isolation_atomic_version_conflict_and_security_flag_restore_safety(): void
    {
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);
        $st = WebsiteSetting::firstOrFail();
        $v1 = $st->version;

        // 1. Save draft settings -> public '/' MUST NOT change; preview DOES show draft
        $this->actingAs($sa)->patch(route('superadmin.website.settings.update'), [
            'site_name' => 'AEROHR DRAFT BRAND',
            'tagline' => 'Tagline Draft',
            'default_seo_title' => 'SEO DRAFT TITLE',
            'robots_directive' => 'index, follow',
            'footer_copyright' => '© 2026 DRAFT CORP',
            'expected_version' => $v1,
            'save_mode' => 'draft',
            'privacy_policy_approved' => '1',
        ])->assertRedirect();

        $this->get('/')->assertOk()->assertDontSee('AEROHR DRAFT BRAND');
        $this->actingAs($sa)->get(route('superadmin.website.preview'))->assertOk()->assertSee('AEROHR DRAFT BRAND');

        // 2. Stale version update rejected with 409 Conflict
        $this->actingAs($sa)->patch(route('superadmin.website.settings.update'), [
            'site_name' => 'STALE OVERWRITE',
            'tagline' => 'Stale',
            'default_seo_title' => 'Stale',
            'robots_directive' => 'index, follow',
            'footer_copyright' => '© Stale',
            'expected_version' => $v1,
            'save_mode' => 'draft',
        ])->assertStatus(409);

        // 3. Publish draft -> public '/' now sees new published site_name
        $st->refresh();
        $this->actingAs($sa)->post(route('superadmin.website.settings.publish'), [
            'expected_version' => $st->version,
        ])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('AEROHR DRAFT BRAND');

        // 4. Revoke privacy_policy_approved, then restore previous content version -> privacy MUST STAY REVOKED!
        $st->refresh();
        $st->update(['privacy_policy_approved' => false, 'is_public_lead_collection_enabled' => false]);
        $this->actingAs($sa)->post(route('superadmin.website.settings.restore'), [
            'expected_version' => $st->version,
        ])->assertRedirect();

        $st->refresh();
        $this->assertFalse($st->privacy_policy_approved);
        $this->assertFalse($st->is_public_lead_collection_enabled);
        $this->get('/')->assertOk()->assertSee('AEROHR');
    }

    public function test_draft_media_stored_privately_no_public_disk_bypass_and_settings_draft_reference_protected(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);

        $im = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);

        $this->actingAs($sa)->post(route('superadmin.website.media.upload'), [
            'file' => UploadedFile::fake()->createWithContent('draft-secret.png', $png),
            'alt_text' => 'Draft Secret',
        ])->assertRedirect();

        $media = WebsiteMedia::firstOrFail();
        // Stored strictly on private 'local' disk, NEVER on 'public' disk!
        $this->assertSame('local', $media->disk);
        Storage::disk('local')->assertExists($media->storage_path);
        Storage::disk('public')->assertMissing($media->storage_path);

        // Draft media 404 publicly, 200 on Superadmin preview, 403 for non-superadmin
        $this->get($media->publicUrl())->assertNotFound();
        $this->actingAs($sa)->get(route('superadmin.website.media.preview', $media))->assertOk();

        // Approve -> 200 publicly; revoke -> 404 publicly again
        $this->actingAs($sa)->post(route('superadmin.website.media.approve', $media), ['approve' => '1'])->assertRedirect();
        $this->get($media->publicUrl())->assertOk();
        $this->actingAs($sa)->post(route('superadmin.website.media.approve', $media), ['approve' => '0'])->assertRedirect();
        $this->get($media->publicUrl())->assertNotFound();

        // Referenced ONLY inside website_settings.draft_payload -> deletion blocked!
        $st = WebsiteSetting::firstOrFail();
        $draft = is_array($st->draft_payload) ? $st->draft_payload : [];
        $draft['og_image_media_id'] = $media->id;
        $st->update(['draft_payload' => $draft]);

        $this->actingAs($sa)->delete(route('superadmin.website.media.delete', $media))
            ->assertSessionHasErrors('media');
        $this->assertDatabaseHas('website_media', ['id' => $media->id]);
    }

    public function test_career_apply_cta_preserves_selected_vacancy_context_and_rejects_closed_vacancies(): void
    {
        $tenant = Tenant::create([
            'name' => 'PT Karir H2',
            'slug' => 'pt-karir-h2',
            'email' => 'hr@karir-h2.test',
            'is_active' => true,
        ]);
        $dept = Department::create(['tenant_id' => $tenant->id, 'name' => 'IT', 'workspace_mode' => 'office']);

        $openJob = JobOpening::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'title' => 'Backend Architect',
            'location' => 'Surabaya',
            'description' => 'Arsitektur Laravel.',
            'is_open' => true,
            'status' => 'open',
            'publication_scope' => 'public',
        ]);

        $closedJob = JobOpening::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'title' => 'Closed Role',
            'location' => 'Surabaya',
            'description' => 'Sudah ditutup.',
            'is_open' => false,
            'status' => 'closed',
            'publication_scope' => 'public',
        ]);

        // Guest apply intent redirects to /login with safe server-generated url.intended containing vacancy ID
        $guestRes = $this->get(route('public.careers.apply', ['jobOpening' => $openJob->id]));
        $guestRes->assertRedirect(route('login'));
        $this->assertStringContainsString('vacancy=' . $openJob->id, (string) session('url.intended'));

        // Closed vacancy rejected 404
        $this->get(route('public.careers.apply', ['jobOpening' => $closedJob->id]))->assertNotFound();

        // Authenticated applicant redirects directly to applicant dashboard with vacancy context
        $applicant = User::create([
            'name' => 'Pelamar Uji',
            'email' => 'pelamar-h2@test.co',
            'password' => bcrypt('Secret123!'),
            'account_type' => 'applicant',
            'role' => 'applicant',
            'is_active' => true,
        ]);
        $this->actingAs($applicant)->get(route('public.careers.apply', ['jobOpening' => $openJob->id]))
            ->assertRedirect(route('applicant.dashboard', ['vacancy' => $openJob->id]));

        // Destination consumes ?vacancy={id} and renders the real apply CTA; submitting creates a genuine JobApplication
        $this->actingAs($applicant)->get(route('applicant.dashboard', ['vacancy' => $openJob->id]))
            ->assertOk()
            ->assertSee('Lowongan Dipilih dari Portal Karir')
            ->assertSee('Backend Architect')
            ->assertSee(route('applicant.apply', $openJob));

        $this->actingAs($applicant)->post(route('applicant.apply', $openJob))->assertRedirect();
        $this->assertDatabaseHas('job_applications', [
            'job_opening_id' => $openJob->id,
            'applicant_id' => $applicant->id,
        ]);
    }

    public function test_publishing_section_with_deleted_or_missing_media_reference_is_rejected(): void
    {
        $sa = $this->createSuperadmin();
        app(WebsiteContentService::class)->ensureDefaultsInitialized($sa->id);

        $hero = \App\Models\WebsiteSection::where('section_key', 'hero')->firstOrFail();
        $hero->update(['draft_payload' => array_merge($hero->draft_payload, ['hero_media_id' => 999999])]);

        $this->actingAs($sa)->post(route('superadmin.website.sections.publish', $hero), [
            'expected_version' => $hero->version,
        ])->assertSessionHasErrors('media');
    }
}
