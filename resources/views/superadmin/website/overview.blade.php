@extends('layouts.app')

@section('title', 'Website Management — Overview')
@section('page_title', 'Website Management Overview')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-[var(--text-primary)]">Website Management Engine</h1>
            <p class="text-sm text-[var(--text-secondary)]">Kelola konten publik AEROHR, alur publikasi draft-preview-publish, media, SEO, dan permintaan demo.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer" class="aero-btn-secondary px-4 py-2 text-xs font-semibold rounded-xl">Buka Website Publik</a>
            @if ($tablesReady)
                <a href="{{ route('superadmin.website.preview') }}" target="_blank" rel="noopener noreferrer" class="aero-btn-primary px-4 py-2 text-xs font-semibold rounded-xl">Pratinjau Draft</a>
            @endif
        </div>
    </div>

    @if (! $tablesReady)
        <div class="aero-card p-5 border-amber-300 bg-amber-50/70 dark:bg-amber-950/30 text-sm text-amber-800 dark:text-amber-200">
            <strong>Tabel CMS Website belum dimigrasi pada database aktif.</strong> Menjalankan migration <code>0029_01_01_000000_create_phase7l_website_cms_and_leads_tables</code> diperlukan sebelum menyimpan perubahan CMS secara permanen.
        </div>
    @endif

    {{-- Primary KPI Cards (Phase 7K Reusable Components) --}}
    <x-dashboard.section title="Ringkasan Utama Website & Leads" subtitle="Metrik faktual dari database website dan portal karir (tanpa analitik kunjungan fiktif).">
        <x-dashboard.kpi-grid :cols="3">
            <x-dashboard.kpi-primary
                label="Total Demo Requests"
                :value="$metrics['total_leads']"
                icon="inbox"
                accent="blue"
                description="Seluruh permintaan demo tersimpan"
                :href="route('superadmin.website.leads')"
            />
            <x-dashboard.kpi-primary
                label="Lead Baru"
                :value="$metrics['new_leads']"
                icon="bell"
                accent="orange"
                description="Menunggu tindak lanjut tim"
                :href="route('superadmin.website.leads', ['status' => 'new'])"
            />
            <x-dashboard.kpi-primary
                label="Konten Terpublikasi"
                :value="$metrics['published_content']"
                icon="globe"
                accent="green"
                description="Section + Artikel + FAQ aktif"
                :href="route('superadmin.website.sections')"
            />
        </x-dashboard.kpi-grid>
    </x-dashboard.section>

    {{-- Standard KPI Cards --}}
    <x-dashboard.section title="Inventaris Konten Publik">
        <x-dashboard.kpi-grid :cols="4">
            <x-dashboard.kpi-standard
                label="Section Publik Aktif"
                :value="$metrics['active_sections']"
                icon="layers"
                accent="blue"
                :description="'dari ' . $metrics['total_sections'] . ' section terdaftar'"
                :href="route('superadmin.website.sections')"
            />
            <x-dashboard.kpi-standard
                label="Artikel & Dokumentasi"
                :value="$metrics['published_articles']"
                icon="book-open"
                accent="purple"
                description="Terpublikasi di Resource Center"
                :href="route('superadmin.website.articles')"
            />
            <x-dashboard.kpi-standard
                label="FAQ Terpublikasi"
                :value="$metrics['published_faqs']"
                icon="help-circle"
                accent="cyan"
                description="Tampil di halaman utama"
                :href="route('superadmin.website.faqs')"
            />
            <x-dashboard.kpi-standard
                label="Lowongan Publik Aktif"
                :value="$metrics['public_vacancies']"
                icon="briefcase"
                accent="green"
                description="Tersinkron dari Phase 7J ATS"
                :href="route('public.careers.index')"
            />
        </x-dashboard.kpi-grid>
    </x-dashboard.section>

    {{-- Progress KPI Cards (Safe Zero-Denominator Handling) --}}
    <x-dashboard.section title="Progres Publikasi & Tindak Lanjut">
        <x-dashboard.kpi-grid :cols="2">
            <x-dashboard.kpi-progress
                label="Kelengkapan Publikasi Website"
                :actual="$metrics['active_sections']"
                :target="$metrics['total_sections']"
                unit="section"
                accent="green"
                icon="check-circle-2"
                description="Proporsi section homepage yang aktif dipublikasikan"
                :href="route('superadmin.website.sections')"
            />
            <x-dashboard.kpi-progress
                label="Progres Tindak Lanjut Lead"
                :actual="$metrics['followed_up_leads']"
                :target="$metrics['total_leads']"
                unit="lead"
                accent="blue"
                icon="activity"
                description="Lead yang sudah berpindah dari status Baru"
                emptyLabel="Belum ada lead masuk"
                :href="route('superadmin.website.leads')"
            />
        </x-dashboard.kpi-grid>
    </x-dashboard.section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="aero-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-bold text-[var(--text-primary)]">Permintaan Demo Terbaru</h2>
                <a href="{{ route('superadmin.website.leads') }}" class="text-xs font-semibold text-blue-600 hover:underline">Lihat semua</a>
            </div>
            @if ($recentLeads->isEmpty())
                <p class="text-xs text-[var(--text-muted)]">Belum ada permintaan demo yang masuk.</p>
            @else
                <div class="divide-y divide-[var(--divider-color)]">
                    @foreach ($recentLeads as $lead)
                        <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-[var(--text-primary)] truncate">{{ $lead->company_name }} · {{ $lead->contact_name }}</p>
                                <p class="text-[var(--text-muted)] truncate">{{ $lead->reference_code }} · {{ $lead->package_interest }} ({{ $lead->employee_count }} karyawan)</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300 font-semibold shrink-0">{{ $lead->status }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="aero-card p-5">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-bold text-[var(--text-primary)]">Jejak Audit Publikasi Terbaru</h2>
                <a href="{{ route('superadmin.website.settings') }}" class="text-xs font-semibold text-blue-600 hover:underline">Pengaturan</a>
            </div>
            @if ($recentAudits->isEmpty())
                <p class="text-xs text-[var(--text-muted)]">Belum ada aktivitas publikasi tercatat.</p>
            @else
                <div class="divide-y divide-[var(--divider-color)]">
                    @foreach ($recentAudits as $audit)
                        <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-[var(--text-primary)] truncate">{{ $audit->summary }}</p>
                                <p class="text-[var(--text-muted)]">{{ $audit->actor?->name ?? 'Publik / Sistem' }} · {{ optional($audit->created_at)->format('d M Y H:i') }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 font-semibold shrink-0">{{ $audit->action }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
