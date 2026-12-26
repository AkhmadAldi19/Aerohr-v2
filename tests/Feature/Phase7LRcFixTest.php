<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteArticle;
use App\Models\WebsiteFaq;
use App\Models\WebsiteMedia;
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use App\Services\WebsiteContentService;
use App\Services\WebsiteMediaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class Phase7LRcFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_cms_initialization_is_idempotent_and_preserves_owner_edits_and_deletions(): void
    {
        $svc = app(WebsiteContentService::class);
        $svc->ensureDefaultsInitialized();
        $svc->ensureDefaultsInitialized();

        $this->assertSame(1, WebsiteSetting::query()->count());
        $this->assertSame(10, WebsiteSection::query()->count());
        $this->assertSame(8, WebsiteArticle::query()->count());
        $this->assertSame(7, WebsiteFaq::query()->count());

        $settings = WebsiteSetting::query()->firstOrFail();
        $this->assertFalse((bool) $settings->public_pricing_approved);
        $this->assertFalse((bool) $settings->privacy_policy_approved);
        $this->assertFalse((bool) $settings->is_public_lead_collection_enabled);

        // Owner customizes settings and intentionally deletes an FAQ & an article
        $settings->update(['site_name' => 'AEROHR Owner Customized']);
        WebsiteFaq::query()->firstOrFail()->delete();
        WebsiteArticle::query()->firstOrFail()->delete();

        // Repeated initialization calls MUST NOT overwrite Owner edits or resurrect deleted content
        $svc->ensureDefaultsInitialized();
        $this->assertSame('AEROHR Owner Customized', WebsiteSetting::query()->firstOrFail()->site_name);
        $this->assertSame(6, WebsiteFaq::query()->count());
        $this->assertSame(7, WebsiteArticle::query()->count());
        $this->assertSame(1, WebsiteSetting::query()->count());
    }

    public function test_media_service_identifies_sqlite_lock_exceptions_and_propagates_unrelated_errors(): void
    {
        $mediaSvc = app(WebsiteMediaService::class);

        $lockPdo = new \PDOException('SQLSTATE[HY000]: General error: 5 database is locked', 5);
        $lockQuery = new QueryException('sqlite', 'delete from website_media where id = ?', [1], $lockPdo);
        $this->assertTrue($mediaSvc->isSqliteLockException($lockPdo));
        $this->assertTrue($mediaSvc->isSqliteLockException($lockQuery));

        $busyPdo = new \PDOException('SQLSTATE[HY000]: General error: 6 database table is locked', 6);
        $this->assertTrue($mediaSvc->isSqliteLockException($busyPdo));

        $unrelatedPdo = new \PDOException('SQLSTATE[23000]: Integrity constraint violation: UNIQUE constraint failed', 23000);
        $unrelatedQuery = new QueryException('sqlite', 'insert into website_media ...', [], $unrelatedPdo);
        $this->assertFalse($mediaSvc->isSqliteLockException($unrelatedPdo));
        $this->assertFalse($mediaSvc->isSqliteLockException($unrelatedQuery));
    }

    public function test_referenced_media_delete_returns_validation_error_and_preserves_filesystem(): void
    {
        Storage::fake('local');
        $superadmin = User::create([
            'name' => 'RC Fix Superadmin',
            'email' => 'rcfix-superadmin@synthetic.example',
            'password' => bcrypt('SyntheticPass!2026'),
            'account_type' => 'superadmin',
            'role' => 'superadmin',
            'is_active' => true,
        ]);
        app(WebsiteContentService::class)->ensureDefaultsInitialized($superadmin->id);

        $path = 'website-media/2026/12/rcfix-ref.png';
        Storage::disk('local')->put($path, 'synthetic-png-bytes');

        $media = WebsiteMedia::create([
            'disk' => 'local',
            'storage_path' => $path,
            'original_filename' => 'rcfix-ref.png',
            'mime_type' => 'image/png',
            'file_size' => 19,
            'width' => 32,
            'height' => 32,
            'sha256' => hash('sha256', 'synthetic-png-bytes'),
            'alt_text' => 'RC Fix Referenced Media',
            'is_approved_public' => true,
            'uploaded_by' => $superadmin->id,
        ]);

        $hero = WebsiteSection::query()->where('section_key', 'hero')->firstOrFail();
        $payload = is_array($hero->draft_payload) ? $hero->draft_payload : [];
        $payload['hero_media_id'] = $media->id;
        app(WebsiteContentService::class)->saveSectionDraft($hero, $payload, true, (int) $hero->sort_order, $superadmin->id, (int) $hero->version);

        try {
            app(WebsiteMediaService::class)->deleteIfUnreferenced($media, $superadmin->id);
            $this->fail('Expected ValidationException for referenced media.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('media', $e->errors());
        }

        $this->assertDatabaseHas('website_media', ['id' => $media->id]);
        Storage::disk('local')->assertExists($path);
    }

    public function test_public_landing_and_fail_closed_defaults_remain_intact_after_rc_fix(): void
    {
        $res = $this->get('/');
        $res->assertOk();
        $res->assertSee('AEROHR');

        $settings = WebsiteSetting::query()->firstOrFail();
        $this->assertFalse((bool) $settings->public_pricing_approved);
        $this->assertFalse((bool) $settings->privacy_policy_approved);
        $this->assertFalse((bool) $settings->is_public_lead_collection_enabled);

        $postRes = $this->postJson(route('public.demo.submit'), [
            'contact_name' => 'RC Fix Guard',
            'company_name' => 'Synthetic Guard Co',
            'business_email' => 'guard@synthetic.example',
            'industry' => 'Manufaktur',
            'employee_count' => 50,
            'package_interest' => 'Belum menentukan',
            'privacy_acknowledged' => true,
        ]);
        $postRes->assertStatus(503);
        $this->assertDatabaseCount('website_leads', 0);
    }
}
