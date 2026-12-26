<?php

namespace App\Http\Controllers;

use App\Models\WebsiteArticle;
use App\Models\WebsiteLead;
use App\Models\WebsiteMedia;
use App\Models\WebsitePublishAudit;
use App\Services\WebsiteContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PublicWebsiteController extends Controller
{
    public function __construct(
        private readonly WebsiteContentService $contentService,
    ) {}

    public function landing(Request $request): View
    {
        $settings = $this->contentService->getSettings();
        $sections = $this->contentService->getHomepageSections(false);
        $plans = $this->contentService->getPublicPricingPlans();
        $vacancies = $this->contentService->getPublicVacancies(null, null, null, 6);
        $vacancyLocations = $vacancies->pluck('location')->filter()->unique()->values();
        $blogArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_BLOG, 3);
        $docArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_DOCUMENTATION, 3);
        $guideArticles = $this->contentService->getPublishedArticles(WebsiteArticle::TYPE_GUIDE, 3);
        $faqs = $this->contentService->getPublishedFaqs();
        $showcaseModules = $this->contentService->getSyntheticShowcaseData();

        return view('landing', [
            'isPreviewMode' => false,
            'settings' => $settings,
            'sections' => $sections,
            'plans' => $plans,
            'vacancies' => $vacancies,
            'vacancyLocations' => $vacancyLocations,
            'blogArticles' => $blogArticles,
            'docArticles' => $docArticles,
            'guideArticles' => $guideArticles,
            'faqs' => $faqs,
            'showcaseModules' => $showcaseModules,
            'leadCollectionEnabled' => $this->contentService->isPublicLeadCollectionEnabled(),
            'seoTitle' => $settings['default_seo_title'],
            'seoDescription' => $settings['default_seo_description'],
            'canonicalUrl' => url('/'),
        ]);
    }

    public function careers(Request $request): View
    {
        $settings = $this->contentService->getSettings();
        $search = trim((string) $request->query('q', ''));
        $location = trim((string) $request->query('location', ''));
        $employmentType = trim((string) $request->query('type', ''));

        $vacancies = $this->contentService->getPublicVacancies(
            $search !== '' ? $search : null,
            $location !== '' ? $location : null,
            $employmentType !== '' ? $employmentType : null,
            30
        );

        $allPublic = $this->contentService->getPublicVacancies(null, null, null, 100);
        $locations = $allPublic->pluck('location')->filter()->unique()->sort()->values();
        $employmentTypes = $allPublic->pluck('employment_type')->filter()->unique()->sort()->values();

        return view('public.careers.index', [
            'settings' => $settings,
            'vacancies' => $vacancies,
            'locations' => $locations,
            'employmentTypes' => $employmentTypes,
            'filters' => [
                'q' => $search,
                'location' => $location,
                'type' => $employmentType,
            ],
            'seoTitle' => 'Portal Karir — ' . $settings['site_name'],
            'seoDescription' => 'Temukan lowongan kerja aktif yang dipublikasikan secara resmi melalui platform ' . $settings['site_name'] . '.',
            'canonicalUrl' => route('public.careers.index'),
        ]);
    }

    public function careerShow(int $jobOpening): View
    {
        $vacancy = $this->contentService->findPublicVacancy($jobOpening);
        abort_if($vacancy === null, 404);

        $settings = $this->contentService->getSettings();

        return view('public.careers.show', [
            'settings' => $settings,
            'vacancy' => $vacancy,
            'seoTitle' => $vacancy->title . ' — Portal Karir ' . $settings['site_name'],
            'seoDescription' => Str::limit(strip_tags((string) ($vacancy->description ?: 'Detail lowongan ' . $vacancy->title)), 155),
            'canonicalUrl' => route('public.careers.show', ['jobOpening' => $vacancy->id]),
        ]);
    }

    /**
     * Preserve selected public vacancy context safely across existing applicant login flow.
     * Strictly validates that the vacancy is currently open & public; never accepts user-supplied redirect URLs.
     */
    public function careerApplyIntent(Request $request, int $jobOpening): RedirectResponse
    {
        $vacancy = $this->contentService->findPublicVacancy($jobOpening);
        abort_if($vacancy === null, 404);

        $targetUrl = route('applicant.dashboard', ['vacancy' => $vacancy->id]);

        if ($request->user() && $request->user()->roleSlug() === 'applicant') {
            return redirect()->to($targetUrl);
        }

        $request->session()->put('url.intended', $targetUrl);

        return redirect()->route('login');
    }

    public function resources(Request $request): View
    {
        $settings = $this->contentService->getSettings();
        $type = (string) $request->query('type', 'all');
        $allowedTypes = ['all', WebsiteArticle::TYPE_BLOG, WebsiteArticle::TYPE_DOCUMENTATION, WebsiteArticle::TYPE_GUIDE];
        if (! in_array($type, $allowedTypes, true)) {
            $type = 'all';
        }

        if ($this->contentService->tablesReady()) {
            $this->contentService->ensureDefaultsInitialized();
            $query = WebsiteArticle::query()->published()->with('coverMedia')->orderBy('sort_order')->latest('published_at');
            if ($type !== 'all') {
                $query->where('content_type', $type);
            }
            $articles = $query->paginate(9)->withQueryString();
        } else {
            $articles = collect($this->contentService->defaultArticlesArray())
                ->when($type !== 'all', fn ($c) => $c->where('content_type', $type))
                ->map(fn (array $a) => (object) $a)
                ->values();
        }

        return view('public.resources.index', [
            'settings' => $settings,
            'articles' => $articles,
            'activeType' => $type,
            'seoTitle' => 'Resource Center — ' . $settings['site_name'],
            'seoDescription' => 'Artikel HRIS, dokumentasi produk, dan panduan penggunaan portal ' . $settings['site_name'] . '.',
            'canonicalUrl' => route('public.resources.index'),
        ]);
    }

    public function docs(Request $request): View
    {
        $settings = $this->contentService->getSettings();

        if ($this->contentService->tablesReady()) {
            $this->contentService->ensureDefaultsInitialized();
            $docs = WebsiteArticle::query()
                ->published()
                ->whereIn('content_type', [WebsiteArticle::TYPE_DOCUMENTATION, WebsiteArticle::TYPE_GUIDE])
                ->orderBy('sort_order')
                ->latest('published_at')
                ->paginate(12);
        } else {
            $docs = collect($this->contentService->defaultArticlesArray())
                ->whereIn('content_type', [WebsiteArticle::TYPE_DOCUMENTATION, WebsiteArticle::TYPE_GUIDE])
                ->map(fn (array $a) => (object) $a)
                ->values();
        }

        return view('public.resources.index', [
            'settings' => $settings,
            'articles' => $docs,
            'activeType' => WebsiteArticle::TYPE_DOCUMENTATION,
            'isDocsPage' => true,
            'seoTitle' => 'Dokumentasi & Panduan — ' . $settings['site_name'],
            'seoDescription' => 'Panduan penggunaan AEROHR untuk HR, Manager, Karyawan, Pelamar, dan Operator Pabrik.',
            'canonicalUrl' => route('public.resources.docs'),
        ]);
    }

    public function articleShow(string $slug): View
    {
        $settings = $this->contentService->getSettings();

        if ($this->contentService->tablesReady()) {
            $this->contentService->ensureDefaultsInitialized();
            $article = WebsiteArticle::query()
                ->published()
                ->with('coverMedia')
                ->where('slug', $slug)
                ->first();
        } else {
            $found = collect($this->contentService->defaultArticlesArray())->firstWhere('slug', $slug);
            $article = $found ? (object) $found : null;
        }

        abort_if($article === null, 404);

        $renderedBody = WebsiteContentService::renderSafeBody((string) $article->body);

        return view('public.resources.show', [
            'settings' => $settings,
            'article' => $article,
            'renderedBody' => $renderedBody,
            'seoTitle' => ($article->seo_title ?: $article->title) . ' — ' . $settings['site_name'],
            'seoDescription' => $article->seo_description ?: $article->excerpt,
            'canonicalUrl' => route('public.resources.show', ['slug' => $article->slug]),
        ]);
    }

    public function calculatePricing(Request $request): JsonResponse
    {
        $rawEmp = $request->query('employees');
        if (is_string($rawEmp) && preg_match('/^\d+$/', trim($rawEmp)) !== 1) {
            return response()->json([
                'message' => 'Jumlah karyawan harus berupa bilangan bulat positif.',
                'errors' => ['employees' => ['Jumlah karyawan harus berupa bilangan bulat positif.']],
            ], 422);
        }

        $validated = $request->validate([
            'employees' => ['required', 'integer', 'min:' . WebsiteContentService::MIN_CALCULATOR_EMPLOYEES, 'max:' . WebsiteContentService::MAX_CALCULATOR_EMPLOYEES],
            'period' => ['nullable', 'in:month,year'],
            'package' => ['nullable', 'string', 'max:64'],
        ]);

        return response()->json(
            $this->contentService->calculateEstimate(
                (int) $validated['employees'],
                (string) ($validated['period'] ?? 'month'),
                isset($validated['package']) ? (string) $validated['package'] : null
            )
        );
    }

    public function submitDemoRequest(Request $request): JsonResponse|RedirectResponse
    {
        // Honeypot spam mitigation: silently reject bots filling hidden trap field
        if (filled($request->input('website_hp'))) {
            $msg = 'Permintaan demo tidak dapat diproses.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->withErrors(['demo' => $msg]);
        }

        if (! Schema::hasTable('website_leads') || ! $this->contentService->isPublicLeadCollectionEnabled()) {
            $msg = 'Pengumpulan permintaan demo publik sedang dinonaktifkan atau belum diaktifkan pada database saat ini.';
            if ($request->expectsJson()) {
                return response()->json(['status' => 'unavailable', 'message' => $msg], 503);
            }

            return back()->withErrors(['demo' => $msg]);
        }

        // Normalize string inputs prior to validation (rejects whitespace-only values)
        $request->merge([
            'contact_name' => trim((string) $request->input('contact_name', '')),
            'company_name' => trim((string) $request->input('company_name', '')),
            'business_email' => strtolower(trim((string) $request->input('business_email', ''))),
            'phone' => trim((string) $request->input('phone', '')),
            'package_interest' => trim((string) $request->input('package_interest', '')),
            'message' => trim((string) $request->input('message', '')),
        ]);

        // Enforce the exact same public package visibility policy on Request Demo package_interest
        $allowedPackages = array_merge(
            ['Belum menentukan'],
            collect($this->contentService->getPublicPricingPlans())->pluck('name')->all()
        );

        $validated = $request->validate([
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'company_name' => ['required', 'string', 'min:2', 'max:160'],
            'business_email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]*$/'],
            'industry' => ['required', 'string', 'in:Perkantoran,Manufaktur,Ritel & Distribusi,Jasa & Konsultan,Lainnya'],
            'employee_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'package_interest' => ['required', 'string', 'max:80', \Illuminate\Validation\Rule::in($allowedPackages)],
            'message' => ['nullable', 'string', 'max:1500'],
            'privacy_acknowledged' => ['required', 'accepted'],
        ], [
            'privacy_acknowledged.accepted' => 'Anda harus menyetujui pernyataan privasi sebelum mengirim permintaan demo.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, tanda +, -, atau tanda kurung.',
            'package_interest.in' => 'Paket yang dipilih tidak tersedia untuk publik.',
        ]);

        $emailNormalized = strtolower(trim($validated['business_email']));
        $companyNormalized = strtolower(trim($validated['company_name']));
        $dedupHash = hash('sha256', $emailNormalized . '|' . $companyNormalized . '|' . strtolower(trim($validated['package_interest'])));
        $now = now();
        $expiresAt = $now->copy()->addMinutes(30);
        $refCode = 'LEAD-' . $now->format('Ymd') . '-' . strtoupper(Str::random(5));

        try {
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::statement('PRAGMA busy_timeout = 5000');
            }

            // Atomic rolling 30-minute window reservation + lead persistence inside a single transaction.
            // Exact expiry boundary: expires_at <= now is expired (allowed at >= 30m00s); > now stays blocked (29m59s rejected).
            $lead = DB::transaction(function () use ($dedupHash, $now, $expiresAt, $refCode, $validated, $emailNormalized, $request): WebsiteLead {
                DB::table('website_lead_dedup_locks')
                    ->where('dedup_hash', $dedupHash)
                    ->where('expires_at', '<=', $now)
                    ->delete();

                DB::table('website_lead_dedup_locks')->insert([
                    'dedup_hash' => $dedupHash,
                    'expires_at' => $expiresAt,
                    'lead_id' => null,
                    'created_at' => $now,
                ]);

                $createdLead = WebsiteLead::create([
                    'reference_code' => $refCode,
                    'contact_name' => $validated['contact_name'],
                    'company_name' => $validated['company_name'],
                    'business_email' => $emailNormalized,
                    'phone' => $validated['phone'] !== '' ? $validated['phone'] : null,
                    'industry' => $validated['industry'],
                    'employee_count' => (int) $validated['employee_count'],
                    'package_interest' => $validated['package_interest'],
                    'message' => $validated['message'] !== '' ? $validated['message'] : null,
                    'privacy_acknowledged' => true,
                    'status' => WebsiteLead::STATUS_NEW,
                    'dedup_hash' => $dedupHash,
                    'dedup_bucket' => 0,
                    'source_page' => Str::limit((string) $request->headers->get('referer', '/'), 150, ''),
                    'ip_hash' => hash('sha256', (string) $request->ip() . '|' . config('app.key')),
                ]);

                DB::table('website_lead_dedup_locks')
                    ->where('dedup_hash', $dedupHash)
                    ->update(['lead_id' => $createdLead->id]);

                return $createdLead;
            }, 3);
        } catch (\Illuminate\Database\QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $msgText = strtolower($e->getMessage());
            if ($sqlState === '23000' || str_contains($msgText, 'unique') || str_contains($msgText, 'primary') || str_contains($msgText, 'website_lead_dedup_locks')) {
                // Non-leaking duplicate response (never exposes existing lead ID, reference, or private details)
                $dupMsg = 'Permintaan demo serupa telah diterima baru-baru ini. Silakan tunggu 30 menit sebelum mengirim ulang permintaan yang sama.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'duplicate',
                        'message' => $dupMsg,
                    ], 409);
                }

                return back()->with('demo_duplicate', $dupMsg);
            }

            $failMsg = 'Permintaan demo gagal disimpan sementara karena gangguan penyimpanan. Tidak ada data yang dikonfirmasi tersimpan.';
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $failMsg], 500);
            }

            return back()->withErrors(['demo' => $failMsg]);
        }

        if (Schema::hasTable('website_publish_audits')) {
            WebsitePublishAudit::create([
                'entity_type' => 'lead',
                'entity_id' => $lead->id,
                'action' => 'lead_created',
                'actor_id' => null,
                'summary' => 'Permintaan demo baru: ' . $lead->company_name . ' (' . $lead->reference_code . ')',
                'metadata' => [
                    'industry' => $lead->industry,
                    'employee_count' => $lead->employee_count,
                    'package_interest' => $lead->package_interest,
                ],
                'created_at' => now(),
            ]);
        }

        // Truthful confirmation: does NOT falsely claim an external email was sent
        $successMsg = 'Permintaan demo Anda berhasil disimpan (Ref: ' . $lead->reference_code . '). Tim AEROHR akan meninjau permintaan Anda melalui sistem manajemen lead.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'created',
                'reference_code' => $lead->reference_code,
                'message' => $successMsg,
            ], 201);
        }

        return back()->with('demo_success', $successMsg);
    }

    public function servePublicMedia(WebsiteMedia $media): Response
    {
        abort_unless($media->is_approved_public, 404);
        abort_unless(str_starts_with($media->storage_path, 'website-media/') && ! str_contains($media->storage_path, '..'), 404);

        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($media->storage_path), 404);

        $contents = $disk->get($media->storage_path);

        return response($contents, 200, [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function sitemap(): Response
    {
        $urls = [
            ['loc' => url('/'), 'priority' => '1.0'],
            ['loc' => route('public.careers.index'), 'priority' => '0.8'],
            ['loc' => route('public.resources.index'), 'priority' => '0.8'],
            ['loc' => route('public.resources.docs'), 'priority' => '0.7'],
        ];

        // Only genuinely published public vacancies
        foreach ($this->contentService->getPublicVacancies(null, null, null, 100) as $vacancy) {
            $urls[] = [
                'loc' => route('public.careers.show', ['jobOpening' => $vacancy->id]),
                'lastmod' => optional($vacancy->updated_at)->toAtomString(),
                'priority' => '0.7',
            ];
        }

        // Only published articles & docs (strictly excludes drafts and archived)
        if ($this->contentService->tablesReady()) {
            $publishedArticles = WebsiteArticle::query()->published()->orderBy('sort_order')->get(['slug', 'updated_at']);
            foreach ($publishedArticles as $art) {
                $urls[] = [
                    'loc' => route('public.resources.show', ['slug' => $art->slug]),
                    'lastmod' => optional($art->updated_at)->toAtomString(),
                    'priority' => '0.7',
                ];
            }
        }

        $xml = view('public.sitemap', ['urls' => $urls])->render();

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
