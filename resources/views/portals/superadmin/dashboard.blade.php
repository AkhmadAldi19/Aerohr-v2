@extends('layouts.app')

@section('title', 'Superadmin Platform — AEROHR v2')

@section('content')
<div class="space-y-5">
    <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#FFA000]">Superadmin SaaS Panel</span>
        <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white mt-1">Ringkasan Platform AEROHR v2</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola seluruh perusahaan klien (tenant), paket langganan, kuota karyawan, dan status aktif.</p>
    </div>

    @php
        $totalTenants = $tenants->count();
        $activeTenants = $tenants->where('is_active', true)->count();
        $totalManagedUsers = $tenants->sum('users_count');
        $unpaidSaasInvoices = $invoices->where('status', '!=', 'Lunas')->count();
    @endphp

    <x-dashboard.kpi-grid :cols="4">
        <x-dashboard.kpi-primary
            label="Total Perusahaan (Tenant)"
            :value="$totalTenants"
            icon="building-2"
            accent="blue"
            description="Perusahaan terdaftar di platform"
        />
        <x-dashboard.kpi-progress
            label="Tenant Aktif"
            :actual="$activeTenants"
            :target="$totalTenants"
            unit="tenant"
            variant="circular"
            accent="green"
            icon="shield-check"
            empty-label="Belum ada tenant terdaftar"
        />
        <x-dashboard.kpi-standard
            label="Total Pengguna Terkelola"
            :value="number_format($totalManagedUsers, 0, ',', '.')"
            icon="users"
            accent="cyan"
            description="Seluruh akun lintas tenant"
        />
        <x-dashboard.kpi-standard
            label="Tagihan SaaS Belum Lunas"
            :value="$unpaidSaasInvoices"
            icon="receipt"
            :accent="$unpaidSaasInvoices > 0 ? 'orange' : 'green'"
            :status="$unpaidSaasInvoices > 0 ? 'Perlu Verifikasi' : 'Semua Lunas'"
            :description="'Dari total ' . $invoices->count() . ' invoice'"
        />
    </x-dashboard.kpi-grid>

    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800">
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Manajemen Perusahaan Klien ({{ $tenants->count() }})</h2>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($tenants as $t)
                <form method="POST" action="{{ route('superadmin.tenants.update', $t) }}" class="p-4 sm:px-5 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center text-xs">
                    @csrf @method('PATCH')
                    <div class="lg:col-span-4">
                        <p class="font-bold text-[#0B132B] dark:text-white">{{ $t->name }}</p>
                        <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $t->email }} &bull; {{ $t->users_count }}/{{ $t->max_employees }} user</p>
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
            @endforeach
        </div>
    </div>

    {{-- SaaS Billing & Invoice Verification --}}
    <div class="aero-card overflow-hidden">
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Tagihan &amp; Verifikasi Pembayaran SaaS ({{ $invoices->count() }})</h2>
                <p class="text-xs text-[#475569] dark:text-slate-400">Verifikasi transfer masuk dari klien atau terbitkan invoice baru.</p>
            </div>
            <form method="POST" action="{{ route('superadmin.invoices.store') }}" class="flex flex-wrap items-center gap-2 text-xs">
                @csrf
                <select name="tenant_id" required class="aero-input px-2.5 py-1.5 text-xs">
                    @foreach ($tenants as $t)
                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                    @endforeach
                </select>
                <select name="plan_slug" required class="aero-input px-2.5 py-1.5 text-xs">
                    <option value="starter">Starter</option>
                    <option value="growth" selected>Growth</option>
                    <option value="enterprise">Enterprise</option>
                </select>
                <input type="text" name="billing_period" required placeholder="Periode (Jan 2027)" class="aero-input px-2.5 py-1.5 text-xs w-32">
                <input type="number" name="amount" required min="0" value="1800000" placeholder="Nominal" class="aero-input px-2.5 py-1.5 text-xs w-28">
                <input type="date" name="due_date" required value="{{ now()->addDays(7)->toDateString() }}" class="aero-input px-2.5 py-1.5 text-xs">
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">+ Terbitkan</button>
            </form>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($invoices as $inv)
                @php
                    $invBadge = match ($inv->status) {
                        'Lunas' => 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                        'Menunggu Verifikasi' => 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
                        default => 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
                    };
                @endphp
                <div class="p-4 sm:px-5 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-[#0B132B] dark:text-white">{{ $inv->invoice_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $invBadge }}">{{ $inv->status }}</span>
                            <span class="text-[#475569] dark:text-slate-400">{{ $inv->tenant?->name }} &bull; {{ $inv->billing_period }}</span>
                        </div>
                        @if ($inv->payment_note)
                            <p class="text-[11px] text-[#0066FF] dark:text-blue-400 mt-0.5">Bukti/Catatan: {{ $inv->payment_note }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-extrabold text-[#0B132B] dark:text-white tabular-nums">Rp {{ number_format($inv->amount, 0, ',', '.') }}</span>
                        <a href="{{ route('superadmin.invoices.print', $inv) }}" target="_blank" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">PDF</a>
                        @if ($inv->status !== 'Lunas')
                            <form method="POST" action="{{ route('superadmin.invoices.verify', $inv) }}">
                                @csrf
                                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold cursor-pointer">
                                    Verifikasi Lunas
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-6 text-center text-xs text-slate-400">Belum ada invoice SaaS.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
