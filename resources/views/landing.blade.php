@extends('layouts.public')

@section('before-main')
@php
    $heroSec = $sections['hero'] ?? ['visible' => true, 'payload' => []];
    $hero = $heroSec['payload'] ?? [];
@endphp
<section class="pub-hero" id="home">
    <x-public.navbar :settings="$settings" activePath="home" />

    @if ($heroSec['visible'] ?? true)
        <div class="pub-hero-copy">
            <span class="pub-eyebrow"><span class="pub-dot"></span> {{ $hero['eyebrow'] ?? 'HRIS untuk bisnis Indonesia' }}</span>
            <h1>
                {{ $hero['headline_line_1'] ?? 'Kelola tim lebih mudah.' }}<br>
                <span>{{ $hero['headline_line_2'] ?? 'Bertumbuh lebih jauh.' }}</span>
            </h1>
            <p>{{ $hero['subtitle'] ?? 'Satu platform untuk mengelola karyawan, kehadiran, rekrutmen, payroll, dan laporan HR — dari hari pertama hingga seterusnya.' }}</p>
            <div class="pub-actions">
                <button type="button" class="pub-btn pub-btn-primary js-open-demo">{{ $hero['primary_cta_label'] ?? 'Jadwalkan Demo' }}</button>
                <a class="pub-btn pub-btn-secondary" href="{{ \App\Services\WebsiteUrlValidator::sanitize($hero['secondary_cta_url'] ?? '#product', '#product') }}">
                    {{ $hero['secondary_cta_label'] ?? 'Lihat Demo Interaktif' }}
                </a>
            </div>
        </div>

        <div class="pub-showcase">
            <div class="pub-dashboard" aria-label="Ilustrasi dashboard HR AEROHR (data sintetis)">
                <aside class="pub-dash-side" aria-hidden="true">
                    <div class="pub-brand" style="font-size:15px;margin-bottom:18px">
                        <span class="pub-mark" style="width:24px;height:24px;border-radius:7px;font-size:14px"><span>A</span></span>
                        AEROHR
                    </div>
                    <small>WORKSPACE</small>
                    <div class="pub-dash-item active"><x-ui.nav-icon name="layout-dashboard" class="w-3.5 h-3.5" /> Dashboard</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="users" class="w-3.5 h-3.5" /> Karyawan</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="clock" class="w-3.5 h-3.5" /> Kehadiran</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="check-circle-2" class="w-3.5 h-3.5" /> Cuti & Izin</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="wallet" class="w-3.5 h-3.5" /> Payroll</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="briefcase" class="w-3.5 h-3.5" /> Rekrutmen</div>
                    <div class="pub-dash-item"><x-ui.nav-icon name="bar-chart-3" class="w-3.5 h-3.5" /> Laporan</div>
                    <small>PREFERENSI</small>
                    <div class="pub-dash-item"><x-ui.nav-icon name="settings" class="w-3.5 h-3.5" /> Pengaturan</div>
                </aside>

                <div class="pub-dash-main">
                    <div class="pub-dash-top">
                        <strong>HR Overview</strong>
                        <span>PT Contoh Nusantara &nbsp; <span class="pub-avatar">HR</span></span>
                    </div>
                    <h3 style="margin:16px 0 3px;font-size:20px;font-weight:600">Selamat pagi, tim HR!</h3>
                    <div style="font-size:12px;color:#64748b">Ringkasan aktivitas hari ini · Ilustrasi sintetis</div>

                    <div class="pub-kpis">
                        <div class="pub-kpi">
                            <div class="pub-kpi-top"><span class="pub-ico"><x-ui.nav-icon name="users" class="w-4 h-4" /></span> Total karyawan</div>
                            <strong>248</strong>
                            <small>+8 bulan ini</small>
                        </div>
                        <div class="pub-kpi">
                            <div class="pub-kpi-top"><span class="pub-ico" style="background:#e3f6ed;color:#16865d"><x-ui.nav-icon name="check-circle-2" class="w-4 h-4" /></span> Hadir hari ini</div>
                            <strong>96%</strong>
                            <small>238 karyawan</small>
                        </div>
                        <div class="pub-kpi">
                            <div class="pub-kpi-top"><span class="pub-ico" style="background:#fff1dd;color:#a66a16"><x-ui.nav-icon name="clock" class="w-4 h-4" /></span> Persetujuan</div>
                            <strong>12</strong>
                            <small style="color:#a66a16">Menunggu tindakan</small>
                        </div>
                    </div>

                    <div class="pub-dash-grid">
                        <div class="pub-plot">
                            <div style="font-weight:600;font-size:12px;display:flex;justify-content:space-between">
                                <span>Tren kehadiran</span>
                                <small style="color:#77879b;font-weight:400">7 hari terakhir</small>
                            </div>
                            <div class="pub-bars" aria-hidden="true">
                                <span class="pub-bar" style="--h:75%"></span>
                                <span class="pub-bar" style="--h:88%"></span>
                                <span class="pub-bar" style="--h:94%"></span>
                                <span class="pub-bar" style="--h:80%"></span>
                                <span class="pub-bar" style="--h:90%"></span>
                                <span class="pub-bar" style="--h:97%"></span>
                                <span class="pub-bar" style="--h:92%"></span>
                            </div>
                            <div class="pub-bar-label"><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span></div>
                        </div>
                        <div class="pub-activity">
                            <div style="font-weight:600;font-size:12px;margin-bottom:4px">Aktivitas terbaru</div>
                            <div class="pub-person">
                                <span class="pub-avatar">AN</span>
                                <span>Andi N.<br><small style="color:#64748b">Check-in</small></span>
                                <span style="margin-left:auto;color:#16865d;font-size:10px;font-weight:600">Hadir</span>
                            </div>
                            <div class="pub-person">
                                <span class="pub-avatar" style="background:#e4f5e9;color:#13744f">SA</span>
                                <span>Sari A.<br><small style="color:#64748b">Check-in</small></span>
                                <span style="margin-left:auto;color:#16865d;font-size:10px;font-weight:600">Hadir</span>
                            </div>
                            <div class="pub-person">
                                <span class="pub-avatar" style="background:#fdf0df;color:#a66a16">RP</span>
                                <span>Rizky P.<br><small style="color:#64748b">Pengajuan cuti</small></span>
                                <span style="margin-left:auto;color:#a66a16;font-size:10px;font-weight:600">Pending</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pub-float-chip pub-chip-left" aria-hidden="true">
                <span class="pub-ico" style="background:#e0f7ed;color:#138259"><x-ui.nav-icon name="check-circle-2" class="w-4 h-4" /></span>
                <span><strong>Absensi berhasil</strong>Selfie & lokasi terverifikasi</span>
            </div>
            <div class="pub-float-chip pub-chip-right" aria-hidden="true">
                <span class="pub-ico"><x-ui.nav-icon name="briefcase" class="w-4 h-4" /></span>
                <span><strong>5 kandidat terpilih</strong>Siap mengikuti assessment</span>
            </div>
        </div>
        <p class="pub-demo-note">{{ $hero['demo_note'] ?? 'Ilustrasi antarmuka · seluruh data pada showcase bersifat sintetis' }}</p>
    @endif
