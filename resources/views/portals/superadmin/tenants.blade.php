@extends('layouts.app')

@section('title', 'Manajemen Tenant — AEROHR v3')

@section('content')
<div class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-[#FFA000]">Superadmin SaaS Panel</span>
            <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Manajemen Tenant</h1>
            <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola seluruh perusahaan klien, paket langganan, kuota karyawan, dan status aktif/suspend.</p>
        </div>
        <a href="{{ route('superadmin.billing.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold">
            Buka Langganan &amp; Tagihan
        </a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Tenant Ditampilkan</p>
            <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1.5 tabular-nums">{{ $tenants->count() }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Tenant Aktif</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">{{ $tenants->where('is_active', true)->count() }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Pengguna Terkelola</p>
            <p class="text-2xl font-extrabold text-[#0066FF] mt-1.5 tabular-nums">{{ $tenants->sum('users_count') }}</p>
        </div>
    </div>

    <div class="aero-card p-4">
        <form method="GET" action="{{ route('superadmin.tenants.index') }}" class="flex flex-wrap items-center gap-3 text-xs">
            <input type="text" name="q" value="{{ $searchQuery }}" placeholder="Cari nama perusahaan, email, atau slug..." class="aero-input px-3 py-2 text-xs flex-1 min-w-[220px]">
            <select name="status" class="aero-input px-3 py-2 text-xs font-semibold">
                <option value="all" @selected($statusFilter === 'all')>Semua Status</option>
                <option value="active" @selected($statusFilter === 'active')>Aktif</option>
                <option value="suspended" @selected($statusFilter === 'suspended')>Suspend</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B132B] dark:bg-slate-700 text-white font-semibold cursor-pointer">Filter</button>
        </form>
    </div>

    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Daftar Perusahaan Klien ({{ $tenants->count() }})</h2>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($tenants as $t)
                <form method="POST" action="{{ route('superadmin.tenants.update', $t) }}" class="p-4 sm:px-5 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center text-xs">
                    @csrf @method('PATCH')
                    <div class="lg:col-span-4">
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $t->name }}</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $t->email }} &bull; {{ $t->users_count }}/{{ $t->max_employees }} user &bull; {{ $t->departments_count }} divisi</p>
                    </div>
                    <div class="lg:col-span-2 uppercase font-semibold text-[#475569] dark:text-slate-300">{{ $t->industry_type }}</div>
                    <div class="lg:col-span-2">
                        <select name="plan_slug" class="aero-input w-full px-3 py-2 text-xs font-semibold">
                            <option value="starter" @selected($t->plan_slug === 'starter')>Starter (10)</option>
                            <option value="growth" @selected($t->plan_slug === 'growth')>Growth (150)</option>
                            <option value="enterprise" @selected($t->plan_slug === 'enterprise')>Enterprise (1000)</option>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <select name="is_active" class="aero-input w-full px-3 py-2 text-xs font-semibold">
                            <option value="1" @selected($t->is_active)>Aktif</option>
                            <option value="0" @selected(! $t->is_active)>Suspend</option>
                        </select>
                    </div>
                    <div class="lg:col-span-2 text-right">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan</button>
                    </div>
                </form>
            @empty
                <div class="p-6 text-center text-xs text-[#475569] dark:text-slate-400">Tidak ada tenant yang sesuai filter.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
