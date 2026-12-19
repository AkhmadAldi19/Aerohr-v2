<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollConfig;
use App\Models\PayrollGroup;
use App\Models\PayrollGroupAssignment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\ApprovalWorkflowService;
use App\Services\PayrollGroupService;
use App\Services\PayrollPaymentScheduleService;
use App\Services\PayrollPeriodService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PayrollV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $period = $request->query('period', now()->format('Y-m'));

        $run = PayrollRun::query()
            ->with(['items.user.department', 'creator', 'approver', 'hrValidator', 'reopener'])
            ->where('tenant_id', $tenant->id)
            ->where('period', $period)
            ->first();

        $history = PayrollRun::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('period')
            ->take(12)
            ->get();

        $config = PayrollConfig::forTenant($tenant->id);
        $approvers = ApprovalWorkflowService::resolveApprovers($tenant->id, 'payroll', 1, null, (int) ($run?->total_net ?? 0));

        $defaultGroup = PayrollGroup::defaultForTenant($tenant->id);
        $payrollGroups = PayrollGroup::query()
            ->where('tenant_id', $tenant->id)
            ->withCount(['assignments as active_assignments_count' => fn ($q) => $q->where('is_primary', true)->whereNull('effective_end_date')])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $selectedGroupId = (int) $request->query('payroll_group_id', $defaultGroup->id);
        $selectedGroup = $payrollGroups->firstWhere('id', $selectedGroupId) ?? $defaultGroup;

        $employeesList = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'salary_basis']);

        $recentAssignments = PayrollGroupAssignment::query()
            ->with(['user:id,name,employee_code,salary_basis', 'payrollGroup:id,name,payroll_frequency'])
            ->where('tenant_id', $tenant->id)
            ->where('is_primary', true)
            ->orderByDesc('effective_start_date')
            ->take(20)
            ->get();

        return view('portals.app.payroll.index', [
            'user' => $user,
            'tenant' => $tenant,
            'period' => $period,
            'run' => $run,
            'history' => $history,
            'config' => $config,
            'approvers' => $approvers,
            'payrollGroups' => $payrollGroups,
            'selectedGroup' => $selectedGroup,
            'employeesList' => $employeesList,
            'recentAssignments' => $recentAssignments,
        ]);
    }

    public function updateConfig(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        abort_unless($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']), 403);

        $validated = $request->validate([
            'allowance_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'overtime_divisor_hours' => ['required', 'integer', 'min:100', 'max:300'],
            'overtime_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'bpjs_rate_percent' => ['required', 'numeric', 'min:0', 'max:25'],
            'tax_rate_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'tax_threshold' => ['required', 'integer', 'min:0'],
            'late_penalty_per_day' => ['required', 'integer', 'min:0'],
            'unpaid_leave_deduction_per_day' => ['required', 'integer', 'min:0'],
            'cutoff_mode' => ['nullable', Rule::in(['calendar_month', 'cutoff_day'])],
            'cutoff_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'payment_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'proration_mode' => ['nullable', Rule::in(['calendar_days', 'working_days', 'none'])],
            'rounding_unit' => ['nullable', Rule::in([1, 100, 500, 1000])],
            'effective_date' => ['nullable', 'date'],
            'payslip_footer_note' => ['nullable', 'string', 'max:255'],
            'formula_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $config = PayrollConfig::forTenant($tenant->id);
        $config->update([
            ...$validated,
            'cutoff_mode' => $validated['cutoff_mode'] ?? $config->cutoff_mode ?? 'calendar_month',
            'cutoff_day' => (int) ($validated['cutoff_day'] ?? $config->cutoff_day ?? 31),
            'payment_day' => (int) ($validated['payment_day'] ?? $config->payment_day ?? 28),
            'proration_mode' => $validated['proration_mode'] ?? $config->proration_mode ?? 'calendar_days',
            'rounding_unit' => (int) ($validated['rounding_unit'] ?? $config->rounding_unit ?? 100),
            'updated_by' => $user->id,
        ]);

        ActivityNotificationService::audit(
            $user,
            'payroll.config_updated',
            'Konfigurasi Formula Payroll',
            "Tunjangan {$validated['allowance_rate_percent']}% | Lembur 1/{$validated['overtime_divisor_hours']}x{$validated['overtime_multiplier']} | BPJS {$validated['bpjs_rate_percent']}% | Pajak {$validated['tax_rate_percent']}% | Cutoff Tgl {$config->cutoff_day}",
            'PayrollConfig',
            $config->id
        );

        return back()->with('success', 'Konfigurasi formula payroll berhasil disimpan & tercatat di Audit Log.');
    }

    /**
     * Resolve deterministic payroll cutoff date window using EXPLICIT cutoff_mode
     * ('calendar_month' or 'cutoff_day' 1..31 clamped to month end).
     * Never infers calendar_month from the numerical cutoff_day value.
     *
     * @return array{start: Carbon, end: Carbon, mode: string, effective_cutoff_day: int|null}
     */
    public static function resolveCutoffWindow(string $period, int $cutoffDay, string $cutoffMode = 'cutoff_day'): array
    {
        return PayrollPeriodService::resolveMonthlyPeriod($period, $cutoffMode, $cutoffDay);
    }

    public function generate(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'payroll_group_id' => ['nullable', 'integer'],
        ]);

        $period = $validated['period'];
        $config = PayrollConfig::forTenant($tenant->id);

        $explicitGroupId = $validated['payroll_group_id'] ?? null;
        $group = $explicitGroupId
            ? PayrollGroup::query()->where('tenant_id', $tenant->id)->findOrFail($explicitGroupId)
            : PayrollGroup::defaultForTenant($tenant->id);

        $frequency = (string) ($group->payroll_frequency ?? 'monthly');
        $cutoffMode = $explicitGroupId
            ? (string) ($group->cutoff_mode ?? 'calendar_month')
            : (string) ($config->cutoff_mode ?? 'calendar_month');
        $cutoffDay = $explicitGroupId
            ? (int) ($group->cutoff_day ?? 31)
            : (int) ($config->cutoff_day ?? 31);

        $window = self::resolveCutoffWindow($period, $cutoffDay, $cutoffMode);
        $startOfMonth = $window['start'];
        $endOfMonth = $window['end'];

        $employees = User::query()
            ->with(['workShift', 'department'])
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Guard against unapproved salary_basis <-> payroll frequency conversions
        foreach ($employees as $emp) {
            $basis = (string) ($emp->salary_basis ?: 'monthly');
            $compat = PayrollGroupService::validateCompensationCompatibility($basis, $frequency);
            if (! $compat['allowed']) {
                return back()->withErrors(['payroll' => $compat['reason']]);
            }
        }

        $run = PayrollRun::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'period' => $period],
            ['status' => 'Draft', 'created_by' => $user->id],
        );

        if ($run->is_locked || $run->status === 'Dibayar') {
            return back()->withErrors(['payroll' => "Payroll periode {$period} sudah dikunci/dibayar. Gunakan fitur Reopen dengan alasan untuk mengubahnya."]);
        }

        $totalGross = 0;
        $totalDeductions = 0;
        $totalNet = 0;

        $periodTotalDays = max(1, (int) $startOfMonth->diffInDays($endOfMonth) + 1);
        $prorationMode = (string) ($config->proration_mode ?? 'calendar_days');

        foreach ($employees as $emp) {
            $base = (int) $emp->base_salary;

            // Distinct deterministic proration modes supporting mid-period join_date & exit_date
            // Both numerator and denominator are evaluated using the employee's own workShift & location holidays.
            if ($prorationMode !== 'none' && ($emp->join_date || $emp->exit_date)) {
                $effStart = $startOfMonth->copy()->startOfDay();
                $effEnd = $endOfMonth->copy()->startOfDay();
                $needsProration = false;

                if ($emp->join_date) {
                    $joinDate = Carbon::parse($emp->join_date)->startOfDay();
                    if ($joinDate->greaterThan($effStart) && $joinDate->lessThanOrEqualTo($effEnd)) {
                        $effStart = $joinDate;
                        $needsProration = true;
                    }
                }
                if ($emp->exit_date) {
                    $exitDate = Carbon::parse($emp->exit_date)->startOfDay();
                    if ($exitDate->greaterThanOrEqualTo($effStart) && $exitDate->lessThan($effEnd)) {
                        $effEnd = $exitDate;
                        $needsProration = true;
                    }
                }

                if ($needsProration) {
                    if ($prorationMode === 'working_days') {
                        $empPeriodWorking = max(1, \App\Services\LeavePolicyService::calculateWorkingLeaveDays(
                            $tenant->id,
                            $startOfMonth->toDateString(),
                            $endOfMonth->toDateString(),
                            $emp->workShift,
                            $emp->department?->office_location_id
                        ));
                        $activeWorking = \App\Services\LeavePolicyService::calculateWorkingLeaveDays(
                            $tenant->id,
                            $effStart->toDateString(),
                            $effEnd->toDateString(),
                            $emp->workShift,
                            $emp->department?->office_location_id
                        );
                        $base = (int) round($base * ($activeWorking / $empPeriodWorking));
                    } else {
                        $activeCalendar = max(1, (int) $effStart->diffInDays($effEnd) + 1);
                        $base = (int) round($base * ($activeCalendar / $periodTotalDays));
                    }
                }
            }

            $allowance = (int) round($base * ($config->allowance_rate_percent / 100));

            $attendanceDays = AttendanceLog::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->whereBetween('attendance_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->count();

            $lateDays = AttendanceLog::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->where('status', 'Terlambat')
                ->whereBetween('attendance_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->count();

            $leaveDays = (int) LeaveRequest::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->where('status', 'Disetujui')
                ->whereBetween('start_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->sum('days_count');

            $overtimeHours = (float) OvertimeRequest::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->where('status', 'Disetujui')
                ->whereBetween('overtime_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->sum('hours');

            $hourlyRate = $base > 0 ? ($base / max(1, $config->overtime_divisor_hours)) : 0;
            $overtimePay = (int) round($hourlyRate * $config->overtime_multiplier * $overtimeHours);

            $reimbursementPay = (int) ClaimRequest::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->where('status', 'Disetujui')
                ->whereBetween('claim_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->sum('amount');

            $unpaidLeaveDays = (int) LeaveRequest::query()
                ->where('tenant_id', $tenant->id)
                ->where('user_id', $emp->id)
                ->where('status', 'Disetujui')
                ->where(fn ($q) => $q->where('type', 'Cuti Tanpa Gaji')->orWhere('is_paid', false))
                ->whereBetween('start_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->sum('days_count');

            $latePenalty = ($lateDays * $config->late_penalty_per_day)
                + ($unpaidLeaveDays * $config->unpaid_leave_deduction_per_day);
            $gross = $base + $allowance + $overtimePay + $reimbursementPay;
            $bpjs = (int) round($base * ($config->bpjs_rate_percent / 100));
            $tax = $base > $config->tax_threshold ? (int) round(($base - $config->tax_threshold) * ($config->tax_rate_percent / 100)) : 0;
            $deductions = $bpjs + $tax + $latePenalty;
            $rawNet = max(0, $gross - $deductions);
            $roundingUnit = max(1, (int) ($config->rounding_unit ?? 1));
            $net = $roundingUnit > 1 ? (int) (round($rawNet / $roundingUnit) * $roundingUnit) : $rawNet;

            PayrollItem::query()->updateOrCreate(
                ['payroll_run_id' => $run->id, 'user_id' => $emp->id],
                [
                    'tenant_id' => $tenant->id,
                    'base_salary' => $base,
                    'allowance' => $allowance,
                    'attendance_days' => $attendanceDays,
                    'late_days' => $lateDays,
                    'leave_days' => $leaveDays,
                    'overtime_hours' => $overtimeHours,
                    'overtime_pay' => $overtimePay,
                    'reimbursement_pay' => $reimbursementPay,
                    'bpjs_deduction' => $bpjs,
                    'tax_deduction' => $tax,
                    'other_deduction' => $latePenalty,
                    'net_salary' => $net,
                    'payment_status' => 'Draft',
                    'transfer_status' => 'Menunggu',
                ],
            );

            $totalGross += $gross;
            $totalDeductions += $deductions;
            $totalNet += $net;
        }

        $runPayload = [
            'status' => 'Draft',
            'total_gross' => $totalGross,
            'total_deductions' => $totalDeductions,
            'total_net' => $totalNet,
            'created_by' => $user->id,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('payroll_runs', 'config_snapshot')) {
            $runPayload['cutoff_start_date'] = $startOfMonth->toDateString();
            $runPayload['cutoff_end_date'] = $endOfMonth->toDateString();
            if (\Illuminate\Support\Facades\Schema::hasColumn('payroll_runs', 'payroll_group_id')) {
                $runPayload['payroll_group_id'] = $group->id;
                $runPayload['payroll_frequency'] = $frequency;
                $runPayload['period_code'] = $period;
                $runPayload['payment_date'] = PayrollPaymentScheduleService::resolvePaymentDate(
                    $group,
                    $startOfMonth,
                    $endOfMonth
                )->toDateString();
            }
            $runPayload['config_snapshot'] = [
                'allowance_rate_percent' => $config->allowance_rate_percent,
                'overtime_divisor_hours' => $config->overtime_divisor_hours,
                'overtime_multiplier' => $config->overtime_multiplier,
                'bpjs_rate_percent' => $config->bpjs_rate_percent,
                'tax_rate_percent' => $config->tax_rate_percent,
                'tax_threshold' => $config->tax_threshold,
                'late_penalty_per_day' => $config->late_penalty_per_day,
                'unpaid_leave_deduction_per_day' => $config->unpaid_leave_deduction_per_day,
                'cutoff_mode' => $cutoffMode,
                'cutoff_day' => $cutoffDay,
                'payroll_group_id' => $group->id,
                'payroll_frequency' => $frequency,
                'proration_mode' => $prorationMode,
                'rounding_unit' => max(1, (int) ($config->rounding_unit ?? 1)),
                'captured_at' => now()->toIso8601String(),
            ];
        }
        $run->update($runPayload);

        ActivityNotificationService::audit($user, 'payroll.generated', $period, "Draft payroll dihitung untuk {$employees->count()} karyawan (Net: Rp ".number_format($totalNet, 0, ',', '.').')', 'PayrollRun', $run->id);

        return redirect()->route('app.payroll.index', ['period' => $period])
            ->with('success', "Draft Payroll {$period} berhasil digenerate untuk {$employees->count()} karyawan (menarik absensi, cuti, lembur & klaim sesuai formula tenant).");
    }

    public function hrValidate(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollRun->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['employees.manage', 'payroll.view', 'payroll.approve_final']), 403, 'Validasi data HR hanya untuk HR Manager atau Owner.');

        $validated = $request->validate([
            'hr_validation_note' => ['nullable', 'string', 'max:255'],
        ]);

        $payrollRun->update([
            'hr_validated_by' => $user->id,
            'hr_validated_at' => now(),
            'hr_validation_note' => ($validated['hr_validation_note'] ?? null) ?: 'Data absensi, cuti, lembur & status karyawan telah divalidasi HR.',
        ]);

        ActivityNotificationService::audit($user, 'payroll.hr_validated', $payrollRun->period, $payrollRun->hr_validation_note, 'PayrollRun', $payrollRun->id);
        ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'payroll.manage', "Validasi HR Payroll {$payrollRun->period} Selesai", "{$user->name} telah memvalidasi data absensi & HR. Finance dapat melanjutkan rekonsiliasi & pengajuan approval.", 'payroll', route('app.payroll.index', ['period' => $payrollRun->period]), $user->id);

        return back()->with('success', "Data absensi & HR untuk Payroll {$payrollRun->period} berhasil divalidasi.");
    }

    public function submitToOwner(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollRun->tenant_id !== $user->tenant_id, 403);
        abort_if($payrollRun->is_locked || $payrollRun->status === 'Dibayar', 422);

        $payrollRun->update(['status' => 'Menunggu Owner', 'owner_note' => null]);

        $approvers = ApprovalWorkflowService::resolveApprovers($user->tenant_id, 'payroll', 1, null, (int) $payrollRun->total_net);
        foreach ($approvers as $approver) {
            if ($approver->id !== $user->id) {
                ActivityNotificationService::notify($approver, "Approval Payroll {$payrollRun->period}", "{$user->name} mengajukan finalisasi payroll Rp ".number_format($payrollRun->total_net, 0, ',', '.').' untuk disetujui.', 'payroll', route('app.payroll.index', ['period' => $payrollRun->period]));
            }
        }
        ActivityNotificationService::audit($user, 'payroll.submitted', $payrollRun->period, 'Diajukan ke approver berwenang (Rp '.number_format($payrollRun->total_net, 0, ',', '.').')', 'PayrollRun', $payrollRun->id);

        return back()->with('success', "Draft Payroll {$payrollRun->period} diajukan ke Approver / Owner untuk persetujuan final.");
    }

    public function ownerReview(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollRun->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasPermission('payroll.approve_final') || ApprovalWorkflowService::canApprove($user, 'payroll', 1, null, (int) $payrollRun->total_net), 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'revise'])],
            'owner_note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'revise') {
            $payrollRun->update([
                'status' => 'Draft',
                'is_locked' => false,
                'owner_note' => ($validated['owner_note'] ?? null) ?: 'Mohon periksa kembali komponen tunjangan/lembur.',
            ]);
            ActivityNotificationService::audit($user, 'payroll.revision_requested', $payrollRun->period, $payrollRun->owner_note, 'PayrollRun', $payrollRun->id);

            return back()->with('success', "Payroll {$payrollRun->period} dikembalikan ke Finance untuk revisi.");
        }

        $payrollRun->update([
            'status' => 'Disetujui Owner',
            'is_locked' => true,
            'locked_at' => now(),
            'approved_by' => $user->id,
            'approved_at' => now(),
            'owner_note' => $validated['owner_note'] ?? null,
        ]);
        $payrollRun->items()->update(['payment_status' => 'Siap Bayar']);
        ActivityNotificationService::audit($user, 'payroll.owner_approved', $payrollRun->period, 'Disetujui & DIKUNCI (Net Rp '.number_format($payrollRun->total_net, 0, ',', '.').')', 'PayrollRun', $payrollRun->id);
        ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'payroll.manage', "Payroll {$payrollRun->period} Disetujui & Dikunci", "{$user->name} menyetujui payroll. Finance kini dapat memproses transfer gaji.", 'payroll', route('app.payroll.index', ['period' => $payrollRun->period]), $user->id);

        return back()->with('success', "Payroll {$payrollRun->period} disetujui & DIKUNCI! Finance kini dapat memproses transfer & merilis slip gaji.");
    }

    public function reopen(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollRun->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['payroll.approve_final', 'payroll.manage']), 403);

        $validated = $request->validate([
            'reopen_reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $payrollRun->update([
            'status' => 'Draft',
            'is_locked' => false,
            'reopen_reason' => $validated['reopen_reason'],
            'reopened_by' => $user->id,
            'reopened_at' => now(),
        ]);

        ActivityNotificationService::audit($user, 'payroll.reopened', $payrollRun->period, "Payroll dibuka kembali: {$validated['reopen_reason']}", 'PayrollRun', $payrollRun->id);

        return back()->with('success', "Kunci Payroll {$payrollRun->period} dibuka kembali dengan alasan tercatat di Audit Log.");
    }

    public function recordTransfer(Request $request, PayrollItem $payrollItem): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollItem->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']), 403);

        $validated = $request->validate([
            'transfer_status' => ['required', Rule::in(['Berhasil', 'Gagal'])],
            'transfer_reference' => ['nullable', 'string', 'max:80'],
            'transfer_failure_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['transfer_status'] === 'Gagal' && empty(trim((string) ($validated['transfer_failure_reason'] ?? '')))) {
            return back()->withErrors(['transfer_failure_reason' => 'Alasan gagal transfer wajib diisi agar bisa ditindaklanjuti.']);
        }

        $isSuccess = $validated['transfer_status'] === 'Berhasil';
        $payrollItem->update([
            'transfer_status' => $validated['transfer_status'],
            'payment_status' => $isSuccess ? 'Dibayar' : 'Transfer Gagal',
            'transfer_reference' => $validated['transfer_reference'] ?? null,
            'transfer_failure_reason' => $isSuccess ? null : $validated['transfer_failure_reason'],
            'transferred_at' => $isSuccess ? now() : null,
        ]);

        if ($isSuccess) {
            if ($payrollItem->user) {
                ActivityNotificationService::notify($payrollItem->user, "Slip Gaji {$payrollItem->run?->period} Tersedia", 'Transfer gaji Anda berhasil diproses. Slip gaji kini tersedia di menu Gaji & Benefit.', 'payroll', route('ess.payslips.index'));
            }
            ActivityNotificationService::audit($user, 'payroll.transfer_succeeded', $payrollItem->user?->name ?? '-', 'Ref: '.($validated['transfer_reference'] ?? '-'), 'PayrollItem', $payrollItem->id);
        } else {
            ActivityNotificationService::audit($user, 'payroll.transfer_failed', $payrollItem->user?->name ?? '-', "Transfer gagal: {$validated['transfer_failure_reason']}", 'PayrollItem', $payrollItem->id);
            ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'employees.manage', "Transfer Gaji Gagal ({$payrollItem->user?->name})", "Alasan: {$validated['transfer_failure_reason']}. Mohon verifikasi nomor rekening karyawan.", 'payroll', route('app.payroll.index', ['period' => $payrollItem->run?->period]), $user->id);
        }

        return back()->with('success', "Status transfer {$payrollItem->user?->name} dicatat sebagai {$validated['transfer_status']}.");
    }

    public function pay(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollRun->tenant_id !== $user->tenant_id, 403);
        abort_unless(in_array($payrollRun->status, ['Disetujui Owner', 'Draft'], true), 422);

        $payrollRun->update([
            'status' => 'Dibayar',
            'is_locked' => true,
            'locked_at' => $payrollRun->locked_at ?? now(),
            'paid_at' => now(),
        ]);

        $payrollRun->items()
            ->where('transfer_status', '!=', 'Gagal')
            ->update([
                'payment_status' => 'Dibayar',
                'transfer_status' => 'Berhasil',
                'transferred_at' => now(),
            ]);

        $startOfMonth = Carbon::createFromFormat('Y-m', $payrollRun->period)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        ClaimRequest::query()
            ->where('tenant_id', $payrollRun->tenant_id)
            ->where('status', 'Disetujui')
            ->whereBetween('claim_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->update(['status' => 'Dibayar']);

        ActivityNotificationService::audit($user, 'payroll.paid_released', $payrollRun->period, 'Payroll selesai dibayar & slip gaji dirilis (Net Rp '.number_format($payrollRun->total_net, 0, ',', '.').')', 'PayrollRun', $payrollRun->id);

        return back()->with('success', "Payroll {$payrollRun->period} selesai dibayar & Slip Gaji PDF telah dirilis ke seluruh karyawan.");
    }

    public function adjustItem(Request $request, PayrollItem $payrollItem): RedirectResponse
    {
        abort_if($payrollItem->tenant_id !== $request->user()->tenant_id, 403);
        $run = $payrollItem->run;
        abort_if($run->is_locked || $run->status === 'Dibayar', 422, 'Payroll sudah dikunci/dibayar. Lakukan Reopen dengan alasan terlebih dahulu.');

        $validated = $request->validate([
            'bonus_pay' => ['required', 'integer', 'min:0'],
            'other_deduction' => ['required', 'integer', 'min:0'],
            'adjustment_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $gross = $payrollItem->base_salary + $payrollItem->allowance + $payrollItem->overtime_pay + $payrollItem->reimbursement_pay + $validated['bonus_pay'];
        $deductions = $payrollItem->bpjs_deduction + $payrollItem->tax_deduction + $validated['other_deduction'];
        $net = max(0, $gross - $deductions);

        $payrollItem->update([
            'bonus_pay' => $validated['bonus_pay'],
            'other_deduction' => $validated['other_deduction'],
            'adjustment_reason' => $validated['adjustment_reason'] ?? null,
            'net_salary' => $net,
        ]);

        $items = $run->items()->get();
        $run->update([
            'total_gross' => $items->sum(fn ($i) => $i->base_salary + $i->allowance + $i->overtime_pay + $i->reimbursement_pay + $i->bonus_pay),
            'total_deductions' => $items->sum(fn ($i) => $i->bpjs_deduction + $i->tax_deduction + $i->other_deduction),
            'total_net' => $items->sum('net_salary'),
        ]);
        ActivityNotificationService::audit($request->user(), 'payroll.item_adjusted', $payrollItem->user?->name ?? '-', "Bonus: {$validated['bonus_pay']} | Potongan Lain: {$validated['other_deduction']} | Alasan: ".($validated['adjustment_reason'] ?? '-')." | Net: {$net}", 'PayrollItem', $payrollItem->id);

        return back()->with('success', "Penyesuaian bonus/potongan untuk {$payrollItem->user?->name} berhasil disimpan.");
    }

    public function reconcile(Request $request, PayrollRun $payrollRun): JsonResponse
    {
        abort_if($payrollRun->tenant_id !== $request->user()->tenant_id, 403);
        $payrollRun->load('items.user');

        $missingBank = $payrollRun->items->filter(fn ($i) => empty($i->user?->bank_account))->pluck('user.name')->values()->all();
        $zeroSalary = $payrollRun->items->filter(fn ($i) => $i->net_salary <= 0)->pluck('user.name')->values()->all();

        $prevRun = PayrollRun::where('tenant_id', $payrollRun->tenant_id)
            ->where('id', '!=', $payrollRun->id)
            ->latest('id')
            ->first();

        $variance = $prevRun ? ($payrollRun->total_net - $prevRun->total_net) : 0;

        ActivityNotificationService::audit($request->user(), 'payroll.reconciled', $payrollRun->period, 'Validasi rekonsiliasi dijalankan ('.count($missingBank).' tanpa rekening)', 'PayrollRun', $payrollRun->id);

        return response()->json([
            'ok' => true,
            'period' => $payrollRun->period,
            'employee_count' => $payrollRun->items->count(),
            'total_gross' => $payrollRun->total_gross,
            'total_deductions' => $payrollRun->total_deductions,
            'total_net' => $payrollRun->total_net,
            'variance_vs_previous' => $variance,
            'missing_bank_accounts' => $missingBank,
            'zero_salary_anomalies' => $zeroSalary,
            'ready_for_approval' => count($zeroSalary) === 0,
        ]);
    }

    public function exportCsv(Request $request, PayrollRun $payrollRun): Response
    {
        abort_if($payrollRun->tenant_id !== $request->user()->tenant_id, 403);
        $payrollRun->load('items.user.department');

        $lines = ['NIP,Nama,Divisi,Bank,No Rekening,Gaji Pokok,Tunjangan,Lembur,Klaim,Bonus,Potongan BPJS,Potongan PPh21,Potongan Lain,Gaji Bersih'];
        foreach ($payrollRun->items as $item) {
            $lines[] = implode(',', [
                $item->user?->employee_code ?? '-',
                '"'.str_replace('"', '""', (string) ($item->user?->name ?? '')).'"',
                '"'.str_replace('"', '""', (string) ($item->user?->department?->name ?? '')).'"',
                '"'.str_replace('"', '""', (string) ($item->user?->bank_name ?? '-')).'"',
                '"'.str_replace('"', '""', (string) ($item->user?->bank_account ?? '-')).'"',
                $item->base_salary,
                $item->allowance,
                $item->overtime_pay,
                $item->reimbursement_pay,
                $item->bonus_pay,
                $item->bpjs_deduction,
                $item->tax_deduction,
                $item->other_deduction,
                $item->net_salary,
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"payroll-{$payrollRun->period}.csv\"",
        ]);
    }

    public function essPayslips(Request $request): View
    {
        $user = $request->user();

        $payslips = PayrollItem::query()
            ->with('run')
            ->where('user_id', $user->id)
            ->where('payment_status', 'Dibayar')
            ->latest()
            ->get();

        return view('portals.ess.payslips.index', [
            'user' => $user,
            'payslips' => $payslips,
        ]);
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        abort_unless($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9\-_]+$/i'],
            'description' => ['nullable', 'string', 'max:255'],
            'payroll_frequency' => ['required', Rule::in(['weekly', 'biweekly', 'semi_monthly', 'monthly'])],
            'salary_basis_policy' => ['required', Rule::in(['monthly', 'daily', 'hourly', 'mixed'])],
            'cycle_anchor_date' => ['nullable', 'date'],
            'cutoff_mode' => ['nullable', Rule::in(['calendar_month', 'cutoff_day'])],
            'cutoff_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'semi_monthly_first_end_day' => ['nullable', 'integer', 'min:10', 'max:20'],
            'payment_schedule_type' => ['required', Rule::in(['fixed_day', 'fixed_weekday', 'period_end', 'days_after_period_end', 'working_days_after_period_end'])],
            'payment_day_value' => ['nullable', 'integer', 'min:0', 'max:31'],
            'payment_weekday' => ['nullable', 'integer', 'min:1', 'max:7'],
            'weekend_adjustment' => ['required', Rule::in(['previous_working_day', 'next_working_day', 'none'])],
            'holiday_adjustment' => ['required', Rule::in(['previous_working_day', 'next_working_day', 'none'])],
            'proration_mode' => ['nullable', Rule::in(['calendar_days', 'working_days', 'none'])],
            'rounding_unit' => ['nullable', Rule::in([1, 100, 500, 1000])],
            'effective_date' => ['nullable', 'date'],
        ]);

        $code = strtolower(trim($validated['code']));
        $exists = PayrollGroup::query()->where('tenant_id', $tenant->id)->where('code', $code)->exists();
        if ($exists) {
            return back()->withErrors(['code' => "Kode Payroll Group '{$code}' sudah digunakan di perusahaan ini."]);
        }

        $group = PayrollGroup::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'code' => $code,
            'description' => $validated['description'] ?? null,
            'payroll_frequency' => $validated['payroll_frequency'],
            'salary_basis_policy' => $validated['salary_basis_policy'],
            'cycle_anchor_date' => $validated['cycle_anchor_date'] ?? now()->startOfYear()->toDateString(),
            'cutoff_mode' => $validated['cutoff_mode'] ?? 'calendar_month',
            'cutoff_day' => (int) ($validated['cutoff_day'] ?? 31),
            'semi_monthly_first_end_day' => (int) ($validated['semi_monthly_first_end_day'] ?? 15),
            'payment_schedule_type' => $validated['payment_schedule_type'],
            'payment_day_value' => (int) ($validated['payment_day_value'] ?? 28),
            'payment_weekday' => isset($validated['payment_weekday']) ? (int) $validated['payment_weekday'] : 5,
            'weekend_adjustment' => $validated['weekend_adjustment'],
            'holiday_adjustment' => $validated['holiday_adjustment'],
            'proration_mode' => $validated['proration_mode'] ?? 'calendar_days',
            'rounding_unit' => (int) ($validated['rounding_unit'] ?? 100),
            'effective_date' => $validated['effective_date'] ?? now()->toDateString(),
            'is_default' => false,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'payroll.group_created', $group->name, "Frekuensi: {$group->payroll_frequency} | Basis: {$group->salary_basis_policy}", 'PayrollGroup', $group->id);

        return redirect()->route('app.payroll.index', ['payroll_group_id' => $group->id])
            ->with('success', "Payroll Group '{$group->name}' ({$group->payroll_frequency}) berhasil dibuat & tercatat di Audit Log.");
    }

    public function updateGroup(Request $request, PayrollGroup $payrollGroup): RedirectResponse
    {
        $user = $request->user();
        abort_if($payrollGroup->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']), 403);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'cutoff_mode' => ['sometimes', Rule::in(['calendar_month', 'cutoff_day'])],
            'cutoff_day' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'payment_schedule_type' => ['sometimes', Rule::in(['fixed_day', 'fixed_weekday', 'period_end', 'days_after_period_end', 'working_days_after_period_end'])],
            'payment_day_value' => ['sometimes', 'integer', 'min:0', 'max:31'],
        ]);

        if (array_key_exists('is_active', $validated) && ! $validated['is_active'] && $payrollGroup->is_default) {
            return back()->withErrors(['payroll_group' => 'Default Payroll Group tidak dapat dinonaktifkan.']);
        }

        $payrollGroup->update($validated);
        ActivityNotificationService::audit($user, 'payroll.group_updated', $payrollGroup->name, 'Konfigurasi Payroll Group diperbarui', 'PayrollGroup', $payrollGroup->id);

        return back()->with('success', "Payroll Group '{$payrollGroup->name}' berhasil diperbarui.");
    }

    /**
     * Read-only server-side 6-period preview using authoritative PayrollPeriodService + PayrollPaymentScheduleService.
     * NEVER creates or mutates financial transactions.
     */
    public function previewGroupPeriods(Request $request, PayrollGroup $payrollGroup): JsonResponse
    {
        $user = $request->user();
        abort_if($payrollGroup->tenant_id !== $user->tenant_id, 403);
        abort_unless($user->hasAnyPermission(['payroll.view', 'payroll.manage', 'payroll.approve_final']), 403);

        $freq = $payrollGroup->payroll_frequency ?: 'monthly';
        $periods = [];
        $today = now()->startOfDay();

        if (in_array($freq, ['weekly', 'biweekly'], true)) {
            $anchor = $payrollGroup->cycle_anchor_date
                ? Carbon::parse($payrollGroup->cycle_anchor_date)->startOfDay()
                : $today->copy()->startOfYear();
            $cycleDays = $freq === 'weekly' ? 7 : 14;
            $raw = PayrollPeriodService::generateCyclePeriods(
                $freq,
                $anchor->toDateString(),
                $today->toDateString(),
                $today->copy()->addDays($cycleDays * 6)->toDateString()
            );
            foreach (array_slice($raw, 0, 6) as $row) {
                $payDate = PayrollPaymentScheduleService::resolvePaymentDate($payrollGroup, $row['start'], $row['end']);
                $periods[] = [
                    'period_code' => $row['period_code'],
                    'start' => $row['start']->toDateString(),
                    'end' => $row['end']->toDateString(),
                    'payment_date' => $payDate->toDateString(),
                    'frequency' => $freq,
                ];
            }
        } elseif ($freq === 'semi_monthly') {
            $splitDay = (int) ($payrollGroup->semi_monthly_first_end_day ?? 15);
            for ($m = 0; $m < 3; $m++) {
                $ym = $today->copy()->startOfMonth()->addMonths($m)->format('Y-m');
                foreach (PayrollPeriodService::resolveSemiMonthlyPeriods($ym, $splitDay) as $row) {
                    $payDate = PayrollPaymentScheduleService::resolvePaymentDate($payrollGroup, $row['start'], $row['end']);
                    $periods[] = [
                        'period_code' => $row['period_code'],
                        'start' => $row['start']->toDateString(),
                        'end' => $row['end']->toDateString(),
                        'payment_date' => $payDate->toDateString(),
                        'frequency' => $freq,
                    ];
                }
            }
        } else {
            $mode = $payrollGroup->cutoff_mode ?: 'calendar_month';
            $cutoffDay = (int) ($payrollGroup->cutoff_day ?? 31);
            for ($m = 0; $m < 6; $m++) {
                $ym = $today->copy()->startOfMonth()->addMonths($m)->format('Y-m');
                $win = PayrollPeriodService::resolveMonthlyPeriod($ym, $mode, $cutoffDay);
                $payDate = PayrollPaymentScheduleService::resolvePaymentDate($payrollGroup, $win['start'], $win['end']);
                $periods[] = [
                    'period_code' => $ym,
                    'start' => $win['start']->toDateString(),
                    'end' => $win['end']->toDateString(),
                    'payment_date' => $payDate->toDateString(),
                    'frequency' => $freq,
                ];
            }
        }

        $compatMonthly = PayrollGroupService::validateCompensationCompatibility('monthly', $freq);

        return response()->json([
            'group_id' => $payrollGroup->id,
            'group_name' => $payrollGroup->name,
            'frequency' => $freq,
            'salary_basis_policy' => $payrollGroup->salary_basis_policy,
            'monthly_salary_compatible' => $compatMonthly['allowed'],
            'warning' => $compatMonthly['reason'],
            'periods' => $periods,
        ]);
    }

    public function assignGroupEmployee(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        abort_unless($user->hasAnyPermission(['payroll.manage', 'payroll.approve_final']), 403);

        $validated = $request->validate([
            'payroll_group_id' => ['required', 'integer'],
            'user_id' => ['required', 'integer'],
            'effective_start_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $group = PayrollGroup::query()->where('tenant_id', $tenant->id)->findOrFail($validated['payroll_group_id']);
        $employee = User::query()->where('tenant_id', $tenant->id)->where('account_type', 'company')->findOrFail($validated['user_id']);

        PayrollGroupService::assignEmployee($group, $employee, $validated['effective_start_date'], $user->id, $validated['notes'] ?? null);
        ActivityNotificationService::audit($user, 'payroll.group_assigned', $employee->name, "Ditugaskan ke grup '{$group->name}' efektif {$validated['effective_start_date']}", 'PayrollGroup', $group->id);

        return back()->with('success', "{$employee->name} berhasil ditugaskan ke Payroll Group '{$group->name}' mulai {$validated['effective_start_date']}.");
    }

    public function essPayslipShow(Request $request, PayrollItem $payrollItem): View
    {
        $user = $request->user();
        $isOwnerOrFinance = $user->tenant_id === $payrollItem->tenant_id
            && $user->hasAnyPermission(['payroll.view', 'payroll.manage', 'payroll.approve_final']);

        abort_unless($payrollItem->user_id === $user->id || $isOwnerOrFinance, 403);

        $payrollItem->load(['run.tenant', 'run.payrollGroup', 'user.department']);

        return view('portals.ess.payslips.show', [
            'item' => $payrollItem,
            'tenant' => $payrollItem->run->tenant,
            'config' => PayrollConfig::forTenant($payrollItem->tenant_id),
        ]);
    }
}
