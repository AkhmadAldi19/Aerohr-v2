@props([
    'label',
    'value' => null,
    'icon' => 'layout-dashboard',
    'accent' => 'blue',
    'description' => null,
    'period' => null,
    'comparison' => null,
    'href' => null,
    'loading' => false,
    'empty' => false,
    'error' => null,
])

@php
    $accentMap = [
        'blue' => 'bg-gradient-to-br from-blue-600 to-blue-700 text-white border-blue-500/30',
        'green' => 'bg-gradient-to-br from-emerald-600 to-emerald-700 text-white border-emerald-500/30',
        'orange' => 'bg-gradient-to-br from-orange-600 to-amber-700 text-white border-orange-500/30',
        'red' => 'bg-gradient-to-br from-rose-600 to-red-700 text-white border-rose-500/30',
        'purple' => 'bg-gradient-to-br from-purple-600 to-indigo-700 text-white border-purple-500/30',
        'cyan' => 'bg-gradient-to-br from-cyan-600 to-sky-700 text-white border-cyan-500/30',
        'slate' => 'bg-gradient-to-br from-slate-700 to-slate-800 text-white border-slate-600/40',
    ];
    $surface = $accentMap[$accent] ?? $accentMap['blue'];
    $cleanHref = is_string($href) ? preg_replace('/[\x00-\x1F\x7F]+/', '', trim($href)) : '';
    $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
    $parsedScheme = parse_url($cleanHref, PHP_URL_SCHEME);
    $parsedHost = parse_url($cleanHref, PHP_URL_HOST);
    $isSafeInternalPath = str_starts_with($cleanHref, '/') && ! str_starts_with($cleanHref, '//');
    $isSameAppOrigin = in_array(strtolower((string) $parsedScheme), ['http', 'https'], true)
        && is_string($parsedHost)
        && ($parsedHost === $appHost || in_array($parsedHost, ['127.0.0.1', 'localhost'], true));
    $hasHref = $cleanHref !== '' && $cleanHref !== '#' && ($isSafeInternalPath || $isSameAppOrigin);
    $safeHref = $hasHref ? $cleanHref : null;
    $isUnavailable = $empty || $value === null || $value === '';
    $displayValue = $isUnavailable ? '—' : (is_int($value) || is_float($value) ? (string) $value : (string) $value);
    $tag = $hasHref ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($hasHref) href="{{ $safeHref }}" @endif
    data-kpi-card="primary"
    data-kpi-accent="{{ $accent }}"
    {{ $attributes->merge([
        'class' => "relative overflow-hidden rounded-2xl border p-5 shadow-sm aero-kpi-transition {$surface} " . ($hasHref ? 'block hover:brightness-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-blue-500' : ''),
    ]) }}
>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-white/85 break-words">{{ $label }}</p>

            @if ($loading)
                <div class="mt-2.5 h-8 w-28 rounded-lg bg-white/20 animate-pulse" aria-label="Memuat metrik"></div>
            @elseif ($error)
                <p class="mt-2 text-sm font-semibold text-white/95" role="alert">{{ $error }}</p>
            @else
                <p class="mt-2 text-2xl sm:text-3xl font-extrabold tracking-tight tabular-nums leading-tight break-words">
                    {{ $displayValue }}
                </p>
            @endif

            @if ($description || $period || $comparison)
                <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-white/85">
                    @if ($description)
                        <span>{{ $description }}</span>
                    @endif
                    @if ($comparison)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-white/15 font-semibold text-[11px]">{{ $comparison }}</span>
                    @endif
                    @if ($period)
                        <span class="text-white/75">&bull; {{ $period }}</span>
                    @endif
                </div>
            @elseif ($isUnavailable && ! $loading && ! $error)
                <p class="mt-1.5 text-xs text-white/80">{{ __('Data belum tersedia') }}</p>
            @endif
        </div>

        <div class="w-11 h-11 rounded-xl bg-white/15 border border-white/20 flex items-center justify-center shrink-0">
            <x-ui.nav-icon :name="$icon" class="w-5 h-5 text-white" />
        </div>
    </div>

    @if ($hasHref)
        <div class="mt-3 pt-2.5 border-t border-white/15 flex items-center justify-between text-[11px] font-semibold text-white/90">
            <span>{{ __('Buka detail') }}</span>
            <x-ui.nav-icon name="chevron-right" class="w-3.5 h-3.5 text-white/90" />
        </div>
    @endif
</{{ $tag }}>
