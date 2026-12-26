@props(['settings', 'activePath' => null])

@php
    $navItems = collect($settings['nav_items'] ?? [])
        ->filter(fn ($item) => (bool) ($item['visible'] ?? true))
        ->values();
    $siteName = $settings['site_name'] ?? 'AEROHR';
    $loginUrl = auth()->check() ? auth()->user()->homeUrl() : route('login');
    $loginLabel = auth()->check() ? 'Buka Portal' : 'Masuk';
@endphp

<header class="pub-nav-shell">
    <nav class="pub-nav" aria-label="Navigasi utama">
        <a class="pub-brand" href="{{ route('home') }}">
            @if (! empty($settings['logo_url']))
                <img src="{{ $settings['logo_url'] }}" alt="{{ $siteName }}" class="h-8 w-auto object-contain">
            @else
                <span class="pub-mark" aria-hidden="true"><span>A</span></span>
            @endif
            <span>{{ $siteName }}<span style="color:#2058e8">.</span></span>
        </a>

        <div class="pub-links" id="pubNavLinks">
            @foreach ($navItems as $item)
                @php
                    $href = \App\Services\WebsiteUrlValidator::sanitize($item['url'] ?? '/', '/');
                    $isExt = \App\Services\WebsiteUrlValidator::isExternal($href);
                    $isActive = ($activePath === $href) || ($activePath === 'home' && $href === '/#home');
                @endphp
                <a
                    href="{{ $href }}"
                    class="{{ $isActive ? 'active' : '' }}"
                    @if ($isActive) aria-current="page" @endif
                    @if ($isExt) target="_blank" rel="noopener noreferrer" @endif
                >{{ $item['label'] }}</a>
            @endforeach
            <a href="{{ $loginUrl }}" class="lg:hidden font-semibold text-[#2058e8]">{{ $loginLabel }}</a>
        </div>

        <div class="pub-nav-actions">
            <a href="{{ $loginUrl }}" class="pub-btn pub-btn-ghost">{{ $loginLabel }}</a>
            <button type="button" class="pub-btn pub-btn-primary js-open-demo">Request Demo</button>
            <button type="button" class="pub-menu-btn" id="pubMenuToggle" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="pubNavLinks">
                <x-ui.nav-icon name="menu" class="w-5 h-5" />
            </button>
        </div>
    </nav>
</header>

@push('scripts')
<script>
(function () {
    const toggle = document.getElementById('pubMenuToggle');
    const links = document.getElementById('pubNavLinks');
    if (!toggle || !links) return;
    toggle.addEventListener('click', function () {
        const open = links.classList.toggle('open');
        toggle.setAttribute('aria-expanded', String(open));
    });
    links.querySelectorAll('a').forEach(function (a) {
        a.addEventListener('click', function () {
            links.classList.remove('open');
            toggle.setAttribute('aria-expanded', 'false');
        });
    });
})();
</script>
@endpush
