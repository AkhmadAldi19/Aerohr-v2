@extends('layouts.app')

@section('title', 'Platform Settings & SaaS Plans — AEROHR v3')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Platform Settings &amp; SaaS Subscription Foundation</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Kelola batas rate limit webhook global, template paket komersial (Basic / Professional / Enterprise), dan assignment paket tenant secara terisolasi.</p>
    </div>

    {{-- Platform Webhook Rate-Limit Bounds --}}
    <div class="aero-card p-6 space-y-4 text-xs">
        <div>
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Batas Rate Limit Webhook Absensi (Platform Bounds)</h2>
            <p class="text-[#475569] dark:text-slate-400 mt-0.5">Admin tenant hanya dapat mengatur rate limit integrasi di dalam rentang aman berikut. Default backward-compatible: 60 req/menit.</p>
        </div>
        <form method="POST" action="{{ route('superadmin.settings.rate-bounds') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3.5 items-end">
            @csrf @method('PATCH')
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Minimum (req/min)</label>
                <input type="number" name="webhook_rate_min" value="{{ $rateBounds['min'] }}" min="5" max="120" required class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Default (req/min)</label>
                <input type="number" name="webhook_rate_default" value="{{ $rateBounds['default'] }}" min="5" max="3000" required class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div>
                <label class="font-semibold text-[#475569] dark:text-slate-300">Maksimum (req/min)</label>
                <input type="number" name="webhook_rate_max" value="{{ $rateBounds['max'] }}" min="30" max="3000" required class="aero-input w-full px-3 py-2 mt-1">
            </div>
            <div>
                <button type="submit" class="w-full px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white font-semibold cursor-pointer">Simpan Batas</button>
            </div>
        </form>
    </div>

    {{-- Editable Subscription Plans --}}
    <div class="aero-card p-6 space-y-4 text-xs">
        <div>
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Template Paket Langganan SaaS (Editable)</h2>
            <p class="text-[#475569] dark:text-slate-400 mt-0.5">Harga per karyawan, biaya minimum bulanan, kuota, dan entitlement modul dapat diubah tanpa mengubah source code.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach ($plans as $plan)
                <form method="POST" action="{{ route('superadmin.settings.plans.save') }}" class="p-4 rounded-2xl bg-[#F8FAFC] dark:bg-[#111C3A] border border-slate-200/70 dark:border-slate-800 space-y-3">
                    @csrf
                    <input type="hidden" name="code" value="{{ $plan->code }}">
                    <input type="hidden" name="currency" value="{{ $plan->currency }}">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-sm text-[#0B132B] dark:text-white uppercase">{{ $plan->name }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">v{{ $plan->version }}</span>
                    </div>
                    <div>
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Nama Paket</label>
                        <input type="text" name="name" value="{{ $plan->name }}" required class="aero-input w-full px-3 py-1.5 mt-1">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="font-semibold text-[#475569] dark:text-slate-300">Harga/Karyawan ({{ $plan->currency }})</label>
                            <input type="number" name="price_per_employee" value="{{ $plan->price_per_employee }}" min="0" required class="aero-input w-full px-2.5 py-1.5 mt-1">
                        </div>
                        <div>
                            <label class="font-semibold text-[#475569] dark:text-slate-300">Min. Bulanan</label>
                            <input type="number" name="minimum_monthly_charge" value="{{ $plan->minimum_monthly_charge }}" min="0" required class="aero-input w-full px-2.5 py-1.5 mt-1">
                        </div>
                    </div>
                    <div>
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Kuota Default Karyawan</label>
                        <input type="number" name="default_employee_quota" value="{{ $plan->default_employee_quota }}" min="1" required class="aero-input w-full px-2.5 py-1.5 mt-1">
                    </div>
                    <div>
                        <label class="font-semibold text-[#475569] dark:text-slate-300">Entitlement Modul ({{ count($plan->module_entitlements ?? []) }})</label>
                        <div class="mt-1 max-h-36 overflow-y-auto space-y-1 pr-1">
                            @foreach ($allModules as $mKey => $mMeta)
                                <label class="flex items-center gap-2 text-[11px] text-[#334155] dark:text-slate-300">
                                    <input type="checkbox" name="module_entitlements[]" value="{{ $mKey }}" @checked(in_array($mKey, $plan->module_entitlements ?? [], true))>
                                    <span>{{ $mMeta['label'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <button type="submit" class="w-full py-2 rounded-xl bg-[#0B132B] dark:bg-[#0066FF] text-white font-semibold cursor-pointer">Perbarui Paket</button>
                </form>
            @endforeach
        </div>
    </div>

    {{-- Tenant Plan Assignment & Quota Evaluation --}}
    <div class="aero-card p-6 space-y-4 text-xs">
        <div>
            <h2 class="text-base font-bold text-[#0B132B] dark:text-white">Assignment Paket &amp; Evaluasi Kuota Tenant</h2>
            <p class="text-[#475569] dark:text-slate-400 mt-0.5">Tenant lama tanpa paket tetap mempertahankan kompatibilitas penuh. Tidak ada auto-billing atau auto-suspend pada fase ini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[#475569] dark:text-slate-400">
                        <th class="py-2 pr-3">Tenant</th>
                        <th class="py-2 px-3">Paket Aktif</th>
                        <th class="py-2 px-3">Kuota (Aktif / Batas)</th>
                        <th class="py-2 pl-3">Assign Paket &amp; Kuota</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70">
                    @foreach ($tenants as $t)
                        @php $q = $quotas[$t->id] ?? null; @endphp
                        <tr>
                            <td class="py-3 pr-3 font-semibold text-[#0B132B] dark:text-white">{{ $t->name }}</td>
                            <td class="py-3 px-3 text-[#475569] dark:text-slate-300">{{ $t->subscriptionPlan?->name ?? 'Legacy (Unrestricted)' }}</td>
                            <td class="py-3 px-3 tabular-nums text-[#475569] dark:text-slate-300">
                                @if ($q)
                                    {{ $q['active_billable'] }} / {{ $q['quota_limit'] }} (Kantor: {{ $q['office_employees'] }}, Pabrik: {{ $q['factory_operators'] }})
                                @endif
                            </td>
                            <td class="py-3 pl-3">
                                <form method="POST" action="{{ route('superadmin.tenants.plan', $t) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf @method('PATCH')
                                    <select name="subscription_plan_id" class="aero-input px-2.5 py-1.5">
                                        <option value="">Legacy (Full Compatibility)</option>
                                        @foreach ($plans as $plan)
                                            <option value="{{ $plan->id }}" @selected($t->subscription_plan_id === $plan->id)>{{ $plan->name }} ({{ $plan->currency }} {{ number_format($plan->price_per_employee) }}/emp)</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="custom_employee_quota" value="{{ $t->custom_employee_quota }}" min="1" placeholder="Kuota kustom" class="aero-input w-28 px-2.5 py-1.5">
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0066FF] text-white font-semibold cursor-pointer">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