</section>
@endsection

@section('content')
@php
    $audienceSec = $sections['audience'] ?? ['visible' => true, 'payload' => []];
    $featuresSec = $sections['features'] ?? ['visible' => true, 'payload' => []];
    $productSec = $sections['product_showcase'] ?? ['visible' => true, 'payload' => []];
    $industrySec = $sections['industry_solutions'] ?? ['visible' => true, 'payload' => []];
    $careerSec = $sections['career'] ?? ['visible' => true, 'payload' => []];
    $pricingSec = $sections['pricing'] ?? ['visible' => true, 'payload' => []];
    $resourcesSec = $sections['resources'] ?? ['visible' => true, 'payload' => []];
    $faqSec = $sections['faq'] ?? ['visible' => true, 'payload' => []];
    $ctaSec = $sections['cta'] ?? ['visible' => true, 'payload' => []];
@endphp

{{-- 1. User Ecosystem (Marketing Audience Only — Preserves 10-Role RBAC) --}}
@if ($audienceSec['visible'] ?? true)
<section class="pub-audience" aria-label="Ekosistem pengguna AEROHR">
    <div class="pub-wrap">
        <div class="pub-audience-grid">
            @foreach (($audienceSec['payload']['items'] ?? []) as $aud)
                <div class="pub-audience-cell">
                    <span class="pub-ico" style="width:36px;height:36px">
                        <x-ui.nav-icon :name="$aud['icon'] ?? 'users'" class="w-4 h-4" />
                    </span>
                    <div>
                        <strong>{{ $aud['name'] ?? '' }}</strong>
                        <small>{{ $aud['description'] ?? '' }}</small>
                    </div>
                </div>
            @endforeach
        </div>
        <p style="text-align:center;font-size:12px;color:var(--muted);margin:14px 0 0">
            Didukung arsitektur kontrol akses 10 Role berbasis RBAC untuk pemisahan wewenang yang aman.
        </p>
    </div>
</section>
@endif

