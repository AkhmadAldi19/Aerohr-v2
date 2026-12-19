@extends('layouts.app')

@section('title', __('ui.payroll_title') . ' — AEROHR')

@section('content')
@php
    $fmtMoney = fn (int|float $amount) => \App\Support\TenantFormatting::formatMoney((int) round($amount), $tenant);
    $freqLabels = [
        'weekly' => __('ui.freq_weekly'),
        'biweekly' => __('ui.freq_biweekly'),
        'semi_monthly' => __('ui.freq_semi_monthly'),
        'monthly' => __('ui.freq_monthly'),
    ];
@endphp

<x-ui.page-header
    :title="__('ui.payroll_title')"
    :subtitle="__('ui.payroll_subtitle')"
    breadcrumb="Payroll & Finance / Overview"
>
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <select name="payroll_group_id" onchange="this.form.submit()" aria-label="{{ __('ui.payroll_group_select') }}" class="aero-input px-3 py-2 text-xs font-semibold">
                @foreach ($payrollGroups as $pg)
                    <option value="{{ $pg->id }}" @selected($selectedGroup->id === $pg->id)>
                        {{ $pg->name }} ({{ strtoupper($pg->payroll_frequency) }})
                    </option>
                @endforeach
            </select>
            <input type="month" name="period" value="{{ $period }}" onchange="this.form.submit()" aria-label="Payroll Period" class="aero-input px-3.5 py-2 text-xs font-semibold dark:[color-scheme:dark]">
        </form>

        @if ($user->hasPermission('payroll.manage') && (! $run || $run->status !== 'Dibayar'))
            <form method="POST" action="{{ route('app.payroll.generate') }}">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <input type="hidden" name="payroll_group_id" value="{{ $selectedGroup->id }}">
                <x-ui.button type="submit" variant="primary">
                    {{ $run ? 'Hitung Ulang Draft' : '+ Generate Draft Payroll' }}
                </x-ui.button>
            </form>
        @endif
    </x-slot:actions>
</x-ui.page-header>

