@props([
    'label',
    'value' => null,
    'icon' => 'activity',
    'accent' => 'slate',
    'description' => null,
    'status' => null,
    'statusTone' => null,
    'trend' => null,
    'period' => null,
    'href' => null,
    'loading' => false,
    'empty' => false,
    'error' => null,
])

@php
    $iconBoxMap = [
        'blue' => 'bg-blue-50 text-blue-600 border-blue-100 dark:bg-blue-500/15 dark:text-blue-400 dark:border-blue-500/25',
        'green' => 'bg-emerald-50 text-emerald-600 border-emerald-100 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/25',
        'orange' => 'bg-orange-50 text-orange-600 border-orange-100 dark:bg-orange-500/15 dark:text-orange-400 dark:border-orange-500/25',
        'red' => 'bg-rose-50 text-rose-600 border-rose-100 dark:bg-rose-500/15 dark:text-rose-400 dark:border-rose-500/25',
        'purple' => 'bg-purple-50 text-purple-600 border-purple-100 dark:bg-purple-500/15 dark:text-purple-400 dark:border-purple-500/25',
        'cyan' => 'bg-cyan-50 text-cyan-700 border-cyan-100 dark:bg-cyan-500/15 dark:text-cyan-400 dark:border-cyan-500/25',
        'slate' => 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    ];
    $valColorMap = [
        'blue' => 'text-blue-700 dark:text-blue-400',
        'green' => 'text-emerald-700 dark:text-emerald-400',
        'orange' => 'text-orange-700 dark:text-orange-400',
        'red' => 'text-rose-700 dark:text-rose-400',
        'purple' => 'text-purple-700 dark:text-purple-400',
        'cyan' => 'text-cyan-700 dark:text-cyan-400',
        'slate' => 'text-[var(--text-primary)]',
    ];
    $badgeMap = [
        'blue' => 'bg-blue-50 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300',
        'green' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'orange' => 'bg-orange-50 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300',
        'red' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
        'purple' => 'bg-purple-50 text-purple-700 dark:bg-purple-500/15 dark:text-purple-300',
        'cyan' => 'bg-cyan-50 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300',
        'slate' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    ];
    $iconBox = $iconBoxMap[$accent] ?? $iconBoxMap['slate'];
    $valColor = $valColorMap[$accent] ?? $valColorMap['slate'];
    $statusBadge = $badgeMap[$statusTone ?? $accent] ?? $badgeMap['slate'];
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
    $displayValue = $isUnavailable ? '—' : (string) $value;
    $tag = $hasHref ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($hasHref) href="{{ $safeHref }}" @endif
    data-kpi-card="standard"
    data-kpi-accent="{{ $accent }}"
    {{ $attributes->merge([
        'class' => 'aero-card p-5 aero-kpi-transition ' . ($hasHref ? 'block hover:border-blue-400 dark:hover:border-blue-500/60 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500' : ''),
    ]) }}
>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold text-[var(--text-secondary)] break-words">{{ $label }}</p>

            @if ($loading)
                <div class="mt-2 h-7 w-24 rounded-lg bg-slate-200 dark:bg-slate-800 animate-pulse" aria-label="Memuat metrik"></div>
            @elseif ($error)
                <p class="mt-2 text-xs font-semibold text-rose-600 dark:text-rose-400" role="alert">{{ $error }}</p>
            @else
                <p class="mt-1.5 text-2xl font-extrabold tracking-tight tabular-nums leading-tight break-words {{ $isUnavailable ? 'text-[var(--text-muted)]' : $valColor }}">
                    {{ $displayValue }}
                </p>
            @endif
        </div>

        <div class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 {{ $iconBox }}">
            <x-ui.nav-icon :name="$icon" class="w-5 h-5" />
        </div>
    </div>

    @if ($description || $status || $trend || $period || ($isUnavailable && ! $loading && ! $error))
        <div class="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-[var(--text-muted)]">
            @if ($status)
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold {{ $statusBadge }}">{{ $status }}</span>
            @endif
            @if ($trend)
                <span class="font-semibold text-[var(--text-secondary)]">{{ $trend }}</span>
            @endif
            @if ($description)
                <span>{{ $description }}</span>
            @elseif ($isUnavailable && ! $loading && ! $error)
                <span>{{ __('Data tidak tersedia') }}</span>
            @endif
            @if ($period)
                <span>&bull; {{ $period }}</span>
            @endif
        </div>
    @endif
</{{ $tag }}>