{{-- 2. Bento Feature Showcase (6 Verified Capabilities) --}}
@if ($featuresSec['visible'] ?? true)
<section class="pub-section" id="features">
    <div class="pub-wrap">
        <div class="pub-heading">
            <span class="pub-eyebrow">{{ $featuresSec['payload']['eyebrow'] ?? 'FITUR AEROHR' }}</span>
            <h2>{{ $featuresSec['payload']['title'] ?? 'Semua yang tim HR butuhkan, di satu tempat.' }}</h2>
            <p>{{ $featuresSec['payload']['subtitle'] ?? '' }}</p>
        </div>

        <div class="pub-bento">
            @foreach (collect($featuresSec['payload']['cards'] ?? [])->filter(fn ($c) => (bool) ($c['visible'] ?? true))->sortBy('sort_order') as $card)
                @php
                    $isBlue = ($card['variant'] ?? '') === 'wide-blue';
                    $key = $card['key'] ?? '';
                @endphp
                <article class="pub-feature {{ $isBlue ? 'blue' : '' }}">
                    <span class="pub-ico" style="width:42px;height:42px;border-radius:13px;{{ $isBlue ? 'background:rgba(255,255,255,0.16);color:#fff' : '' }}">
                        <x-ui.nav-icon :name="$card['icon'] ?? 'layout-dashboard'" class="w-5 h-5" />
                    </span>
                    <h3>{{ $card['title'] ?? '' }}</h3>
                    <p>{{ $card['description'] ?? '' }}</p>

                    @if ($key === 'attendance')
                        <div class="pub-mini">
                            <div class="pub-mini-row"><strong>Check-in hari ini</strong><span class="pub-tag">Terverifikasi</span></div>
                            <div class="pub-mini-row"><span>✓ &nbsp; Scan QR ID Card</span><span>08:01</span></div>
                            <div class="pub-mini-row"><span>✓ &nbsp; Konfirmasi selfie & GPS</span><span>08:02</span></div>
                        </div>
                    @elseif ($key === 'employees')
                        <div class="pub-mini">
                            <div class="pub-mini-row"><span class="pub-avatar">AS</span><strong>Ayu S. · Finance</strong><span class="pub-tag">Aktif</span></div>
                            <div class="pub-mini-row"><span class="pub-avatar">DN</span><strong>Dimas N. · Operations</strong><span class="pub-tag">Aktif</span></div>
                            <div class="pub-mini-row"><span class="pub-avatar">RP</span><strong>Rizky P. · Production</strong><span class="pub-tag neutral">Kontrak</span></div>
                        </div>
                    @elseif ($key === 'recruitment')
                        <div class="pub-mini">
                            <div class="pub-pipeline">
                                <div class="pub-step"><strong>10</strong>Pelamar</div>
                                <div class="pub-step"><strong>5</strong>Tes</div>
                                <div class="pub-step"><strong>2</strong>Interview</div>
                            </div>
                        </div>
                    @elseif ($key === 'payroll')
                        <div class="pub-mini">
                            <div class="pub-mini-row"><strong>Payroll Desember</strong><span class="pub-tag wait">Review</span></div>
                            <div class="pub-mini-row"><span>Pengajuan cuti</span><span class="pub-tag">Disetujui</span></div>
                        </div>
                    @elseif ($key === 'reporting')
                        <div class="pub-mini">
                            <div style="display:flex;gap:12px;align-items:center">
                                <span class="pub-ico" style="width:38px;height:42px;font-weight:700;font-size:11px">PDF</span>
                                <div><strong>Laporan Kehadiran</strong><br><span style="color:#657891">Format A4 · Siap cetak</span></div>
                                <span class="pub-tag neutral" style="margin-left:auto">PDF</span>
                            </div>
                        </div>
                    @else
                        <div class="pub-mini">
                            <div class="pub-mini-row"><strong>Onboarding staf</strong><span class="pub-tag">Selesai</span></div>
                            <div class="pub-mini-row"><span>Checklist operasional shift</span><span class="pub-tag wait">Review</span></div>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- 3. Interactive Product Showcase (6 Modules — 100% Synthetic, Zero Private HRIS Calls) --}}
@if ($productSec['visible'] ?? true)
<section class="pub-section pub-product-section" id="product">
    <div class="pub-wrap">
        <div class="pub-heading center">
            <span class="pub-eyebrow">{{ $productSec['payload']['eyebrow'] ?? 'PRODUCT SHOWCASE' }}</span>
            <h2>{{ $productSec['payload']['title'] ?? 'Rasakan cara kerja AEROHR.' }}</h2>
            <p>{{ $productSec['payload']['subtitle'] ?? '' }}</p>
        </div>

        <div class="pub-product-stage">
            <div class="pub-module-tabs" role="tablist" aria-label="Modul demo interaktif AEROHR">
                @foreach ($showcaseModules as $modKey => $mod)
                    <button
                        type="button"
                        role="tab"
                        id="tab-mod-{{ $modKey }}"
                        aria-controls="panel-mod-{{ $modKey }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                        class="pub-module-tab {{ $loop->first ? 'selected' : '' }}"
                        data-module-tab="{{ $modKey }}"
                    >
                        <span class="pub-ico" style="background:rgba(255,255,255,0.12);color:#c1d8ff">
                            <x-ui.nav-icon :name="$mod['icon']" class="w-4 h-4" />
                        </span>
                        <span>
                            <strong>{{ $mod['tab_label'] }}</strong>
                            <small>{{ $mod['tab_sub'] }}</small>
                        </span>
                    </button>
                @endforeach
            </div>

            <div class="pub-product-frame">
                <div class="pub-product-toolbar">
                    <span class="pub-brand" style="font-size:16px">
                        <span class="pub-mark" style="width:24px;height:24px;border-radius:7px;font-size:14px"><span>A</span></span>
                        {{ $settings['site_name'] ?? 'AEROHR' }}
                    </span>
                    <span style="font-size:11px;color:#48627e;background:#e8eff9;padding:5px 11px;border-radius:20px;font-weight:600">PT Contoh Nusantara · Demo Sintetis</span>
                </div>

                @foreach ($showcaseModules as $modKey => $mod)
                    <div
                        id="panel-mod-{{ $modKey }}"
                        role="tabpanel"
                        aria-labelledby="tab-mod-{{ $modKey }}"
                        data-module-panel="{{ $modKey }}"
                        @if (! $loop->first) hidden @endif
                    >
                        <div style="margin:18px 0">
                            <h3 style="margin:0;font-size:21px;font-weight:700;letter-spacing:-0.4px">{{ $mod['title'] }}</h3>
                            <p style="margin:3px 0 0;color:var(--muted);font-size:12px">{{ $mod['subtitle'] }}</p>
                        </div>

                        <div class="pub-metric-grid">
                            @foreach ($mod['metrics'] as $m)
                                <div class="pub-metric-card">
                                    <div style="font-size:12px;color:#536782;font-weight:500">{{ $m['label'] }}</div>
                                    <strong>{{ $m['value'] }}</strong>
                                    <small>{{ $m['sub'] }}</small>
                                </div>
                            @endforeach
                        </div>

                        @if (! empty($mod['bars']))
                            <div class="pub-board-grid">
                                <div class="pub-board">
                                    <h4 style="margin:0 0 10px;font-size:14px;font-weight:700">Kehadiran per divisi</h4>
                                    @foreach ($mod['bars'] as $b)
                                        <div class="pub-barline">
                                            <span>{{ $b['label'] }}</span>
                                            <div class="pub-track"><b style="width:{{ $b['pct'] }}%"></b></div>
                                            <strong>{{ $b['pct'] }}%</strong>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="pub-board">
                                    <h4 style="margin:0 0 10px;font-size:14px;font-weight:700">{{ $mod['table_title'] }}</h4>
                                    <table class="pub-table">
                                        <thead><tr>@foreach ($mod['table_headers'] as $th)<th>{{ $th }}</th>@endforeach</tr></thead>
                                        <tbody>
                                            @foreach ($mod['table_rows'] as $row)
                                                <tr>
                                                    @foreach ($row as $cell)
                                                        <td>
                                                            @if (is_array($cell))
                                                                <span class="pub-tag {{ $cell['tone'] === 'ok' ? '' : $cell['tone'] }}">{{ $cell['label'] }}</span>
                                                            @else
                                                                {{ $cell }}
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @elseif (! empty($mod['pipeline']))
                            <div class="pub-board">
                                <h4 style="margin:0 0 12px;font-size:14px;font-weight:700">HR Generalist · Alur Seleksi (10 Pelamar)</h4>
                                <div class="pub-pipeline">
                                    @foreach ($mod['pipeline'] as $st)
                                        <div class="pub-step"><strong>{{ $st['count'] }}</strong>{{ $st['label'] }}</div>
                                    @endforeach
                                </div>
                                <p style="color:#536782;font-size:12px;margin:12px 0 0">{{ $mod['pipeline_note'] }}</p>
                            </div>
                        @elseif (! empty($mod['table_rows']))
                            <div class="pub-board">
                                <h4 style="margin:0 0 10px;font-size:14px;font-weight:700">{{ $mod['table_title'] }}</h4>
                                <table class="pub-table">
                                    <thead><tr>@foreach ($mod['table_headers'] as $th)<th>{{ $th }}</th>@endforeach</tr></thead>
                                    <tbody>
                                        @foreach ($mod['table_rows'] as $row)
                                            <tr>
                                                @foreach ($row as $cell)
                                                    <td>
                                                        @if (is_array($cell))
                                                            <span class="pub-tag {{ $cell['tone'] === 'ok' ? '' : $cell['tone'] }}">{{ $cell['label'] }}</span>
                                                        @else
                                                            {{ $cell }}
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <p style="font-size:12px;color:#b5c9e5;text-align:center;margin:18px 0 0">
            {{ $productSec['payload']['footer_note'] ?? 'Data sintetis. Tampilan ini adalah simulasi ilustrasi.' }}
        </p>
    </div>
