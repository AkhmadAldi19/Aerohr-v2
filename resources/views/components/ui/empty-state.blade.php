@props([
    'title',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'aero-card p-8 sm:p-10 text-center space-y-2']) }}>
    <div class="w-10 h-10 mx-auto rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-muted)]" aria-hidden="true">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg>
    </div>
    <h3 class="text-sm font-bold text-[var(--text-primary)]">{{ $title }}</h3>
    @if ($description)
        <p class="text-xs text-[var(--text-secondary)] max-w-md mx-auto">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="pt-2">{{ $action }}</div>
    @endisset
</div>
