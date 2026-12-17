@extends('layouts.app')

@section('title', 'Finance & Payroll — AEROHR v2')

@section('content')
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-[-0.015em] text-[#0B132B] dark:text-white">Finance &amp; Penggajian (Payroll)</h1>
        <p class="text-sm text-[#475569] dark:text-slate-400 mt-0.5">Siklus payroll terkendali: <strong>Draft Finance &rarr; Approval Final Owner &rarr; Bayar &amp; Rilis Slip Gaji PDF</strong>.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2">
            <input type="month" name="period" value="{{ $period }}" onchange="this.form.submit()" class="aero-input px-3.5 py-2 text-xs font-semibold dark:[color-scheme:dark]">
        </form>

        @if ($user->hasPermission('payroll.manage') && (! $run || $run->status !== 'Dibayar'))
            <form method="POST" action="{{ route('app.payroll.generate') }}">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold shadow-md shadow-[#0066FF]/20 transition cursor-pointer">
                    {{ $run ? 'Hitung Ulang Draft' : '+ Generate Draft Payroll' }}
                </button>
            </form>
        @endif
    </div>
</div>

{{-- Konfigurasi Formula Payroll (Terdokumentasi & Dapat Dikonfigurasi Tenant) --}}
@if ($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
    <details class="aero-card p-4 text-xs">
        <summary class="cursor-pointer font-bold text-[#0066FF] dark:text-[#FFA000]">
            ⚙ Konfigurasi Formula Payroll Perusahaan (Tunjangan {{ $config->allowance_rate_percent }}% &bull; Lembur 1/{{ $config->overtime_divisor_hours }}&times;{{ $config->overtime_multiplier }} &bull; BPJS {{ $config->bpjs_rate_percent }}% &bull; Pajak {{ $config->tax_rate_percent }}%)
        </summary>
        <form method="POST" action="{{ route('app.payroll.config.update') }}" class="mt-3 pt-3 border-t border-slate-100 dark:border-slate-800 grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            @csrf
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Tunjangan (%)</span>
                <input type="number" step="0.01" name="allowance_rate_percent" value="{{ $config->allowance_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Pembagi Jam Lembur</span>
                <input type="number" name="overtime_divisor_hours" value="{{ $config->overtime_divisor_hours }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Pengali Lembur</span>
                <input type="number" step="0.1" name="overtime_multiplier" value="{{ $config->overtime_multiplier }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Potongan BPJS (%)</span>
                <input type="number" step="0.01" name="bpjs_rate_percent" value="{{ $config->bpjs_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Tarif Pajak (%)</span>
                <input type="number" step="0.01" name="tax_rate_percent" value="{{ $config->tax_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Ambang Pajak (Rp)</span>
                <input type="number" name="tax_threshold" value="{{ $config->tax_threshold }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Denda Telat/Hari (Rp)</span>
                <input type="number" name="late_penalty_per_day" value="{{ $config->late_penalty_per_day }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[#475569] dark:text-slate-300">Potongan Unpaid Leave/Hari</span>
                <input type="number" name="unpaid_leave_deduction_per_day" value="{{ $config->unpaid_leave_deduction_per_day }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <input type="text" name="formula_notes" value="{{ $config->formula_notes }}" placeholder="Catatan dokumentasi formula..." class="aero-input col-span-2 sm:col-span-3 px-2.5 py-1.5">
            <button type="submit" class="px-4 py-1.5 rounded-xl bg-[#0066FF] text-white font-bold cursor-pointer">Simpan Formula</button>
        </form>
    </details>
@endif

@if ($run)
    @php
        $steps = ['Draft', 'Menunggu Owner', 'Disetujui Owner', 'Dibayar'];
        $currentIdx = array_search($run->status, $steps, true);
    @endphp

    {{-- 4-Step Approval Pipeline Bar --}}
    <div class="aero-card p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                @foreach ($steps as $idx => $st)
                    <span class="px-3 py-1 rounded-full {{ $idx <= $currentIdx ? 'bg-[#0066FF] text-white' : 'bg-[#F0F5FF] dark:bg-[#111C3A] text-[#475569] dark:text-slate-400' }}">
                        {{ $idx + 1 }}. {{ $st }}
                    </span>
                    @if ($idx < count($steps) - 1)
                        <span class="text-slate-300 dark:text-slate-600">&rarr;</span>
                    @endif
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if (! $run->hr_validated_at && $user->hasAnyPermission(['employees.manage', 'payroll.view', 'payroll.approve_final']))
                    <form method="POST" action="{{ route('app.payroll.hr-validate', $run) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                            ✓ Validasi Data HR
                        </button>
                    </form>
                @endif

                @if ($run->status === 'Draft' && ! $run->is_locked && $user->hasPermission('payroll.manage'))
                    <form method="POST" action="{{ route('app.payroll.submit', $run) }}">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#FFA000] hover:bg-amber-500 text-[#0B132B] text-xs font-bold cursor-pointer">
                            Ajukan ke Owner untuk Approval &rarr;
                        </button>
                    </form>
                @endif

                @if ($run->status === 'Menunggu Owner' && $user->hasPermission('payroll.approve_final'))
                    <form method="POST" action="{{ route('app.payroll.owner-review', $run) }}">
                        @csrf
                        <input type="hidden" name="decision" value="approve">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                            ✓ Setujui Payroll (Owner)
                        </button>
                    </form>
                    <form method="POST" action="{{ route('app.payroll.owner-review', $run) }}">
                        @csrf
                        <input type="hidden" name="decision" value="revise">
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-500/10 text-rose-600 dark:text-rose-400 text-xs font-semibold cursor-pointer">
                            Minta Revisi
                        </button>
                    </form>
                @endif

                @if ($run->status === 'Disetujui Owner' && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
                    <form method="POST" action="{{ route('app.payroll.pay', $run) }}">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md cursor-pointer">
                            Bayar &amp; Rilis Slip Gaji PDF
                        </button>
                    </form>
                @endif

                <a href="{{ route('app.payroll.export-csv', $run) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-[#0B132B] dark:text-slate-200 hover:border-[#0066FF]">
                    Ekspor CSV Bank
                </a>
            </div>
        </div>

        @if ($run->hr_validated_at)
            <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs text-emerald-800 dark:text-emerald-300">
                <strong>✓ Validasi HR Selesai:</strong> {{ $run->hrValidator?->name }} ({{ $run->hr_validated_at->format('d M Y H:i') }}) &mdash; {{ $run->hr_validation_note }}
            </div>
        @endif

        @if ($run->is_locked && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
            <form method="POST" action="{{ route('app.payroll.reopen', $run) }}" class="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-rose-500/10 border border-rose-500/20 text-xs">
                @csrf
                <span class="font-bold text-rose-700 dark:text-rose-400">🔒 Payroll Terkunci</span>
                <input type="text" name="reopen_reason" required minlength="5" placeholder="Alasan wajib untuk membuka kunci (Reopen)..." class="aero-input px-3 py-1.5 text-xs flex-1 min-w-[200px]">
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer">Reopen dengan Audit Log</button>
            </form>
        @endif

        @if ($run->owner_note)
            <div class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/20 text-xs text-amber-800 dark:text-[#FFA000]">
                <strong>Catatan Owner:</strong> {{ $run->owner_note }}
            </div>
        @endif
    </div>

    {{-- 3 Summary KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Gaji Kotor (Gross)</p>
            <p class="text-2xl font-extrabold text-[#0B132B] dark:text-white mt-1.5 tabular-nums">Rp {{ number_format($run->total_gross, 0, ',', '.') }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Potongan (BPJS &amp; PPh 21)</p>
            <p class="text-2xl font-extrabold text-rose-600 dark:text-rose-400 mt-1.5 tabular-nums">- Rp {{ number_format($run->total_deductions, 0, ',', '.') }}</p>
        </div>
        <div class="aero-card p-5">
            <p class="text-xs font-semibold text-[#475569] dark:text-slate-400">Total Dibayarkan (Take-Home Pay)</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">Rp {{ number_format($run->total_net, 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Payroll Items Table --}}
    <div class="aero-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#F8FAFC] dark:bg-[#111C3A] border-b border-slate-100 dark:border-slate-800 text-[11px] font-bold uppercase text-[#475569] dark:text-slate-400">
                        <th class="py-3.5 px-5">Karyawan</th>
                        <th class="py-3.5 px-4 text-right">Gaji Pokok + Tunj.</th>
                        <th class="py-3.5 px-4 text-right">Lembur &amp; Klaim</th>
                        <th class="py-3.5 px-4 text-right">Potongan</th>
                        <th class="py-3.5 px-4 text-right">Gaji Bersih</th>
                        <th class="py-3.5 px-5 text-right">Slip</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    @foreach ($run->items as $item)
                        <tr class="hover:bg-[#F0F5FF]/40 dark:hover:bg-white/[0.02]">
                            <td class="py-3.5 px-5">
                                <p class="font-bold text-[#0B132B] dark:text-white">{{ $item->user?->name }}</p>
                                <p class="text-[11px] text-[#475569] dark:text-slate-400">{{ $item->user?->department?->name }} &bull; {{ $item->user?->employee_code }}</p>
                                <p class="text-[10px] text-slate-400">Hadir {{ $item->attendance_days }}h &bull; Telat {{ $item->late_days }}h &bull; Cuti {{ $item->leave_days }}h</p>
                                @if ($item->transfer_status === 'Gagal')
                                    <p class="text-[10px] font-bold text-rose-600">⚠ Transfer Gagal: {{ $item->transfer_failure_reason }}</p>
                                @elseif ($item->transfer_status === 'Berhasil')
                                    <p class="text-[10px] font-semibold text-emerald-600">✓ Transfer Berhasil {{ $item->transfer_reference ? '('.$item->transfer_reference.')' : '' }}</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums">
                                <p class="font-semibold text-[#0B132B] dark:text-white">Rp {{ number_format($item->base_salary + $item->allowance, 0, ',', '.') }}</p>
                                <p class="text-[10px] text-slate-400">Pokok {{ number_format($item->base_salary, 0, ',', '.') }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums">
                                <p class="font-semibold text-[#0066FF] dark:text-sky-400">+ Rp {{ number_format($item->overtime_pay + $item->reimbursement_pay, 0, ',', '.') }}</p>
                                <p class="text-[10px] text-slate-400">{{ $item->overtime_hours }}j lembur &bull; klaim {{ number_format($item->reimbursement_pay, 0, ',', '.') }}</p>
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums text-rose-600 dark:text-rose-400 font-semibold">
                                - Rp {{ number_format($item->bpjs_deduction + $item->tax_deduction, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums font-extrabold text-emerald-600 dark:text-emerald-400">
                                Rp {{ number_format($item->net_salary, 0, ',', '.') }}
                            </td>
                            <td class="py-3.5 px-5 text-right space-x-1 whitespace-nowrap">
                                @if ($run->status === 'Draft' && ! $run->is_locked && $user->hasPermission('payroll.manage'))
                                    <form method="POST" action="{{ route('app.payroll.items.adjust', $item) }}" class="inline-flex items-center gap-1 mr-1">
                                        @csrf @method('PATCH')
                                        <input type="number" name="bonus_pay" value="{{ $item->bonus_pay }}" min="0" title="Bonus (Rp)" placeholder="Bonus" class="aero-input w-20 px-2 py-1 text-[11px]">
                                        <input type="number" name="other_deduction" value="{{ $item->other_deduction }}" min="0" title="Potongan Lain (Rp)" placeholder="Pot." class="aero-input w-20 px-2 py-1 text-[11px]">
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-[#0066FF] text-white text-[10px] font-bold cursor-pointer">Set</button>
                                    </form>
                                @elseif (in_array($run->status, ['Disetujui Owner', 'Dibayar'], true) && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
                                    <form method="POST" action="{{ route('app.payroll.items.transfer', $item) }}" class="inline-flex items-center gap-1 mr-1">
                                        @csrf @method('PATCH')
                                        <select name="transfer_status" class="aero-input px-1.5 py-1 text-[10px] font-semibold">
                                            <option value="Berhasil" @selected($item->transfer_status === 'Berhasil')>Transfer OK</option>
                                            <option value="Gagal" @selected($item->transfer_status === 'Gagal')>Transfer Gagal</option>
                                        </select>
                                        <input type="text" name="transfer_failure_reason" placeholder="Alasan jika gagal" class="aero-input w-24 px-1.5 py-1 text-[10px]">
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-[#0B132B] dark:bg-slate-700 text-white text-[10px] font-bold cursor-pointer">Catat</button>
                                    </form>
                                @endif
                                <a href="{{ route('ess.payslips.show', $item) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-[#F0F5FF] dark:bg-[#111C3A] text-[#0066FF] dark:text-sky-300 font-semibold hover:bg-[#0066FF] hover:text-white transition">Slip PDF</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@else
    <div class="aero-card p-12 text-center space-y-3">
        <p class="text-base font-bold text-[#0B132B] dark:text-white">Belum Ada Draft Payroll untuk Periode {{ $period }}</p>
        <p class="text-xs text-[#475569] dark:text-slate-400 max-w-md mx-auto">Klik tombol <strong>+ Generate Draft Payroll</strong> di kanan atas untuk menghitung otomatis gaji pokok, tunjangan, lembur disetujui, klaim disetujui, serta potongan BPJS &amp; PPh 21.</p>
    </div>
@endif
@endsection
