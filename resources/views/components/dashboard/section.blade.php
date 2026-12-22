@props([
    'title',
    'subtitle' => null,
])

<section {{ $attributes->merge(['class' => 'space-y-3.5']) }}>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h2 class="text-base sm:text-lg font-bold text-[var(--text-primary)] tracking-tight">{{ $title }}</h2>
            @if ($subtitle)
                <p class="text-xs text-[var(--text-muted)] mt-0.5">{{ $subtitle }}</p>
            @endif
        </div>
        @if (isset($actions))
            <div class="flex flex-wrap items-center gap-2 text-xs">
                {{ $actions }}
            </div>
        @endif
    </div>
    {{ $slot }}
</section>
