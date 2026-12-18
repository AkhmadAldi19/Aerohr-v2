<?php

namespace App\Services;

use App\Models\PayrollGroup;
use App\Models\PayrollGroupAssignment;
use App\Models\PayrollRun;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Payroll Group management, effective-dated employee assignments, salary basis compatibility guard,
 * and monthly/annual multi-group payroll aggregation (Checkpoints 2CG-R.3, 2CG-R.5, 2CG-R.6).
 */
class PayrollGroupService
{
    /**
     * Resolve the effective primary PayrollGroup for an employee on a given date,
     * falling back safely to the tenant's Default Monthly PayrollGroup.
     */
    public static function resolveGroupForEmployee(User $employee, string $asOfDate): PayrollGroup
    {
        $dateStr = Carbon::parse($asOfDate)->toDateString();

        $assignment = PayrollGroupAssignment::query()
            ->with('payrollGroup')
            ->where('tenant_id', $employee->tenant_id)
            ->where('user_id', $employee->id)
            ->where('is_primary', true)
            ->whereDate('effective_start_date', '<=', $dateStr)
            ->where(function ($q) use ($dateStr): void {
                $q->whereNull('effective_end_date')->orWhereDate('effective_end_date', '>=', $dateStr);
            })
            ->orderByDesc('effective_start_date')
            ->first();

        if ($assignment?->payrollGroup && $assignment->payrollGroup->is_active) {
            return $assignment->payrollGroup;
        }

        return PayrollGroup::defaultForTenant((int) $employee->tenant_id);
    }

    /**
     * Assign an employee to a PayrollGroup effective from $effectiveStartDate.
     * Automatically closes any overlapping prior primary assignment to enforce at-most-one primary group per date.
     */
    public static function assignEmployee(
        PayrollGroup $group,
        User $employee,
        string $effectiveStartDate,
        ?int $assignedBy = null,
        ?string $notes = null
    ): PayrollGroupAssignment {
        if ($group->tenant_id !== $employee->tenant_id) {
            throw new InvalidArgumentException('Cross-tenant payroll group assignment is forbidden.');
        }

        $start = Carbon::parse($effectiveStartDate)->startOfDay();
        $prevEnd = $start->copy()->subDay()->toDateString();

        return DB::transaction(function () use ($group, $employee, $start, $prevEnd, $assignedBy, $notes): PayrollGroupAssignment {
            // Close active open-ended or overlapping primary assignments starting before $start
            PayrollGroupAssignment::query()
                ->where('tenant_id', $group->tenant_id)
                ->where('user_id', $employee->id)
                ->where('is_primary', true)
                ->whereDate('effective_start_date', '<', $start->toDateString())
                ->where(function ($q) use ($start): void {
                    $q->whereNull('effective_end_date')->orWhereDate('effective_end_date', '>=', $start->toDateString());
                })
                ->update(['effective_end_date' => $prevEnd]);

            // Reject duplicate primary assignment on the exact same start date
            PayrollGroupAssignment::query()
                ->where('tenant_id', $group->tenant_id)
                ->where('user_id', $employee->id)
                ->where('is_primary', true)
                ->whereDate('effective_start_date', '=', $start->toDateString())
                ->delete();

            return PayrollGroupAssignment::query()->create([
                'tenant_id' => $group->tenant_id,
                'payroll_group_id' => $group->id,
                'user_id' => $employee->id,
                'effective_start_date' => $start->toDateString(),
                'effective_end_date' => null,
                'is_primary' => true,
                'assigned_by' => $assignedBy,
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Guard against unapproved salary-basis to payroll-frequency conversions (Checkpoint 2CG-R.6).
     * Never silently divides monthly salary by 4 or 2 without owner-approved conversion policy.
     *
     * @return array{allowed: bool, reason: ?string}
     */
    public static function validateCompensationCompatibility(string $salaryBasis, string $payrollFrequency): array
    {
        if ($salaryBasis === 'monthly' && $payrollFrequency === 'monthly') {
            return ['allowed' => true, 'reason' => null];
        }
        if (in_array($salaryBasis, ['daily', 'hourly'], true)) {
            return ['allowed' => true, 'reason' => null];
        }

        return [
            'allowed' => false,
            'reason' => "Kombinasi basis gaji '{$salaryBasis}' dengan frekuensi payroll '{$payrollFrequency}' belum memiliki kebijakan konversi yang disetujui Owner. Gunakan basis 'daily'/'hourly' atau frekuensi 'monthly'.",
        ];
    }

    /**
     * Monthly & annual payroll aggregation across all Payroll Groups for a tenant.
     *
     * @return array{run_count: int, total_gross: int, total_deductions: int, total_net: int}
     */
    public static function aggregateRuns(int $tenantId, string $prefix): array
    {
        $runs = PayrollRun::query()
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($prefix): void {
                $q->where('period', 'like', "{$prefix}%")
                    ->orWhere('period_code', 'like', "{$prefix}%")
                    ->orWhere('cutoff_end_date', 'like', "{$prefix}%");
            })
            ->get();

        return [
            'run_count' => $runs->count(),
            'total_gross' => (int) $runs->sum('total_gross'),
            'total_deductions' => (int) $runs->sum('total_deductions'),
            'total_net' => (int) $runs->sum('total_net'),
        ];
    }
}