</section>
@endif

{{-- 4. Industry Solutions (Perkantoran vs Manufaktur) --}}
@if ($industrySec['visible'] ?? true)
@php
    $categories = $industrySec['payload']['categories'] ?? [];
@endphp
<section class="pub-section tint" id="solutions">
    <div class="pub-wrap">
        <div class="pub-heading center">
            <span class="pub-eyebrow">{{ $industrySec['payload']['eyebrow'] ?? 'SOLUSI INDUSTRI' }}</span>
            <h2>{{ $industrySec['payload']['title'] ?? 'Berbeda industri. Satu pengalaman HR.' }}</h2>
            <p>{{ $industrySec['payload']['subtitle'] ?? '' }}</p>
        </div>

        <div style="text-align:center">
            <div class="pub-pill-tabs" role="tablist" aria-label="Pilih kategori industri">
                @foreach ($categories as $catKey => $cat)
                    @if ($cat['visible'] ?? true)
                        <button
                            type="button"
                            role="tab"
                            class="{{ $loop->first ? 'selected' : '' }}"
                            aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                            data-industry-tab="{{ $catKey }}"
                        >{{ $cat['label'] ?? ucfirst($catKey) }}</button>
                    @endif
                @endforeach
            </div>
        </div>

        @foreach ($categories as $catKey => $cat)
            @if ($cat['visible'] ?? true)
                <div class="pub-industry-card" data-industry-panel="{{ $catKey }}" @if (! $loop->first) hidden @endif>
                    <div>
                        <span class="pub-ico" style="width:42px;height:42px;border-radius:12px">
                            <x-ui.nav-icon :name="$cat['icon'] ?? 'building-2'" class="w-5 h-5" />
                        </span>
                        <h3 style="font-size:28px;font-weight:700;letter-spacing:-0.8px;line-height:1.25;margin:14px 0 10px">{{ $cat['title'] ?? '' }}</h3>
                        <p style="color:var(--muted);margin:0">{{ $cat['description'] ?? '' }}</p>
                        <ul class="pub-checks">
                            @foreach (($cat['features'] ?? []) as $feat)
                                <li>{{ $feat }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="pub-btn pub-btn-primary js-open-demo">{{ $cat['cta_label'] ?? 'Diskusikan kebutuhan Anda' }}</button>
                    </div>

                    <div class="pub-industry-visual">
                        @if ($catKey === 'office')
                            <div class="pub-mini" style="margin:0">
                                <strong>Jadwal kerja minggu ini</strong>
                                <div class="pub-schedule">
                                    <span>Sen<br>08–17</span><span>Sel<br>08–17</span><span>Rab<br>08–17</span><span>Kam<br>08–17</span><span>Jum<br>08–17</span>
                                </div>
                                <div class="pub-mini-row"><span>Tim Finance</span><span class="pub-tag">Office</span></div>
                                <div class="pub-mini-row"><span>Tim Marketing</span><span class="pub-tag neutral">Hybrid</span></div>
                            </div>
                            <div class="pub-mini pub-mini-row" style="margin:0"><strong>Pengajuan cuti & tugas divisi</strong><span class="pub-tag">Disetujui</span></div>
                        @else
                            <div class="pub-mini" style="margin:0">
                                <strong>Jadwal shift produksi (ilustrasi)</strong>
                                <div class="pub-mini-row"><span>Shift A · 06:00–14:00</span><span class="pub-tag">42 operator</span></div>
                                <div class="pub-mini-row"><span>Shift B · 14:00–22:00</span><span class="pub-tag neutral">38 operator</span></div>
                                <div class="pub-mini-row"><span>Shift C · 22:00–06:00</span><span class="pub-tag wait">24 operator</span></div>
                            </div>
                            <div class="pub-mini" style="margin:0">
                                <div class="pub-mini-row"><strong>Checklist & Serah Terima Shift</strong><span class="pub-tag">Terverifikasi</span></div>
                                <div class="pub-mini-row"><span>Opsi QR check-in dua langkah</span><span class="pub-tag neutral">Opsional</span></div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </div>
</section>
@endif

{{-- 5. Public Career Portal Integration (Reuses Phase 7J JobOpening — Honest Empty State) --}}
@if ($careerSec['visible'] ?? true)
<section class="pub-section" id="career">
    <div class="pub-wrap pub-career-layout">
        <div>
            <div class="pub-heading" style="margin-bottom:18px">
                <span class="pub-eyebrow">{{ $careerSec['payload']['eyebrow'] ?? 'PORTAL KARIR AEROHR' }}</span>
                <h2>{{ $careerSec['payload']['title'] ?? 'Peluang karir, lebih mudah ditemukan.' }}</h2>
                <p>{{ $careerSec['payload']['subtitle'] ?? '' }}</p>
            </div>
            <ul class="pub-checks">
                @foreach (($careerSec['payload']['highlights'] ?? []) as $hl)
                    <li>{{ $hl }}</li>
                @endforeach
            </ul>
            <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:20px">
                <a href="{{ route('public.careers.index') }}" class="pub-btn pub-btn-primary">Buka Portal Karir</a>
                <button type="button" class="pub-btn pub-btn-secondary" id="pubOpenApplicantDemo">
                    {{ $careerSec['payload']['demo_cta_label'] ?? 'Coba Dashboard Pelamar' }}
                </button>
            </div>
        </div>

        <div class="pub-career-board">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px">
                <h3 style="margin:0;font-size:17px;font-weight:700">Lowongan Terbuka</h3>
                <span class="pub-tag neutral">{{ $vacancies->count() }} aktif</span>
            </div>

            @if ($vacancies->isEmpty())
                <div class="pub-mini" style="margin:0;text-align:center;padding:24px 16px">
                    <strong style="display:block;font-size:14px;margin-bottom:4px">Belum ada lowongan publik yang dibuka saat ini</strong>
                    <span style="color:var(--muted);font-size:12px">Lowongan resmi akan tampil otomatis di sini segera setelah dipublikasikan oleh HR perusahaan.</span>
                </div>
            @else
                @foreach ($vacancies->take(4) as $job)
                    <article class="pub-job-item">
                        <div style="min-width:0">
                            <strong style="display:block;font-size:14px">{{ $job->title }}</strong>
                            <span style="display:block;font-size:12px;color:var(--muted)">
                                @if (($settings['career_portal_config']['show_company_name'] ?? true) && $job->tenant)
                                    {{ $job->tenant->name }} ·
                                @endif
                                {{ $job->location ?: 'Indonesia' }}
                            </span>
                            @if ($job->employment_type)
                                <span class="pub-tag neutral" style="display:inline-block;margin-top:4px">{{ $job->employment_type }}</span>
                            @endif
                        </div>
                        <a href="{{ route('public.careers.show', ['jobOpening' => $job->id]) }}" class="pub-btn pub-btn-secondary" style="padding:8px 14px;font-size:12px">Detail</a>
                    </article>
                @endforeach
            @endif
        </div>
    </div>
</section>
@endif

{{-- 6. Dynamic Public Pricing + Interactive Pricing Calculator (Authoritative SubscriptionPlan Engine) --}}
@if ($pricingSec['visible'] ?? true)
<section class="pub-section tint" id="pricing">
    <div class="pub-wrap">
        <div class="pub-heading center">
            <span class="pub-eyebrow">{{ $pricingSec['payload']['eyebrow'] ?? 'PAKET & SIMULASI HARGA' }}</span>
            <h2>{{ $pricingSec['payload']['title'] ?? 'Mulai dari kebutuhan Anda.' }}</h2>
            <p>{{ $pricingSec['payload']['subtitle'] ?? '' }}</p>
        </div>

        <div class="pub-pricing-controls">
            <div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;flex:1;min-width:0;max-width:520px">
                <label for="pubEmployeeCount" style="font-size:14px;font-weight:600;white-space:nowrap">Jumlah karyawan</label>
                <input id="pubEmployeeCount" type="range" min="5" max="500" step="5" value="50" style="flex:1;min-width:110px;accent-color:#2058e8">
                <input id="pubEmployeeNumber" type="number" min="5" max="5000" value="50" aria-label="Masukkan jumlah karyawan"
                       style="width:78px;padding:6px 8px;border:1px solid #d8e2ef;border-radius:9px;font-weight:700;color:var(--blue);text-align:center">
            </div>

            <div class="pub-pill-tabs" role="group" aria-label="Periode simulasi biaya">
                <button type="button" data-pricing-period="month" class="selected" aria-pressed="true">Bulanan</button>
                <button type="button" data-pricing-period="year" aria-pressed="false">Tahunan</button>
            </div>
        </div>

        <div class="pub-plans">
            @forelse ($plans as $plan)
                <article class="pub-plan {{ $plan['is_featured'] ? 'featured' : '' }}"
                         data-plan-card
                         data-pricing-mode="{{ $plan['pricing_mode'] }}"
                         data-supports-annual="{{ ! empty($plan['supports_annual']) ? '1' : '0' }}"
                         data-rate="{{ (int) ($plan['price_per_employee'] ?? 0) }}">
                    <span class="pub-ico" style="width:38px;height:38px;border-radius:11px">
                        <x-ui.nav-icon name="credit-card" class="w-4 h-4" />
                    </span>
                    <h3 style="font-size:22px;font-weight:700;margin:12px 0 4px">{{ $plan['name'] }}</h3>
                    <p style="font-size:13px;color:var(--muted);min-height:42px;margin:0">{{ $plan['description'] }}</p>

                    @if ($plan['pricing_mode'] === 'per_employee' && $plan['price_per_employee'])
                        <div class="pub-price">Rp{{ number_format($plan['price_per_employee'], 0, ',', '.') }}</div>
                        <div style="font-size:12px;color:#657891">/ karyawan / bulan</div>
                        <div class="pub-total-box">
                            <span class="js-plan-total">Rp{{ number_format($plan['price_per_employee'] * 50, 0, ',', '.') }}</span>
                            / <span class="js-plan-period">bulan</span>
                        </div>
                    @else
                        <div class="pub-price" style="font-size:26px">Hubungi Kami</div>
                        <div style="font-size:12px;color:#657891">Penawaran khusus sesuai skala perusahaan</div>
                        <div class="pub-total-box">Konsultasi paket khusus</div>
                    @endif

                    <ul class="pub-checks" style="flex:1">
                        @foreach ($plan['features'] as $f)
                            <li>{{ $f }}</li>
                        @endforeach
                    </ul>

                    <button type="button"
                            class="pub-btn {{ $plan['is_featured'] ? 'pub-btn-primary' : 'pub-btn-secondary' }} js-open-demo"
                            data-plan="{{ $plan['name'] }}"
                            style="width:100%;margin-top:10px">
                        {{ $plan['cta_label'] }}
                    </button>
                </article>
            @empty
                <div class="pub-mini" style="grid-column:span 3;text-align:center;padding:28px">
                    Konfigurasi paket langganan sedang disiapkan. Silakan hubungi tim kami melalui tombol Request Demo.
                </div>
            @endforelse
        </div>

        <p style="font-size:12px;color:#657891;margin:18px 0 0;text-align:center">
            {{ $settings['pricing_display_config']['annual_note'] ?? 'Estimasi kalkulator bersifat indikatif, bukan tagihan resmi. Simulasi tahunan = 12 × biaya bulanan tanpa diskon. Biaya perangkat opsional dan instalasi tidak termasuk.' }}
        </p>
    </div>
</section>
@endif

{{-- 7. Resource Center (Blog + Documentation & User Guides) --}}
@if ($resourcesSec['visible'] ?? true)
<section class="pub-section" id="resources">
    <div class="pub-wrap">
        <div class="pub-heading center">
            <span class="pub-eyebrow">{{ $resourcesSec['payload']['eyebrow'] ?? 'RESOURCE CENTER' }}</span>
            <h2>{{ $resourcesSec['payload']['title'] ?? 'Wawasan untuk tim yang terus berkembang.' }}</h2>
            <p>{{ $resourcesSec['payload']['subtitle'] ?? '' }}</p>
        </div>

        <div class="pub-resources-grid">
            @forelse ($blogArticles as $art)
                <article class="pub-resource-card">
                    <div class="pub-resource-cover">
                        @if (! empty($art->coverMedia) && $art->coverMedia->is_approved_public)
                            <img src="{{ $art->coverMedia->publicUrl() }}" alt="{{ $art->coverMedia->alt_text }}" style="width:100%;height:100%;object-fit:cover;border-radius:12px" loading="lazy">
                        @else
                            <div class="pub-mini" style="width:100%;max-width:220px;margin:0;padding:11px">
                                <div class="pub-mini-row"><strong>{{ $art->category }}</strong><span class="pub-tag neutral">Artikel</span></div>
                                <div class="pub-mini-row"><span>AEROHR Resource</span><span>✓</span></div>
                            </div>
                        @endif
                    </div>
                    <div style="padding:22px;display:flex;flex-direction:column;flex:1">
                        <span style="color:var(--blue);font-size:12px;font-weight:600">{{ $art->category }}</span>
                        <h3 style="font-size:18px;font-weight:700;line-height:1.35;margin:8px 0">{{ $art->title }}</h3>
                        <p style="color:var(--muted);font-size:13px;margin:0 0 18px;flex:1">{{ $art->excerpt }}</p>
                        <a href="{{ route('public.resources.show', ['slug' => $art->slug]) }}" class="pub-btn pub-btn-secondary" style="align-self:flex-start;padding:9px 16px;font-size:13px">Baca artikel</a>
                    </div>
                </article>
            @empty
                <div class="pub-mini" style="grid-column:span 3;text-align:center;padding:24px">Belum ada artikel yang dipublikasikan.</div>
            @endforelse
        </div>

        <div class="pub-docs-banner">
            <div>
                <h3 style="font-size:20px;font-weight:700;margin:0 0 4px">{{ $resourcesSec['payload']['docs_title'] ?? 'Dokumentasi & panduan AEROHR' }}</h3>
                <p style="font-size:14px;color:var(--muted);margin:0">{{ $resourcesSec['payload']['docs_subtitle'] ?? 'Pelajari alur penggunaan setiap portal dengan panduan singkat.' }}</p>
            </div>
            <div class="pub-docs-actions">
                @foreach ($docArticles->concat($guideArticles)->take(3) as $doc)
                    <a href="{{ route('public.resources.show', ['slug' => $doc->slug]) }}" class="pub-btn pub-btn-secondary" style="padding:9px 14px;font-size:13px">{{ $doc->category }}</a>
                @endforeach
                <a href="{{ route('public.resources.docs') }}" class="pub-btn pub-btn-primary" style="padding:9px 15px;font-size:13px">Semua Dokumentasi</a>
            </div>
        </div>
    </div>
</section>
@endif

{{-- 8. Dynamic Accessible FAQ Accordion --}}
@if ($faqSec['visible'] ?? true)
<section class="pub-section tint" id="faq">
    <div class="pub-wrap pub-faq-grid">
        <div class="pub-heading">
            <span class="pub-eyebrow">{{ $faqSec['payload']['eyebrow'] ?? 'FAQ' }}</span>
            <h2>{{ $faqSec['payload']['title'] ?? 'Masih ada pertanyaan?' }}</h2>
            <p>{{ $faqSec['payload']['subtitle'] ?? '' }}</p>
            <button type="button" class="pub-btn pub-btn-secondary js-open-demo" style="margin-top:20px">
                {{ $faqSec['payload']['cta_label'] ?? 'Tanyakan melalui Demo' }}
            </button>
        </div>

        <div class="pub-faq-list">
            @forelse ($faqs as $faq)
                <details @if ($loop->first) open @endif>
                    <summary>{{ $faq->question }}</summary>
                    <p>{{ $faq->answer }}</p>
                </details>
            @empty
                <p style="color:var(--muted)">Belum ada FAQ yang dipublikasikan.</p>
            @endforelse
        </div>
    </div>
</section>
@endif

{{-- 9. Bottom CTA --}}
@if ($ctaSec['visible'] ?? true)
<section class="pub-section" id="request-demo">
    <div class="pub-wrap">
        <div class="pub-cta">
            <h2 style="font-size:clamp(28px,3.8vw,44px);font-weight:700;letter-spacing:-0.04em;margin:0 0 12px">{{ $ctaSec['payload']['title'] ?? 'Waktu untuk bekerja lebih cerdas.' }}</h2>
            <p style="color:#435b78;margin:0 auto 24px;max-width:620px">{{ $ctaSec['payload']['subtitle'] ?? '' }}</p>
            <button type="button" class="pub-btn pub-btn-primary js-open-demo">{{ $ctaSec['payload']['button_label'] ?? 'Request Demo' }}</button>
        </div>
    </div>
</section>
@endif

{{-- Synthetic Applicant Dashboard Preview Dialog --}}
<dialog id="pubApplicantDemoDialog" class="pub-dialog" aria-labelledby="pubApplicantDemoTitle">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px">
        <h2 id="pubApplicantDemoTitle" style="font-size:20px;font-weight:700;margin:0">Dashboard Pelamar — Pratinjau Sintetis</h2>
        <button type="button" id="pubCloseApplicantDemo" aria-label="Tutup pratinjau"
                style="border:0;background:#eef3fa;border-radius:50%;width:34px;height:34px;font-size:20px;color:#536782">×</button>
    </div>
    <p style="font-size:13px;color:var(--muted);margin:0 0 14px"><strong>HR Generalist</strong> · PT Contoh Nusantara (Data Ilustrasi)</p>
    <ul style="display:flex;flex-wrap:wrap;gap:7px;padding:0;margin:0 0 16px;list-style:none">
        <li class="pub-tag neutral">Diterima</li>
        <li class="pub-tag neutral">Screening lolos</li>
        <li class="pub-tag" style="background:#2058e8;color:#fff">Assessment online</li>
        <li class="pub-tag neutral">Interview</li>
        <li class="pub-tag neutral">Offering</li>
        <li class="pub-tag neutral">Diterima / Tidak Lolos</li>
    </ul>
    <div class="pub-mini" style="margin:0 0 14px">
        <div class="pub-mini-row"><strong>Status saat ini</strong><span class="pub-tag">Lolos Screening</span></div>
        <div class="pub-mini-row"><span>Tindakan berikutnya</span><span>Ikuti assessment online</span></div>
    </div>
    <p style="font-size:12px;color:var(--muted);margin:0 0 14px">Pratinjau ini hanya menggunakan data sintetis. Untuk melamar lowongan resmi, gunakan akun pelamar pada Portal Karir.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('public.careers.index') }}" class="pub-btn pub-btn-primary" style="font-size:13px;padding:10px 16px">Lihat Lowongan Aktif</a>
        <a href="{{ route('login') }}" class="pub-btn pub-btn-secondary" style="font-size:13px;padding:10px 16px">Masuk Portal Pelamar</a>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
