@props([
    'tone' => 'neutral',
])

@php
    $classes = match ($tone) {
        'success' => 'aero-badge-success',
        'warning' => 'aero-badge-warning',
        'danger' => 'aero-badge-danger',
        'info', 'primary' => 'aero-badge-info',
        default => 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700',
    };
    $dot = match ($tone) {
        'success' => 'bg-emerald-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-rose-500',
        'info', 'primary' => 'bg-blue-500',
        default => 'bg-slate-400',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap {$classes}"]) }}>
    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $dot }}" aria-hidden="true"></span>
    <span>{{ $slot }}</span>
</span>
