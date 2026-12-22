@props([
    'label',
    'actual' => null,
    'target' => null,
    'unit' => '',
    'variant' => 'linear',
    'accent' => 'blue',
    'icon' => 'gauge',
    'description' => null,
    'period' => null,
    'href' => null,
    'emptyLabel' => 'Target belum tersedia',
])

@php
    $hasValidActual = $actual !== null && is_numeric($actual);
    $hasValidTarget = $target !== null && is_numeric($target) && (float) $target > 0;
    $canCalculate = $hasValidActual && $hasValidTarget;

    $numActual = $hasValidActual ? (float) $actual : null;
    $numTarget = $hasValidTarget ? (float) $target : null;
    $rawPercent = $canCalculate ? round(($numActual / $numTarget) * 100, 1) : null;
    $clampedPercent = $rawPercent !== null ? max(0.0, min(100.0, $rawPercent)) : 0.0;
    $isOverTarget = $rawPercent !== null && $rawPercent > 100.0;

    $barMap = [
        'blue' => ['bar' => 'bg-blue-600 dark:bg-blue-500', 'stroke' => 'text-blue-600 dark:text-blue-400', 'icon' => 'bg-blue-50 text-blue-600 border-blue-100 dark:bg-blue-500/15 dark:text-blue-400 dark:border-blue-500/25'],
        'green' => ['bar' => 'bg-emerald-600 dark:bg-emerald-500', 'stroke' => 'text-emerald-600 dark:text-emerald-400', 'icon' => 'bg-emerald-50 text-emerald-600 border-emerald-100 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/25'],
        'orange' => ['bar' => 'bg-orange-600 dark:bg-orange-500', 'stroke' => 'text-orange-600 dark:text-orange-400', 'icon' => 'bg-orange-50 text-orange-600 border-orange-100 dark:bg-orange-500/15 dark:text-orange-400 dark:border-orange-500/25'],
        'red' => ['bar' => 'bg-rose-600 dark:bg-rose-500', 'stroke' => 'text-rose-600 dark:text-rose-400', 'icon' => 'bg-rose-50 text-rose-600 border-rose-100 dark:bg-rose-500/15 dark:text-rose-400 dark:border-rose-500/25'],
        'purple' => ['bar' => 'bg-purple-600 dark:bg-purple-500', 'stroke' => 'text-purple-600 dark:text-purple-400', 'icon' => 'bg-purple-50 text-purple-600 border-purple-100 dark:bg-purple-500/15 dark:text-purple-400 dark:border-purple-500/25'],
        'cyan' => ['bar' => 'bg-cyan-600 dark:bg-cyan-500', 'stroke' => 'text-cyan-600 dark:text-cyan-400', 'icon' => 'bg-cyan-50 text-cyan-700 border-cyan-100 dark:bg-cyan-500/15 dark:text-cyan-400 dark:border-cyan-500/25'],
        'slate' => ['bar' => 'bg-slate-600 dark:bg-slate-400', 'stroke' => 'text-slate-600 dark:text-slate-300', 'icon' => 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'],
    ];
    $palette = $barMap[$accent] ?? $barMap['blue'];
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
    $tag = $hasHref ? 'a' : 'div';

    $fmtActual = $numActual !== null ? (floor($numActual) == $numActual ? number_format($numActual, 0, ',', '.') : number_format($numActual, 1, ',', '.')) : '—';
    $fmtTarget = $numTarget !== null ? (floor($numTarget) == $numTarget ? number_format($numTarget, 0, ',', '.') : number_format($numTarget, 1, ',', '.')) : '—';
    $unitSuffix = $unit !== '' ? ' ' . $unit : '';

    // Circular SVG geometry (r=20, circumference = 2 * pi * 20 ≈ 125.66)
    $circ = 125.66;
    $dashOffset = round($circ - ($circ * ($clampedPercent / 100.0)), 2);
@endphp

<{{ $tag }}
    @if ($hasHref) href="{{ $safeHref }}" @endif
    data-kpi-card="progress"
    data-kpi-variant="{{ $variant }}"
    data-kpi-accent="{{ $accent }}"
    {{ $attributes->merge([
        'class' => 'aero-card p-5 aero-kpi-transition ' . ($hasHref ? 'block hover:border-blue-400 dark:hover:border-blue-500/60 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500' : ''),
    ]) }}
>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold text-[var(--text-secondary)] break-words">{{ $label }}</p>

            @if ($canCalculate)
                <div class="mt-1.5 flex items-baseline gap-1.5 flex-wrap">
                    <span class="text-2xl font-extrabold tracking-tight tabular-nums text-[var(--text-primary)]">{{ $fmtActual }}</span>
                    <span class="text-xs font-semibold tabular-nums text-[var(--text-muted)]">/ {{ $fmtTarget }}{{ $unitSuffix }}</span>
                </div>
                <p class="mt-1 text-xs font-bold tabular-nums {{ $palette['stroke'] }}">
                    {{ number_format($rawPercent, $rawPercent == floor($rawPercent) ? 0 : 1, ',', '.') }}%
                    @if ($isOverTarget)
                        <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 text-[10px] font-bold">Melebihi Target</span>
                    @endif
                </p>
            @else
                <p class="mt-1.5 text-lg font-bold text-[var(--text-muted)] tabular-nums">
                    {{ $hasValidActual ? $fmtActual . $unitSuffix : '—' }}
                </p>
                <p class="mt-1 text-xs text-[var(--text-muted)]">{{ $emptyLabel }}</p>
            @endif
        </div>

        @if ($variant === 'circular' && $canCalculate)
            <div class="relative w-12 h-12 shrink-0 flex items-center justify-center" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $clampedPercent }}" aria-valuemin="0" aria-valuemax="100" aria-valuetext="{{ $fmtActual }} dari {{ $fmtTarget }}{{ $unitSuffix }} ({{ $rawPercent }}%)">
                <svg class="w-12 h-12 -rotate-90" viewBox="0 0 48 48" aria-hidden="true">
                    <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4.5" class="text-slate-200 dark:text-slate-800" />
                    <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" stroke-width="4.5" stroke-linecap="round"
                        stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $dashOffset }}"
                        class="{{ $palette['stroke'] }} aero-kpi-transition" />
                </svg>
                <span class="absolute text-[10px] font-extrabold tabular-nums text-[var(--text-primary)]">{{ round($rawPercent) }}%</span>
            </div>
        @else
            <div class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 {{ $palette['icon'] }}">
                <x-ui.nav-icon :name="$icon" class="w-5 h-5" />
            </div>
        @endif
    </div>

    @if ($variant !== 'circular' && $canCalculate)
        <div class="mt-3" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $clampedPercent }}" aria-valuemin="0" aria-valuemax="100" aria-valuetext="{{ $fmtActual }} dari {{ $fmtTarget }}{{ $unitSuffix }} ({{ $rawPercent }}%)">
            <div class="h-2 w-full rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                <div class="h-full rounded-full {{ $palette['bar'] }} aero-kpi-transition" style="width: {{ $clampedPercent }}%"></div>
            </div>
        </div>
    @endif

    @if ($description || $period)
        <p class="mt-2 text-xs text-[var(--text-muted)]">
            {{ $description }}@if ($description && $period) &bull; @endif{{ $period }}
        </p>
    @endif
</{{ $tag }}>
