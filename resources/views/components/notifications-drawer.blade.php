@php
    $notifUser = auth()->user();
    $recentNotifs = $notifUser
        ? \App\Models\AppNotification::query()->where('user_id', $notifUser->id)->latest()->take(20)->get()
        : collect();
    $unreadNotifCount = $recentNotifs->whereNull('read_at')->count();
@endphp

<button type="button" onclick="openV2NotifDrawer()" title="Notifikasi" aria-label="Notifikasi"
    class="relative w-9 h-9 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] hover:bg-blue-100 dark:hover:bg-slate-800 border border-slate-200/70 dark:border-slate-700/70 flex items-center justify-center text-[#0B132B] dark:text-slate-200 transition cursor-pointer">
    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
    </svg>
    @if ($unreadNotifCount > 0)
        <span class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center">
            {{ $unreadNotifCount > 9 ? '9+' : $unreadNotifCount }}
        </span>
    @endif
</button>

<div id="v2NotifPortal">
    <div id="v2NotifBackdrop" class="fixed inset-0 z-[80] hidden bg-slate-950/55 backdrop-blur-xs" onclick="closeV2NotifDrawer()"></div>
    <aside id="v2NotifDrawer"
        class="fixed top-0 right-0 bottom-0 z-[85] w-full max-w-md bg-white dark:bg-[#0B132B] border-l border-slate-200 dark:border-slate-800 shadow-2xl transform translate-x-full transition-transform duration-300 ease-out flex flex-col">

        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-[#F8FAFC] dark:bg-[#111C3A]">
            <div>
                <h2 class="text-sm font-bold text-[#0B132B] dark:text-white">Pusat Notifikasi</h2>
                <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $unreadNotifCount }} belum dibaca</p>
            </div>
            <div class="flex items-center gap-2">
                @if ($unreadNotifCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="text-[11px] font-bold text-[#0066FF] dark:text-[#FFA000] hover:underline cursor-pointer">Tandai Semua</button>
                    </form>
                @endif
                <button type="button" onclick="closeV2NotifDrawer()" class="w-8 h-8 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-500 cursor-pointer">&times;</button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($recentNotifs as $n)
                <form method="POST" action="{{ route('notifications.read', $n) }}">
                    @csrf
                    <button type="submit" class="w-full text-left px-5 py-4 hover:bg-[#F0F5FF]/60 dark:hover:bg-white/[0.03] transition cursor-pointer {{ $n->read_at ? 'opacity-65' : 'bg-[#0066FF]/[0.03]' }}">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="px-2 py-0.5 rounded bg-[#0066FF]/10 text-[#0066FF] dark:text-[#FFA000] text-[10px] font-bold uppercase">{{ $n->category }}</span>
                            <span class="text-[10px] text-slate-400">{{ $n->created_at->diffForHumans() }}</span>
                        </div>
                        <p class="text-xs font-bold text-[#0B132B] dark:text-white">{{ $n->title }}</p>
                        <p class="text-xs text-[#475569] dark:text-slate-400 mt-0.5">{{ $n->message }}</p>
                    </button>
                </form>
            @empty
                <div class="p-12 text-center text-xs text-slate-400">Belum ada notifikasi baru.</div>
            @endforelse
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
