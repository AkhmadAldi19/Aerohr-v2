@props(['cols' => 4])

@php
    $grid = match ((int) $cols) {
        2 => 'grid-cols-1 sm:grid-cols-2',
        3 => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
        default => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
    };
@endphp

<div {{ $attributes->merge(['class' => "grid {$grid} gap-4"]) }}>
    {{ $slot }}
</div>
