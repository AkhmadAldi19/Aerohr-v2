<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seoTitle ?? ($settings['default_seo_title'] ?? 'AEROHR') }}</title>
    <meta name="description" content="{{ $seoDescription ?? ($settings['default_seo_description'] ?? '') }}">
    <meta name="robots" content="{{ ($isPreviewMode ?? false) ? 'noindex, nofollow' : ($settings['robots_directive'] ?? 'index, follow') }}">
    <link rel="canonical" href="{{ $canonicalUrl ?? url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seoTitle ?? ($settings['default_seo_title'] ?? 'AEROHR') }}">
    <meta property="og:description" content="{{ $seoDescription ?? ($settings['default_seo_description'] ?? '') }}">
    <meta property="og:url" content="{{ $canonicalUrl ?? url()->current() }}">
    @if (! empty($settings['og_image_url']))
        <meta property="og:image" content="{{ $settings['og_image_url'] }}">
    @endif
    @if (! empty($settings['favicon_url']))
        <link rel="icon" href="{{ $settings['favicon_url'] }}">
    @endif
    @vite(['resources/css/public-website.css'])
</head>
<body class="aero-pub">
    <a href="#pub-main-content" class="aero-pub-skip">Lewati ke konten utama</a>

    @if ($isPreviewMode ?? false)
        <div class="pub-preview-banner" role="status">
            <span><strong>MODE PRATINJAU DRAFT (SUPERADMIN)</strong> — Menampilkan konten draft yang belum dipublikasikan ke publik.</span>
            <a href="{{ route('superadmin.website.index') }}" class="pub-btn pub-btn-secondary" style="padding:6px 14px;font-size:12px">Kembali ke Website Management</a>
        </div>
    @endif

    @yield('before-main')

    <main id="pub-main-content">
        @yield('content')
    </main>

    <x-public.footer :settings="$settings" />

    <x-public.demo-dialog :plans="$plans ?? []" :settings="$settings" :leadCollectionEnabled="$leadCollectionEnabled ?? false" />

    @stack('scripts')
</body>
</html>