{{-- Multi-Frequency Payroll Groups & Server-Side 6-Period Preview (Checkpoint 3.9) --}}
<x-ui.card :title="__('ui.payroll_groups_title')" :subtitle="__('ui.payroll_groups_subtitle')">
    <x-slot:actions>
        <x-ui.button type="button" variant="secondary" size="sm" id="btnPreviewPeriods"
            data-url="{{ route('app.payroll.groups.preview', $selectedGroup) }}">
            {{ __('ui.preview_periods') }} ({{ $selectedGroup->name }})
        </x-ui.button>
    </x-slot:actions>

    <div class="space-y-5">
        @if ($selectedGroup->payroll_frequency !== 'monthly')
            <x-ui.alert tone="warning" :title="__('ui.compat_warning_title')">
                {{ __('ui.compat_warning_body') }}
            </x-ui.alert>
        @endif

        {{-- Existing Payroll Groups List --}}
        <x-ui.table>
            <thead>
                <tr>
                    <th>Grup Payroll</th>
                    <th>{{ __('ui.payroll_frequency') }}</th>
                    <th>{{ __('ui.salary_basis_policy') }}</th>
                    <th>Cutoff / Anchor</th>
                    <th>{{ __('ui.payment_schedule') }}</th>
                    <th class="text-right">Karyawan</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payrollGroups as $pg)
                    <tr>
                        <td>
                            <p class="font-bold text-[var(--text-primary)]">{{ $pg->name }}</p>
                            <p class="text-[11px] text-[var(--text-muted)]">
                                <code>{{ $pg->code }}</code>
                                @if ($pg->is_default)
                                    &bull; <span class="font-semibold text-[var(--brand-primary)]">{{ __('ui.payroll_group_default') }}</span>
                                @endif
                            </p>
                        </td>
                        <td><x-ui.badge tone="info">{{ $freqLabels[$pg->payroll_frequency] ?? $pg->payroll_frequency }}</x-ui.badge></td>
                        <td class="uppercase text-[11px] font-semibold">{{ $pg->salary_basis_policy }}</td>
                        <td class="text-[11px] aero-num">
                            @if ($pg->payroll_frequency === 'monthly')
                                {{ $pg->cutoff_mode === 'cutoff_day' ? 'Cutoff Tgl ' . $pg->cutoff_day : __('ui.cutoff_calendar_month') }}
                            @elseif ($pg->payroll_frequency === 'semi_monthly')
                                Split Tgl {{ $pg->semi_monthly_first_end_day ?? 15 }}
                            @else
                                Anchor: {{ $pg->cycle_anchor_date?->format('Y-m-d') ?? '-' }}
                            @endif
                        </td>
                        <td class="text-[11px]">{{ $pg->payment_schedule_type }} ({{ $pg->payment_day_value ?? '-' }})</td>
                        <td class="text-right aero-num font-bold">{{ $pg->active_assignments_count }}</td>
                        <td>
                            <x-ui.badge :tone="$pg->is_active ? 'success' : 'neutral'">
                                {{ $pg->is_active ? 'Aktif' : 'Nonaktif' }}
                            </x-ui.badge>
                        </td>
                        <td class="text-right whitespace-nowrap space-x-1">
                            <button type="button" onclick="loadPeriodPreview('{{ route('app.payroll.groups.preview', $pg) }}')"
                                class="px-2.5 py-1 rounded-lg border border-[var(--border-subtle)] text-[11px] font-semibold hover:border-[var(--brand-primary)] cursor-pointer">
                                Preview
                            </button>
                            @if (! $pg->is_default && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
                                <form method="POST" action="{{ route('app.payroll.groups.update', $pg) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $pg->is_active ? 0 : 1 }}">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-[var(--bg-surface-muted)] text-[11px] font-semibold cursor-pointer">
                                        {{ $pg->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>

        {{-- Live Server-Side 6-Period Preview Container --}}
        <div id="periodPreviewBox" class="hidden rounded-xl border border-[var(--border-subtle)] bg-[var(--bg-surface-muted)] p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <p id="periodPreviewTitle" class="text-xs font-bold text-[var(--text-primary)]"></p>
                <button type="button" onclick="document.getElementById('periodPreviewBox').classList.add('hidden')" class="text-xs text-[var(--text-muted)] hover:text-[var(--text-primary)] cursor-pointer">&times;</button>
            </div>
            <div id="periodPreviewWarning" class="hidden"></div>
            <div class="aero-table-wrap">
                <table class="aero-table">
                    <thead>
                        <tr>
                            <th>Kode Periode</th>
                            <th>Mulai</th>
                            <th>Selesai</th>
                            <th>Jadwal Pembayaran</th>
                            <th>Frekuensi</th>
                        </tr>
                    </thead>
                    <tbody id="periodPreviewBody"></tbody>
                </table>
            </div>
        </div>

        {{-- Create New Payroll Group + Assign Employee (Collapsible for clean density) --}}
        @if ($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <details class="rounded-xl border border-[var(--border-subtle)] bg-[var(--bg-surface-muted)] p-4 text-xs">
                    <summary class="cursor-pointer font-bold text-[var(--brand-primary)] dark:text-[var(--brand-accent)]">
                        {{ __('ui.payroll_group_create') }}
                    </summary>
                    <form method="POST" action="{{ route('app.payroll.groups.store') }}" class="mt-3 pt-3 border-t border-[var(--border-subtle)] grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @csrf
                        <label class="space-y-1">
                            <span class="font-semibold">Nama Grup *</span>
                            <input type="text" name="name" required placeholder="cth. Operator Pabrik Biweekly" class="aero-input w-full px-3 py-1.5">
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Kode Grup *</span>
                            <input type="text" name="code" required placeholder="cth. factory-biweekly" class="aero-input w-full px-3 py-1.5">
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">{{ __('ui.payroll_frequency') }} *</span>
                            <select name="payroll_frequency" id="pgFrequencySelect" onchange="syncPayrollGroupFields()" class="aero-input w-full px-3 py-1.5">
                                <option value="monthly">{{ __('ui.freq_monthly') }}</option>
                                <option value="semi_monthly">{{ __('ui.freq_semi_monthly') }}</option>
                                <option value="biweekly">{{ __('ui.freq_biweekly') }}</option>
                                <option value="weekly">{{ __('ui.freq_weekly') }}</option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">{{ __('ui.salary_basis_policy') }} *</span>
                            <select name="salary_basis_policy" class="aero-input w-full px-3 py-1.5">
                                <option value="monthly">Monthly</option>
                                <option value="daily">Daily</option>
                                <option value="hourly">Hourly</option>
                                <option value="mixed">Mixed</option>
                            </select>
                        </label>

                        {{-- Dynamic: Weekly / Biweekly Anchor --}}
                        <label id="pgAnchorWrap" class="space-y-1 hidden">
                            <span class="font-semibold">{{ __('ui.cycle_anchor_date') }}</span>
                            <input type="date" name="cycle_anchor_date" value="{{ now()->startOfYear()->toDateString() }}" class="aero-input w-full px-3 py-1.5">
                        </label>

                        {{-- Dynamic: Semi-Monthly Split --}}
                        <label id="pgSplitWrap" class="space-y-1 hidden">
                            <span class="font-semibold">{{ __('ui.semi_monthly_split_day') }}</span>
                            <input type="number" name="semi_monthly_first_end_day" min="10" max="20" value="15" class="aero-input w-full px-3 py-1.5">
                        </label>

                        {{-- Dynamic: Monthly Cutoff Mode & Day --}}
                        <label id="pgCutoffModeWrap" class="space-y-1">
                            <span class="font-semibold">{{ __('ui.cutoff_mode') }}</span>
                            <select name="cutoff_mode" id="pgCutoffModeSelect" onchange="syncPayrollGroupFields()" class="aero-input w-full px-3 py-1.5">
                                <option value="calendar_month">{{ __('ui.cutoff_calendar_month') }}</option>
                                <option value="cutoff_day">{{ __('ui.cutoff_custom_day') }}</option>
                            </select>
                        </label>
                        <label id="pgCutoffDayWrap" class="space-y-1 hidden">
                            <span class="font-semibold">{{ __('ui.cutoff_day') }}</span>
                            <input type="number" name="cutoff_day" min="1" max="31" value="25" class="aero-input w-full px-3 py-1.5">
                        </label>

                        <label class="space-y-1">
                            <span class="font-semibold">{{ __('ui.payment_schedule') }}</span>
                            <select name="payment_schedule_type" class="aero-input w-full px-3 py-1.5">
                                <option value="fixed_day">Fixed Day of Month</option>
                                <option value="days_after_period_end">Days After Period End</option>
                                <option value="working_days_after_period_end">Working Days After Period End</option>
                                <option value="period_end">At Period End</option>
                                <option value="fixed_weekday">Fixed Weekday</option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Nilai Hari / Offset</span>
                            <input type="number" name="payment_day_value" min="0" max="31" value="28" class="aero-input w-full px-3 py-1.5">
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Penyesuaian Akhir Pekan</span>
                            <select name="weekend_adjustment" class="aero-input w-full px-3 py-1.5">
                                <option value="previous_working_day">Previous Working Day</option>
                                <option value="next_working_day">Next Working Day</option>
                                <option value="none">None</option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Penyesuaian Hari Libur</span>
                            <select name="holiday_adjustment" class="aero-input w-full px-3 py-1.5">
                                <option value="previous_working_day">Previous Working Day</option>
                                <option value="next_working_day">Next Working Day</option>
                                <option value="none">None</option>
                            </select>
                        </label>

                        <div class="sm:col-span-2 flex justify-end pt-1">
                            <x-ui.button type="submit" variant="primary" size="sm">Simpan Payroll Group</x-ui.button>
                        </div>
                    </form>
                </details>

                <details class="rounded-xl border border-[var(--border-subtle)] bg-[var(--bg-surface-muted)] p-4 text-xs">
                    <summary class="cursor-pointer font-bold text-[var(--brand-primary)] dark:text-[var(--brand-accent)]">
                        {{ __('ui.assign_employee_group') }} ({{ $recentAssignments->count() }} riwayat)
                    </summary>
                    <form method="POST" action="{{ route('app.payroll.groups.assign') }}" class="mt-3 pt-3 border-t border-[var(--border-subtle)] grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @csrf
                        <label class="space-y-1">
                            <span class="font-semibold">Karyawan *</span>
                            <select name="user_id" required class="aero-input w-full px-3 py-1.5">
                                @foreach ($employeesList as $empOpt)
                                    <option value="{{ $empOpt->id }}">{{ $empOpt->name }} ({{ $empOpt->employee_code }} &bull; {{ $empOpt->salary_basis ?: 'monthly' }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Payroll Group *</span>
                            <select name="payroll_group_id" required class="aero-input w-full px-3 py-1.5">
                                @foreach ($payrollGroups as $pg)
                                    <option value="{{ $pg->id }}">{{ $pg->name }} ({{ $pg->payroll_frequency }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">{{ __('ui.effective_start_date') }} *</span>
                            <input type="date" name="effective_start_date" required value="{{ now()->toDateString() }}" class="aero-input w-full px-3 py-1.5">
                        </label>
                        <label class="space-y-1">
                            <span class="font-semibold">Catatan</span>
                            <input type="text" name="notes" placeholder="Mutasi grup / penempatan..." class="aero-input w-full px-3 py-1.5">
                        </label>
                        <div class="sm:col-span-2 flex justify-end pt-1">
                            <x-ui.button type="submit" variant="primary" size="sm">Simpan Penugasan</x-ui.button>
                        </div>
                    </form>
                </details>
            </div>
        @endif
    </div>
</x-ui.card>

{{-- Konfigurasi Formula Payroll (Terdokumentasi & Dapat Dikonfigurasi Tenant) --}}
@if ($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
    <details class="aero-card p-4 text-xs">
        <summary class="cursor-pointer font-bold text-[var(--brand-primary)] dark:text-[var(--brand-accent)]">
            ⚙ Konfigurasi Formula Payroll Perusahaan (Tunjangan {{ $config->allowance_rate_percent }}% &bull; Lembur 1/{{ $config->overtime_divisor_hours }}&times;{{ $config->overtime_multiplier }} &bull; BPJS {{ $config->bpjs_rate_percent }}% &bull; Pajak {{ $config->tax_rate_percent }}% &bull; Cutoff: {{ $config->cutoff_mode === 'cutoff_day' ? 'Tgl '.$config->cutoff_day : 'Calendar Month' }})
        </summary>
        <form method="POST" action="{{ route('app.payroll.config.update') }}" class="mt-3 pt-3 border-t border-[var(--border-subtle)] grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            @csrf
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Tunjangan (%)</span>
                <input type="number" step="0.01" name="allowance_rate_percent" value="{{ $config->allowance_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Pembagi Jam Lembur</span>
                <input type="number" name="overtime_divisor_hours" value="{{ $config->overtime_divisor_hours }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Pengali Lembur</span>
                <input type="number" step="0.1" name="overtime_multiplier" value="{{ $config->overtime_multiplier }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Potongan BPJS (%)</span>
                <input type="number" step="0.01" name="bpjs_rate_percent" value="{{ $config->bpjs_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Tarif Pajak (%)</span>
                <input type="number" step="0.01" name="tax_rate_percent" value="{{ $config->tax_rate_percent }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Ambang Pajak</span>
                <input type="number" name="tax_threshold" value="{{ $config->tax_threshold }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Denda Telat/Hari</span>
                <input type="number" name="late_penalty_per_day" value="{{ $config->late_penalty_per_day }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Potongan Unpaid Leave/Hari</span>
                <input type="number" name="unpaid_leave_deduction_per_day" value="{{ $config->unpaid_leave_deduction_per_day }}" required class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">{{ __('ui.cutoff_mode') }}</span>
                <select name="cutoff_mode" class="aero-input w-full px-2.5 py-1.5">
                    <option value="calendar_month" @selected(($config->cutoff_mode ?? 'calendar_month') === 'calendar_month')>{{ __('ui.cutoff_calendar_month') }}</option>
                    <option value="cutoff_day" @selected(($config->cutoff_mode ?? 'calendar_month') === 'cutoff_day')>{{ __('ui.cutoff_custom_day') }}</option>
                </select>
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">{{ __('ui.cutoff_day') }}</span>
                <input type="number" min="1" max="31" name="cutoff_day" value="{{ $config->cutoff_day ?? 31 }}" class="aero-input w-full px-2.5 py-1.5">
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Mode Prorasi</span>
                <select name="proration_mode" class="aero-input w-full px-2.5 py-1.5">
                    <option value="calendar_days" @selected(($config->proration_mode ?? 'calendar_days') === 'calendar_days')>Calendar Days</option>
                    <option value="working_days" @selected(($config->proration_mode ?? 'calendar_days') === 'working_days')>Working Days (Per Shift)</option>
                    <option value="none" @selected(($config->proration_mode ?? 'calendar_days') === 'none')>None</option>
                </select>
            </label>
            <label class="space-y-1">
                <span class="font-semibold text-[var(--text-secondary)]">Pembulatan (Rounding)</span>
                <select name="rounding_unit" class="aero-input w-full px-2.5 py-1.5">
                    @foreach ([1, 100, 500, 1000] as $unit)
                        <option value="{{ $unit }}" @selected((int) ($config->rounding_unit ?? 100) === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
            </label>
            <input type="text" name="payslip_footer_note" value="{{ $config->payslip_footer_note }}" placeholder="Catatan footer slip gaji resmi..." class="aero-input col-span-2 px-2.5 py-1.5">
            <input type="text" name="formula_notes" value="{{ $config->formula_notes }}" placeholder="Catatan dokumentasi formula..." class="aero-input px-2.5 py-1.5">
            <x-ui.button type="submit" variant="primary" size="sm">Simpan Formula</x-ui.button>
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
                    <span class="px-3 py-1 rounded-full {{ $idx <= $currentIdx ? 'bg-[var(--brand-primary)] text-white' : 'bg-[var(--bg-surface-muted)] text-[var(--text-secondary)]' }}">
                        {{ $idx + 1 }}. {{ $st }}
                    </span>
                    @if ($idx < count($steps) - 1)
                        <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&rarr;</span>
                    @endif
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if (! $run->hr_validated_at && $user->hasAnyPermission(['employees.manage', 'payroll.view', 'payroll.approve_final']))
                    <form method="POST" action="{{ route('app.payroll.hr-validate', $run) }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="sm">✓ Validasi Data HR</x-ui.button>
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
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-xs cursor-pointer">
                            Bayar &amp; Rilis Slip Gaji PDF
                        </button>
                    </form>
                @endif

                <x-ui.button :href="route('app.payroll.export-csv', $run)" variant="outline" size="sm">
                    Ekspor CSV Bank
                </x-ui.button>
            </div>
        </div>

        @if ($run->hr_validated_at)
            <x-ui.alert tone="success">
                <strong>✓ Validasi HR Selesai:</strong> {{ $run->hrValidator?->name }} ({{ \App\Support\TenantFormatting::formatDate($run->hr_validated_at, $tenant) }} {{ \App\Support\TenantFormatting::formatTime($run->hr_validated_at, $tenant) }}) &mdash; {{ $run->hr_validation_note }}
            </x-ui.alert>
        @endif

        @if ($run->is_locked && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
            <form method="POST" action="{{ route('app.payroll.reopen', $run) }}" class="flex flex-wrap items-center gap-2 p-3 rounded-xl aero-badge-danger text-xs">
                @csrf
                <span class="font-bold">🔒 Payroll Terkunci</span>
                <input type="text" name="reopen_reason" required minlength="5" placeholder="Alasan wajib untuk membuka kunci (Reopen)..." class="aero-input px-3 py-1.5 text-xs flex-1 min-w-[200px]">
                <x-ui.button type="submit" variant="danger" size="sm">Reopen dengan Audit Log</x-ui.button>
            </form>
        @endif

        @if ($run->owner_note)
            <x-ui.alert tone="warning">
                <strong>Catatan Owner:</strong> {{ $run->owner_note }}
            </x-ui.alert>
        @endif
    </div>

    {{-- 3 Summary KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <x-ui.stat-card label="Total Gaji Kotor (Gross)" :value="$fmtMoney($run->total_gross)" />
        <x-ui.stat-card label="Total Potongan (BPJS & PPh 21)" :value="'- ' . $fmtMoney($run->total_deductions)" tone="danger" />
        <x-ui.stat-card label="Total Dibayarkan (Take-Home Pay)" :value="$fmtMoney($run->total_net)" tone="success" />
    </div>

    {{-- Payroll Items Table --}}
    <x-ui.card :padded="false">
        <x-ui.table>
            <thead>
                <tr>
                    <th>Karyawan</th>
                    <th class="text-right">Gaji Pokok + Tunj.</th>
                    <th class="text-right">Lembur &amp; Klaim</th>
                    <th class="text-right">Potongan</th>
                    <th class="text-right">Gaji Bersih</th>
                    <th class="text-right">Slip</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($run->items as $item)
                    <tr>
                        <td>
                            <p class="font-bold text-[var(--text-primary)]">{{ $item->user?->name }}</p>
                            <p class="text-[11px] text-[var(--text-secondary)]">{{ $item->user?->department?->name }} &bull; {{ $item->user?->employee_code }}</p>
                            <p class="text-[10px] text-[var(--text-muted)]">Hadir {{ $item->attendance_days }}h &bull; Telat {{ $item->late_days }}h &bull; Cuti {{ $item->leave_days }}h</p>
                            @if ($item->transfer_status === 'Gagal')
                                <p class="text-[10px] font-bold text-rose-600">⚠ Transfer Gagal: {{ $item->transfer_failure_reason }}</p>
                            @elseif ($item->transfer_status === 'Berhasil')
                                <p class="text-[10px] font-semibold text-emerald-600">✓ Transfer Berhasil {{ $item->transfer_reference ? '('.$item->transfer_reference.')' : '' }}</p>
                            @endif
                        </td>
                        <td class="text-right aero-num">
                            <p class="font-semibold text-[var(--text-primary)]">{{ $fmtMoney($item->base_salary + $item->allowance) }}</p>
                            <p class="text-[10px] text-[var(--text-muted)]">Pokok {{ $fmtMoney($item->base_salary) }}</p>
                        </td>
                        <td class="text-right aero-num">
                            <p class="font-semibold text-[var(--brand-primary)] dark:text-sky-400">+ {{ $fmtMoney($item->overtime_pay + $item->reimbursement_pay) }}</p>
                            <p class="text-[10px] text-[var(--text-muted)]">{{ $item->overtime_hours }}j lembur &bull; klaim {{ $fmtMoney($item->reimbursement_pay) }}</p>
                        </td>
                        <td class="text-right aero-num text-rose-600 dark:text-rose-400 font-semibold">
                            - {{ $fmtMoney($item->bpjs_deduction + $item->tax_deduction) }}
                        </td>
                        <td class="text-right aero-num font-extrabold text-emerald-600 dark:text-emerald-400">
                            {{ $fmtMoney($item->net_salary) }}
                        </td>
                        <td class="text-right space-x-1 whitespace-nowrap">
                            @if ($run->status === 'Draft' && ! $run->is_locked && $user->hasPermission('payroll.manage'))
                                <form method="POST" action="{{ route('app.payroll.items.adjust', $item) }}" class="inline-flex items-center gap-1 mr-1">
                                    @csrf @method('PATCH')
                                    <input type="number" name="bonus_pay" value="{{ $item->bonus_pay }}" min="0" title="Bonus" placeholder="Bonus" class="aero-input w-20 px-2 py-1 text-[11px]">
                                    <input type="number" name="other_deduction" value="{{ $item->other_deduction }}" min="0" title="Potongan Lain" placeholder="Pot." class="aero-input w-20 px-2 py-1 text-[11px]">
                                    <button type="submit" class="px-2 py-1 rounded-lg bg-[var(--brand-primary)] text-white text-[10px] font-bold cursor-pointer">Set</button>
                                </form>
                            @elseif (in_array($run->status, ['Disetujui Owner', 'Dibayar'], true) && $user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']))
                                <form method="POST" action="{{ route('app.payroll.items.transfer', $item) }}" class="inline-flex items-center gap-1 mr-1">
                                    @csrf @method('PATCH')
                                    <select name="transfer_status" class="aero-input px-1.5 py-1 text-[10px] font-semibold">
                                        <option value="Berhasil" @selected($item->transfer_status === 'Berhasil')>Transfer OK</option>
                                        <option value="Gagal" @selected($item->transfer_status === 'Gagal')>Transfer Gagal</option>
                                    </select>
                                    <input type="text" name="transfer_failure_reason" placeholder="Alasan jika gagal" class="aero-input w-24 px-1.5 py-1 text-[10px]">
                                    <button type="submit" class="px-2 py-1 rounded-lg bg-slate-800 text-white text-[10px] font-bold cursor-pointer">Catat</button>
                                </form>
                            @endif
                            <a href="{{ route('ess.payslips.show', $item) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-[var(--bg-surface-muted)] text-[var(--brand-primary)] dark:text-sky-300 font-semibold hover:bg-[var(--brand-primary)] hover:text-white transition">Slip PDF</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    </x-ui.card>
@else
    <x-ui.empty-state
        :title="'Belum Ada Draft Payroll untuk Periode ' . $period"
        description="Pilih Payroll Group dan klik + Generate Draft Payroll untuk menghitung otomatis gaji pokok, tunjangan, lembur disetujui, klaim disetujui, serta potongan BPJS & PPh 21."
    />
@endif

<script>
    function syncPayrollGroupFields() {
        const freq = document.getElementById('pgFrequencySelect')?.value || 'monthly';
        const mode = document.getElementById('pgCutoffModeSelect')?.value || 'calendar_month';
        const anchorWrap = document.getElementById('pgAnchorWrap');
        const splitWrap = document.getElementById('pgSplitWrap');
        const modeWrap = document.getElementById('pgCutoffModeWrap');
        const dayWrap = document.getElementById('pgCutoffDayWrap');

        anchorWrap?.classList.toggle('hidden', !['weekly', 'biweekly'].includes(freq));
        splitWrap?.classList.toggle('hidden', freq !== 'semi_monthly');
        modeWrap?.classList.toggle('hidden', freq !== 'monthly');
        dayWrap?.classList.toggle('hidden', !(freq === 'monthly' && mode === 'cutoff_day'));
    }

    async function loadPeriodPreview(url) {
        const box = document.getElementById('periodPreviewBox');
        const title = document.getElementById('periodPreviewTitle');
        const body = document.getElementById('periodPreviewBody');
        const warn = document.getElementById('periodPreviewWarning');
        if (!box || !body) return;

        box.classList.remove('hidden');
        title.textContent = 'Memuat pratinjau periode dari server...';
        body.innerHTML = '';
        warn.classList.add('hidden');

        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            title.textContent = `Pratinjau 6 Periode — ${data.group_name} (${data.frequency.toUpperCase()})`;

            if (data.warning) {
                warn.className = 'p-3 rounded-xl aero-badge-warning text-xs font-semibold';
                warn.textContent = data.warning;
                warn.classList.remove('hidden');
            }

            body.innerHTML = (data.periods || []).map((p) => `
                <tr>
                    <td class="font-bold aero-num">${p.period_code}</td>
                    <td class="aero-num">${p.start}</td>
                    <td class="aero-num">${p.end}</td>
                    <td class="font-semibold text-emerald-700 dark:text-emerald-400 aero-num">${p.payment_date}</td>
                    <td class="uppercase text-[11px]">${p.frequency}</td>
                </tr>
            `).join('');
        } catch (err) {
            title.textContent = 'Gagal memuat pratinjau periode.';
        }
    }

    document.getElementById('btnPreviewPeriods')?.addEventListener('click', function () {
        loadPeriodPreview(this.dataset.url);
    });
    syncPayrollGroupFields();
</script>
@endsection
