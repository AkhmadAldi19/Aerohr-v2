@props([
    'title',
    'subtitle' => null,
    'breadcrumb' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col lg:flex-row lg:items-center justify-between gap-4']) }}>
    <div class="min-w-0">
        @if ($breadcrumb)
            <nav aria-label="Breadcrumb" class="text-[11px] font-medium text-[var(--text-muted)] mb-1">
                {{ $breadcrumb }}
            </nav>
        @endif
        <h1 class="text-xl sm:text-2xl font-bold tracking-[-0.015em] text-[var(--text-primary)]">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-0.5">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2 shrink-0">{{ $actions }}</div>
    @endisset
</div>
