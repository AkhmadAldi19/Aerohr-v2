<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'AEROHR HRIS')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    @php
        $u = auth()->user();
        $tenant = $u?->tenant;
        $sidebarStorageKey = $u ? ('aerohr_sidebar_collapsed_u' . $u->id . '_t' . ($u->tenant_id ?? 0)) : 'aerohr_sidebar_collapsed_guest';
        $canBrand = $tenant && \App\Services\EntitlementService::isModuleEnabled($tenant, 'branding');
        $safePrimary = ($canBrand && is_string($tenant->brand_primary_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $tenant->brand_primary_color))
            ? $tenant->brand_primary_color : null;
        $safeAccent = ($canBrand && is_string($tenant->brand_accent_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $tenant->brand_accent_color))
            ? $tenant->brand_accent_color : null;
    @endphp
    <script>
        (function () {
            const saved = localStorage.getItem('aerohr_v2_theme');
            const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (saved === 'dark' || (!saved && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
            const sbKey = @json($sidebarStorageKey);
            if (localStorage.getItem(sbKey) === '1') {
                document.documentElement.classList.add('aero-sidebar-collapsed');
            }
        })();
        function toggleAeroV2Theme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('aerohr_v2_theme', isDark ? 'dark' : 'light');
        }
        function toggleAeroSidebarCollapse() {
            const collapsed = document.documentElement.classList.toggle('aero-sidebar-collapsed');
            localStorage.setItem(@json($sidebarStorageKey), collapsed ? '1' : '0');
            const btn = document.getElementById('v2SidebarCollapseBtn');
            if (btn) btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($safePrimary || $safeAccent)
        <style>
            :root {
                @if ($safePrimary) --brand-primary: {{ $safePrimary }}; @endif
                @if ($safeAccent) --brand-accent: {{ $safeAccent }}; @endif
            }
        </style>
    @endif
</head>
@php
    $navBase = 'aero-nav-item flex items-center gap-3 px-3 min-h-[40px] py-2 rounded-xl text-[13px] font-medium transition-colors duration-150';
    $navActive = 'bg-[var(--brand-primary)] text-white font-semibold shadow-xs';
    $navIdle = 'text-[var(--text-secondary)] hover:bg-[var(--bg-surface-muted)] hover:text-[var(--text-primary)]';
    $pendingApprovalCount = 0;
    if ($u && $u->tenant_id && $u->hasAnyPermission(['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'claim.approve_l1', 'claim.approve_final'])) {
        $pendingApprovalCount = \App\Models\LeaveRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + \App\Models\OvertimeRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu HR'])->count()
            + \App\Models\ClaimRequest::where('tenant_id', $u->tenant_id)->whereIn('status', ['Menunggu Manager', 'Menunggu Finance'])->count();
    }
    $navGroups = $u ? \App\Support\NavigationRegistry::forUser($u, $pendingApprovalCount) : [];
    $mobileQuickItems = $u ? \App\Support\NavigationRegistry::mobileQuickItems($u) : [];
    $brandDisplayName = ($canBrand && $tenant->display_name) ? $tenant->display_name : null;
@endphp
<body class="min-h-screen antialiased bg-[var(--bg-canvas)] text-[var(--text-primary)] flex">
    <a href="#main-content" class="aero-skip-link">{{ __('ui.skip_to_content') }}</a>

    {{-- Mobile Backdrop --}}
    <div id="v2Backdrop" onclick="toggleV2Sidebar(false)" class="fixed inset-0 z-40 hidden bg-slate-950/50 backdrop-blur-xs lg:hidden" aria-hidden="true"></div>

    {{-- Enterprise Icon-and-Text Collapsible Left Sidebar --}}
    <aside id="v2Sidebar" aria-label="Sidebar Navigation"
        class="fixed top-0 bottom-0 left-0 z-50 w-[252px] bg-[var(--bg-surface)] border-r border-[var(--border-subtle)] flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200 select-none">

        {{-- Brand Header + Desktop Collapse Toggle --}}
        <div class="aero-sidebar-brand-row h-16 px-4 flex items-center justify-between gap-2 border-b border-[var(--border-subtle)] shrink-0">
            <a href="{{ $u->homeUrl() }}" class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('images/logos/Untitled-1-03.png') }}" alt="{{ $brandDisplayName ?? 'AEROHR' }}" class="h-8 w-8 object-contain scale-125 shrink-0">
                <span class="aero-sidebar-brand-text truncate">
                    @if ($brandDisplayName)
                        <span class="text-sm font-extrabold text-[var(--text-primary)] truncate">{{ $brandDisplayName }}</span>
                    @else
                        <span class="text-[17px] tracking-[0.12em] text-[var(--brand-primary)] dark:text-white leading-none">
                            <span class="font-medium">AERO</span><span class="font-extrabold">HR</span>
                            <span class="ml-1 text-[10px] font-bold px-1.5 py-0.5 rounded bg-[var(--brand-accent)]/15 text-[var(--brand-accent)] tracking-normal align-middle">v3</span>
                        </span>
                    @endif
                </span>
            </a>
            <button type="button" id="v2SidebarCollapseBtn" onclick="toggleAeroSidebarCollapse()"
                aria-label="{{ __('ui.toggle_sidebar') }}" title="{{ __('ui.toggle_sidebar') }}" aria-expanded="true"
                class="hidden lg:flex w-7 h-7 rounded-lg border border-[var(--border-subtle)] bg-[var(--bg-surface-muted)] hover:border-[var(--brand-primary)] items-center justify-center text-[var(--text-secondary)] hover:text-[var(--text-primary)] transition shrink-0 cursor-pointer">
                <x-ui.nav-icon id="v2SidebarCollapseIcon" name="chevron-left" class="w-4 h-4 transition-transform duration-200" />
            </button>
            <button type="button" onclick="toggleV2Sidebar(false)" aria-label="{{ __('ui.close_menu') }}"
                class="lg:hidden w-8 h-8 rounded-lg flex items-center justify-center text-[var(--text-muted)] hover:text-[var(--text-primary)] cursor-pointer">&times;</button>
        </div>

        {{-- Adaptive Icon+Text Navigation per 10 Roles (Permission + Module Entitlement Filtered) --}}
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Primary Navigation">
            @if ($u->isManagementPortal())
                <div class="aero-sidebar-mode-switch p-1 rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] grid grid-cols-2 gap-1 text-[11px] font-semibold">
                    <a href="{{ route('app.dashboard') }}"
                        class="py-1.5 text-center rounded-lg transition {{ ! request()->routeIs('ess.*') ? 'bg-[var(--bg-surface)] dark:bg-[var(--brand-primary)] text-[var(--text-primary)] dark:text-white shadow-xs' : 'text-[var(--text-secondary)]' }}">
                        {{ __('ui.manage_team') }}
                    </a>
                    <a href="{{ route('ess.dashboard') }}"
                        class="py-1.5 text-center rounded-lg transition {{ request()->routeIs('ess.*') ? 'bg-[var(--bg-surface)] dark:bg-[var(--brand-primary)] text-[var(--text-primary)] dark:text-white shadow-xs' : 'text-[var(--text-secondary)]' }}">
                        {{ __('ui.personal_workspace') }}
                    </a>
                </div>
            @endif

            @foreach ($navGroups as $group)
                @if (! empty($group['items']))
                    <div class="space-y-1">
                        <p class="aero-nav-heading px-3 text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-2">{{ $group['heading'] }}</p>
                        @foreach ($group['items'] as $item)
                            <a href="{{ $item['url'] }}"
                               data-tooltip="{{ $item['label'] }}"
                               title="{{ $item['label'] }}"
                               aria-label="{{ $item['label'] }}"
                               @if ($item['active']) aria-current="page" @endif
                               class="{{ $navBase }} {{ $item['active'] ? $navActive : $navIdle }}">
                                <x-ui.nav-icon :name="$item['icon'] ?? 'layout-dashboard'" class="w-5 h-5 shrink-0" />
                                <span class="aero-nav-label truncate">{{ $item['label'] }}</span>
                                @if (! empty($item['badge']))
                                    <span class="aero-nav-badge ml-auto shrink-0 whitespace-nowrap text-[10px] font-bold px-1.5 py-0.5 rounded aero-num {{ $item['active'] ? 'bg-white/20 text-white' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }}">{{ $item['badge'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </nav>

        {{-- Bottom Role & Scope Indicator --}}
        <div class="p-3 border-t border-[var(--border-subtle)] text-xs">
            <div class="p-2.5 rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] flex items-center gap-2.5 justify-center">
                <span class="w-7 h-7 rounded-lg bg-[var(--brand-primary)]/15 text-[var(--brand-primary)] dark:text-[var(--brand-accent)] font-bold text-[11px] flex items-center justify-center shrink-0" title="{{ $u->roleLabel() }} ({{ $u->effectiveScope() }})">
                    {{ strtoupper(substr($u->roleLabel(), 0, 2)) }}
                </span>
                <div class="aero-sidebar-footer-text min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1.5">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--brand-primary)] dark:text-[var(--brand-accent)] truncate">{{ $u->roleLabel() }}</p>
                        <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-[var(--bg-surface)] text-[var(--text-secondary)] border border-[var(--border-subtle)] shrink-0">{{ $u->effectiveScope() }}</span>
                    </div>
                    <p class="text-xs font-semibold text-[var(--text-primary)] truncate mt-0.5">{{ $u->tenant?->name ?? 'AEROHR Platform' }}</p>
                </div>
            </div>
        </div>
    </aside>

    {{-- Right Main Content Shell --}}
    <div id="v2ContentShell" class="flex-1 flex flex-col min-w-0 lg:pl-[252px]">
        {{-- Enterprise Topbar --}}
        <header class="sticky top-0 z-30 h-16 bg-[var(--bg-surface)]/95 backdrop-blur-md border-b border-[var(--border-subtle)] px-4 sm:px-6 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <button type="button" onclick="toggleV2Sidebar(true)" aria-label="{{ __('ui.open_menu') }}"
                    class="lg:hidden w-10 h-10 rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-primary)] cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <button type="button" onclick="openCmdPalette()" class="hidden sm:flex items-center gap-2.5 w-full max-w-sm px-3.5 py-2 rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] hover:border-[var(--brand-primary)] text-xs text-[var(--text-secondary)] transition cursor-pointer text-left">
                    <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z"/></svg>
                    <span class="truncate">{{ __('nav.quick_search_placeholder') }}</span>
                    <kbd class="ml-auto px-1.5 py-0.5 rounded bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[10px] font-bold">Ctrl K</kbd>
                </button>
            </div>

            <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
                {{-- Language Switcher (Default: ID | Option: EN) --}}
                @php $currentLocale = app()->getLocale(); @endphp
                <div class="inline-flex items-center p-0.5 rounded-xl bg-[var(--bg-surface-muted)] border border-[var(--border-subtle)] text-[11px] font-bold" title="{{ __('nav.switch_language') }}">
                    <a href="{{ route('locale.switch', 'id') }}"
                        class="px-2 py-1 rounded-lg transition {{ $currentLocale === 'id' ? 'bg-[var(--brand-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--brand-primary)]' }}">
                        ID
                    </a>
                    <a href="{{ route('locale.switch', 'en') }}"
                        class="px-2 py-1 rounded-lg transition {{ $currentLocale === 'en' ? 'bg-[var(--brand-primary)] text-white shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--brand-primary)]' }}">
                        EN
                    </a>
                </div>

                {{-- Theme Toggle (Light / Dark) --}}
                <button type="button" onclick="toggleAeroV2Theme()" title="{{ __('nav.toggle_theme') }}" aria-label="{{ __('nav.toggle_theme') }}"
                    class="w-9 h-9 rounded-xl bg-[var(--bg-surface-muted)] hover:border-[var(--brand-primary)] border border-[var(--border-subtle)] flex items-center justify-center text-[var(--brand-primary)] dark:text-[var(--brand-accent)] transition cursor-pointer">
                    <svg class="w-4 h-4 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <svg class="w-4 h-4 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                </button>

                {{-- Notifications Slide-over Drawer Trigger --}}
                @include('components.notifications-drawer')

                {{-- User Profile + Logout --}}
                <div class="flex items-center gap-2.5 pl-2 border-l border-[var(--border-subtle)]">
                    <a href="{{ route('profile.show') }}" class="flex items-center gap-2.5 hover:opacity-85 transition" title="{{ __('ui.open_profile') }}">
                        <span class="w-8 h-8 rounded-full bg-[var(--brand-primary)] text-white text-xs font-bold flex items-center justify-center shrink-0">{{ $u->initials() }}</span>
                        <div class="hidden sm:block leading-tight">
                            <p class="text-xs font-bold text-[var(--text-primary)]">{{ $u->name }}</p>
                            <p class="text-[11px] text-[var(--text-secondary)]">{{ $u->roleLabel() }}</p>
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
        <main id="main-content" class="flex-1 bg-[var(--bg-canvas)] p-4 sm:p-6 {{ ! empty($mobileQuickItems) ? 'pb-24 lg:pb-6' : '' }} transition-colors duration-200">
            <div class="max-w-[1380px] mx-auto space-y-5">
                @if (config('aerohr.demo_mode'))
                    <div role="status" class="rounded-xl border border-amber-300/80 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-200 flex items-center gap-2">
                        <span class="inline-block h-2 w-2 rounded-full bg-amber-500 shrink-0"></span>
                        <span>{{ app()->getLocale() === 'en' ? config('aerohr.demo_banner_en') : config('aerohr.demo_banner_id') }}</span>
                    </div>
                @endif
                @if (session('success'))
                    <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
                @endif
                @if ($errors->any())
                    <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert>
                @endif

                @yield('content')
            </div>
        </main>
    </div>

    {{-- Mobile Bottom Quick Navigation for ESS & Factory Operator (44px+ Touch Targets with Outline Icons) --}}
    @if (! empty($mobileQuickItems))
        <nav class="aero-mobile-nav lg:hidden fixed bottom-0 inset-x-0 z-30 bg-[var(--bg-surface)] border-t border-[var(--border-subtle)] px-2 py-1.5 grid gap-1 shadow-lg"
             style="grid-template-columns: repeat({{ count($mobileQuickItems) }}, minmax(0, 1fr));"
             aria-label="{{ __('ui.mobile_nav_label') }}">
            @foreach ($mobileQuickItems as $mItem)
                <a href="{{ $mItem['url'] }}"
                   @if ($mItem['active']) aria-current="page" @endif
                   class="min-h-[48px] px-1.5 py-1 rounded-xl flex flex-col items-center justify-center gap-0.5 text-center text-[10px] font-semibold transition {{ $mItem['active'] ? 'bg-[var(--brand-primary)] text-white' : 'text-[var(--text-secondary)] hover:bg-[var(--bg-surface-muted)]' }}">
                    <x-ui.nav-icon :name="$mItem['icon'] ?? 'home'" class="w-4 h-4 shrink-0" />
                    <span class="truncate max-w-full">{{ $mItem['label'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @include('components.command-palette')

    <script>
        function toggleV2Sidebar(open) {
            document.getElementById('v2Sidebar')?.classList.toggle('-translate-x-full', !open);
            document.getElementById('v2Backdrop')?.classList.toggle('hidden', !open);
        }
        (function () {
            const btn = document.getElementById('v2SidebarCollapseBtn');
            if (btn) {
                btn.setAttribute('aria-expanded', document.documentElement.classList.contains('aero-sidebar-collapsed') ? 'false' : 'true');
            }
        })();
    </script>
</body>
</html>
