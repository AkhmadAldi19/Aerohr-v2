@php
    $notifUser = auth()->user();
    $hasArch = \Illuminate\Support\Facades\Schema::hasColumn('app_notifications', 'archived_at');
    $recentNotifs = $notifUser
        ? \App\Models\AppNotification::query()
            ->where('user_id', $notifUser->id)
            ->when($notifUser->tenant_id, fn ($q) => $q->where('tenant_id', $notifUser->tenant_id))
            ->when($hasArch, fn ($q) => $q->whereNull('archived_at'))
            ->latest()
            ->take(15)
            ->get()
        : collect();
    $unreadNotifCount = $notifUser ? \App\Services\NotificationDispatcher::unreadCountForUser($notifUser) : 0;
@endphp

<button type="button" onclick="openV2NotifDrawer()" title="Notifikasi" aria-label="Notifikasi ({{ $unreadNotifCount }} belum dibaca)"
    class="relative w-9 h-9 rounded-xl bg-[var(--bg-surface-muted)] hover:border-[var(--brand-primary)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-primary)] transition cursor-pointer">
    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
    </svg>
    @if ($unreadNotifCount > 0)
        <span class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-600 text-white text-[9px] font-bold flex items-center justify-center aero-num">
            {{ $unreadNotifCount > 99 ? '99+' : $unreadNotifCount }}
        </span>
    @endif
</button>

<div id="v2NotifPortal">
    <div id="v2NotifBackdrop" class="fixed inset-0 z-[80] hidden bg-slate-950/55 backdrop-blur-xs" onclick="closeV2NotifDrawer()" aria-hidden="true"></div>
    <aside id="v2NotifDrawer" role="dialog" aria-label="Pusat Notifikasi"
        class="fixed top-0 right-0 bottom-0 z-[85] w-full max-w-md bg-[var(--bg-surface)] border-l border-[var(--border-subtle)] shadow-2xl transform translate-x-full transition-transform duration-300 ease-out flex flex-col">

        <div class="px-5 py-4 border-b border-[var(--border-subtle)] flex items-center justify-between bg-[var(--bg-surface-muted)]">
            <div>
                <h2 class="text-sm font-bold text-[var(--text-primary)]">Pusat Notifikasi</h2>
                <p class="text-[11px] text-[var(--text-secondary)] aero-num">{{ $unreadNotifCount }} belum dibaca</p>
            </div>
            <div class="flex items-center gap-2">
                @if ($unreadNotifCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="text-[11px] font-bold text-[var(--brand-primary)] dark:text-[var(--brand-accent)] hover:underline cursor-pointer">Tandai Semua</button>
                    </form>
                @endif
                <button type="button" onclick="closeV2NotifDrawer()" aria-label="Tutup notifikasi" class="w-8 h-8 rounded-xl border border-[var(--border-subtle)] text-[var(--text-muted)] hover:text-[var(--text-primary)] cursor-pointer">&times;</button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto divide-y divide-[var(--divider-color)]">
            @forelse ($recentNotifs as $n)
                @php
                    $prio = $n->priority ?? 'normal';
                    $prioTone = match ($prio) { 'urgent' => 'danger', 'important' => 'warning', 'info' => 'info', default => 'neutral' };
                @endphp
                <form method="POST" action="{{ route('notifications.read', $n) }}">
                    @csrf
                    <button type="submit" class="w-full text-left px-5 py-4 hover:bg-[var(--bg-surface-muted)] transition cursor-pointer {{ $n->read_at ? 'opacity-70' : 'bg-[var(--brand-primary)]/[0.04]' }}">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-1.5">
                                <x-ui.badge :tone="$prioTone">{{ strtoupper($n->category) }}</x-ui.badge>
                                @if (! $n->read_at)
                                    <span class="w-2 h-2 rounded-full bg-[var(--brand-primary)]" aria-label="Unread"></span>
                                @endif
                            </div>
                            <span class="text-[10px] text-[var(--text-muted)]">{{ $n->created_at->diffForHumans() }}</span>
                        </div>
                        <p class="text-xs font-bold text-[var(--text-primary)]">{{ $n->title }}</p>
                        <p class="text-xs text-[var(--text-secondary)] mt-0.5">{{ $n->message }}</p>
                    </button>
                </form>
            @empty
                <div class="p-10 text-center text-xs text-[var(--text-muted)]">Belum ada notifikasi baru.</div>
            @endforelse
        </div>

        <div class="p-3.5 border-t border-[var(--border-subtle)] bg-[var(--bg-surface-muted)]">
            <a href="{{ route('notifications.index') }}" class="block w-full text-center py-2.5 rounded-xl aero-btn-primary text-xs font-bold">
                Buka Pusat Notifikasi &amp; Preferensi &rarr;
            </a>
        </div>
    </aside>
</div>

<script>
    (function () {
        if (window.__v2NotifReady) return;
        window.__v2NotifReady = true;
        document.addEventListener('DOMContentLoaded', () => {
            const p = document.getElementById('v2NotifPortal');
            if (p && p.parentElement !== document.body) document.body.appendChild(p);
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') window.closeV2NotifDrawer?.();
        });
        window.openV2NotifDrawer = () => {
            document.getElementById('v2NotifBackdrop')?.classList.remove('hidden');
            requestAnimationFrame(() => document.getElementById('v2NotifDrawer')?.classList.remove('translate-x-full'));
        };
        window.closeV2NotifDrawer = () => {
            document.getElementById('v2NotifDrawer')?.classList.add('translate-x-full');
            setTimeout(() => document.getElementById('v2NotifBackdrop')?.classList.add('hidden'), 260);
        };
    })();
</script>
