<?php

namespace App\Http\Controllers;

use App\Models\WebsiteArticle;
use App\Models\WebsiteFaq;
use App\Models\WebsiteLead;
use App\Models\WebsiteMedia;
use App\Models\WebsitePublishAudit;
use App\Models\WebsiteSection;
use App\Models\WebsiteSetting;
use App\Services\WebsiteContentService;
use App\Services\WebsiteMediaService;
use App\Services\WebsiteUrlValidator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperadminWebsiteController extends Controller
{
    public function __construct(
        private readonly WebsiteContentService $contentService,
        private readonly WebsiteMediaService $mediaService,
    ) {}

    public function overview(Request $request): View
    {
        $tablesReady = $this->contentService->tablesReady();
        if ($tablesReady) {
            $this->contentService->ensureDefaultsInitialized((int) $request->user()->id);
        }

        $totalLeads = $tablesReady ? WebsiteLead::query()->count() : 0;
        $newLeads = $tablesReady ? WebsiteLead::query()->where('status', WebsiteLead::STATUS_NEW)->count() : 0;
        $followedUpLeads = $tablesReady ? WebsiteLead::query()->where('status', '!=', WebsiteLead::STATUS_NEW)->count() : 0;

        $totalSections = $tablesReady ? WebsiteSection::query()->count() : 0;
        $publishedSections = $tablesReady ? WebsiteSection::query()->where('status', WebsiteSection::STATUS_PUBLISHED)->where('is_visible', true)->count() : 0;
        $publishedArticles = $tablesReady ? WebsiteArticle::query()->published()->count() : 0;
        $publishedFaqs = $tablesReady ? WebsiteFaq::query()->publishedVisible()->count() : 0;
        $publishedTotal = $publishedSections + $publishedArticles + $publishedFaqs;

        $publicVacanciesCount = $this->contentService->getPublicVacancies(null, null, null, 200)->count();
        $recentAudits = $tablesReady
            ? WebsitePublishAudit::query()->with('actor:id,name')->latest('id')->limit(12)->get()
            : collect();
        $recentLeads = $tablesReady
            ? WebsiteLead::query()->latest('id')->limit(6)->get()
            : collect();

        return view('superadmin.website.overview', [
            'tablesReady' => $tablesReady,
            'metrics' => [
                'total_leads' => $totalLeads,
                'new_leads' => $newLeads,
                'followed_up_leads' => $followedUpLeads,
                'published_content' => $publishedTotal,
                'active_sections' => $publishedSections,
                'total_sections' => $totalSections,
                'published_articles' => $publishedArticles,
                'published_faqs' => $publishedFaqs,
                'public_vacancies' => $publicVacanciesCount,
            ],
            'recentAudits' => $recentAudits,
            'recentLeads' => $recentLeads,
        ]);
    }

    public function sections(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $sections = WebsiteSection::query()->with(['updater:id,name', 'publisher:id,name'])->orderBy('sort_order')->get();
        $activeKey = (string) $request->query('section', $sections->first()?->section_key ?? 'hero');
        $activeSection = $sections->firstWhere('section_key', $activeKey) ?? $sections->first();
        $mediaItems = WebsiteMedia::query()->latest('id')->limit(30)->get();
        $plans = $this->contentService->getPublicPricingPlans();

        return view('superadmin.website.sections', [
            'sections' => $sections,
            'activeSection' => $activeSection,
            'mediaItems' => $mediaItems,
            'plans' => $plans,
        ]);
    }

    public function saveSectionDraft(Request $request, WebsiteSection $section): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);

        $validated = $request->validate([
            'sort_order' => ['required', 'integer', 'min:1', 'max:99'],
            'is_visible' => ['nullable', 'boolean'],
            'payload_json' => ['nullable', 'string', 'max:65000'],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'headline_line_1' => ['nullable', 'string', 'max:160'],
            'headline_line_2' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'primary_cta_label' => ['nullable', 'string', 'max:80'],
            'primary_cta_url' => ['nullable', 'string', 'max:255'],
            'secondary_cta_label' => ['nullable', 'string', 'max:80'],
            'secondary_cta_url' => ['nullable', 'string', 'max:255'],
            'button_label' => ['nullable', 'string', 'max:80'],
            'button_url' => ['nullable', 'string', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'demo_note' => ['nullable', 'string', 'max:220'],
            'footer_note' => ['nullable', 'string', 'max:320'],
        ]);

        $payload = is_array($section->draft_payload) ? $section->draft_payload : [];

        if (! empty($validated['payload_json'])) {
            $decoded = json_decode($validated['payload_json'], true);
            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['payload_json' => 'Format JSON struktur section tidak valid.']);
            }
            $this->validatePayloadUrlsRecursive($decoded);
            $payload = $decoded;
        } else {
            foreach (['eyebrow', 'headline_line_1', 'headline_line_2', 'title', 'subtitle', 'primary_cta_label', 'secondary_cta_label', 'button_label', 'cta_label', 'demo_note', 'footer_note'] as $field) {
                if ($request->has($field)) {
                    $payload[$field] = trim((string) $request->input($field));
                }
            }
            foreach (['primary_cta_url', 'secondary_cta_url', 'button_url'] as $urlField) {
                if ($request->filled($urlField)) {
                    $urlVal = (string) $request->input($urlField);
                    if (! WebsiteUrlValidator::isSafe($urlVal, true, true)) {
                        throw ValidationException::withMessages([$urlField => 'URL tujuan tidak aman atau tidak valid.']);
                    }
                    $payload[$urlField] = trim($urlVal);
                }
            }
        }

        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : null;

        $this->contentService->saveSectionDraft(
            $section,
            $payload,
            $request->boolean('is_visible'),
            (int) $validated['sort_order'],
            (int) $request->user()->id,
            $expectedVersion
        );

        return redirect()
            ->route('superadmin.website.sections', ['section' => $section->section_key])
            ->with('status', 'Draft section "' . $section->section_key . '" disimpan tanpa mengubah tampilan publik.');
    }

    public function publishSection(Request $request, WebsiteSection $section): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : null;
        $this->contentService->publishSection($section, (int) $request->user()->id, $expectedVersion);

        return redirect()
            ->route('superadmin.website.sections', ['section' => $section->section_key])
            ->with('status', 'Section "' . $section->section_key . '" berhasil dipublikasikan ke website publik.');
    }

    public function unpublishSection(Request $request, WebsiteSection $section): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $this->contentService->unpublishSection($section, (int) $request->user()->id);

        return redirect()
            ->route('superadmin.website.sections', ['section' => $section->section_key])
            ->with('status', 'Publikasi section "' . $section->section_key . '" telah diarsipkan / disembunyikan.');
    }

    public function restoreSection(Request $request, WebsiteSection $section): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $restored = $this->contentService->restorePreviousSectionVersion($section, (int) $request->user()->id);

        return redirect()
            ->route('superadmin.website.sections', ['section' => $section->section_key])
            ->with('status', $restored ? 'Versi publikasi sebelumnya berhasil dipulihkan.' : 'Belum ada versi publikasi sebelumnya untuk dipulihkan.');
    }

    /**
     * Authenticated Superadmin-only draft preview of the landing page.
     * Public visitors can NEVER access this endpoint (protected by account:superadmin).
     * Explicit no-store and noindex headers prevent shared/proxy caching.
     */
    public function previewHomepage(Request $request): Response
    {
        $this->ensureReadyOrAbort($request);

        $settings = $this->contentService->getSettings(true);
        $sections = $this->contentService->getHomepageSections(true);
        $plans = $this->contentService->getPublicPricingPlans();
        $vacancies = $this->contentService->getPublicVacancies(null, null, null, 6);
        $blogArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_BLOG, 3);
        $docArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_DOCUMENTATION, 3);
        $guideArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_GUIDE, 3);
        $faqs = $this->contentService->getPublishedFaqs();
        $showcaseModules = $this->contentService->getSyntheticShowcaseData();

        $html = view('landing', [
            'isPreviewMode' => true,
            'settings' => $settings,
            'sections' => $sections,
            'plans' => $plans,
            'vacancies' => $vacancies,
            'vacancyLocations' => $vacancies->pluck('location')->filter()->unique()->values(),
            'blogArticles' => $blogArticles,
            'docArticles' => $docArticles,
            'guideArticles' => $guideArticles,
            'faqs' => $faqs,
            'showcaseModules' => $showcaseModules,
            'leadCollectionEnabled' => false,
            'seoTitle' => '[PREVIEW DRAFT] ' . $settings['default_seo_title'],
            'seoDescription' => $settings['default_seo_description'],
            'canonicalUrl' => url('/'),
        ])->render();

        return response($html, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function articles(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $type = (string) $request->query('type', 'all');
        $query = WebsiteArticle::query()->with('coverMedia')->orderBy('sort_order')->latest('id');
        if (in_array($type, [WebsiteArticle::TYPE_BLOG, WebsiteArticle::TYPE_DOCUMENTATION, WebsiteArticle::TYPE_GUIDE], true)) {
            $query->where('content_type', $type);
        }

        $editId = $request->integer('edit');
        $editing = $editId > 0 ? WebsiteArticle::query()->find($editId) : null;

        return view('superadmin.website.articles', [
            'articles' => $query->paginate(15)->withQueryString(),
            'activeType' => $type,
            'editing' => $editing,
            'mediaItems' => WebsiteMedia::query()->latest('id')->limit(30)->get(),
        ]);
    }

    public function storeArticle(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);

        $validated = $request->validate([
            'content_type' => ['required', 'in:blog,documentation,guide'],
            'category' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160', 'regex:/^[a-z0-9-]+$/', 'unique:website_articles,slug'],
            'excerpt' => ['required', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:50000'],
            'cover_media_id' => ['nullable', 'integer', 'exists:website_media,id'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $slug = ! empty($validated['slug']) ? $validated['slug'] : Str::slug($validated['title']);
        if (WebsiteArticle::query()->where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }

        $actorId = (int) $request->user()->id;
        $isPublished = $validated['status'] === WebsiteArticle::STATUS_PUBLISHED;

        $article = DB::transaction(function () use ($validated, $slug, $actorId, $isPublished): WebsiteArticle {
            $art = WebsiteArticle::create([
                'content_type' => $validated['content_type'],
                'category' => trim($validated['category']),
                'title' => trim($validated['title']),
                'slug' => $slug,
                'excerpt' => trim($validated['excerpt']),
                'body' => $validated['body'],
                'cover_media_id' => $validated['cover_media_id'] ?? null,
                'seo_title' => $validated['seo_title'] ?? null,
                'seo_description' => $validated['seo_description'] ?? null,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'status' => $validated['status'],
                'published_at' => $isPublished ? now() : null,
                'author_id' => $actorId,
                'published_by' => $isPublished ? $actorId : null,
            ]);

            WebsitePublishAudit::create([
                'entity_type' => 'article',
                'entity_id' => $art->id,
                'action' => $isPublished ? 'published' : 'draft_saved',
                'actor_id' => $actorId,
                'summary' => ($isPublished ? 'Buat & publikasikan artikel: ' : 'Simpan draft artikel: ') . $art->title,
                'metadata' => ['slug' => $art->slug, 'content_type' => $art->content_type],
                'created_at' => now(),
            ]);

            return $art;
        });

        return redirect()->route('superadmin.website.articles')->with('status', 'Konten "' . $article->title . '" berhasil disimpan.');
    }

    public function updateArticle(Request $request, WebsiteArticle $article): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);

        $validated = $request->validate([
            'content_type' => ['required', 'in:blog,documentation,guide'],
            'category' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9-]+$/', Rule::unique('website_articles', 'slug')->ignore($article->id)],
            'excerpt' => ['required', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:50000'],
            'cover_media_id' => ['nullable', 'integer', 'exists:website_media,id'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);

        $actorId = (int) $request->user()->id;
        $isPublished = $validated['status'] === WebsiteArticle::STATUS_PUBLISHED;
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : null;

        $draftPayload = [
            'content_type' => $validated['content_type'],
            'category' => trim($validated['category']),
            'title' => trim($validated['title']),
            'slug' => $validated['slug'],
            'excerpt' => trim($validated['excerpt']),
            'body' => $validated['body'],
            'cover_media_id' => $validated['cover_media_id'] ?? null,
            'seo_title' => $validated['seo_title'] ?? null,
            'seo_description' => $validated['seo_description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];

        DB::transaction(function () use ($article, $validated, $draftPayload, $actorId, $isPublished, $expectedVersion): void {
            $fresh = WebsiteArticle::query()->findOrFail($article->id);
            $targetVersion = $expectedVersion ?? (int) $fresh->version;

            // If an already-published article is edited as draft, preserve live published content untouched!
            if ($fresh->status === WebsiteArticle::STATUS_PUBLISHED && $validated['status'] === WebsiteArticle::STATUS_DRAFT) {
                $affected = WebsiteArticle::query()
                    ->where('id', $fresh->id)
                    ->where('version', $targetVersion)
                    ->update([
                        'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'version' => DB::raw('version + 1'),
                        'updated_at' => now(),
                    ]);
                if ($affected !== 1) {
                    abort(409, 'Konflik versi terdeteksi: artikel telah diperbarui oleh administrator lain.');
                }

                $updated = WebsiteArticle::query()->findOrFail($fresh->id);
                WebsitePublishAudit::create([
                    'entity_type' => 'article',
                    'entity_id' => $updated->id,
                    'action' => 'draft_saved',
                    'actor_id' => $actorId,
                    'summary' => 'Simpan revisi draft artikel (live tetap utuh): ' . $updated->title,
                    'metadata' => ['slug' => $updated->slug, 'version' => $updated->version],
                    'created_at' => now(),
                ]);

                return;
            }

            $previousPublished = $isPublished ? ($fresh->published_payload ?? [
                'title' => $fresh->title,
                'excerpt' => $fresh->excerpt,
                'body' => $fresh->body,
                'cover_media_id' => $fresh->cover_media_id,
            ]) : $fresh->previous_published_payload;

            $affected = WebsiteArticle::query()
                ->where('id', $fresh->id)
                ->where('version', $targetVersion)
                ->update([
                    'content_type' => $draftPayload['content_type'],
                    'category' => $draftPayload['category'],
                    'title' => $draftPayload['title'],
                    'slug' => $draftPayload['slug'],
                    'excerpt' => $draftPayload['excerpt'],
                    'body' => $draftPayload['body'],
                    'cover_media_id' => $draftPayload['cover_media_id'],
                    'seo_title' => $draftPayload['seo_title'],
                    'seo_description' => $draftPayload['seo_description'],
                    'sort_order' => $draftPayload['sort_order'],
                    'status' => $validated['status'],
                    'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'published_payload' => $isPublished
                        ? json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : ($fresh->published_payload !== null ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null),
                    'previous_published_payload' => $previousPublished !== null ? json_encode($previousPublished, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'version' => DB::raw('version + 1'),
                    'published_at' => $isPublished ? ($fresh->published_at ?? now()) : $fresh->published_at,
                    'published_by' => $isPublished ? $actorId : $fresh->published_by,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi: artikel telah diperbarui oleh administrator lain.');
            }

            $updated = WebsiteArticle::query()->findOrFail($fresh->id);
            WebsitePublishAudit::create([
                'entity_type' => 'article',
                'entity_id' => $updated->id,
                'action' => $isPublished ? 'published' : ($validated['status'] === WebsiteArticle::STATUS_ARCHIVED ? 'archived' : 'draft_saved'),
                'actor_id' => $actorId,
                'summary' => 'Perbarui konten (' . $validated['status'] . '): ' . $updated->title,
                'metadata' => ['slug' => $updated->slug, 'version' => $updated->version],
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.articles')->with('status', 'Konten "' . $article->title . '" berhasil diperbarui.');
    }

    public function faqs(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $faqs = WebsiteFaq::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('superadmin.website.faqs', ['faqs' => $faqs]);
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:4000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['required', 'in:draft,published,archived'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $actorId = (int) $request->user()->id;
        $faq = WebsiteFaq::create([
            'category' => trim($validated['category']),
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'status' => $validated['status'],
            'is_visible' => $request->boolean('is_visible', true),
            'published_at' => $validated['status'] === WebsiteFaq::STATUS_PUBLISHED ? now() : null,
            'updated_by' => $actorId,
        ]);

        WebsitePublishAudit::create([
            'entity_type' => 'faq',
            'entity_id' => $faq->id,
            'action' => $faq->status === WebsiteFaq::STATUS_PUBLISHED ? 'published' : 'draft_saved',
            'actor_id' => $actorId,
            'summary' => 'Tambah FAQ: ' . Str::limit($faq->question, 80),
            'created_at' => now(),
        ]);

        return redirect()->route('superadmin.website.faqs')->with('status', 'FAQ berhasil ditambahkan.');
    }

    public function updateFaq(Request $request, WebsiteFaq $faq): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:4000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['required', 'in:draft,published,archived'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $actorId = (int) $request->user()->id;
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : null;
        $draftPayload = [
            'category' => trim($validated['category']),
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];

        DB::transaction(function () use ($faq, $validated, $draftPayload, $actorId, $expectedVersion, $request): void {
            $fresh = WebsiteFaq::query()->findOrFail($faq->id);
            $targetVersion = $expectedVersion ?? (int) $fresh->version;

            if ($fresh->status === WebsiteFaq::STATUS_PUBLISHED && $validated['status'] === WebsiteFaq::STATUS_DRAFT) {
                $affected = WebsiteFaq::query()
                    ->where('id', $fresh->id)
                    ->where('version', $targetVersion)
                    ->update([
                        'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'version' => DB::raw('version + 1'),
                        'updated_by' => $actorId,
                        'updated_at' => now(),
                    ]);
                if ($affected !== 1) {
                    abort(409, 'Konflik versi terdeteksi: FAQ telah diperbarui oleh administrator lain.');
                }

                WebsitePublishAudit::create([
                    'entity_type' => 'faq',
                    'entity_id' => $fresh->id,
                    'action' => 'draft_saved',
                    'actor_id' => $actorId,
                    'summary' => 'Simpan revisi draft FAQ (live tetap utuh): ' . Str::limit($fresh->question, 80),
                    'created_at' => now(),
                ]);

                return;
            }

            $isPub = $validated['status'] === WebsiteFaq::STATUS_PUBLISHED;
            $affected = WebsiteFaq::query()
                ->where('id', $fresh->id)
                ->where('version', $targetVersion)
                ->update([
                    'category' => $draftPayload['category'],
                    'question' => $draftPayload['question'],
                    'answer' => $draftPayload['answer'],
                    'sort_order' => $draftPayload['sort_order'],
                    'status' => $validated['status'],
                    'is_visible' => $request->boolean('is_visible'),
                    'draft_payload' => json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'published_payload' => $isPub
                        ? json_encode($draftPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : ($fresh->published_payload !== null ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null),
                    'previous_published_payload' => $isPub && $fresh->published_payload !== null
                        ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        : ($fresh->previous_published_payload !== null ? json_encode($fresh->previous_published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null),
                    'version' => DB::raw('version + 1'),
                    'published_at' => $isPub ? ($fresh->published_at ?? now()) : $fresh->published_at,
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);
            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi: FAQ telah diperbarui oleh administrator lain.');
            }

            WebsitePublishAudit::create([
                'entity_type' => 'faq',
                'entity_id' => $fresh->id,
                'action' => $isPub ? 'published' : 'draft_saved',
                'actor_id' => $actorId,
                'summary' => 'Perbarui FAQ: ' . Str::limit($draftPayload['question'], 80),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.faqs')->with('status', 'FAQ berhasil diperbarui.');
    }

    public function media(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $items = WebsiteMedia::query()->with('uploader:id,name')->latest('id')->paginate(20);

        return view('superadmin.website.media', ['items' => $items]);
    }

    public function uploadMedia(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:3072'],
            'alt_text' => ['required', 'string', 'min:2', 'max:255'],
            'caption' => ['nullable', 'string', 'max:255'],
            'approve_public' => ['nullable', 'boolean'],
        ]);

        $this->mediaService->storePublicImage(
            $request->file('file'),
            $validated['alt_text'],
            $validated['caption'] ?? null,
            (int) $request->user()->id,
            $request->boolean('approve_public', false)
        );

        return redirect()->route('superadmin.website.media')->with('status', 'Aset media berhasil diverifikasi, diproses ulang, dan disimpan.');
    }

    public function approveMedia(Request $request, WebsiteMedia $media): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $approve = $request->boolean('approve', true);
        $this->mediaService->setPublicApproval($media, $approve, (int) $request->user()->id);

        return redirect()->route('superadmin.website.media')->with('status', $approve ? 'Media disetujui untuk akses publik.' : 'Media ditarik kembali ke mode draft.');
    }

    public function previewMedia(Request $request, WebsiteMedia $media): Response
    {
        $this->ensureReadyOrAbort($request);
        abort_unless(str_starts_with($media->storage_path, 'website-media/') && ! str_contains($media->storage_path, '..'), 404);
        $disk = \Illuminate\Support\Facades\Storage::disk($media->disk);
        abort_unless($disk->exists($media->storage_path), 404);

        return response($disk->get($media->storage_path), 200, [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function deleteMedia(Request $request, WebsiteMedia $media): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $this->mediaService->deleteIfUnreferenced($media, (int) $request->user()->id);

        return redirect()->route('superadmin.website.media')->with('status', 'Aset media berhasil dihapus.');
    }

    public function leads(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));

        $query = WebsiteLead::query()->with('lastStatusChanger:id,name')->latest('id');
        if ($status !== 'all' && array_key_exists($status, WebsiteLead::STATUSES)) {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(function ($q) use ($term): void {
                $q->where('reference_code', 'like', $term)
                    ->orWhere('contact_name', 'like', $term)
                    ->orWhere('company_name', 'like', $term)
                    ->orWhere('business_email', 'like', $term);
            });
        }

        return view('superadmin.website.leads', [
            'leads' => $query->paginate(20)->withQueryString(),
            'statuses' => WebsiteLead::STATUSES,
            'activeStatus' => $status,
            'search' => $search,
        ]);
    }

    public function updateLead(Request $request, WebsiteLead $lead): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(WebsiteLead::STATUSES))],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $actorId = (int) $request->user()->id;
        $oldStatus = $lead->status;

        DB::transaction(function () use ($lead, $validated, $actorId, $oldStatus): void {
            $lead->update([
                'status' => $validated['status'],
                'internal_notes' => $validated['internal_notes'] ?? null,
                'last_status_changed_by' => $actorId,
                'last_status_changed_at' => now(),
            ]);

            WebsitePublishAudit::create([
                'entity_type' => 'lead',
                'entity_id' => $lead->id,
                'action' => 'lead_updated',
                'actor_id' => $actorId,
                'summary' => 'Update lead ' . $lead->reference_code . ': ' . $oldStatus . ' -> ' . $validated['status'],
                'metadata' => ['old_status' => $oldStatus, 'new_status' => $validated['status']],
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.leads')->with('status', 'Status lead ' . $lead->reference_code . ' berhasil diperbarui.');
    }

    public function exportLeadsCsv(Request $request): Response
    {
        $this->ensureReadyOrAbort($request);
        $leads = WebsiteLead::query()->latest('id')->limit(1000)->get();

        $escapeCsv = static function (?string $v): string {
            $val = (string) ($v ?? '');
            // Neutralize spreadsheet formula triggers even when preceded by whitespace/control chars
            if ($val !== '' && preg_match('/^[\s\x00-\x1F]*[=+\-@\t\r]/', $val) === 1) {
                $val = "'" . $val;
            }

            return '"' . str_replace('"', '""', $val) . '"';
        };

        $lines = ['Reference,Tanggal,Nama Kontak,Perusahaan,Email,Telepon,Industri,Karyawan,Paket,Status'];
        foreach ($leads as $l) {
            $lines[] = implode(',', [
                $escapeCsv($l->reference_code),
                $escapeCsv(optional($l->created_at)->format('Y-m-d H:i')),
                $escapeCsv($l->contact_name),
                $escapeCsv($l->company_name),
                $escapeCsv($l->business_email),
                $escapeCsv($l->phone),
                $escapeCsv($l->industry),
                (int) $l->employee_count,
                $escapeCsv($l->package_interest),
                $escapeCsv($l->status),
            ]);
        }

        return response(implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aerohr-demo-leads-' . now()->format('Ymd') . '.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function settings(Request $request): View
    {
        $this->ensureReadyOrAbort($request);
        $setting = WebsiteSetting::query()->first();
        $mediaItems = WebsiteMedia::query()->latest('id')->limit(30)->get();

        return view('superadmin.website.settings', [
            'setting' => $setting,
            'mediaItems' => $mediaItems,
            'plans' => $this->contentService->getPublicPricingPlans(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);

        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:120'],
            'tagline' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:600'],
            'default_seo_title' => ['required', 'string', 'max:160'],
            'default_seo_description' => ['nullable', 'string', 'max:320'],
            'robots_directive' => ['required', Rule::in(['index, follow', 'noindex, nofollow', 'index, nofollow'])],
            'logo_media_id' => ['nullable', 'integer', 'exists:website_media,id'],
            'favicon_media_id' => ['nullable', 'integer', 'exists:website_media,id'],
            'og_image_media_id' => ['nullable', 'integer', 'exists:website_media,id'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:60'],
            'contact_address' => ['nullable', 'string', 'max:255'],
            'footer_copyright' => ['required', 'string', 'max:160'],
            'privacy_url' => ['nullable', 'string', 'max:255'],
            'terms_url' => ['nullable', 'string', 'max:255'],
            'nav_items_json' => ['nullable', 'string', 'max:20000'],
            'footer_columns_json' => ['nullable', 'string', 'max:20000'],
            'social_links_json' => ['nullable', 'string', 'max:10000'],
        ]);

        foreach (['privacy_url', 'terms_url'] as $uField) {
            if (! empty($validated[$uField]) && ! WebsiteUrlValidator::isSafe($validated[$uField], true, false)) {
                throw ValidationException::withMessages([$uField => 'URL tidak aman atau tidak valid.']);
            }
        }

        $setting = WebsiteSetting::query()->firstOrFail();

        $navItems = $setting->nav_items;
        if ($request->filled('nav_items_json')) {
            $decodedNav = json_decode((string) $request->input('nav_items_json'), true);
            if (! is_array($decodedNav)) {
                throw ValidationException::withMessages(['nav_items_json' => 'Format JSON navigasi tidak valid.']);
            }
            foreach ($decodedNav as $idx => $item) {
                if (! is_array($item) || ! WebsiteUrlValidator::isSafe((string) ($item['url'] ?? ''), true, true)) {
                    throw ValidationException::withMessages(['nav_items_json' => 'URL navigasi pada item #' . ($idx + 1) . ' tidak aman atau ditolak.']);
                }
            }
            $navItems = $this->contentService->sanitizeNavItems($decodedNav);
        }

        $footerCols = $setting->footer_columns;
        if ($request->filled('footer_columns_json')) {
            $decodedFooter = json_decode((string) $request->input('footer_columns_json'), true);
            if (! is_array($decodedFooter)) {
                throw ValidationException::withMessages(['footer_columns_json' => 'Format JSON footer tidak valid.']);
            }
            $this->validatePayloadUrlsRecursive($decodedFooter);
            $footerCols = $this->contentService->sanitizeFooterColumns($decodedFooter);
        }

        $socialLinks = $setting->social_links;
        if ($request->filled('social_links_json')) {
            $decodedSocial = json_decode((string) $request->input('social_links_json'), true);
            if (! is_array($decodedSocial)) {
                throw ValidationException::withMessages(['social_links_json' => 'Format JSON tautan sosial tidak valid.']);
            }
            foreach ($decodedSocial as $idx => $item) {
                if (! is_array($item) || ! WebsiteUrlValidator::isSafe((string) ($item['url'] ?? ''), true, false)) {
                    throw ValidationException::withMessages(['social_links_json' => 'URL sosial pada item #' . ($idx + 1) . ' tidak aman atau ditolak.']);
                }
            }
            $socialLinks = $this->contentService->sanitizeSocialLinks($decodedSocial);
        }

        $actorId = (int) $request->user()->id;
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : null;
        $saveMode = (string) $request->input('save_mode', 'draft'); // 'draft' (isolated) or 'publish'

        $contentPayload = $this->contentService->extractSettingsContentPayload([
            'site_name' => trim($validated['site_name']),
            'tagline' => trim($validated['tagline']),
            'description' => $validated['description'] ?? null,
            'default_seo_title' => trim($validated['default_seo_title']),
            'default_seo_description' => $validated['default_seo_description'] ?? null,
            'robots_directive' => $validated['robots_directive'],
            'logo_media_id' => $validated['logo_media_id'] ?? null,
            'favicon_media_id' => $validated['favicon_media_id'] ?? null,
            'og_image_media_id' => $validated['og_image_media_id'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'contact_address' => $validated['contact_address'] ?? null,
            'footer_copyright' => trim($validated['footer_copyright']),
            'privacy_url' => $validated['privacy_url'] ?? null,
            'terms_url' => $validated['terms_url'] ?? null,
            'nav_items' => $navItems,
            'footer_columns' => $footerCols,
            'social_links' => $socialLinks,
            'pricing_display_config' => $setting->pricing_display_config,
            'career_portal_config' => $setting->career_portal_config,
        ]);

        DB::transaction(function () use ($setting, $contentPayload, $actorId, $expectedVersion, $saveMode, $request): void {
            $fresh = WebsiteSetting::query()->findOrFail($setting->id);
            $targetVersion = $expectedVersion ?? (int) $fresh->version;

            // Operational security/privacy flags take effect immediately (fail-closed governance)
            $securityCols = [
                'is_public_lead_collection_enabled' => $request->has('is_public_lead_collection_enabled')
                    ? $request->boolean('is_public_lead_collection_enabled')
                    : (bool) $fresh->is_public_lead_collection_enabled,
                'privacy_policy_approved' => $request->has('privacy_policy_approved')
                    ? $request->boolean('privacy_policy_approved')
                    : (bool) $fresh->privacy_policy_approved,
                'public_pricing_approved' => $request->has('public_pricing_approved')
                    ? $request->boolean('public_pricing_approved')
                    : (bool) $fresh->public_pricing_approved,
            ];

            $payloadJson = json_encode($contentPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($saveMode === 'draft') {
                // Draft mode: ONLY updates draft_payload + security flags; live published_payload stays untouched!
                $affected = WebsiteSetting::query()
                    ->where('id', $fresh->id)
                    ->where('version', $targetVersion)
                    ->update(array_merge($securityCols, [
                        'draft_payload' => $payloadJson,
                        'version' => DB::raw('version + 1'),
                        'updated_by' => $actorId,
                        'updated_at' => now(),
                    ]));
                if ($affected !== 1) {
                    abort(409, 'Konflik versi terdeteksi: pengaturan website telah diperbarui oleh administrator lain.');
                }

                $updated = WebsiteSetting::query()->findOrFail($fresh->id);
                WebsitePublishAudit::create([
                    'entity_type' => 'setting',
                    'entity_id' => $updated->id,
                    'action' => 'draft_saved',
                    'actor_id' => $actorId,
                    'summary' => 'Simpan draft pengaturan website (publik belum berubah, v' . $updated->version . ')',
                    'created_at' => now(),
                ]);

                return;
            }

            $prevJson = $fresh->published_payload !== null
                ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $affected = WebsiteSetting::query()
                ->where('id', $fresh->id)
                ->where('version', $targetVersion)
                ->update(array_merge($securityCols, [
                    'site_name' => $contentPayload['site_name'],
                    'tagline' => $contentPayload['tagline'],
                    'description' => $contentPayload['description'],
                    'default_seo_title' => $contentPayload['default_seo_title'],
                    'default_seo_description' => $contentPayload['default_seo_description'],
                    'robots_directive' => $contentPayload['robots_directive'],
                    'logo_media_id' => $contentPayload['logo_media_id'],
                    'favicon_media_id' => $contentPayload['favicon_media_id'],
                    'og_image_media_id' => $contentPayload['og_image_media_id'],
                    'contact_email' => $contentPayload['contact_email'],
                    'contact_phone' => $contentPayload['contact_phone'],
                    'contact_address' => $contentPayload['contact_address'],
                    'footer_copyright' => $contentPayload['footer_copyright'],
                    'privacy_url' => $contentPayload['privacy_url'],
                    'terms_url' => $contentPayload['terms_url'],
                    'nav_items' => json_encode($contentPayload['nav_items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'footer_columns' => json_encode($contentPayload['footer_columns'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'social_links' => json_encode($contentPayload['social_links'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'draft_payload' => $payloadJson,
                    'published_payload' => $payloadJson,
                    'previous_published_payload' => $prevJson,
                    'status' => 'published',
                    'published_at' => now(),
                    'published_by' => $actorId,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]));

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi: pengaturan website telah diperbarui oleh administrator lain.');
            }

            $updated = WebsiteSetting::query()->findOrFail($fresh->id);
            WebsitePublishAudit::create([
                'entity_type' => 'setting',
                'entity_id' => $updated->id,
                'action' => 'published',
                'actor_id' => $actorId,
                'summary' => 'Publikasikan pengaturan umum, navigasi, SEO & footer website publik (v' . $updated->version . ')',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.settings')->with('status', $saveMode === 'draft'
            ? 'Draft pengaturan website disimpan tanpa mengubah tampilan publik.'
            : 'Pengaturan website publik, navigasi, SEO, dan footer berhasil dipublikasikan.');
    }

    public function publishSettings(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $setting = WebsiteSetting::query()->firstOrFail();
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : (int) $setting->version;
        $actorId = (int) $request->user()->id;

        DB::transaction(function () use ($setting, $expectedVersion, $actorId): void {
            $fresh = WebsiteSetting::query()->findOrFail($setting->id);
            $draft = is_array($fresh->draft_payload) ? $fresh->draft_payload : $this->contentService->defaultSettingsArray();
            $draftJson = json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $prevJson = $fresh->published_payload !== null
                ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $affected = WebsiteSetting::query()
                ->where('id', $fresh->id)
                ->where('version', $expectedVersion)
                ->update([
                    'site_name' => $draft['site_name'] ?? $fresh->site_name,
                    'tagline' => $draft['tagline'] ?? $fresh->tagline,
                    'description' => $draft['description'] ?? $fresh->description,
                    'default_seo_title' => $draft['default_seo_title'] ?? $fresh->default_seo_title,
                    'default_seo_description' => $draft['default_seo_description'] ?? $fresh->default_seo_description,
                    'robots_directive' => $draft['robots_directive'] ?? $fresh->robots_directive,
                    'footer_copyright' => $draft['footer_copyright'] ?? $fresh->footer_copyright,
                    'privacy_url' => $draft['privacy_url'] ?? $fresh->privacy_url,
                    'terms_url' => $draft['terms_url'] ?? $fresh->terms_url,
                    'published_payload' => $draftJson,
                    'previous_published_payload' => $prevJson,
                    'status' => 'published',
                    'published_at' => now(),
                    'published_by' => $actorId,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi saat publikasi pengaturan website.');
            }

            WebsitePublishAudit::create([
                'entity_type' => 'setting',
                'entity_id' => $fresh->id,
                'action' => 'published',
                'actor_id' => $actorId,
                'summary' => 'Publikasikan draft pengaturan website',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.settings')->with('status', 'Draft pengaturan website berhasil dipublikasikan.');
    }

    /**
     * Restore previous published settings content ONLY.
     * NEVER reactivates revoked privacy_policy_approved, is_public_lead_collection_enabled, or public_pricing_approved!
     */
    public function restoreSettings(Request $request): RedirectResponse
    {
        $this->ensureReadyOrAbort($request);
        $setting = WebsiteSetting::query()->firstOrFail();
        $expectedVersion = $request->filled('expected_version') ? $request->integer('expected_version') : (int) $setting->version;
        $actorId = (int) $request->user()->id;

        if (! is_array($setting->previous_published_payload)) {
            return redirect()->route('superadmin.website.settings')->with('status', 'Belum ada versi pengaturan sebelumnya untuk dipulihkan.');
        }

        DB::transaction(function () use ($setting, $expectedVersion, $actorId): void {
            $fresh = WebsiteSetting::query()->findOrFail($setting->id);
            $prev = $fresh->previous_published_payload;
            $prevJson = json_encode($prev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $curJson = $fresh->published_payload !== null
                ? json_encode($fresh->published_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;

            $affected = WebsiteSetting::query()
                ->where('id', $fresh->id)
                ->where('version', $expectedVersion)
                ->update([
                    'site_name' => $prev['site_name'] ?? $fresh->site_name,
                    'tagline' => $prev['tagline'] ?? $fresh->tagline,
                    'description' => $prev['description'] ?? $fresh->description,
                    'default_seo_title' => $prev['default_seo_title'] ?? $fresh->default_seo_title,
                    'default_seo_description' => $prev['default_seo_description'] ?? $fresh->default_seo_description,
                    'footer_copyright' => $prev['footer_copyright'] ?? $fresh->footer_copyright,
                    'draft_payload' => $prevJson,
                    'published_payload' => $prevJson,
                    'previous_published_payload' => $curJson,
                    'version' => DB::raw('version + 1'),
                    'updated_by' => $actorId,
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                abort(409, 'Konflik versi terdeteksi saat memulihkan pengaturan website.');
            }

            WebsitePublishAudit::create([
                'entity_type' => 'setting',
                'entity_id' => $fresh->id,
                'action' => 'restored',
                'actor_id' => $actorId,
                'summary' => 'Pulihkan versi pengaturan konten sebelumnya (flag privasi & keamanan tetap dipertahankan)',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('superadmin.website.settings')->with('status', 'Versi pengaturan sebelumnya berhasil dipulihkan tanpa mengubah status persetujuan privasi/keamanan.');
    }

    private function ensureReadyOrAbort(Request $request): void
    {
        abort_unless($this->contentService->tablesReady(), 503, 'Tabel CMS Website belum dimigrasi pada database ini.');
        $this->contentService->ensureDefaultsInitialized((int) $request->user()->id);
    }

    private function validatePayloadUrlsRecursive(array $data): void
    {
        foreach ($data as $key => $val) {
            if (is_array($val)) {
                $this->validatePayloadUrlsRecursive($val);
                continue;
            }
            if (is_string($val) && is_string($key) && preg_match('/(url|href)$/i', $key) === 1 && trim($val) !== '') {
                if (! WebsiteUrlValidator::isSafe($val, true, true)) {
                    throw ValidationException::withMessages([
                        'payload_json' => 'URL tidak aman terdeteksi pada field "' . $key . '".',
                    ]);
                }
            }
        }
    }
}