(function () {
    // 1. Interactive 6-Module Product Showcase Tabs (+ Directional Keyboard Navigation)
    const modTabs = Array.from(document.querySelectorAll('[data-module-tab]'));
    const modPanels = document.querySelectorAll('[data-module-panel]');
    function activateModTab(tab, focusTab) {
        const key = tab.getAttribute('data-module-tab');
        modTabs.forEach(function (t) {
            const sel = t.getAttribute('data-module-tab') === key;
            t.classList.toggle('selected', sel);
            t.setAttribute('aria-selected', String(sel));
            t.setAttribute('tabindex', sel ? '0' : '-1');
        });
        modPanels.forEach(function (p) {
            p.hidden = p.getAttribute('data-module-panel') !== key;
        });
        if (focusTab) tab.focus();
    }
    modTabs.forEach(function (tab, idx) {
        tab.addEventListener('click', function () { activateModTab(tab, false); });
        tab.addEventListener('keydown', function (e) {
            let next = null;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = (idx + 1) % modTabs.length;
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = (idx - 1 + modTabs.length) % modTabs.length;
            else if (e.key === 'Home') next = 0;
            else if (e.key === 'End') next = modTabs.length - 1;
            if (next !== null) { e.preventDefault(); activateModTab(modTabs[next], true); }
        });
    });

    // 2. Industry Solutions Switcher (+ Directional Keyboard Navigation)
    const indTabs = Array.from(document.querySelectorAll('[data-industry-tab]'));
    const indPanels = document.querySelectorAll('[data-industry-panel]');
    function activateIndTab(tab, focusTab) {
        const key = tab.getAttribute('data-industry-tab');
        indTabs.forEach(function (t) {
            const sel = t.getAttribute('data-industry-tab') === key;
            t.classList.toggle('selected', sel);
            t.setAttribute('aria-selected', String(sel));
        });
        indPanels.forEach(function (p) {
            p.hidden = p.getAttribute('data-industry-panel') !== key;
        });
        if (focusTab) tab.focus();
    }
    indTabs.forEach(function (tab, idx) {
        tab.addEventListener('click', function () { activateIndTab(tab, false); });
        tab.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                activateIndTab(indTabs[(idx + 1) % indTabs.length], true);
            }
        });
    });

    // 3. Integer-Only Pricing Calculator (No Float Money Errors, No Fabricated Annual Discount)
    let activePeriod = 'month';
    const slider = document.getElementById('pubEmployeeCount');
    const numInput = document.getElementById('pubEmployeeNumber');
    const planCards = document.querySelectorAll('[data-plan-card]');
    const periodBtns = document.querySelectorAll('[data-pricing-period]');

    function clampEmployees(val) {
        const parsed = parseInt(String(val), 10);
        if (isNaN(parsed) || parsed < 5) return 5;
        if (parsed > 5000) return 5000;
        return parsed;
    }

    function recalcPricing(rawCount) {
        const count = clampEmployees(rawCount);
        if (slider) slider.value = String(Math.min(500, count));
        if (numInput) numInput.value = String(count);
        const mult = activePeriod === 'year' ? 12 : 1;
        planCards.forEach(function (card) {
            if (card.getAttribute('data-pricing-mode') !== 'per_employee') return;
            const supportsAnnual = card.getAttribute('data-supports-annual') !== '0';
            const totalEl = card.querySelector('.js-plan-total');
            const periodEl = card.querySelector('.js-plan-period');
            if (activePeriod === 'year' && !supportsAnnual) {
                if (totalEl) totalEl.textContent = 'Tahunan tidak tersedia';
                if (periodEl) periodEl.textContent = 'paket bulanan';
                return;
            }
            const rate = parseInt(card.getAttribute('data-rate') || '0', 10);
            const total = rate * count * mult;
            if (totalEl) totalEl.textContent = 'Rp' + total.toLocaleString('id-ID');
            if (periodEl) periodEl.textContent = activePeriod === 'year' ? 'tahun' : 'bulan';
        });
    }

    if (slider) slider.addEventListener('input', function () { recalcPricing(slider.value); });
    if (numInput) numInput.addEventListener('change', function () { recalcPricing(numInput.value); });
    periodBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activePeriod = btn.getAttribute('data-pricing-period') === 'year' ? 'year' : 'month';
            periodBtns.forEach(function (b) {
                const sel = b === btn;
                b.classList.toggle('selected', sel);
                b.setAttribute('aria-pressed', String(sel));
            });
            recalcPricing(numInput ? numInput.value : 50);
        });
    });
    recalcPricing(50);

    // 4. Synthetic Applicant Dashboard Preview Dialog
    const appDialog = document.getElementById('pubApplicantDemoDialog');
    const openAppBtn = document.getElementById('pubOpenApplicantDemo');
    const closeAppBtn = document.getElementById('pubCloseApplicantDemo');
    if (appDialog && openAppBtn) {
        openAppBtn.addEventListener('click', function () {
            if (typeof appDialog.showModal === 'function') appDialog.showModal();
        });
    }
    if (appDialog && closeAppBtn) {
        closeAppBtn.addEventListener('click', function () { appDialog.close(); });
    }
})();
</script>
@endpush
