<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('ui.payslip_official') }} {{ $item->run->period }} — {{ $item->user->name }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    @php
        $canBrand = $tenant && \App\Services\EntitlementService::isModuleEnabled($tenant, 'branding');
        $safePrimary = ($canBrand && is_string($tenant->brand_primary_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $tenant->brand_primary_color))
            ? $tenant->brand_primary_color : '#0066FF';
        $snapshot = is_array($item->run->config_snapshot) ? $item->run->config_snapshot : [];
        $bpjsPct = $snapshot['bpjs_rate_percent'] ?? ($config->bpjs_rate_percent ?? 3);
        $footerNote = ($config->payslip_footer_note ?? null) ?: __('ui.payslip_default_footer');
        $fmtMoney = fn (int|float $amount) => \App\Support\TenantFormatting::formatMoney((int) round($amount), $tenant);
        $grossTotal = (int) $item->base_salary + (int) $item->allowance + (int) $item->overtime_pay + (int) $item->reimbursement_pay + (int) ($item->bonus_pay ?? 0);
        $deductionTotal = (int) $item->bpjs_deduction + (int) $item->tax_deduction + (int) ($item->other_deduction ?? 0);
    @endphp
    <style>
        :root { --brand-primary: {{ $safePrimary }}; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; padding: 0 !important; } }
    </style>
</head>
<body class="bg-[#F4F7FB] text-[#0F172A] p-4 sm:p-10 antialiased">
    <div class="max-w-2xl mx-auto bg-white border border-slate-200 rounded-2xl shadow-lg overflow-hidden">
        <div class="bg-[#0B132B] text-white px-6 sm:px-7 py-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-[#FFA000]">{{ __('ui.payslip_official') }}</p>
                <h1 class="text-xl font-extrabold mt-1">{{ ($canBrand && $tenant->display_name) ? $tenant->display_name : $tenant->name }}</h1>
                <p class="text-xs text-slate-300 mt-1">
                    {{ __('ui.payslip_period') }}: <strong>{{ $item->run->period }}</strong>
                    @if ($item->run->payrollGroup)
                        &bull; {{ __('ui.payslip_group') }}: <strong>{{ $item->run->payrollGroup->name }}</strong>
                    @endif
                </p>
                @if ($item->run->payment_date)
                    <p class="text-[11px] text-slate-400 mt-0.5">
                        {{ __('ui.payslip_payment_date') }}: {{ \App\Support\TenantFormatting::formatDate($item->run->payment_date, $tenant) }}
                    </p>
                @endif
            </div>
            <button type="button" onclick="window.print()" class="no-print px-4 py-2.5 rounded-xl bg-[var(--brand-primary)] hover:brightness-90 text-white text-xs font-bold cursor-pointer self-start sm:self-center">
                {{ __('ui.payslip_print') }}
            </button>
        </div>

        <div class="p-6 sm:p-7 space-y-6 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pb-5 border-b border-slate-200">
                <div>
                    <p class="text-slate-400">Nama Karyawan</p>
                    <p class="font-bold text-sm mt-0.5">{{ $item->user->name }}</p>
                    <p class="text-slate-500">{{ $item->user->employee_code }} &bull; {{ $item->user->position_title }}</p>
                </div>
                <div class="sm:text-right">
                    <p class="text-slate-400">Divisi &amp; Status</p>
                    <p class="font-bold text-sm mt-0.5">{{ $item->user->department?->name ?? '-' }}</p>
                    <p class="text-emerald-700 font-bold">{{ $item->payment_status }}</p>
                    @if ($item->user->bank_name || $item->user->bank_account)
                        <p class="text-slate-500 mt-0.5">{{ $item->user->bank_name }} &bull; {{ $item->user->bank_account }}</p>
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div class="space-y-2.5">
                    <p class="font-bold uppercase tracking-wider text-[var(--brand-primary)]">{{ __('ui.payslip_earnings') }}</p>
                    <div class="flex justify-between"><span>Gaji Pokok</span><strong class="aero-num">{{ $fmtMoney($item->base_salary) }}</strong></div>
                    <div class="flex justify-between"><span>Tunjangan Tetap</span><strong class="aero-num">{{ $fmtMoney($item->allowance) }}</strong></div>
                    <div class="flex justify-between"><span>Lembur ({{ $item->overtime_hours }} jam)</span><strong class="aero-num">{{ $fmtMoney($item->overtime_pay) }}</strong></div>
                    <div class="flex justify-between"><span>Klaim / Reimbursement</span><strong class="aero-num">{{ $fmtMoney($item->reimbursement_pay) }}</strong></div>
                    @if (($item->bonus_pay ?? 0) > 0)
                        <div class="flex justify-between text-emerald-700"><span>Bonus / Insentif</span><strong class="aero-num">{{ $fmtMoney($item->bonus_pay) }}</strong></div>
                    @endif
                    <div class="pt-2 border-t border-slate-200 flex justify-between font-bold">
                        <span>Total Bruto</span><span class="aero-num">{{ $fmtMoney($grossTotal) }}</span>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <p class="font-bold uppercase tracking-wider text-rose-700">{{ __('ui.payslip_deductions') }}</p>
                    <div class="flex justify-between"><span>BPJS Karyawan ({{ $bpjsPct }}%)</span><strong class="aero-num text-rose-700">- {{ $fmtMoney($item->bpjs_deduction) }}</strong></div>
                    <div class="flex justify-between"><span>Estimasi PPh 21</span><strong class="aero-num text-rose-700">- {{ $fmtMoney($item->tax_deduction) }}</strong></div>
                    @if (($item->other_deduction ?? 0) > 0)
                        <div class="flex justify-between"><span>Potongan Lainnya</span><strong class="aero-num text-rose-700">- {{ $fmtMoney($item->other_deduction) }}</strong></div>
                    @endif
                    <div class="pt-2 border-t border-slate-200 flex justify-between font-bold text-rose-700">
                        <span>Total Potongan</span><span class="aero-num">- {{ $fmtMoney($deductionTotal) }}</span>
                    </div>
                </div>
            </div>

            <div class="p-4 rounded-xl bg-[#F4F7FB] border border-slate-200 flex items-center justify-between">
                <span class="text-sm font-bold text-[#0F172A]">{{ __('ui.payslip_take_home') }}</span>
                <span class="text-xl font-extrabold text-[var(--brand-primary)] aero-num">{{ $fmtMoney($item->net_salary) }}</span>
            </div>

            <p class="text-[11px] text-slate-500 text-center leading-relaxed">{{ $footerNote }}</p>
        </div>
    </div>
</body>
</html>
