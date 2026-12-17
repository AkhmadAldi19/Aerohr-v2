<?php

namespace App\Services;

use App\Models\ApprovalAuthority;
use App\Models\User;
use Illuminate\Support\Collection;

class ApprovalWorkflowService
{
    public const WORKFLOW_TYPES = [
        'leave' => 'Pengajuan Cuti',
        'overtime' => 'Pengajuan Lembur',
        'claim' => 'Klaim & Reimbursement',
        'attendance_correction' => 'Koreksi Absensi',
        'resignation' => 'Pengunduran Diri / Offboarding',
        'payroll' => 'Finalisasi Payroll',
        'work_request' => 'Work Request Lintas Divisi',
    ];

    /**
     * Resolve authorized approvers dynamically from organization hierarchy and ApprovalAuthority matrix.
     *
     * @return Collection<int, User>
     */
    public static function resolveApprovers(
        int $tenantId,
        string $workflowType,
        int $stageOrder = 1,
        ?User $requester = null,
        int $amount = 0
    ): Collection {
        $authorities = ApprovalAuthority::query()
            ->where('tenant_id', $tenantId)
            ->where('workflow_type', $workflowType)
            ->where('stage_order', $stageOrder)
            ->where('is_active', true)
            ->where(function ($q) use ($amount): void {
                $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount);
            })
            ->where(function ($q) use ($amount): void {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
            })
            ->get();

        $resolved = collect();

        // Organizational L1 direct manager first when stage 1 & requester has a direct manager
        if ($stageOrder === 1 && $requester && $requester->manager_id) {
            $directManager = User::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $requester->manager_id)
                ->where('is_active', true)
                ->first();
            if ($directManager) {
                $resolved->push($directManager);
            }
        }

        if ($authorities->isNotEmpty()) {
            $roleSlugs = $authorities->pluck('approver_role_slug')->filter()->unique()->values()->all();
            $roleUsers = User::query()
                ->with('companyRole')
                ->where('tenant_id', $tenantId)
                ->where('account_type', 'company')
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u) => in_array($u->roleSlug(), $roleSlugs, true));

            $resolved = $resolved->merge($roleUsers);
        } elseif ($resolved->isEmpty()) {
            // Fallback to role-based permission holders (never hardcoded to a single user ID)
            $fallbackRoles = match ($workflowType) {
                'payroll' => ['owner'],
                'claim' => $stageOrder === 1 ? ['office_manager', 'factory_supervisor'] : ['finance_payroll', 'owner'],
                'resignation', 'attendance_correction' => ['hr_manager', 'owner'],
                'work_request' => ['office_manager', 'hr_manager', 'owner'],
                default => ['hr_manager', 'owner'],
            };

            $fallbackUsers = User::query()
                ->with('companyRole')
                ->where('tenant_id', $tenantId)
                ->where('account_type', 'company')
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u) => in_array($u->roleSlug(), $fallbackRoles, true));

            $resolved = $resolved->merge($fallbackUsers);
        }

        return $resolved->unique('id')->values();
    }

    public static function canApprove(
        User $actor,
        string $workflowType,
        int $stageOrder = 1,
        ?User $requester = null,
        int $amount = 0
    ): bool {
        if (! $actor->tenant_id || ! $actor->is_active) {
            return false;
        }
        if ($actor->roleSlug() === 'owner') {
            return true;
        }

        return self::resolveApprovers($actor->tenant_id, $workflowType, $stageOrder, $requester, $amount)
            ->contains('id', $actor->id);
    }
}
