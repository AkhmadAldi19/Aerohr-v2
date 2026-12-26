@props(['settings'])

@php
    $siteName = $settings['site_name'] ?? 'AEROHR';
    $columns = $settings['footer_columns'] ?? [];
    $socialLinks = $settings['social_links'] ?? [];
    $privacyUrl = $settings['privacy_url'] ?? null;
    $termsUrl = $settings['terms_url'] ?? null;
@endphp

<footer class="pub-footer">
    <div class="pub-wrap">
        <div class="pub-foot-grid">
            <div>
                <a class="pub-brand" href="{{ route('home') }}">
                    <span class="pub-mark" aria-hidden="true"><span>A</span></span>
                    <span>{{ $siteName }}<span style="color:#2058e8">.</span></span>
                </a>
                <p style="font-size:14px;color:var(--muted);max-width:340px;margin:12px 0 0">
                    {{ $settings['description'] ?? 'Satu platform untuk mengelola perjalanan tim Anda secara terpadu.' }}
                </p>

                @if (! empty($settings['contact_email']) || ! empty($settings['contact_phone']) || ! empty($settings['contact_address']))
                    <div style="margin-top:14px;font-size:13px;color:var(--muted);line-height:1.7">
                        @if (! empty($settings['contact_email']))
                            <div>Email: {{ $settings['contact_email'] }}</div>
                        @endif
                        @if (! empty($settings['contact_phone']))
                            <div>Telepon: {{ $settings['contact_phone'] }}</div>
                        @endif
                        @if (! empty($settings['contact_address']))
                            <div>{{ $settings['contact_address'] }}</div>
                        @endif
                    </div>
                @endif

                @if (! empty($socialLinks))
                    <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:14px">
                        @foreach ($socialLinks as $soc)
                            <a href="{{ $soc['url'] }}" target="_blank" rel="noopener noreferrer"
                               style="font-size:12px;font-weight:600;color:var(--blue);background:#eef4ff;padding:5px 11px;border-radius:20px">
                                {{ $soc['platform'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            @foreach ($columns as $col)
                <div>
                    <h4>{{ $col['heading'] }}</h4>
                    @foreach ($col['links'] as $link)
                        @php
                            $href = \App\Services\WebsiteUrlValidator::sanitize($link['url'] ?? '/', '/');
                            $isExt = \App\Services\WebsiteUrlValidator::isExternal($href);
                        @endphp
                        @if ($href === '/#request-demo' || $href === '#request-demo')
                            <a href="{{ $href }}" class="pub-foot-link js-open-demo">{{ $link['label'] }}</a>
                        @else
                            <a href="{{ $href }}" class="pub-foot-link" @if ($isExt) target="_blank" rel="noopener noreferrer" @endif>{{ $link['label'] }}</a>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="pub-footer-bottom">
            <span>{{ $settings['footer_copyright'] ?? '© 2026 AEROHR' }}</span>
            <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center">
                @if ($privacyUrl)
                    <a href="{{ $privacyUrl }}" style="color:#536782">Kebijakan Privasi</a>
                @endif
                @if ($termsUrl)
                    <a href="{{ $termsUrl }}" style="color:#536782">Syarat & Ketentuan</a>
                @endif
                <a href="{{ route('public.sitemap') }}" style="color:#536782">Sitemap</a>
            </div>
        </div>
    </div>
</footer>
