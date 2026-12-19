@props([
    'title' => null,
    'subtitle' => null,
    'padded' => true,
])

<section {{ $attributes->merge(['class' => 'aero-card overflow-hidden']) }}>
    @if ($title || isset($actions))
        <div class="px-5 py-3.5 border-b border-[var(--border-subtle)] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                @if ($title)
                    <h2 class="text-sm font-bold text-[var(--text-primary)]">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="text-xs text-[var(--text-muted)] mt-0.5">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div @class(['p-5' => $padded])>
        {{ $slot }}
    </div>
</section>
