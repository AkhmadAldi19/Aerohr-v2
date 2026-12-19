@props([
    'label',
    'value',
    'hint' => null,
    'tone' => 'neutral',
])

@php
    $accent = match ($tone) {
        'primary' => 'text-[var(--brand-primary)]',
        'success' => 'text-emerald-600 dark:text-emerald-400',
        'warning' => 'text-amber-600 dark:text-amber-400',
        'danger' => 'text-rose-600 dark:text-rose-400',
        default => 'text-[var(--text-primary)]',
    };
@endphp

<div {{ $attributes->merge(['class' => 'aero-card p-4 sm:p-5']) }}>
    <p class="text-[11px] font-semibold uppercase tracking-wider text-[var(--text-muted)]">{{ $label }}</p>
    <p class="mt-1.5 text-xl sm:text-2xl font-extrabold aero-num tracking-tight {{ $accent }}">{{ $value }}</p>
    @if ($hint)
        <p class="mt-1 text-xs text-[var(--text-secondary)]">{{ $hint }}</p>
    @endif
</div>
