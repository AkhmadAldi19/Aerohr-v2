<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\DivisionMessage;
use App\Models\DivisionReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CommunicationHubController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        $tab = $request->query('tab', 'announcements');
        if (! in_array($tab, ['announcements', 'chat', 'reports'], true)) {
            $tab = 'announcements';
        }

        $canSeeAllDepts = $user->hasAnyPermission(['departments.manage', 'workspace.view_all', 'employees.manage']);
        $departments = $canSeeAllDepts
            ? Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get()
            : Department::query()->where('id', $user->department_id)->get();

        $activeDeptId = (int) $request->query('dept', $user->department_id ?: ($departments->first()?->id ?? 0));
        $activeDept = $departments->firstWhere('id', $activeDeptId) ?? $departments->first();

        $announcements = Announcement::query()
            ->with('author')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_pinned')
            ->latest()
            ->get();

        $messages = $activeDept
            ? DivisionMessage::query()->with('user')->where('department_id', $activeDept->id)->latest()->take(50)->get()->reverse()->values()
            : collect();

        $reportsQuery = DivisionReport::query()->with(['department', 'submitter'])->where('tenant_id', $tenant->id)->latest();
        if (! $canSeeAllDepts && $user->department_id) {
            $reportsQuery->where('department_id', $user->department_id);
        }

        return view('portals.hub.index', [
            'user' => $user,
            'tenant' => $tenant,
            'tab' => $tab,
            'departments' => $departments,
            'activeDept' => $activeDept,
            'announcements' => $announcements,
            'messages' => $messages,
            'reports' => $reportsQuery->get(),
            'canPostAnnouncement' => $user->hasAnyPermission(['employees.manage', 'settings.manage']),
            'canSubmitReport' => $user->hasPermission('workspace.manage_division') && $user->department_id !== null,
            'canReviewReport' => $user->hasAnyPermission(['employees.manage', 'workspace.view_all']),
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyPermission(['employees.manage', 'settings.manage']), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'is_pinned' => ['nullable', 'boolean'],
        ]);

        Announcement::query()->create([
            'tenant_id' => $user->tenant_id,
            'created_by' => $user->id,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'is_pinned' => $request->boolean('is_pinned'),
        ]);

        return redirect()->route('hub.index', ['tab' => 'announcements'])->with('success', 'Pengumuman perusahaan berhasil dipublikasikan.');
    }

    public function storeMessage(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $user->tenant_id)],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        DivisionMessage::query()->create([
            'tenant_id' => $user->tenant_id,
            'department_id' => $validated['department_id'],
            'user_id' => $user->id,
            'message' => trim($validated['message']),
        ]);

        return redirect()->route('hub.index', ['tab' => 'chat', 'dept' => $validated['department_id']]);
    }

    public function storeReport(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('workspace.manage_division') && $user->department_id, 403);

        $validated = $request->validate([
            'period_label' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:2000'],
            'blockers' => ['nullable', 'string', 'max:255'],
            'hiring_need' => ['nullable', 'string', 'max:255'],
        ]);

        DivisionReport::query()->create([
            'tenant_id' => $user->tenant_id,
            'department_id' => $user->department_id,
            'submitted_by' => $user->id,
            'period_label' => $validated['period_label'],
            'title' => $validated['title'],
            'summary' => $validated['summary'],
            'blockers' => $validated['blockers'] ?? null,
            'hiring_need' => $validated['hiring_need'] ?? null,
            'status' => 'Terkirim',
        ]);

        return redirect()->route('hub.index', ['tab' => 'reports'])->with('success', 'Laporan divisi berhasil dikirim ke HR & Owner.');
    }

    public function reviewReport(Request $request, DivisionReport $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless($report->tenant_id === $user->tenant_id && $user->hasAnyPermission(['employees.manage', 'workspace.view_all']), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Diterima', 'Perlu Tindak Lanjut'])],
            'reviewer_note' => ['nullable', 'string', 'max:255'],
        ]);

        $report->update($validated);

        return redirect()->route('hub.index', ['tab' => 'reports'])->with('success', "Laporan {$report->department->name} ditandai: {$validated['status']}.");
    }
}
