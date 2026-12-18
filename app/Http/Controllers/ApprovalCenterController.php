<?php

namespace App\Http\Controllers;

use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OffboardingCase;
use App\Models\OvertimeRequest;
use App\Services\ActivityNotificationService;
use App\Services\ApprovalWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApprovalCenterController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $tab = $request->query('tab', 'leaves');

        $leavesQuery = LeaveRequest::query()->with(['user.department', 'manager'])->where('tenant_id', $tenant->id)->latest();
        $overtimesQuery = OvertimeRequest::query()->with(['user.department', 'manager'])->where('tenant_id', $tenant->id)->latest();
        $claimsQuery = ClaimRequest::query()->with(['user.department', 'manager'])->where('tenant_id', $tenant->id)->latest();
        $resignsQuery = OffboardingCase::query()->with(['user.department', 'manager'])->where('tenant_id', $tenant->id)->where('exit_type', 'Resign')->latest();

        // Manager/Mandor only sees their direct reports or same division
        if (! $user->hasAnyPermission(['leave.approve_final', 'leave.review_hr', 'claim.approve_final'])) {
            $leavesQuery->where(fn ($q) => $q->where('manager_id', $user->id)->orWhereHas('user', fn ($uq) => $uq->where('department_id', $user->department_id)));
            $overtimesQuery->where(fn ($q) => $q->where('manager_id', $user->id)->orWhereHas('user', fn ($uq) => $uq->where('department_id', $user->department_id)));
            $claimsQuery->where(fn ($q) => $q->where('manager_id', $user->id)->orWhereHas('user', fn ($uq) => $uq->where('department_id', $user->department_id)));
            $resignsQuery->where(fn ($q) => $q->where('manager_id', $user->id)->orWhereHas('user', fn ($uq) => $uq->where('department_id', $user->department_id)));
        }

        return view('portals.app.approvals.index', [
            'user' => $user,
            'tenant' => $tenant,
            'tab' => in_array($tab, ['leaves', 'overtimes', 'claims', 'resigns'], true) ? $tab : 'leaves',
            'leaves' => $leavesQuery->get(),
            'overtimes' => $overtimesQuery->get(),
            'claims' => $claimsQuery->get(),
            'resigns' => $resignsQuery->get(),
        ]);
    }

    /**
     * Enforce snapshot-bound workflow authorization when a request carries a non-empty workflow snapshot,
     * along with mandatory anti-self-approval and active-account checks (Checkpoint 2CG-R.1).
     */
    private function authorizeWorkflowAction(
        \App\Models\User $actor,
        string $workflowType,
        ?array $snapshot,
        int $stageOrder,
        ?\App\Models\User $requester,
        int $amount = 0
    ): void {
        abort_unless($actor->is_active && $actor->tenant_id, 403, 'Akun approver tidak aktif.');
        if ($requester) {
            abort_if($requester->tenant_id !== $actor->tenant_id, 403, 'Akses lintas tenant ditolak.');
            abort_if($requester->id === $actor->id, 403, 'Self-approval tidak diizinkan (segregation of duties).');
        }

        // Enforce bound workflow snapshot whenever configured stages were captured at submission time
        if (is_array($snapshot) && ! empty($snapshot['stages'])) {
            $hasStageInSnapshot = collect($snapshot['stages'])->contains(
                fn (array $s) => (int) ($s['stage_order'] ?? 0) === $stageOrder
            );
            if ($hasStageInSnapshot) {
                abort_unless(
                    ApprovalWorkflowService::canApproveWithSnapshot($actor, $workflowType, $snapshot, $stageOrder, $requester, $amount),
                    403,
                    'Anda tidak berwenang menyetujui tahap ini berdasarkan snapshot workflow pengajuan.'
                );
            }
        }
    }

    public function reviewLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        abort_if($leave->tenant_id !== $user->tenant_id, 403);
        $leave->loadMissing('user');

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $stageOrder = $leave->status === 'Menunggu Manager' ? 1 : 2;
        $this->authorizeWorkflowAction($user, 'leave', $leave->workflow_snapshot, $stageOrder, $leave->user);

        if ($validated['decision'] === 'reject') {
            abort_unless($user->hasAnyPermission(['leave.approve_l1', 'leave.approve_final']), 403);

            DB::transaction(function () use ($leave, $user, $validated): void {
                // Restore balance ONLY when deduction was explicitly recorded (strict true; never restore null/false legacy rows)
                $wasExplicitlyDeducted = $leave->balance_deducted === true;
                $leave->update([
                    'status' => 'Ditolak',
                    'final_reviewed_by' => $user->id,
                    'final_reviewed_at' => now(),
                    'final_note' => $validated['note'] ?? null,
                    'balance_deducted' => false,
                ]);
                if ($wasExplicitlyDeducted && $leave->type === 'Cuti Tahunan' && $leave->user) {
                    $leave->user->update(['annual_leave_quota' => $leave->user->annual_leave_quota + $leave->days_count]);
                    ActivityNotificationService::audit($user, 'leave.balance_restored', $leave->user->name, "Kuota dikembalikan +{$leave->days_count} hari karena penolakan", 'LeaveRequest', $leave->id);
                }
            });

            ActivityNotificationService::audit($user, 'leave.rejected', $leave->user->name, $validated['note'] ?? 'Pengajuan cuti ditolak', 'LeaveRequest', $leave->id);

            return back()->with('success', "Pengajuan cuti {$leave->user->name} ditolak.");
        }

        // Level 1 (Manager/Mandor) -> moves to Level 2 (Menunggu HR), unless reviewer also holds final approval
        if ($leave->status === 'Menunggu Manager' && ! $user->hasPermission('leave.approve_final')) {
            abort_unless($user->hasPermission('leave.approve_l1'), 403);
            $leave->update([
                'status' => 'Menunggu HR',
                'l1_reviewed_by' => $user->id,
                'l1_reviewed_at' => now(),
                'l1_note' => $validated['note'] ?? null,
            ]);
            ActivityNotificationService::audit($user, 'leave.approved_l1', $leave->user->name, 'Disetujui Level 1, diteruskan ke HR', 'LeaveRequest', $leave->id);

            return back()->with('success', "Cuti {$leave->user->name} disetujui Level 1 (Manager) dan diteruskan ke HR Manager.");
        }

        abort_unless($user->hasPermission('leave.approve_final'), 403);

        // Idempotent guard: already-approved requests (including legacy rows with null balance_deducted) must never double-deduct
        if ($leave->status === 'Disetujui') {
            return back()->with('success', "Cuti {$leave->user->name} sudah berstatus Disetujui (tidak ada pemotongan kuota ganda).");
        }

        DB::transaction(function () use ($leave, $user, $validated): void {
            $alreadyDeducted = $leave->balance_deducted === true;
            $shouldDeduct = ! $alreadyDeducted && $leave->type === 'Cuti Tahunan' && $leave->user;

            $leave->update([
                'status' => 'Disetujui',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'final_note' => $validated['note'] ?? null,
                'balance_deducted' => $alreadyDeducted || $shouldDeduct,
            ]);

            if ($shouldDeduct) {
                $newQuota = max(0, $leave->user->annual_leave_quota - $leave->days_count);
                $leave->user->update(['annual_leave_quota' => $newQuota]);
            }
        });

        ActivityNotificationService::audit($user, 'leave.approved_final', $leave->user->name, 'Pengajuan cuti disetujui final', 'LeaveRequest', $leave->id);

        return back()->with('success', "Cuti {$leave->user->name} disetujui final & kuota diperbarui.");
    }

    public function reviewOvertime(Request $request, OvertimeRequest $overtime): RedirectResponse
    {
        $user = $request->user();
        abort_if($overtime->tenant_id !== $user->tenant_id, 403);
        $overtime->loadMissing('user');

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $stageOrder = $overtime->status === 'Menunggu Manager' ? 1 : 2;
        $this->authorizeWorkflowAction($user, 'overtime', $overtime->workflow_snapshot, $stageOrder, $overtime->user);

        if ($validated['decision'] === 'reject') {
            abort_unless($user->hasAnyPermission(['leave.approve_l1', 'leave.approve_final']), 403);
            $overtime->update([
                'status' => 'Ditolak',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Pengajuan lembur {$overtime->user->name} ditolak.");
        }

        if ($overtime->status === 'Menunggu Manager' && ! $user->hasPermission('leave.approve_final')) {
            abort_unless($user->hasPermission('leave.approve_l1'), 403);
            $overtime->update([
                'status' => 'Menunggu HR',
                'l1_reviewed_by' => $user->id,
                'l1_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Lembur {$overtime->user->name} disetujui Level 1 (Mandor/Manager) dan diteruskan ke HR.");
        }

        abort_unless($user->hasPermission('leave.approve_final'), 403);

        if ($overtime->status === 'Disetujui') {
            return back()->with('success', "Lembur {$overtime->user->name} sudah berstatus Disetujui.");
        }

        $overtime->update([
            'status' => 'Disetujui',
            'final_reviewed_by' => $user->id,
            'final_reviewed_at' => now(),
            'review_note' => $validated['note'] ?? null,
        ]);

        return back()->with('success', "Lembur {$overtime->user->name} ({$overtime->hours} jam) disetujui final & siap masuk Payroll.");
    }

    public function reviewClaim(Request $request, ClaimRequest $claim): RedirectResponse
    {
        $user = $request->user();
        abort_if($claim->tenant_id !== $user->tenant_id, 403);
        $claim->loadMissing('user');

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $stageOrder = $claim->status === 'Menunggu Manager' ? 1 : 2;
        $this->authorizeWorkflowAction($user, 'claim', $claim->workflow_snapshot, $stageOrder, $claim->user, (int) $claim->amount);

        if ($validated['decision'] === 'reject') {
            abort_unless($user->hasAnyPermission(['claim.approve_l1', 'claim.approve_final']), 403);
            $claim->update([
                'status' => 'Ditolak',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Klaim {$claim->user->name} ditolak.");
        }

        if ($claim->status === 'Menunggu Manager' && ! $user->hasPermission('claim.approve_final')) {
            abort_unless($user->hasPermission('claim.approve_l1'), 403);
            $claim->update([
                'status' => 'Menunggu Finance',
                'l1_reviewed_by' => $user->id,
                'l1_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Klaim {$claim->user->name} disetujui Level 1 (Manager) dan diteruskan ke Finance.");
        }

        abort_unless($user->hasPermission('claim.approve_final'), 403);

        if ($claim->status === 'Disetujui') {
            return back()->with('success', "Klaim {$claim->user->name} sudah berstatus Disetujui.");
        }

        $claim->update([
            'status' => 'Disetujui',
            'final_reviewed_by' => $user->id,
            'final_reviewed_at' => now(),
            'review_note' => $validated['note'] ?? null,
        ]);

        return back()->with('success', "Klaim {$claim->user->name} (Rp ".number_format($claim->amount, 0, ',', '.').') disetujui & masuk antrean pencairan.');
    }
}
