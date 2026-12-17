<?php

namespace App\Http\Controllers;

use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OffboardingCase;
use App\Models\OvertimeRequest;
use App\Services\ActivityNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function reviewLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $user = $request->user();
        abort_if($leave->tenant_id !== $user->tenant_id, 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'reject') {
            abort_unless($user->hasAnyPermission(['leave.approve_l1', 'leave.approve_final']), 403);
            $leave->update([
                'status' => 'Ditolak',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'final_note' => $validated['note'] ?? null,
            ]);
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

        $leave->update([
            'status' => 'Disetujui',
            'final_reviewed_by' => $user->id,
            'final_reviewed_at' => now(),
            'final_note' => $validated['note'] ?? null,
        ]);
        ActivityNotificationService::audit($user, 'leave.approved_final', $leave->user->name, 'Pengajuan cuti disetujui final', 'LeaveRequest', $leave->id);

        if ($leave->type === 'Cuti Tahunan' && $leave->user) {
            $newQuota = max(0, $leave->user->annual_leave_quota - $leave->days_count);
            $leave->user->update(['annual_leave_quota' => $newQuota]);
        }

        return back()->with('success', "Cuti {$leave->user->name} disetujui final & kuota diperbarui.");
    }

    public function reviewOvertime(Request $request, OvertimeRequest $overtime): RedirectResponse
    {
        $user = $request->user();
        abort_if($overtime->tenant_id !== $user->tenant_id, 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'reject') {
            $overtime->update([
                'status' => 'Ditolak',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Pengajuan lembur {$overtime->user->name} ditolak.");
        }

        if ($overtime->status === 'Menunggu Manager' && ! $user->hasPermission('leave.approve_final')) {
            $overtime->update([
                'status' => 'Menunggu HR',
                'l1_reviewed_by' => $user->id,
                'l1_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Lembur {$overtime->user->name} disetujui Level 1 (Mandor/Manager) dan diteruskan ke HR.");
        }

        abort_unless($user->hasPermission('leave.approve_final'), 403);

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

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'reject') {
            $claim->update([
                'status' => 'Ditolak',
                'final_reviewed_by' => $user->id,
                'final_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Klaim {$claim->user->name} ditolak.");
        }

        if ($claim->status === 'Menunggu Manager' && ! $user->hasPermission('claim.approve_final')) {
            $claim->update([
                'status' => 'Menunggu Finance',
                'l1_reviewed_by' => $user->id,
                'l1_reviewed_at' => now(),
                'review_note' => $validated['note'] ?? null,
            ]);

            return back()->with('success', "Klaim {$claim->user->name} disetujui Level 1 (Manager) dan diteruskan ke Finance.");
        }

        abort_unless($user->hasPermission('claim.approve_final'), 403);

        $claim->update([
            'status' => 'Disetujui',
            'final_reviewed_by' => $user->id,
            'final_reviewed_at' => now(),
            'review_note' => $validated['note'] ?? null,
        ]);

        return back()->with('success', "Klaim {$claim->user->name} disetujui Finance & siap dibayar.");
    }
}
