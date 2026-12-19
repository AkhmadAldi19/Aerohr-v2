@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
])

@php
    $sizes = [
        'sm' => 'px-3 py-1.5 text-xs min-h-[34px]',
        'md' => 'px-4 py-2 text-xs min-h-[40px]',
        'lg' => 'px-5 py-2.5 text-sm min-h-[44px]',
    ];
    $variants = [
        'primary' => 'aero-btn-primary shadow-xs',
        'secondary' => 'aero-btn-secondary',
        'outline' => 'border border-slate-300 dark:border-slate-700 text-[var(--text-primary)] hover:border-[var(--brand-primary)] rounded-xl font-semibold',
        'ghost' => 'text-[var(--text-secondary)] hover:bg-slate-100 dark:hover:bg-white/5 rounded-xl font-semibold',
        'danger' => 'bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-semibold shadow-xs',
    ];
    $cls = 'inline-flex items-center justify-center gap-2 transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed '
        . ($sizes[$size] ?? $sizes['md']) . ' '
        . ($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $cls]) }}>
        {{ $slot }}
    </button>
@endif
