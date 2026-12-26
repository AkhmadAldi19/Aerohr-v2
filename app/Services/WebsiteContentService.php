<?php

namespace App\Services;

use App\Models\JobOpening;
use App\Models\SubscriptionPlan;
use App\Models\WebsiteArticle;
use App\Models\WebsiteFaq;
use App\Models\WebsitePublishAudit;
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class WebsiteContentService
{
    public const MIN_CALCULATOR_EMPLOYEES = 5;
    public const MAX_CALCULATOR_EMPLOYEES = 5000;

    public function tablesReady(): bool
    {
        return Schema::hasTable('website_settings')
            && Schema::hasTable('website_sections')
            && Schema::hasTable('website_articles')
            && Schema::hasTable('website_faqs')
            && Schema::hasTable('website_leads');
    }

    /**
     * Idempotently and atomically ensure default structured CMS records exist when tables are migrated.
     * Coordinates independent PHP processes on default SQLite via BEGIN IMMEDIATE + bounded retry,
     * guarantees zero duplicate settings/sections/articles/FAQs on concurrent cold starts, and
     * NEVER overwrites Owner edits or resurrects intentionally deleted content once initialized.
     */
    public function ensureDefaultsInitialized(?int $actorId = null): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        // Fast path: once singleton website_settings exists, CMS is initialized.
        // Preserves Owner edits, approval flags, and intentional deletions without acquiring write locks.
        if (WebsiteSetting::query()->exists()) {
            return;
        }

        $connection = DB::connection();
        $isSqlite = $connection->getDriverName() === 'sqlite';
        $maxAttempts = 6;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                if ($isSqlite && DB::transactionLevel() === 0) {
                    $pdo = $connection->getPdo();
                    $pdo->exec('PRAGMA busy_timeout = 5000');
                    $pdo->exec('BEGIN IMMEDIATE');
                    try {
                        $this->seedDefaultsInsideTransaction($actorId);
                        $pdo->exec('COMMIT');
                    } catch (\Throwable $inner) {
                        if ($pdo->inTransaction()) {
                            $pdo->exec('ROLLBACK');
                        }
                        throw $inner;
                    }
                } else {
                    DB::transaction(function () use ($actorId): void {
                        $this->seedDefaultsInsideTransaction($actorId);
                    });
                }

                return;
            } catch (\Throwable $e) {
                if ($this->isTransientInitLockError($e) && $attempt < $maxAttempts) {
                    usleep($attempt * 40000);
                    if (WebsiteSetting::query()->exists()) {
                        return;
                    }
                    continue;
                }

                // If another process completed initialization concurrently, treat as idempotent success.
                if ($this->isTransientInitLockError($e) && WebsiteSetting::query()->exists()) {
                    return;
                }

                throw $e;
            }
        }
    }

    private function seedDefaultsInsideTransaction(?int $actorId): void
    {
        // Re-check inside exclusive writer lock: guarantees single atomic initialization across all processes.
        if (WebsiteSetting::query()->exists()) {
            return;
        }

        $defaults = $this->defaultSettingsArray();
        $contentPayload = $this->extractSettingsContentPayload($defaults);
        WebsiteSetting::create(array_merge($defaults, [
            'is_public_lead_collection_enabled' => false,
            'privacy_policy_approved' => false,
            'public_pricing_approved' => false,
            'status' => 'published',
            'draft_payload' => $contentPayload,
            'published_payload' => $contentPayload,
            'previous_published_payload' => null,
            'published_at' => now(),
            'published_by' => $actorId,
            'version' => 1,
            'updated_by' => $actorId,
        ]));

        foreach ($this->defaultSectionsArray() as $key => $def) {
            WebsiteSection::query()->firstOrCreate(
                ['section_key' => $key],
                [
                    'section_type' => $def['section_type'],
                    'sort_order' => $def['sort_order'],
                    'is_visible' => true,
                    'status' => WebsiteSection::STATUS_PUBLISHED,
                    'draft_payload' => $def['payload'],
                    'published_payload' => $def['payload'],
                    'previous_published_payload' => null,
                    'version' => 1,
                    'published_at' => now(),
                    'published_by' => $actorId,
                    'updated_by' => $actorId,
                ]
            );
        }

        if (WebsiteArticle::query()->count() === 0) {
            foreach ($this->defaultArticlesArray() as $art) {
                $payload = [
                    'content_type' => $art['content_type'],
                    'category' => $art['category'],
                    'title' => $art['title'],
                    'slug' => $art['slug'],
                    'excerpt' => $art['excerpt'],
                    'body' => $art['body'],
                    'cover_media_id' => null,
                    'seo_title' => $art['seo_title'] ?? null,
                    'seo_description' => $art['seo_description'] ?? null,
                    'sort_order' => $art['sort_order'] ?? 0,
                ];
                WebsiteArticle::query()->firstOrCreate(
                    ['slug' => $art['slug']],
                    array_merge($art, [
                        'status' => WebsiteArticle::STATUS_PUBLISHED,
                        'draft_payload' => $payload,
                        'published_payload' => $payload,
                        'previous_published_payload' => null,
                        'version' => 1,
                        'published_at' => now(),
                        'author_id' => $actorId,
                        'published_by' => $actorId,
                    ])
                );
            }
        }

        if (WebsiteFaq::query()->count() === 0) {
            foreach ($this->defaultFaqsArray() as $faq) {
                $payload = [
                    'category' => $faq['category'],
                    'question' => $faq['question'],
                    'answer' => $faq['answer'],
                    'sort_order' => $faq['sort_order'] ?? 0,
                ];
                WebsiteFaq::query()->firstOrCreate(
                    ['category' => $faq['category'], 'question' => $faq['question']],
                    array_merge($faq, [
                        'status' => WebsiteFaq::STATUS_PUBLISHED,
                        'is_visible' => true,
                        'draft_payload' => $payload,
                        'published_payload' => $payload,
                        'previous_published_payload' => null,
                        'version' => 1,
                        'published_at' => now(),
                        'updated_by' => $actorId,
                    ])
                );
            }
        }
    }

    private function isTransientInitLockError(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'database is locked')
            || str_contains($msg, 'database table is locked')
            || str_contains($msg, 'sqlite_busy')
            || str_contains($msg, 'unique constraint failed');
    }

    public function getSettings(bool $previewDrafts = false): array
    {
        if (! $this->tablesReady()) {
            return $this->defaultSettingsArray();
        }

        $this->ensureDefaultsInitialized();
        $row = WebsiteSetting::query()->with(['logoMedia', 'faviconMedia', 'ogImageMedia'])->first();
        if (! $row) {
            return $this->defaultSettingsArray();
        }

        $defaults = $this->defaultSettingsArray();
        $src = $previewDrafts
            ? (is_array($row->draft_payload) ? array_replace($defaults, $row->draft_payload) : $defaults)
            : (is_array($row->published_payload) ? array_replace($defaults, $row->published_payload) : [
                'site_name' => $row->site_name ?: $defaults['site_name'],
                'tagline' => $row->tagline ?: $defaults['tagline'],
                'description' => $row->description ?: $defaults['description'],
                'default_seo_title' => $row->default_seo_title ?: $defaults['default_seo_title'],
                'default_seo_description' => $row->default_seo_description ?: $defaults['default_seo_description'],
                'robots_directive' => $row->robots_directive ?: 'index, follow',
                'contact_email' => $row->contact_email,
                'contact_phone' => $row->contact_phone,
                'contact_address' => $row->contact_address,
                'social_links' => $row->social_links ?: [],
                'nav_items' => $row->nav_items ?: $defaults['nav_items'],
                'footer_columns' => $row->footer_columns ?: $defaults['footer_columns'],
                'footer_copyright' => $row->footer_copyright ?: $defaults['footer_copyright'],
                'privacy_url' => $row->privacy_url,
                'terms_url' => $row->terms_url,
                'pricing_display_config' => $row->pricing_display_config ?: $defaults['pricing_display_config'],
                'career_portal_config' => $row->career_portal_config ?: $defaults['career_portal_config'],
            ]);

        $navItems = $this->sanitizeNavItems((array) ($src['nav_items'] ?? $defaults['nav_items']));
        $footerCols = $this->sanitizeFooterColumns((array) ($src['footer_columns'] ?? $defaults['footer_columns']));
        $socialLinks = $this->sanitizeSocialLinks((array) ($src['social_links'] ?? []));

        $logoUrl = ($row->logoMedia && $row->logoMedia->is_approved_public) ? $row->logoMedia->publicUrl() : null;
        $faviconUrl = ($row->faviconMedia && $row->faviconMedia->is_approved_public) ? $row->faviconMedia->publicUrl() : null;
        $ogUrl = ($row->ogImageMedia && $row->ogImageMedia->is_approved_public) ? $row->ogImageMedia->publicUrl() : null;

        return [
            'id' => $row->id,
            'site_name' => (string) ($src['site_name'] ?? $defaults['site_name']),
            'tagline' => (string) ($src['tagline'] ?? $defaults['tagline']),
            'description' => $src['description'] ?? $defaults['description'],
            'default_seo_title' => (string) ($src['default_seo_title'] ?? $defaults['default_seo_title']),
            'default_seo_description' => $src['default_seo_description'] ?? $defaults['default_seo_description'],
            'robots_directive' => (string) ($src['robots_directive'] ?? 'index, follow'),
            'logo_url' => $logoUrl,
            'favicon_url' => $faviconUrl,
            'og_image_url' => $ogUrl,
            'contact_email' => $src['contact_email'] ?? null,
            'contact_phone' => $src['contact_phone'] ?? null,
            'contact_address' => $src['contact_address'] ?? null,
            'social_links' => $socialLinks,
            'nav_items' => $navItems,
            'footer_columns' => $footerCols,
            'footer_copyright' => (string) ($src['footer_copyright'] ?? $defaults['footer_copyright']),
            'privacy_url' => WebsiteUrlValidator::isSafe($src['privacy_url'] ?? null) ? $src['privacy_url'] : null,
            'terms_url' => WebsiteUrlValidator::isSafe($src['terms_url'] ?? null) ? $src['terms_url'] : null,
            'pricing_display_config' => is_array($src['pricing_display_config'] ?? null) ? $src['pricing_display_config'] : $defaults['pricing_display_config'],
            'career_portal_config' => is_array($src['career_portal_config'] ?? null) ? $src['career_portal_config'] : $defaults['career_portal_config'],
            'is_public_lead_collection_enabled' => (bool) ($row->is_public_lead_collection_enabled ?? false),
            'privacy_policy_approved' => (bool) ($row->privacy_policy_approved ?? false),
            'public_pricing_approved' => (bool) ($row->public_pricing_approved ?? false),
            'version' => (int) ($row->version ?? 1),
        ];
    }

    /**
     * Fail-closed privacy governance enforcement (7L-H2.05):
     * Real public lead collection is allowed ONLY when ALL 4 conditions hold:
     * 1. CMS/Lead tables are migrated.
     * 2. is_public_lead_collection_enabled is explicitly true.
     * 3. privacy_policy_approved is explicitly true.
     * 4. A valid published privacy_url is configured.
     */
    public function isPublicLeadCollectionEnabled(): bool
    {
        if (! $this->tablesReady()) {
            return false;
        }

        $settings = $this->getSettings(false);

        return (bool) ($settings['is_public_lead_collection_enabled'] ?? false)
            && (bool) ($settings['privacy_policy_approved'] ?? false)
            && ! empty($settings['privacy_url']);
    }

    public function extractSettingsContentPayload(array $data): array
    {
        return [
            'site_name' => $data['site_name'] ?? 'AEROHR',
            'tagline' => $data['tagline'] ?? 'HRIS untuk bisnis Indonesia',
            'description' => $data['description'] ?? null,
            'default_seo_title' => $data['default_seo_title'] ?? 'AEROHR HRIS',
            'default_seo_description' => $data['default_seo_description'] ?? null,
            'robots_directive' => $data['robots_directive'] ?? 'index, follow',
            'logo_media_id' => $data['logo_media_id'] ?? null,
            'favicon_media_id' => $data['favicon_media_id'] ?? null,
            'og_image_media_id' => $data['og_image_media_id'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'contact_address' => $data['contact_address'] ?? null,
            'social_links' => $data['social_links'] ?? [],
            'nav_items' => $data['nav_items'] ?? [],
            'footer_columns' => $data['footer_columns'] ?? [],
            'footer_copyright' => $data['footer_copyright'] ?? '© 2026 AEROHR',
            'privacy_url' => $data['privacy_url'] ?? null,
            'terms_url' => $data['terms_url'] ?? null,
            'pricing_display_config' => $data['pricing_display_config'] ?? [],
            'career_portal_config' => $data['career_portal_config'] ?? [],
        ];
    }

    /**
     * Load structured homepage sections.
     * When $previewDrafts is FALSE (all public traffic), ONLY published + visible sections are returned.
     * Draft content is strictly isolated and only loaded when explicitly authorized for Superadmin preview.
     *
     * @return array<string, array{visible: bool, sort_order: int, status: string, payload: array}>
     */
    public function getHomepageSections(bool $previewDrafts = false): array
    {
        $defaults = $this->defaultSectionsArray();

        if (! $this->tablesReady()) {
            $out = [];
            foreach ($defaults as $key => $def) {
                $out[$key] = [
                    'visible' => true,
                    'sort_order' => $def['sort_order'],
                    'status' => WebsiteSection::STATUS_PUBLISHED,
                    'payload' => $def['payload'],
                ];
            }

            return $out;
        }

        $this->ensureDefaultsInitialized();

        $rows = WebsiteSection::query()->orderBy('sort_order')->get()->keyBy('section_key');
        $result = [];

        foreach ($defaults as $key => $def) {
            /** @var WebsiteSection|null $row */
            $row = $rows->get($key);
            if (! $row) {
                $result[$key] = [
                    'visible' => true,
                    'sort_order' => $def['sort_order'],
                    'status' => WebsiteSection::STATUS_PUBLISHED,
                    'payload' => $def['payload'],
                ];
                continue;
            }

            if ($previewDrafts) {
                $payload = is_array($row->draft_payload) ? array_replace_recursive($def['payload'], $row->draft_payload) : $def['payload'];
                $result[$key] = [
                    'visible' => (bool) $row->is_visible,
                    'sort_order' => (int) $row->sort_order,
                    'status' => $row->status,
                    'payload' => $payload,
                ];
                continue;
            }

            // Public mode: STRICTLY published_payload only; archived or unpublished sections stay hidden.
            $isPublished = $row->status === WebsiteSection::STATUS_PUBLISHED && is_array($row->published_payload);
            $result[$key] = [
                'visible' => (bool) $row->is_visible && $isPublished,
                'sort_order' => (int) $row->sort_order,
                'status' => $row->status,
                'payload' => $isPublished ? array_replace_recursive($def['payload'], $row->published_payload) : $def['payload'],
            ];
        }

        uasort($result, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        return $result;
    }

    /**
     * Build public pricing cards strictly from the existing authoritative SubscriptionPlan engine.
     * Never hardcodes prices, never overwrites plan prices, and never exposes internal costs or margins.
     *
     * @return list<array<string, mixed>>
     */
    public function getPublicPricingPlans(): array
    {
        if (! Schema::hasTable('subscription_plans')) {
            return [];
        }

        SubscriptionPlan::ensureDefaultTemplates();

        $settings = $this->getSettings();
        $displayConfig = is_array($settings['pricing_display_config'] ?? null) ? $settings['pricing_display_config'] : [];
        // Explicit public publication allowlist: active internal/private plans are NEVER auto-published.
        $publicPlanCodes = array_map('strtolower', (array) ($displayConfig['public_plan_codes'] ?? ['basic', 'professional', 'enterprise']));
        $hiddenCodes = array_map('strtolower', (array) ($displayConfig['hidden_plan_codes'] ?? []));
        $featuredCode = strtolower((string) ($displayConfig['featured_plan_code'] ?? 'professional'));
        $customOrder = (array) ($displayConfig['plan_order'] ?? ['basic', 'professional', 'enterprise']);

        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('price_per_employee')
            ->get();

        $items = [];
        foreach ($plans as $plan) {
            $code = strtolower((string) $plan->code);
            $meta = is_array($plan->pricing_metadata) ? $plan->pricing_metadata : [];
            $isPrivate = ! empty($meta['is_private']) || ! empty($meta['private_negotiated']);
            if ($isPrivate || ! in_array($code, $publicPlanCodes, true) || in_array($code, $hiddenCodes, true)) {
                continue;
            }

            $rate = (int) $plan->price_per_employee;
            $pricingApproved = (bool) ($settings['public_pricing_approved'] ?? false);
            $hasApprovedPublicPrice = $pricingApproved && $rate > 0;
            $supportsCustom = (bool) ($meta['supports_custom_pricing'] ?? false);
            $billingCycles = is_array($meta['billing_cycles'] ?? null) ? array_values($meta['billing_cycles']) : ['monthly', 'annual'];
            $supportsAnnual = in_array('annual', $billingCycles, true);

            // Fail-closed: if public_pricing_approved is false, never expose internal rates publicly
            $pricingMode = $hasApprovedPublicPrice ? 'per_employee' : 'contact_sales';
            if (! empty($displayConfig['contact_sales_codes']) && in_array($code, array_map('strtolower', (array) $displayConfig['contact_sales_codes']), true)) {
                $pricingMode = 'contact_sales';
            }

            // Map actual module_entitlements into safe public capability labels (zero internal metadata)
            $features = $this->publicFeatureLabelsForPlan($plan);

            $orderIndex = array_search($code, $customOrder, true);
            $items[] = [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description,
                'currency' => $plan->currency ?: 'IDR',
                'pricing_mode' => $pricingMode,
                'price_per_employee' => $pricingMode === 'per_employee' ? $rate : null,
                'minimum_monthly_charge' => $pricingMode === 'per_employee' ? (int) $plan->minimum_monthly_charge : null,
                'default_employee_quota' => (int) $plan->default_employee_quota,
                'billing_cycles' => $billingCycles,
                'supports_annual' => $supportsAnnual,
                'supports_custom_pricing' => $supportsCustom,
                'is_featured' => $code === $featuredCode || $code === 'pro',
                'features' => $features,
                'cta_label' => $pricingMode === 'contact_sales' ? 'Hubungi Kami' : ('Pilih ' . $plan->name),
                'sort_order' => $orderIndex === false ? 99 : $orderIndex,
            ];
        }

        usort($items, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        return $items;
    }

    /**
     * Integer-only pricing estimate calculation (zero floating-point money errors).
     * Strictly enforces the same public visibility policy and billing_cycles per plan.
     *
     * @return array<string, mixed>
     */
    public function calculateEstimate(int $employeeCount, string $period = 'month', ?string $packageCode = null): array
    {
        $validPeriod = in_array($period, ['month', 'year'], true) ? $period : 'month';
        $clampedEmployees = max(self::MIN_CALCULATOR_EMPLOYEES, min(self::MAX_CALCULATOR_EMPLOYEES, $employeeCount));
        $multiplier = $validPeriod === 'year' ? 12 : 1;

        $plans = $this->getPublicPricingPlans();
        if ($packageCode !== null && trim($packageCode) !== '') {
            $want = strtolower(trim($packageCode));
            $plans = array_values(array_filter($plans, fn (array $p) => strtolower((string) $p['code']) === $want));
            if ($plans === []) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'package' => 'Paket tidak ditemukan atau tidak tersedia untuk publik.',
                ]);
            }
        }

        $estimates = [];

        foreach ($plans as $plan) {
            if ($plan['pricing_mode'] !== 'per_employee' || $plan['price_per_employee'] === null) {
                $estimates[] = [
                    'code' => $plan['code'],
                    'name' => $plan['name'],
                    'pricing_mode' => 'contact_sales',
                    'monthly_total' => null,
                    'period_total' => null,
                    'display_label' => 'Hubungi Kami',
                ];
                continue;
            }

            if ($validPeriod === 'year' && empty($plan['supports_annual'])) {
                $estimates[] = [
                    'code' => $plan['code'],
                    'name' => $plan['name'],
                    'pricing_mode' => 'per_employee',
                    'currency' => $plan['currency'],
                    'annual_supported' => false,
                    'monthly_total' => $clampedEmployees * (int) $plan['price_per_employee'],
                    'period_total' => null,
                    'display_label' => 'Tahunan tidak tersedia',
                ];
                continue;
            }

            $rate = (int) $plan['price_per_employee'];
            if ($rate > 0 && $clampedEmployees > intdiv(PHP_INT_MAX, max(1, $rate * $multiplier))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'employees' => 'Perhitungan melebihi batas numerik yang didukung.',
                ]);
            }
            $monthlyTotal = $clampedEmployees * $rate;
            $periodTotal = $monthlyTotal * $multiplier;

            $estimates[] = [
                'code' => $plan['code'],
                'name' => $plan['name'],
                'pricing_mode' => 'per_employee',
                'currency' => $plan['currency'],
                'rate_per_employee' => $rate,
                'employee_count' => $clampedEmployees,
                'period' => $validPeriod,
                'annual_supported' => (bool) ($plan['supports_annual'] ?? true),
                'monthly_total' => $monthlyTotal,
                'period_total' => $periodTotal,
                'minimum_monthly_charge' => $plan['minimum_monthly_charge'],
                'display_label' => 'Rp' . number_format($periodTotal, 0, ',', '.'),
            ];
        }

        return [
            'employee_count' => $clampedEmployees,
            'period' => $validPeriod,
            'annual_discount_percent' => 0,
            'note' => 'Estimasi bersifat indikatif, bukan tagihan resmi. Simulasi tahunan = 12 × estimasi bulanan tanpa diskon. Perangkat opsional dan instalasi tidak termasuk.',
            'estimates' => $estimates,
        ];
    }

    /**
     * Query ONLY genuinely published, active, public-scoped vacancies from existing Phase 7J JobOpening.
     * Never exposes drafts, closed vacancies, internal-only vacancies, HR notes, or applicant data.
     */
    public function getPublicVacancies(?string $search = null, ?string $location = null, ?string $employmentType = null, int $limit = 12): Collection
    {
        if (! Schema::hasTable('job_openings')) {
            return collect();
        }

        $today = now()->toDateString();

        $query = JobOpening::query()
            ->with(['tenant:id,name,is_active'])
            ->where('is_open', true)
            ->where(function ($q): void {
                $q->where('status', 'open')->orWhereNull('status');
            })
            ->where(function ($q): void {
                $q->where('publication_scope', 'public')->orWhereNull('publication_scope');
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('opens_at')->orWhereDate('opens_at', '<=', $today);
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('deadline_at')->orWhereDate('deadline_at', '>=', $today);
            })
            ->whereHas('tenant', function ($q): void {
                $q->where('is_active', true);
            });

        if (is_string($search) && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('location', 'like', $term)
                    ->orWhere('employment_type', 'like', $term);
            });
        }

        if (is_string($location) && trim($location) !== '' && strtolower(trim($location)) !== 'all') {
            $query->where('location', trim($location));
        }

        if (is_string($employmentType) && trim($employmentType) !== '' && strtolower(trim($employmentType)) !== 'all') {
            $query->where('employment_type', trim($employmentType));
        }

        return $query->latest('id')->limit($limit)->get();
    }

    public function findPublicVacancy(int $id): ?JobOpening
    {
        if (! Schema::hasTable('job_openings')) {
            return null;
        }

        $today = now()->toDateString();

        return JobOpening::query()
            ->with(['tenant:id,name,is_active', 'department:id,name'])
            ->whereKey($id)
            ->where('is_open', true)
            ->where(function ($q): void {
                $q->where('status', 'open')->orWhereNull('status');
            })
            ->where(function ($q): void {
                $q->where('publication_scope', 'public')->orWhereNull('publication_scope');
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('opens_at')->orWhereDate('opens_at', '<=', $today);
            })
            ->where(function ($q) use ($today): void {
                $q->whereNull('deadline_at')->orWhereDate('deadline_at', '>=', $today);
            })
            ->whereHas('tenant', function ($q): void {
                $q->where('is_active', true);
            })
            ->first();
    }

    /**
     * Published-only articles for public pages.
     */
    public function getPublishedArticles(?string $contentType = null, int $limit = 6): Collection
    {
        if (! $this->tablesReady()) {
            $items = collect($this->defaultArticlesArray());
            if ($contentType !== null) {
                $items = $items->where('content_type', $contentType);
            }

            return $items->take($limit)->map(fn (array $a) => (object) $a)->values();
        }

        $this->ensureDefaultsInitialized();

        $q = WebsiteArticle::query()->published()->with('coverMedia')->orderBy('sort_order')->latest('published_at');
        if ($contentType !== null) {
            $q->where('content_type', $contentType);
        }

        return $q->limit($limit)->get();
    }

    /**
     * Published + visible FAQs for public pages.
     */
    public function getPublishedFaqs(): Collection
    {
        if (! $this->tablesReady()) {
            return collect($this->defaultFaqsArray())->map(fn (array $f) => (object) $f);
        }

        $this->ensureDefaultsInitialized();

        return WebsiteFaq::query()->publishedVisible()->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Save draft payload for a section WITHOUT affecting live published_payload.
     * SQLite-safe atomic conditional UPDATE (WHERE id = ? AND version = ?).
     */
    public function saveSectionDraft(WebsiteSection $section, array $draftPayload, bool $isVisible, int $sortOrder, int $actorId, ?int $expectedVersion = null): WebsiteSection
    {
        return $this->runSqliteSafeWrite(function () use ($section, $draftPayload, $isVisible, $sortOrder, $actorId, $expectedVersion): WebsiteSection {
            $targetVersion = $expectedVersion ?? (int) $section->version;
            $affected = WebsiteSection::query()
                ->where('id', $section->id)
                ->where('version', $targetVersion)
                ->update([
                    'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_visible' => $isVisible,
                    'sort_order' => $sortOrder,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi: section telah diperbarui oleh administrator lain. Muat ulang halaman sebelum menyimpan.');
            }

            $fresh = WebsiteSection::query()->findOrFail($section->id);

            WebsitePublishAudit::create([
                'entity_type' => 'section',
                'entity_id' => $fresh->id,
                'action' => 'draft_saved',
                'actor_id' => $actorId,
                'summary' => 'Simpan draft section: ' . $fresh->section_key . ' (v' . $fresh->version . ')',
                'metadata' => ['section_key' => $fresh->section_key, 'is_visible' => $isVisible, 'sort_order' => $sortOrder, 'version' => $fresh->version],
                'created_at' => now(),
            ]);

            return $fresh;
        });
    }

    /**
     * Explicitly publish draft_payload -> published_payload using SQLite-safe atomic conditional UPDATE.
     */
    public function publishSection(WebsiteSection $section, int $actorId, ?int $expectedVersion = null): WebsiteSection
    {
        return $this->runSqliteSafeWrite(function () use ($section, $actorId, $expectedVersion): WebsiteSection {
            $current = WebsiteSection::query()->findOrFail($section->id);
            $this->assertValidMediaReferences(is_array($current->draft_payload) ? $current->draft_payload : []);
            $targetVersion = $expectedVersion ?? (int) $current->version;

            $affected = WebsiteSection::query()
                ->where('id', $current->id)
                ->where('version', $targetVersion)
                ->update([
                    'previous_published_payload' => $current->published_payload !== null
                        ? json_encode($current->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : null,
                    'published_payload' => json_encode($current->draft_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'status' => WebsiteSection::STATUS_PUBLISHED,
                    'version' => DB::raw('version + 1'),
                    'published_at' => now(),
                    'published_by' => $actorId,
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi saat publikasi: section telah diubah oleh administrator lain.');
            }

            $fresh = WebsiteSection::query()->findOrFail($current->id);

            WebsitePublishAudit::create([
                'entity_type' => 'section',
                'entity_id' => $fresh->id,
                'action' => 'published',
                'actor_id' => $actorId,
                'summary' => 'Publikasikan section: ' . $fresh->section_key . ' (v' . $fresh->version . ')',
                'metadata' => ['section_key' => $fresh->section_key, 'version' => $fresh->version],
                'created_at' => now(),
            ]);

            return $fresh;
        });
    }

    /**
     * Execute a write callback using SQLite BEGIN IMMEDIATE + bounded retry,
     * mapping persistent SQLite lock contention to a controlled HTTP 409 Conflict.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function runSqliteSafeWrite(callable $callback): mixed
    {
        $connection = DB::connection();
        $isSqlite = $connection->getDriverName() === 'sqlite';
        $maxAttempts = 4;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                if ($isSqlite && DB::transactionLevel() === 0) {
                    $pdo = $connection->getPdo();
                    $pdo->exec('PRAGMA busy_timeout = 5000');
                    $pdo->exec('BEGIN IMMEDIATE');
                    try {
                        $result = $callback();
                        $pdo->exec('COMMIT');

                        return $result;
                    } catch (\Throwable $inner) {
                        if ($pdo->inTransaction()) {
                            $pdo->exec('ROLLBACK');
                        }
                        throw $inner;
                    }
                }

                return DB::transaction($callback);
            } catch (QueryException|\PDOException $e) {
                $msg = strtolower($e->getMessage());
                $isLock = str_contains($msg, 'database is locked')
                    || str_contains($msg, 'database table is locked')
                    || str_contains($msg, 'sqlite_busy');
                if (! $isLock) {
                    throw $e;
                }
                if ($attempt < $maxAttempts) {
                    usleep($attempt * 40000);
                    continue;
                }

                throw new ConflictHttpException(
                    'Konten sedang diperbarui oleh proses lain. Silakan muat ulang halaman dan coba lagi.',
                    $e
                );
            }
        }

        throw new ConflictHttpException('Konten sedang diperbarui oleh proses lain. Silakan coba lagi.');
    }

    public function unpublishSection(WebsiteSection $section, int $actorId, ?int $expectedVersion = null): WebsiteSection
    {
        return DB::transaction(function () use ($section, $actorId, $expectedVersion): WebsiteSection {
            $targetVersion = $expectedVersion ?? (int) $section->version;
            $affected = WebsiteSection::query()
                ->where('id', $section->id)
                ->where('version', $targetVersion)
                ->update([
                    'status' => WebsiteSection::STATUS_ARCHIVED,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi saat mengarsipkan section.');
            }

            $fresh = WebsiteSection::query()->findOrFail($section->id);

            WebsitePublishAudit::create([
                'entity_type' => 'section',
                'entity_id' => $fresh->id,
                'action' => 'unpublished',
                'actor_id' => $actorId,
                'summary' => 'Arsipkan / batalkan publikasi section: ' . $fresh->section_key,
                'metadata' => ['section_key' => $fresh->section_key, 'version' => $fresh->version],
                'created_at' => now(),
            ]);

            return $fresh;
        });
    }

    public function restorePreviousSectionVersion(WebsiteSection $section, int $actorId, ?int $expectedVersion = null): bool
    {
        $current = WebsiteSection::query()->findOrFail($section->id);
        if (! is_array($current->previous_published_payload)) {
            return false;
        }

        return DB::transaction(function () use ($current, $actorId, $expectedVersion): bool {
            $targetVersion = $expectedVersion ?? (int) $current->version;
            $prevJson = json_encode($current->previous_published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $curJson = $current->published_payload !== null
                ? json_encode($current->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $affected = WebsiteSection::query()
                ->where('id', $current->id)
                ->where('version', $targetVersion)
                ->update([
                    'draft_payload' => $prevJson,
                    'published_payload' => $prevJson,
                    'previous_published_payload' => $curJson,
                    'status' => WebsiteSection::STATUS_PUBLISHED,
                    'version' => DB::raw('version + 1'),
                    'published_at' => now(),
                    'published_by' => $actorId,
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi saat memulihkan versi sebelumnya.');
            }

            $fresh = WebsiteSection::query()->findOrFail($current->id);

            WebsitePublishAudit::create([
                'entity_type' => 'section',
                'entity_id' => $fresh->id,
                'action' => 'restored',
                'actor_id' => $actorId,
                'summary' => 'Pulihkan versi sebelumnya untuk section: ' . $fresh->section_key,
                'metadata' => ['section_key' => $fresh->section_key, 'version' => $fresh->version],
                'created_at' => now(),
            ]);

            return true;
        });
    }

    private function assertValidMediaReferences(array $payload): void
    {
        foreach ($payload as $key => $val) {
            if (is_array($val)) {
                $this->assertValidMediaReferences($val);
                continue;
            }
            if (is_string($key) && preg_match('/media_id$/i', $key) === 1 && $val !== null && $val !== '') {
                if (! is_numeric($val) || ! \App\Models\WebsiteMedia::query()->whereKey((int) $val)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'media' => 'Referensi media (' . $key . ') tidak ditemukan atau telah dihapus. Publikasi dibatalkan.',
                    ]);
                }
            }
        }
    }

    /**
     * Render structured plain-text / lightweight markdown safely into HTML.
     * Escapes ALL HTML entities first so zero raw HTML, scripts, event handlers,
     * iframes, or unsafe URLs can ever execute.
     */
    public static function renderSafeBody(string $raw): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($raw));
        if ($normalized === '') {
            return '';
        }

        $lines = explode("\n", $normalized);
        $html = [];
        $inUl = false;
        $inOl = false;

        $closeLists = static function () use (&$html, &$inUl, &$inOl): void {
            if ($inUl) {
                $html[] = '</ul>';
                $inUl = false;
            }
            if ($inOl) {
                $html[] = '</ol>';
                $inOl = false;
            }
        };

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '') {
                $closeLists();
                continue;
            }

            if (str_starts_with($trim, '## ')) {
                $closeLists();
                $html[] = '<h3>' . e(trim(substr($trim, 3))) . '</h3>';
                continue;
            }

            if (str_starts_with($trim, '- ') || str_starts_with($trim, '* ')) {
                if ($inOl) {
                    $html[] = '</ol>';
                    $inOl = false;
                }
                if (! $inUl) {
                    $html[] = '<ul>';
                    $inUl = true;
                }
                $html[] = '<li>' . e(trim(substr($trim, 2))) . '</li>';
                continue;
            }

            if (preg_match('/^\d+\.\s+(.+)$/', $trim, $m) === 1) {
                if ($inUl) {
                    $html[] = '</ul>';
                    $inUl = false;
                }
                if (! $inOl) {
                    $html[] = '<ol>';
                    $inOl = true;
                }
                $html[] = '<li>' . e(trim($m[1])) . '</li>';
                continue;
            }

            $closeLists();
            $html[] = '<p>' . e($trim) . '</p>';
        }

        $closeLists();

        return implode("\n", $html);
    }

    /**
     * Controlled synthetic dataset for the 6 interactive Product Showcase modules.
     * Strictly independent of any tenant or production HRIS database records.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getSyntheticShowcaseData(): array
    {
        return [
            'overview' => [
                'tab_label' => 'Ringkasan HR',
                'tab_sub' => 'KPI dan operasional',
                'icon' => 'layout-dashboard',
                'title' => 'Ringkasan HR',
                'subtitle' => 'PT Contoh Nusantara · Data sintetis ilustrasi',
                'metrics' => [
                    ['label' => 'Total karyawan', 'value' => '248', 'sub' => '+8 bergabung bulan ini', 'tone' => 'blue'],
                    ['label' => 'Kehadiran', 'value' => '96%', 'sub' => '238 hadir hari ini', 'tone' => 'green'],
                    ['label' => 'Persetujuan', 'value' => '12', 'sub' => 'Menunggu tindakan', 'tone' => 'amber'],
                ],
                'bars' => [
                    ['label' => 'Finance', 'pct' => 96],
                    ['label' => 'Operations', 'pct' => 92],
                    ['label' => 'Production', 'pct' => 98],
                ],
                'table_title' => 'Aktivitas terbaru',
                'table_headers' => ['Aktivitas', 'Status'],
                'table_rows' => [
                    ['Pengajuan cuti tahunan', ['label' => 'Menunggu', 'tone' => 'wait']],
                    ['Absensi shift A', ['label' => 'Valid', 'tone' => 'ok']],
                    ['Laporan kehadiran bulanan', ['label' => 'Siap cetak', 'tone' => 'neutral']],
                ],
            ],
            'attendance' => [
                'tab_label' => 'Kehadiran',
                'tab_sub' => 'Selfie, GPS dan QR',
                'icon' => 'clock',
                'title' => 'Kehadiran Karyawan',
                'subtitle' => 'Simulasi verifikasi check-in sesuai kebijakan perusahaan',
                'metrics' => [
                    ['label' => 'Hadir', 'value' => '238', 'sub' => '96% dari karyawan', 'tone' => 'green'],
                    ['label' => 'Terlambat', 'value' => '6', 'sub' => 'Perlu ditinjau', 'tone' => 'amber'],
                    ['label' => 'QR pending', 'value' => '4', 'sub' => 'Menunggu konfirmasi HP', 'tone' => 'blue'],
                ],
                'table_title' => 'Log absensi ilustrasi',
                'table_headers' => ['Karyawan', 'Metode', 'Waktu', 'Status'],
                'table_rows' => [
                    ['Ayu S.', 'Selfie + GPS', '07:58', ['label' => 'Valid', 'tone' => 'ok']],
                    ['Dimas N.', 'QR + Selfie', '08:01', ['label' => 'Valid', 'tone' => 'ok']],
                    ['Rizky P.', 'Scan QR (Tahap 1)', '08:03', ['label' => 'Menunggu HP', 'tone' => 'wait']],
                ],
            ],
            'recruitment' => [
                'tab_label' => 'Rekrutmen',
                'tab_sub' => 'Seleksi hingga offering',
                'icon' => 'briefcase',
                'title' => 'Pipeline Rekrutmen',
                'subtitle' => 'HR mengatur seleksi kandidat, assessment online, wawancara & offering',
                'metrics' => [
                    ['label' => 'Pelamar', 'value' => '10', 'sub' => 'Lowongan HR Generalist', 'tone' => 'blue'],
                    ['label' => 'Assessment', 'value' => '5', 'sub' => 'Lolos screening HR', 'tone' => 'blue'],
                    ['label' => 'Offering', 'value' => '1', 'sub' => 'Menunggu konfirmasi', 'tone' => 'green'],
                ],
                'pipeline' => [
                    ['count' => '10', 'label' => 'Pelamar'],
                    ['count' => '5', 'label' => 'Assessment'],
                    ['count' => '2', 'label' => 'Interview'],
                    ['count' => '1', 'label' => 'Offering'],
                ],
                'pipeline_note' => '5 kandidat yang tidak lolos tahap screening menerima pembaruan status secara transparan di dashboard pelamar.',
            ],
            'payroll' => [
                'tab_label' => 'Payroll',
                'tab_sub' => 'Rekap & slip gaji',
                'icon' => 'wallet',
                'title' => 'Payroll & Slip Gaji',
                'subtitle' => 'Simulasi rekap penggajian periode Desember 2026',
                'metrics' => [
                    ['label' => 'Total payroll', 'value' => 'Rp72,3 jt', 'sub' => 'Nilai ilustrasi sintetis', 'tone' => 'blue'],
                    ['label' => 'Slip siap', 'value' => '24', 'sub' => 'Siap ditinjau & cetak PDF', 'tone' => 'green'],
                    ['label' => 'Review', 'value' => '3', 'sub' => 'Menunggu approval', 'tone' => 'amber'],
                ],
                'table_title' => 'Rincian contoh payroll',
                'table_headers' => ['Komponen', 'Jumlah', 'Status'],
                'table_rows' => [
                    ['Gaji pokok', 'Rp65.000.000', ['label' => 'Review', 'tone' => 'wait']],
                    ['Tunjangan', 'Rp7.300.000', ['label' => 'Review', 'tone' => 'wait']],
                    ['Dokumen slip gaji', '24 file PDF', ['label' => 'Siap cetak', 'tone' => 'neutral']],
                ],
            ],
            'division' => [
                'tab_label' => 'Workspace Divisi',
                'tab_sub' => 'Progres dan koordinasi',
                'icon' => 'folder-kanban',
                'title' => 'Workspace Divisi',
                'subtitle' => 'Contoh ringkasan tugas kantor dan permintaan lintas divisi',
                'metrics' => [
                    ['label' => 'Divisi aktif', 'value' => '4', 'sub' => 'Di dalam perusahaan', 'tone' => 'blue'],
                    ['label' => 'Tugas selesai', 'value' => '24', 'sub' => 'Bulan berjalan', 'tone' => 'green'],
                    ['label' => 'Review', 'value' => '3', 'sub' => 'Menunggu Kepala Divisi', 'tone' => 'amber'],
                ],
                'table_title' => 'Pekerjaan divisi ilustrasi',
                'table_headers' => ['Tugas', 'Divisi', 'Status'],
                'table_rows' => [
                    ['Onboarding karyawan baru', 'HR', ['label' => 'Selesai', 'tone' => 'ok']],
                    ['Review SOP operasional', 'Operations', ['label' => 'Review', 'tone' => 'wait']],
                    ['Koordinasi jadwal shift', 'Production', ['label' => 'Berjalan', 'tone' => 'neutral']],
                ],
            ],
            'reports' => [
                'tab_label' => 'Laporan',
                'tab_sub' => 'Dokumen siap cetak',
                'icon' => 'bar-chart-3',
                'title' => 'Laporan & Template Dokumen',
                'subtitle' => 'Ringkasan laporan HR enterprise dan dokumen PDF siap cetak',
                'metrics' => [
                    ['label' => 'Laporan', 'value' => '13', 'sub' => 'Jenis laporan tersedia', 'tone' => 'blue'],
                    ['label' => 'Template', 'value' => '6', 'sub' => 'Dokumen resmi HR', 'tone' => 'blue'],
                    ['label' => 'Siap cetak', 'value' => '8', 'sub' => 'Format PDF A4', 'tone' => 'green'],
                ],
                'table_title' => 'Dokumen contoh terbaru',
                'table_headers' => ['Dokumen', 'Format', 'Status'],
                'table_rows' => [
                    ['Rekap kehadiran bulanan', 'PDF · A4', ['label' => 'Siap cetak', 'tone' => 'ok']],
                    ['Offering letter kandidat', 'PDF · A4', ['label' => 'Draft', 'tone' => 'neutral']],
                    ['Rekap payroll divisi', 'PDF · A4', ['label' => 'Review', 'tone' => 'wait']],
                ],
            ],
        ];
    }

    private function publicFeatureLabelsForPlan(SubscriptionPlan $plan): array
    {
        $modules = is_array($plan->module_entitlements) ? $plan->module_entitlements : [];
        $map = [
            'employees' => 'Database karyawan & ID Card digital',
            'attendance' => 'Absensi selfie, GPS & jadwal kerja',
            'leave' => 'Pengajuan cuti & persetujuan',
            'ess' => 'Portal Employee Self-Service (ESS)',
            'reports_basic' => 'Dashboard & laporan HR standar',
            'payroll' => 'Payroll multi-frekuensi & slip gaji PDF',
            'recruitment' => 'Rekrutmen ATS & assessment online',
            'approvals_configurable' => 'Approval berjenjang yang dapat dikonfigurasi',
            'tasks' => 'Workspace tugas & permintaan lintas divisi',
            'branding' => 'Branding perusahaan & template dokumen',
            'factory_operations' => 'Operasional pabrik, checklist & serah terima shift',
            'attendance_integration' => 'Opsi QR Kiosk & integrasi mesin absensi',
            'reports_advanced' => 'Laporan enterprise & dokumen resmi PDF',
        ];

        $labels = [];
        foreach ($map as $key => $label) {
            if (in_array($key, $modules, true)) {
                $labels[] = $label;
            }
        }

        return array_slice($labels, 0, 6);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return list<array{label: string, url: string, visible: bool, sort_order: int}>
     */
    public function sanitizeNavItems(array $items): array
    {
        $clean = [];
        foreach ($items as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            $url = (string) ($item['url'] ?? '');
            if ($label === '' || ! WebsiteUrlValidator::isSafe($url, true, true)) {
                continue;
            }
            $clean[] = [
                'label' => Str::limit($label, 40, ''),
                'url' => trim($url),
                'visible' => (bool) ($item['visible'] ?? true),
                'sort_order' => (int) ($item['sort_order'] ?? ($idx + 1)),
            ];
        }

        usort($clean, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

        return $clean;
    }

    /**
     * @param array<int, array<string, mixed>> $cols
     * @return list<array{heading: string, links: list<array{label: string, url: string}>}>
     */
    public function sanitizeFooterColumns(array $cols): array
    {
        $clean = [];
        foreach ($cols as $col) {
            if (! is_array($col)) {
                continue;
            }
            $heading = trim((string) ($col['heading'] ?? ''));
            if ($heading === '') {
                continue;
            }
            $links = [];
            foreach ((array) ($col['links'] ?? []) as $link) {
                if (! is_array($link)) {
                    continue;
                }
                $label = trim((string) ($link['label'] ?? ''));
                $url = (string) ($link['url'] ?? '');
                if ($label !== '' && WebsiteUrlValidator::isSafe($url, true, true)) {
                    $links[] = ['label' => Str::limit($label, 50, ''), 'url' => trim($url)];
                }
            }
            if ($links !== []) {
                $clean[] = ['heading' => Str::limit($heading, 50, ''), 'links' => $links];
            }
        }

        return $clean;
    }

    /**
     * @param array<int, array<string, mixed>> $links
     * @return list<array{platform: string, url: string}>
     */
    public function sanitizeSocialLinks(array $links): array
    {
        $clean = [];
        foreach ($links as $item) {
            if (! is_array($item)) {
                continue;
            }
            $platform = trim((string) ($item['platform'] ?? ''));
            $url = (string) ($item['url'] ?? '');
            if ($platform !== '' && WebsiteUrlValidator::isSafe($url, true, false)) {
                $clean[] = ['platform' => Str::limit($platform, 30, ''), 'url' => trim($url)];
            }
        }

        return $clean;
    }

    public function defaultSettingsArray(): array
    {
        return [
            'site_name' => 'AEROHR',
            'tagline' => 'HRIS untuk bisnis Indonesia',
            'description' => 'AEROHR HRIS adalah platform multi-tenant untuk mengelola karyawan, kehadiran, rekrutmen, payroll, operasional kantor & pabrik, serta laporan HR.',
            'default_seo_title' => 'AEROHR HRIS — Platform HRIS Enterprise untuk Bisnis Indonesia',
            'default_seo_description' => 'Kelola karyawan, absensi selfie/GPS/QR, rekrutmen ATS, payroll, operasional pabrik, dan laporan PDF dalam satu ruang kerja terpadu.',
            'robots_directive' => 'index, follow',
            'contact_email' => null,
            'contact_phone' => null,
            'contact_address' => null,
            'social_links' => [],
            'nav_items' => [
                ['label' => 'Beranda', 'url' => '/#home', 'visible' => true, 'sort_order' => 1],
                ['label' => 'Fitur', 'url' => '/#features', 'visible' => true, 'sort_order' => 2],
                ['label' => 'Demo', 'url' => '/#product', 'visible' => true, 'sort_order' => 3],
                ['label' => 'Solusi', 'url' => '/#solutions', 'visible' => true, 'sort_order' => 4],
                ['label' => 'Harga', 'url' => '/#pricing', 'visible' => true, 'sort_order' => 5],
                ['label' => 'Karir', 'url' => '/careers', 'visible' => true, 'sort_order' => 6],
                ['label' => 'Resource', 'url' => '/resources', 'visible' => true, 'sort_order' => 7],
            ],
            'footer_columns' => [
                [
                    'heading' => 'Produk',
                    'links' => [
                        ['label' => 'Fitur HRIS', 'url' => '/#features'],
                        ['label' => 'Paket & Harga', 'url' => '/#pricing'],
                        ['label' => 'Demo Interaktif', 'url' => '/#product'],
                    ],
                ],
                [
                    'heading' => 'Solusi',
                    'links' => [
                        ['label' => 'Perkantoran', 'url' => '/#solutions'],
                        ['label' => 'Manufaktur', 'url' => '/#solutions'],
                    ],
                ],
                [
                    'heading' => 'Karir & Resource',
                    'links' => [
                        ['label' => 'Portal Karir', 'url' => '/careers'],
                        ['label' => 'Blog & Artikel', 'url' => '/resources'],
                        ['label' => 'Dokumentasi', 'url' => '/resources/docs'],
                    ],
                ],
                [
                    'heading' => 'Bantuan',
                    'links' => [
                        ['label' => 'FAQ', 'url' => '/#faq'],
                        ['label' => 'Masuk Portal', 'url' => '/login'],
                        ['label' => 'Request Demo', 'url' => '/#request-demo'],
                    ],
                ],
            ],
            'footer_copyright' => '© 2026 AEROHR',
            'privacy_url' => null,
            'terms_url' => null,
            'pricing_display_config' => [
                'public_plan_codes' => ['basic', 'professional', 'enterprise'],
                'featured_plan_code' => 'professional',
                'hidden_plan_codes' => [],
                'contact_sales_codes' => [],
                'plan_order' => ['basic', 'professional', 'enterprise'],
                'annual_note' => 'Simulasi tahunan = 12 × biaya bulanan, tanpa diskon. Biaya perangkat opsional dan instalasi tidak termasuk.',
            ],
            'career_portal_config' => [
                'show_company_name' => true,
                'enable_applicant_demo' => true,
            ],
            'is_public_lead_collection_enabled' => false,
            'privacy_policy_approved' => false,
            'public_pricing_approved' => false,
        ];
    }

    public function defaultSectionsArray(): array
    {
        return [
            'hero' => [
                'section_type' => 'hero',
                'sort_order' => 1,
                'payload' => [
                    'eyebrow' => 'HRIS untuk bisnis Indonesia',
                    'headline_line_1' => 'Kelola tim lebih mudah.',
                    'headline_line_2' => 'Bertumbuh lebih jauh.',
                    'subtitle' => 'Satu platform untuk mengelola karyawan, kehadiran, rekrutmen, payroll, dan laporan HR — dari hari pertama hingga seterusnya.',
                    'primary_cta_label' => 'Jadwalkan Demo',
                    'primary_cta_url' => '#request-demo',
                    'secondary_cta_label' => 'Lihat Demo Interaktif',
                    'secondary_cta_url' => '#product',
                    'demo_note' => 'Ilustrasi antarmuka · seluruh data pada showcase bersifat sintetis',
                ],
            ],
            'audience' => [
                'section_type' => 'audience',
                'sort_order' => 2,
                'payload' => [
                    'items' => [
                        ['icon' => 'layout-dashboard', 'name' => 'HR & Admin', 'description' => 'Administrasi terpusat'],
                        ['icon' => 'folder-kanban', 'name' => 'Kepala Divisi / Manager', 'description' => 'Pantau aktivitas tim'],
                        ['icon' => 'users', 'name' => 'Karyawan', 'description' => 'Self-service harian'],
                        ['icon' => 'briefcase', 'name' => 'Pelamar', 'description' => 'Lacak status lamaran'],
                    ],
                ],
            ],
            'features' => [
                'section_type' => 'features',
                'sort_order' => 3,
                'payload' => [
                    'eyebrow' => 'FITUR AEROHR',
                    'title' => 'Semua yang tim HR butuhkan, di satu tempat.',
                    'subtitle' => 'Kurangi pekerjaan administratif berulang dan fokus pada orang-orang yang membuat bisnis bergerak.',
                    'cards' => [
                        [
                            'key' => 'attendance',
                            'icon' => 'clock',
                            'title' => 'Absensi yang fleksibel',
                            'description' => 'Pilih selfie dan lokasi GPS, atau alur scan QR dilanjutkan konfirmasi di perangkat karyawan sesuai kebijakan perusahaan.',
                            'variant' => 'wide-blue',
                            'href' => '#product',
                            'visible' => true,
                            'sort_order' => 1,
                        ],
                        [
                            'key' => 'employees',
                            'icon' => 'users',
                            'title' => 'Database karyawan terpadu',
                            'description' => 'Kelola profil, dokumen, struktur organisasi, dan kartu identitas digital dengan verifikasi QR.',
                            'variant' => 'wide',
                            'href' => '#product',
                            'visible' => true,
                            'sort_order' => 2,
                        ],
                        [
                            'key' => 'recruitment',
                            'icon' => 'briefcase',
                            'title' => 'Rekrutmen end-to-end',
                            'description' => 'Lowongan, seleksi kandidat, assessment online, wawancara, hingga offering letter dan transparansi status pelamar.',
                            'variant' => 'standard',
                            'href' => '/careers',
                            'visible' => true,
                            'sort_order' => 3,
                        ],
                        [
                            'key' => 'payroll',
                            'icon' => 'wallet',
                            'title' => 'Payroll & cuti',
                            'description' => 'Kelola pengajuan cuti, persetujuan berjenjang, dan proses penggajian multi-frekuensi dalam alur yang terorganisir.',
                            'variant' => 'standard',
                            'href' => '#product',
                            'visible' => true,
                            'sort_order' => 4,
                        ],
                        [
                            'key' => 'reporting',
                            'icon' => 'bar-chart-3',
                            'title' => 'Reporting & dokumen',
                            'description' => 'Lihat ringkasan HR enterprise dan siapkan laporan PDF serta dokumen resmi dengan format perusahaan.',
                            'variant' => 'standard',
                            'href' => '#product',
                            'visible' => true,
                            'sort_order' => 5,
                        ],
                        [
                            'key' => 'workspace',
                            'icon' => 'folder-kanban',
                            'title' => 'Workspace & koordinasi tim',
                            'description' => 'Pantau tugas tim kantor, permintaan lintas divisi, serta operasional shift dan checklist manufaktur.',
                            'variant' => 'standard',
                            'href' => '#solutions',
                            'visible' => true,
                            'sort_order' => 6,
                        ],
                    ],
                ],
            ],
            'product_showcase' => [
                'section_type' => 'product_showcase',
                'sort_order' => 4,
                'payload' => [
                    'eyebrow' => 'PRODUCT SHOWCASE',
                    'title' => 'Rasakan cara kerja AEROHR.',
                    'subtitle' => 'Jelajahi contoh dashboard setiap modul tanpa perlu login. Pilih modul untuk melihat pengalaman pengguna.',
                    'footer_note' => 'Data sintetis. Tampilan ini adalah simulasi ilustrasi dan tidak mengakses data perusahaan maupun server produksi.',
                ],
            ],
            'industry_solutions' => [
                'section_type' => 'industry_solutions',
                'sort_order' => 5,
                'payload' => [
                    'eyebrow' => 'SOLUSI INDUSTRI',
                    'title' => 'Berbeda industri. Satu pengalaman HR.',
                    'subtitle' => 'Sesuaikan alur operasional dengan karakter dan kebutuhan tim perkantoran maupun pabrik Anda.',
                    'categories' => [
                        'office' => [
                            'label' => 'Perkantoran',
                            'icon' => 'building-2',
                            'title' => 'HR yang mengikuti cara tim kantor bekerja.',
                            'description' => 'Dukung tim kantor dengan pengelolaan karyawan, absensi verifikasi lokasi, cuti, tugas tim, dan kolaborasi antar divisi.',
                            'features' => [
                                'Manajemen karyawan & struktur organisasi',
                                'Absensi selfie dan verifikasi lokasi GPS',
                                'Employee Self-Service (ESS) & pengajuan cuti',
                                'Manajemen tugas tim & permintaan lintas divisi',
                                'Persetujuan berjenjang & kolaborasi departemen',
                            ],
                            'cta_label' => 'Diskusikan kebutuhan Anda',
                            'cta_url' => '#request-demo',
                            'visible' => true,
                            'sort_order' => 1,
                        ],
                        'factory' => [
                            'label' => 'Manufaktur',
                            'icon' => 'factory',
                            'title' => 'Operasional pabrik yang lebih terorganisir.',
                            'description' => 'Dukung tenaga kerja shift dengan penjadwalan, absensi operator, instruksi kerja, checklist operasional, monitoring supervisor, dan serah terima shift.',
                            'features' => [
                                'Penjadwalan shift & absensi operator pabrik',
                                'Opsi QR check-in dua langkah dengan konfirmasi HP',
                                'Instruksi kerja & checklist operasional produksi',
                                'Monitoring supervisor & pelaporan kendala K3',
                                'Serah terima shift terstruktur antar mandor',
                            ],
                            'cta_label' => 'Diskusikan kebutuhan pabrik',
                            'cta_url' => '#request-demo',
                            'visible' => true,
                            'sort_order' => 2,
                        ],
                    ],
                ],
            ],
            'career' => [
                'section_type' => 'career',
                'sort_order' => 6,
                'payload' => [
                    'eyebrow' => 'PORTAL KARIR AEROHR',
                    'title' => 'Peluang karir, lebih mudah ditemukan.',
                    'subtitle' => 'Hubungkan perusahaan dan pelamar melalui satu pengalaman rekrutmen. Temukan lowongan aktif dan pantau progres lamaran secara transparan.',
                    'highlights' => [
                        'Jelajahi lowongan aktif dengan filter posisi dan lokasi.',
                        'Lihat tahapan screening, assessment online, wawancara, dan offering.',
                        'Status pelamar diperbarui secara konsisten sesuai keputusan HR.',
                    ],
                    'demo_cta_label' => 'Coba Dashboard Pelamar',
                ],
            ],
            'pricing' => [
                'section_type' => 'pricing',
                'sort_order' => 7,
                'payload' => [
                    'eyebrow' => 'PAKET & SIMULASI HARGA',
                    'title' => 'Mulai dari kebutuhan Anda.',
                    'subtitle' => 'Simulasikan estimasi biaya berdasarkan jumlah karyawan dari konfigurasi paket aktif platform AEROHR.',
                ],
            ],
            'resources' => [
                'section_type' => 'resources',
                'sort_order' => 8,
                'payload' => [
                    'eyebrow' => 'RESOURCE CENTER',
                    'title' => 'Wawasan untuk tim yang terus berkembang.',
                    'subtitle' => 'Pelajari alur HR digital, panduan penggunaan setiap portal, dan standar dokumentasi operasional.',
                    'docs_title' => 'Dokumentasi & panduan AEROHR',
                    'docs_subtitle' => 'Mulai mengenal alur penggunaan setiap portal dengan panduan terstruktur.',
                ],
            ],
            'faq' => [
                'section_type' => 'faq',
                'sort_order' => 9,
                'payload' => [
                    'eyebrow' => 'FAQ',
                    'title' => 'Masih ada pertanyaan?',
                    'subtitle' => 'Kenali AEROHR lebih dekat sebelum memilih paket untuk perusahaan Anda.',
                    'cta_label' => 'Tanyakan melalui Demo',
                ],
            ],
            'cta' => [
                'section_type' => 'cta',
                'sort_order' => 10,
                'payload' => [
                    'title' => 'Waktu untuk bekerja lebih cerdas.',
                    'subtitle' => 'Lihat bagaimana AEROHR membantu tim Anda mengelola operasional HR secara terpadu, aman, dan terukur.',
                    'button_label' => 'Request Demo',
                    'button_url' => '#request-demo',
                ],
            ],
        ];
    }

    public function defaultArticlesArray(): array
    {
        return [
            [
                'content_type' => WebsiteArticle::TYPE_BLOG,
                'category' => 'Absensi',
                'title' => 'Merancang absensi digital yang sesuai kebutuhan tim',
                'slug' => 'merancang-absensi-digital-sesuai-kebutuhan-tim',
                'excerpt' => 'Kenali pilihan verifikasi selfie, GPS, dan opsi QR dua langkah untuk menentukan alur kehadiran yang paling praktis bagi operasional.',
                'body' => "Mulailah dari kebijakan perusahaan dan lingkungan kerja. Tim kantor umumnya cukup menggunakan selfie dan verifikasi lokasi GPS, sedangkan area pabrik dapat memilih opsi scanner QR sebagai tahap awal.\n\n## Alur verifikasi dua langkah\n1. Karyawan memindai kartu identitas QR pada perangkat kiosk bersama.\n2. Karyawan menerima permintaan konfirmasi di perangkat pribadi masing-masing.\n3. Selfie dan lokasi GPS diverifikasi sebelum log kehadiran dicatat.\n\nScanner QR bersifat opsional dan dapat disesuaikan dengan kebijakan masing-masing perusahaan.",
                'seo_title' => 'Merancang Absensi Digital yang Sesuai Kebutuhan Tim | AEROHR',
                'seo_description' => 'Panduan memilih alur absensi selfie, GPS, dan verifikasi QR dua langkah untuk perkantoran maupun pabrik.',
                'sort_order' => 1,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_BLOG,
                'category' => 'Rekrutmen',
                'title' => 'Menyusun proses seleksi kandidat yang transparan',
                'slug' => 'menyusun-proses-seleksi-kandidat-yang-transparan',
                'excerpt' => 'Bangun tahapan rekrutmen dengan status yang jelas bagi HR dan pelamar, mulai dari lamaran hingga offering letter.',
                'body' => "Pisahkan proses rekrutmen ke dalam tahapan lamaran, screening, assessment online, wawancara, dan offering. HR tetap memegang kendali penuh atas setiap keputusan seleksi.\n\n## Contoh alur terstruktur\n- Kandidat melamar melalui portal karir resmi perusahaan.\n- HR melakukan screening dan mengirim undangan assessment kepada kandidat terpilih.\n- Kandidat yang lolos maupun belum lolos menerima pembaruan status yang jelas pada dashboard pelamar.\n- Offering letter diterbitkan secara resmi dalam format PDF perusahaan.",
                'seo_title' => 'Menyusun Proses Seleksi Kandidat yang Transparan | AEROHR',
                'seo_description' => 'Cara membangun pipeline rekrutmen terstruktur dari screening, assessment online, wawancara hingga offering.',
                'sort_order' => 2,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_BLOG,
                'category' => 'Reporting',
                'title' => 'Membuat standar laporan HR siap cetak',
                'slug' => 'membuat-standar-laporan-hr-siap-cetak',
                'excerpt' => 'Jaga konsistensi data, identitas perusahaan, periode laporan, dan persetujuan dalam setiap dokumen HR berbentuk PDF.',
                'body' => "Tetapkan standar ukuran kertas A4, margin rapi, kop perusahaan, judul laporan, periode data, serta penanda halaman agar laporan HR mudah diaudit.\n\n## Kontrol kualitas dokumen HR\n- Gunakan template perusahaan yang konsisten untuk surat keterangan, offering letter, dan slip gaji.\n- Pastikan setiap dokumen resmi memiliki nomor referensi dan jejak verifikasi.\n- Periksa ringkasan angka sebelum dibagikan kepada manajemen.",
                'seo_title' => 'Membuat Standar Laporan HR Siap Cetak | AEROHR',
                'seo_description' => 'Praktik terbaik menstandarkan laporan HR enterprise dan dokumen PDF perusahaan.',
                'sort_order' => 3,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_DOCUMENTATION,
                'category' => 'HR & Superadmin',
                'title' => 'Panduan HR & Administrasi Perusahaan',
                'slug' => 'panduan-hr-dan-administrasi-perusahaan',
                'excerpt' => 'Langkah inti mengelola profil karyawan, kebijakan absensi, rekrutmen ATS, payroll, dan laporan HR.',
                'body' => "Panduan ringkas bagi tim HR dan Admin perusahaan dalam mengoperasikan AEROHR.\n\n## Alur Utama HR\n1. Kelola struktur departemen, jabatan, dan profil karyawan beserta ID Card digital.\n2. Konfigurasikan kebijakan absensi (selfie, geofence GPS, atau opsi QR dua langkah).\n3. Tinjau pengajuan cuti, lembur, dan klaim pada Pusat Persetujuan.\n4. Kelola lowongan, screening kandidat, assessment online, dan offering.\n5. Jalankan proses payroll multi-frekuensi dan terbitkan laporan PDF resmi.",
                'seo_title' => 'Panduan HR & Administrasi Perusahaan | Dokumentasi AEROHR',
                'seo_description' => 'Dokumentasi operasional HR Manager dan HR Staff di platform AEROHR.',
                'sort_order' => 1,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_DOCUMENTATION,
                'category' => 'Manager',
                'title' => 'Panduan Kepala Divisi & Manager',
                'slug' => 'panduan-kepala-divisi-dan-manager',
                'excerpt' => 'Pantau kehadiran tim, tinjau persetujuan tingkat pertama, dan koordinasikan tugas divisi.',
                'body' => "Kepala Divisi dan Manager menggunakan AEROHR untuk memantau operasional tim harian.\n\n## Tanggung Jawab Utama\n1. Pantau kehadiran dan jadwal kerja anggota divisi.\n2. Berikan persetujuan L1 untuk pengajuan cuti, lembur, dan klaim.\n3. Kelola tugas tim kantor dan permintaan lintas divisi.\n4. Evaluasi kinerja tim secara berkala.",
                'seo_title' => 'Panduan Kepala Divisi & Manager | Dokumentasi AEROHR',
                'seo_description' => 'Dokumentasi alur kerja Kepala Divisi dan Manager di AEROHR.',
                'sort_order' => 2,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_GUIDE,
                'category' => 'Karyawan',
                'title' => 'Panduan Portal Karyawan (ESS)',
                'slug' => 'panduan-portal-karyawan-ess',
                'excerpt' => 'Cara melakukan check-in absensi, mengajukan cuti/lembur, melihat ID Card digital, dan mengunduh slip gaji.',
                'body' => "Portal Employee Self-Service (ESS) dirancang ringkas dan ramah perangkat seluler.\n\n## Aktivitas Harian Karyawan\n1. Buka dashboard ESS untuk melihat jadwal kerja dan status kehadiran.\n2. Lakukan absensi sesuai kebijakan perusahaan (selfie + GPS atau konfirmasi QR).\n3. Ajukan cuti, lembur, atau klaim melalui menu Pengajuan Saya.\n4. Akses Kartu Identitas Digital dan unduh slip gaji PDF pribadi.",
                'seo_title' => 'Panduan Portal Karyawan (ESS) | Dokumentasi AEROHR',
                'seo_description' => 'Panduan penggunaan Employee Self-Service AEROHR untuk karyawan.',
                'sort_order' => 3,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_GUIDE,
                'category' => 'Pelamar',
                'title' => 'Panduan Portal Pelamar Kerja',
                'slug' => 'panduan-portal-pelamar-kerja',
                'excerpt' => 'Cara mencari lowongan aktif, melengkapi profil kandidat, mengikuti assessment online, dan memantau status lamaran.',
                'body' => "Pelamar dapat memantau setiap tahapan rekrutmen secara transparan melalui Portal Pelamar.\n\n## Tahapan Pelamar\n1. Pilih lowongan aktif pada Portal Karir dan baca persyaratannya.\n2. Daftar atau masuk akun pelamar lalu lengkapi profil serta berkas.\n3. Pantau status screening secara langsung di dashboard pelamar.\n4. Ikuti assessment online dan jadwal wawancara apabila terpilih.\n5. Tinjau dan tanggapi offering letter apabila diterbitkan oleh HR.",
                'seo_title' => 'Panduan Portal Pelamar Kerja | Dokumentasi AEROHR',
                'seo_description' => 'Panduan melamar kerja dan memantau status seleksi di AEROHR.',
                'sort_order' => 4,
            ],
            [
                'content_type' => WebsiteArticle::TYPE_GUIDE,
                'category' => 'Manufaktur',
                'title' => 'Panduan Operator & Mandor Pabrik',
                'slug' => 'panduan-operator-dan-mandor-pabrik',
                'excerpt' => 'Alur instruksi kerja, checklist operasional produksi, pelaporan K3, dan serah terima shift pabrik.',
                'body' => "Modul operasional pabrik memisahkan alur kerja operator lapangan dari manajemen tugas perkantoran.\n\n## Alur Shift Pabrik\n1. Operator melihat instruksi kerja aktif pada shift berjalan.\n2. Mengisi checklist operasional produksi beserta catatan kendala bila ada.\n3. Melaporkan insiden atau temuan keselamatan kerja (K3).\n4. Mandor melakukan verifikasi checklist dan serah terima shift berikutnya.",
                'seo_title' => 'Panduan Operator & Mandor Pabrik | Dokumentasi AEROHR',
                'seo_description' => 'Dokumentasi operasional shift, checklist produksi, K3, dan serah terima shift di AEROHR.',
                'sort_order' => 5,
            ],
        ];
    }

    public function defaultFaqsArray(): array
    {
        return [
            [
                'category' => 'Umum',
                'question' => 'Apa itu AEROHR?',
                'answer' => 'AEROHR adalah platform HRIS SaaS multi-tenant untuk menyatukan pengelolaan karyawan, absensi, rekrutmen, payroll, operasional kantor & pabrik, serta laporan HR dalam satu ruang kerja.',
                'sort_order' => 1,
            ],
            [
                'category' => 'Industri',
                'question' => 'Industri apa saja yang didukung oleh AEROHR?',
                'answer' => 'AEROHR mendukung operasional perusahaan perkantoran (manajemen tugas, proyek, permintaan lintas divisi) maupun manufaktur/pabrik (penjadwalan shift, instruksi kerja, checklist produksi, K3, dan serah terima shift).',
                'sort_order' => 2,
            ],
            [
                'category' => 'Absensi',
                'question' => 'Apakah semua perusahaan wajib menggunakan scanner QR?',
                'answer' => 'Tidak. Scanner QR merupakan opsi tambahan. Perusahaan dapat memilih alur absensi selfie dan verifikasi GPS, atau alur scan QR dua langkah yang dikonfirmasi pada perangkat karyawan.',
                'sort_order' => 3,
            ],
            [
                'category' => 'Absensi',
                'question' => 'Bagaimana cara kerja verifikasi kehadiran di AEROHR?',
                'answer' => 'Setiap perusahaan dapat mengatur kebijakan kehadiran sendiri, termasuk radius geofence lokasi kantor/pabrik, verifikasi selfie, serta opsi verifikasi dua langkah melalui perangkat kiosk QR.',
                'sort_order' => 4,
            ],
            [
                'category' => 'Rekrutmen',
                'question' => 'Bagaimana proses rekrutmen bagi HR dan pelamar?',
                'answer' => 'HR memublikasikan lowongan, melakukan screening kandidat, mengundang assessment online, menjadwalkan wawancara, hingga menerbitkan offering letter. Pelamar dapat memantau status lamarannya secara transparan di dashboard pelamar.',
                'sort_order' => 5,
            ],
            [
                'category' => 'Harga',
                'question' => 'Bagaimana cara perhitungan biaya langganan?',
                'answer' => 'Biaya langganan dihitung berdasarkan paket aktif dan jumlah karyawan sesuai konfigurasi paket platform. Kalkulator di halaman harga memberikan estimasi indikatif bulanan dan tahunan tanpa biaya tersembunyi.',
                'sort_order' => 6,
            ],
            [
                'category' => 'Demo',
                'question' => 'Bagaimana cara meminta demo AEROHR?',
                'answer' => 'Klik tombol Request Demo di navigasi atau bagian harga, isi data kontak bisnis Anda, dan permintaan Anda akan tersimpan aman di sistem untuk ditindaklanjuti oleh tim AEROHR.',
                'sort_order' => 7,
            ],
        ];
    }
}
