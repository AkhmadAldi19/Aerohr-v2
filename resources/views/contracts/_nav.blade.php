@php
    $tabs = [
        ['label' => 'Ringkasan', 'route' => 'app.contracts.overview', 'active' => request()->routeIs('app.contracts.overview')],
        ['label' => 'Kontrak Karyawan', 'route' => 'app.contracts.index', 'active' => request()->routeIs('app.contracts.index', 'app.contracts.create', 'app.contracts.show')],
        ['label' => 'Training & Probation', 'route' => 'app.contracts.lifecycle', 'active' => request()->routeIs('app.contracts.lifecycle*')],
        ['label' => 'Evaluasi', 'route' => 'app.contracts.evaluations', 'active' => request()->routeIs('app.contracts.evaluations*')],
        ['label' => 'Perpanjangan', 'route' => 'app.contracts.renewals', 'active' => request()->routeIs('app.contracts.renewals*')],
        ['label' => 'Laporan', 'route' => 'app.contracts.reports', 'active' => request()->routeIs('app.contracts.reports*')],
    ];
    if (auth()->user()?->hasAnyPermission(['employees.manage', 'employees.create_edit'])) {
        $tabs[] = ['label' => 'Pengaturan Pengingat', 'route' => 'app.contracts.reminders', 'active' => request()->routeIs('app.contracts.reminders*')];
    }
@endphp
<div class="aero-card p-2 mb-5 overflow-x-auto">
    <nav aria-label="Navigasi Manajemen Kontrak" class="flex items-center gap-1.5 min-w-max">
        @foreach ($tabs as $t)
            <a href="{{ route($t['route']) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $t['active'] ? 'bg-[#0066FF] text-white shadow-sm' : 'text-[#475569] dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800' }}">
                {{ $t['label'] }}
            </a>
        @endforeach
    </nav>
</div>
