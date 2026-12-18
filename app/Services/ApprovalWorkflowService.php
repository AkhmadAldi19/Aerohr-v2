<?php

namespace App\Services;

use App\Models\ApprovalAuthority;
use App\Models\Department;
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
        'offboarding' => 'Offboarding Karyawan',
        'payroll' => 'Finalisasi Payroll',
        'work_request' => 'Work Request Lintas Divisi',
    ];

    /**
     * Resolve authorized approvers dynamically from organization hierarchy and ApprovalAuthority matrix.
     * Supports role, direct_manager, department_head, and specific_user approver types,
     * with strict tenant isolation and self-approval prevention.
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
            ->where(function ($q) use ($requester): void {
                $q->whereNull('department_id');
                if ($requester?->department_id) {
                    $q->orWhere('department_id', $requester->department_id);
                }
            })
            ->where(function ($q) use ($amount): void {
                $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount);
            })
            ->where(function ($q) use ($amount): void {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
            })
            ->get();

        $resolved = collect();
        $allowSelfApproval = $authorities->contains(fn (ApprovalAuthority $a) => (bool) ($a->allow_self_approval ?? false));

        // Organizational L1 direct manager first when stage 1 & requester has an active direct manager in same tenant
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
            foreach ($authorities as $authority) {
                $type = $authority->approver_type ?? 'role';

                if ($type === 'specific_user' && $authority->approver_user_id) {
                    $specific = User::query()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $authority->approver_user_id)
                        ->where('is_active', true)
                        ->first();
                    if ($specific) {
                        $resolved->push($specific);
                    }
                    continue;
                }

                if ($type === 'department_head' && $requester?->department_id) {
                    $deptManagerId = Department::query()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $requester->department_id)
                        ->value('manager_id');
                    if ($deptManagerId) {
                        $deptHead = User::query()
                            ->where('tenant_id', $tenantId)
                            ->where('id', $deptManagerId)
                            ->where('is_active', true)
                            ->first();
                        if ($deptHead) {
                            $resolved->push($deptHead);
                        }
                    }
                    continue;
                }

                if ($type === 'direct_manager' && $requester?->manager_id) {
                    $mgr = User::query()
                        ->where('tenant_id', $tenantId)
                        ->where('id', $requester->manager_id)
                        ->where('is_active', true)
                        ->first();
                    if ($mgr) {
                        $resolved->push($mgr);
                    }
                    continue;
                }

                if ($authority->approver_role_slug) {
                    $roleUsers = User::query()
                        ->with('companyRole')
                        ->where('tenant_id', $tenantId)
                        ->where('account_type', 'company')
                        ->where('is_active', true)
                        ->get()
                        ->filter(fn (User $u) => $u->roleSlug() === $authority->approver_role_slug);

                    $resolved = $resolved->merge($roleUsers);
                }
            }
        }

        // Safe fallback when no active approver was resolved (e.g. inactive manager or unconfigured workflow)
        if ($resolved->isEmpty()) {
            $fallbackRoles = match ($workflowType) {
                'payroll' => ['owner'],
                'claim' => $stageOrder === 1 ? ['office_manager', 'factory_supervisor'] : ['finance_payroll', 'owner'],
                'resignation', 'offboarding', 'attendance_correction' => ['hr_manager', 'owner'],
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

        $unique = $resolved->unique('id')->values();

        // Prevent unauthorized self-approval unless explicitly allowed by policy
        if ($requester && ! $allowSelfApproval) {
            $unique = $unique->reject(fn (User $u) => $u->id === $requester->id)->values();
        }

        return $unique;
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
        if ($requester && $requester->tenant_id !== $actor->tenant_id) {
            return false;
        }
        if ($requester && $actor->id === $requester->id) {
            return false;
        }
        if ($actor->roleSlug() === 'owner') {
            return true;
        }

        return self::resolveApprovers($actor->tenant_id, $workflowType, $stageOrder, $requester, $amount)
            ->contains('id', $actor->id);
    }

    /**
     * Capture an immutable workflow snapshot when a new approval request is submitted (Phase 2C.6).
     * Ensures later workflow modifications affect new requests without breaking pending requests.
     *
     * @return array{workflow_version: int, stages: list<array<string, mixed>>}
     */
    public static function captureSnapshot(int $tenantId, string $workflowType, ?User $requester = null, int $amount = 0): array
    {
        $authorities = ApprovalAuthority::query()
            ->where('tenant_id', $tenantId)
            ->where('workflow_type', $workflowType)
            ->where('is_active', true)
            ->orderBy('stage_order')
            ->get();

        $version = (int) ($authorities->max('workflow_version') ?: 1);
        $stages = $authorities->map(fn (ApprovalAuthority $a): array => [
            'stage_order' => (int) $a->stage_order,
            'stage_name' => $a->stage_name,
            'approver_type' => $a->approver_type ?? 'role',
            'approver_role_slug' => $a->approver_role_slug,
            'approver_user_id' => $a->approver_user_id,
            'department_id' => $a->department_id,
            'min_amount' => $a->min_amount,
            'max_amount' => $a->max_amount,
        ])->values()->all();

        return [
            'workflow_version' => $version,
            'stages' => $stages,
        ];
    }

    /**
     * Verify whether an actor is authorized to approve a request bound to a specific workflow snapshot.
     * Falls back safely to live rules for legacy pending requests without a snapshot.
     */
    public static function canApproveWithSnapshot(
        User $actor,
        string $workflowType,
        ?array $snapshot,
        int $stageOrder = 1,
        ?User $requester = null,
        int $amount = 0
    ): bool {
        if (! $actor->tenant_id || ! $actor->is_active) {
            return false;
        }
        if ($requester && $requester->tenant_id !== $actor->tenant_id) {
            return false;
        }
        if ($requester && $actor->id === $requester->id) {
            return false;
        }
        if ($actor->roleSlug() === 'owner') {
            return true;
        }

        if (! $snapshot || empty($snapshot['stages'])) {
            return self::canApprove($actor, $workflowType, $stageOrder, $requester, $amount);
        }

        $stageMatches = collect($snapshot['stages'])
            ->filter(fn (array $s) => (int) ($s['stage_order'] ?? 0) === $stageOrder)
            ->filter(fn (array $s) => ($s['min_amount'] === null || $amount >= (int) $s['min_amount'])
                && ($s['max_amount'] === null || $amount <= (int) $s['max_amount']));

        if ($stageMatches->isEmpty()) {
            return self::canApprove($actor, $workflowType, $stageOrder, $requester, $amount);
        }

        foreach ($stageMatches as $stage) {
            $type = $stage['approver_type'] ?? 'role';
            if ($type === 'specific_user' && (int) ($stage['approver_user_id'] ?? 0) === $actor->id) {
                return true;
            }
            if ($type === 'direct_manager' && $requester && (int) $requester->manager_id === $actor->id) {
                return true;
            }
            if ($type === 'department_head' && $requester?->department_id) {
                $deptMgr = Department::query()->where('tenant_id', $actor->tenant_id)->where('id', $requester->department_id)->value('manager_id');
                if ((int) $deptMgr === $actor->id) {
                    return true;
                }
            }
            if ($type === 'role' && $actor->roleSlug() === ($stage['approver_role_slug'] ?? '')) {
                return true;
            }
        }

        return false;
    }
}
