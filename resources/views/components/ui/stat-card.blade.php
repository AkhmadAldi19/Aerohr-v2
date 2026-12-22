@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'neutral',
    'icon' => null,
])

@php
    $accent = match ($tone) {
        'primary' => 'text-blue-700 dark:text-blue-400',
        'success' => 'text-emerald-700 dark:text-emerald-400',
        'warning' => 'text-orange-700 dark:text-orange-400',
        'danger' => 'text-rose-700 dark:text-rose-400',
        'purple' => 'text-purple-700 dark:text-purple-400',
        'cyan' => 'text-cyan-700 dark:text-cyan-400',
        default => 'text-[var(--text-primary)]',
    };
    $iconBox = match ($tone) {
        'primary' => 'bg-blue-50 text-blue-600 border-blue-100 dark:bg-blue-500/15 dark:text-blue-400 dark:border-blue-500/25',
        'success' => 'bg-emerald-50 text-emerald-600 border-emerald-100 dark:bg-emerald-500/15 dark:text-emerald-400 dark:border-emerald-500/25',
        'warning' => 'bg-orange-50 text-orange-600 border-orange-100 dark:bg-orange-500/15 dark:text-orange-400 dark:border-orange-500/25',
        'danger' => 'bg-rose-50 text-rose-600 border-rose-100 dark:bg-rose-500/15 dark:text-rose-400 dark:border-rose-500/25',
        'purple' => 'bg-purple-50 text-purple-600 border-purple-100 dark:bg-purple-500/15 dark:text-purple-400 dark:border-purple-500/25',
        'cyan' => 'bg-cyan-50 text-cyan-700 border-cyan-100 dark:bg-cyan-500/15 dark:text-cyan-400 dark:border-cyan-500/25',
        default => 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
    };
@endphp

<div data-kpi-card="module-stat" {{ $attributes->merge(['class' => 'aero-card p-4 sm:p-5 aero-kpi-transition']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)] break-words">{{ $label }}</p>
            <p class="mt-1.5 text-xl sm:text-2xl font-extrabold aero-num tabular-nums tracking-tight {{ $accent }}">{{ $value }}</p>
            @if ($hint)
                <p class="mt-1 text-xs text-[var(--text-secondary)]">{{ $hint }}</p>
            @endif
        </div>
        @if ($icon)
            <div class="w-9 h-9 rounded-xl border flex items-center justify-center shrink-0 {{ $iconBox }}">
                <x-ui.nav-icon :name="$icon" class="w-4 h-4" />
            </div>
        @endif
    </div>
</div>
