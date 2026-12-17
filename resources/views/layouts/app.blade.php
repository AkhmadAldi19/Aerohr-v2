<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'AEROHR v2')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        (function () {
            const saved = localStorage.getItem('aerohr_v2_theme');
            const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (saved === 'dark' || (!saved && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
        function toggleAeroV2Theme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('aerohr_v2_theme', isDark ? 'dark' : 'light');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $u = auth()->user();
    $navBase = 'flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-[13px] font-medium transition-all duration-150';
    $navActive = 'bg-[#0066FF] text-white font-semibold shadow-md shadow-[#0066FF]/20';
    $navIdle = 'text-[#475569] dark:text-slate-400 hover:bg-[#F0F5FF] dark:hover:bg-white/5 hover:text-[#0B132B] dark:hover:text-white';
    $pendingApprovalCount = 0;
    if ($u && $u->tenant_id && $u->hasAnyPermission(['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'claim.approve_l1', 'claim.approve_final'])) {
        $pendingApprovalCount = \App\Models\LeaveRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + \App\Models\OvertimeRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + \App\Models\ClaimRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu Finance'])->count();
    }
    $navGroups = $u ? \App\Support\NavigationRegistry::forUser($u, $pendingApprovalCount) : [];
@endphp
<body class="min-h-screen antialiased bg-[#F0F5FF] dark:bg-[#070B18] text-[#0B132B] dark:text-slate-100 flex">

    {{-- Mobile Backdrop --}}
    <div id="v2Backdrop" onclick="toggleV2Sidebar(false)" class="fixed inset-0 z-40 hidden bg-slate-950/50 backdrop-blur-xs lg:hidden"></div>

    {{-- Shodai-Inspired Minimalist Left Sidebar --}}
    <aside id="v2Sidebar"
        class="fixed top-0 bottom-0 left-0 z-50 w-[252px] bg-white dark:bg-[#0B132B] border-r border-slate-200/80 dark:border-slate-800 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200 select-none">

        {{-- Brand Header --}}
        <div class="h-16 px-5 flex items-center justify-between border-b border-slate-100 dark:border-slate-800/80 shrink-0">
            <a href="{{ $u->homeUrl() }}" class="flex items-center gap-2.5">
                <img src="{{ asset('images/logos/Untitled-1-03.png') }}" alt="AEROHR" class="h-8 w-8 object-contain scale-125">
                <span class="text-[17px] tracking-[0.12em] text-[#0066FF] dark:text-white leading-none">
                    <span class="font-medium">AERO</span><span class="font-extrabold">HR</span>
                    <span class="ml-1 text-[10px] font-bold px-1.5 py-0.5 rounded bg-[#FFA000]/15 text-[#FFA000] tracking-normal align-middle">v3</span>
                </span>
            </a>
            <button type="button" onclick="toggleV2Sidebar(false)" class="lg:hidden text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">&times;</button>
        </div>

        {{-- Adaptive Navigation per 10 Roles (v3 NavigationRegistry) --}}
        <div class="flex-1 overflow-y-auto px-3.5 py-4 space-y-5">
            @if ($u->isManagementPortal())
                <div class="p-1 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] grid grid-cols-2 gap-1 text-[11px] font-semibold">
                    <a href="{{ route('app.dashboard') }}"
                        class="py-1.5 text-center rounded-lg transition {{ ! request()->routeIs('ess.*') ? 'bg-white dark:bg-[#0066FF] text-[#0B132B] dark:text-white shadow-xs' : 'text-[#475569] dark:text-slate-400' }}">
                        Kelola Tim
                    </a>
                    <a href="{{ route('ess.dashboard') }}"
                        class="py-1.5 text-center rounded-lg transition {{ request()->routeIs('ess.*') ? 'bg-white dark:bg-[#0066FF] text-[#0B132B] dark:text-white shadow-xs' : 'text-[#475569] dark:text-slate-400' }}">
                        Kerja Pribadi
                    </a>
                </div>
            @endif

            @foreach ($navGroups as $group)
                <div class="space-y-1">
                    <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">{{ $group['heading'] }}</p>
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item['url'] }}" class="{{ $navBase }} {{ $item['active'] ? $navActive : $navIdle }}">
                            <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $item['active'] ? 'bg-white' : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                            <span class="truncate">{{ $item['label'] }}</span>
                            @if (! empty($item['badge']))
                                <span class="ml-auto shrink-0 whitespace-nowrap text-[10px] font-bold px-1.5 py-0.5 rounded {{ $item['active'] ? 'bg-white/20 text-white' : 'bg-[#FFA000]/15 text-[#FFA000]' }}">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </div>

        {{-- Bottom Role & Scope Indicator --}}
        <div class="p-4 border-t border-slate-100 dark:border-slate-800/80 text-xs">
            <div class="p-3 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[#0066FF] dark:text-[#FFA000] truncate">{{ $u->roleLabel() }}</p>
                    <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-white dark:bg-[#0B132B] text-[#475569] dark:text-slate-300">{{ $u->effectiveScope() }}</span>
                </div>
                <p class="text-xs font-semibold text-[#0B132B] dark:text-white truncate mt-0.5">{{ $u->tenant?->name ?? 'AEROHR Platform' }}</p>
            </div>
        </div>
    </aside>

    {{-- Right Main Content Shell --}}
    <div class="flex-1 flex flex-col min-w-0 lg:pl-[252px]">
        {{-- Shodai-Inspired Minimalist Topbar --}}
        <header class="sticky top-0 z-30 h-16 bg-white/90 dark:bg-[#0B132B]/90 backdrop-blur-md border-b border-slate-200/80 dark:border-slate-800 px-4 sm:px-6 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <button type="button" onclick="toggleV2Sidebar(true)" class="lg:hidden w-9 h-9 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] flex items-center justify-center text-[#0B132B] dark:text-white cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <button type="button" onclick="openCmdPalette()" class="hidden sm:flex items-center gap-2.5 w-full max-w-sm px-3.5 py-2 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-slate-200/60 dark:border-slate-700/60 hover:border-[#0066FF]/50 text-xs text-[#475569] dark:text-slate-400 transition cursor-pointer text-left">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z"/></svg>
                    <span class="truncate">{{ __('nav.quick_search_placeholder') }}</span>
                    <kbd class="ml-auto px-1.5 py-0.5 rounded bg-white dark:bg-[#0B132B] border border-slate-200 dark:border-slate-700 text-[10px] font-bold">Ctrl K</kbd>
                </button>
            </div>

            <div class="flex items-center gap-2.5 shrink-0">
                {{-- Language Switcher (Default: ID | Option: EN) --}}
                @php $currentLocale = app()->getLocale(); @endphp
                <div class="inline-flex items-center p-0.5 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-700/70 text-[11px] font-bold" title="{{ __('nav.switch_language') }}">
                    <a href="{{ route('locale.switch', 'id') }}"
                        class="px-2 py-1 rounded-lg transition {{ $currentLocale === 'id' ? 'bg-[#0066FF] text-white shadow-xs' : 'text-[#475569] dark:text-slate-400 hover:text-[#0066FF]' }}">
                        ID
                    </a>
                    <a href="{{ route('locale.switch', 'en') }}"
                        class="px-2 py-1 rounded-lg transition {{ $currentLocale === 'en' ? 'bg-[#0066FF] text-white shadow-xs' : 'text-[#475569] dark:text-slate-400 hover:text-[#0066FF]' }}">
                        EN
                    </a>
                </div>

                {{-- Theme Toggle (Siang / Malam) --}}
                <button type="button" onclick="toggleAeroV2Theme()" title="{{ __('nav.toggle_theme') }}"
                    class="w-9 h-9 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A] hover:bg-blue-100 dark:hover:bg-slate-800 border border-slate-200/70 dark:border-slate-700/70 flex items-center justify-center text-[#0066FF] dark:text-[#FFA000] transition cursor-pointer">
                    <svg class="w-4 h-4 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <svg class="w-4 h-4 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                </button>

                {{-- Notifications Slide-over Drawer Trigger --}}
                @include('components.notifications-drawer')

                {{-- User Profile + Logout --}}
                <div class="flex items-center gap-2.5 pl-2 border-l border-slate-200 dark:border-slate-800">
                    <a href="{{ route('profile.show') }}" class="flex items-center gap-2.5 hover:opacity-85 transition" title="Buka Profil & Keamanan Akun">
                        <span class="w-8 h-8 rounded-full bg-[#0066FF] text-white text-xs font-bold flex items-center justify-center shrink-0">{{ $u->initials() }}</span>
                        <div class="hidden sm:block leading-tight">
                            <p class="text-xs font-bold text-[#0B132B] dark:text-white">{{ $u->name }}</p>
                            <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $u->roleLabel() }}</p>
                        </div>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="ml-1">
                        @csrf
                        <button type="submit" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition cursor-pointer">
                            {{ __('nav.logout') }}
                        </button>
                    </form>
                </div>
            </div>
        </header>

        {{-- Main Canvas --}}
        <main class="flex-1 bg-[#F0F5FF] dark:bg-[#070B18] p-4 sm:p-6 transition-colors duration-200">
            <div class="max-w-[1380px] mx-auto space-y-5">
                @if (session('success'))
                    <div class="px-4 py-3 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">
                        {{ session('success') }}
                    </div>
                @endif
                @if ($errors->any())
                    <div class="px-4 py-3 rounded-xl bg-rose-500/10 border border-rose-500/25 text-rose-600 dark:text-rose-300 text-xs font-semibold">
                        {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    @include('components.command-palette')

    <script>
        function toggleV2Sidebar(open) {
            document.getElementById('v2Sidebar')?.classList.toggle('-translate-x-full', !open);
            document.getElementById('v2Backdrop')?.classList.toggle('hidden', !open);
        }
    </script>
</body>
</html>
