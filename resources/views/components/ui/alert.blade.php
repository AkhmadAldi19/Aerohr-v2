@props([
    'tone' => 'info',
    'title' => null,
])

@php
    $cls = match ($tone) {
        'success' => 'aero-badge-success',
        'warning' => 'aero-badge-warning',
        'danger' => 'aero-badge-danger',
        default => 'aero-badge-info',
    };
    $role = in_array($tone, ['danger', 'warning'], true) ? 'alert' : 'status';
@endphp

<div role="{{ $role }}" {{ $attributes->merge(['class' => "px-4 py-3 rounded-xl text-xs leading-relaxed {$cls}"]) }}>
    @if ($title)
        <p class="font-bold mb-0.5">{{ $title }}</p>
    @endif
    <div>{{ $slot }}</div>
</div>
