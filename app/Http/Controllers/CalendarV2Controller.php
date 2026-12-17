<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\Department;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\OffboardingCase;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\ProjectTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CalendarV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $events = [];

        if ($user->isSuperadmin()) {
            foreach (CalendarEvent::query()->whereNull('tenant_id')->latest('event_date')->take(100)->get() as $ev) {
                $events[] = [
                    'date' => $ev->event_date->format('Y-m-d'),
                    'title' => $ev->title,
                    'source' => 'Agenda',
                    'time' => $ev->start_time ? substr($ev->start_time, 0, 5) : null,
                    'meta' => $ev->category.($ev->notes ? ' • '.$ev->notes : ''),
                    'url' => null,
                ];
            }
        } elseif ($user->isApplicant()) {
            $apps = JobApplication::query()
                ->with(['jobOpening.tenant'])
                ->where('applicant_id', $user->id)
                ->get();

            foreach ($apps as $app) {
                $events[] = [
                    'date' => $app->updated_at->format('Y-m-d'),
                    'title' => "{$app->stage}: {$app->jobOpening?->title}",
                    'source' => 'Rekrutmen',
                    'time' => null,
                    'meta' => $app->jobOpening?->tenant?->name ?? 'Portal Karir',
                    'url' => route('applicant.dashboard'),
                ];
            }
        } else {
            $tenantId = $user->tenant_id;
            $isOrgWide = $user->hasAnyPermission(['employees.view', 'employees.manage', 'attendance.view_all']);
            $isManager = $user->hasAnyPermission(['leave.approve_l1', 'workspace.manage_division']);

            // 1. Official Company / Division Events
            $calEvents = CalendarEvent::query()
                ->where('tenant_id', $tenantId)
                ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', $user->department_id)->when($isOrgWide, fn ($qq) => $qq->orWhereNotNull('department_id')))
                ->get();

            foreach ($calEvents as $ev) {
                $events[] = [
                    'date' => $ev->event_date->format('Y-m-d'),
                    'title' => $ev->title,
                    'source' => 'Agenda',
                    'time' => $ev->start_time ? substr($ev->start_time, 0, 5) : null,
                    'meta' => $ev->category.($ev->notes ? ' • '.$ev->notes : ''),
                    'url' => null,
                ];
            }

            // 2. Approved Leaves
            $leavesQ = LeaveRequest::query()->with('user')->where('tenant_id', $tenantId)->where('status', 'Disetujui');
            if (! $isOrgWide) {
                $isManager
                    ? $leavesQ->whereHas('user', fn ($q) => $q->where('department_id', $user->department_id))
                    : $leavesQ->where('user_id', $user->id);
            }
            foreach ($leavesQ->get() as $l) {
                $events[] = [
                    'date' => $l->start_date->format('Y-m-d'),
                    'title' => "Cuti: {$l->user?->name}",
                    'source' => 'Cuti',
                    'time' => null,
                    'meta' => "{$l->type} ({$l->days_count} hari)",
                    'url' => $user->isManagementPortal() ? route('app.approvals.index', ['tab' => 'leaves']) : route('ess.requests'),
                ];
            }

            // 3. Approved Overtimes
            $otQ = OvertimeRequest::query()->with('user')->where('tenant_id', $tenantId)->where('status', 'Disetujui');
            if (! $isOrgWide) {
                $isManager
                    ? $otQ->whereHas('user', fn ($q) => $q->where('department_id', $user->department_id))
                    : $otQ->where('user_id', $user->id);
            }
            foreach ($otQ->get() as $o) {
                $events[] = [
                    'date' => $o->overtime_date->format('Y-m-d'),
                    'title' => "Lembur: {$o->user?->name} ({$o->hours}j)",
                    'source' => 'Lembur',
                    'time' => substr($o->start_time, 0, 5),
                    'meta' => $o->reason,
                    'url' => $user->isManagementPortal() ? route('app.approvals.index', ['tab' => 'overtimes']) : route('ess.requests'),
                ];
            }

            // 4. Project Task Deadlines (Office divisions only, or org-wide for HR/Owner)
            if ($user->hasPermission('workspace.view_all') || ! ($user->department?->isFieldMode())) {
                $tasksQ = ProjectTask::query()
                    ->with('assignee')
                    ->where('tenant_id', $tenantId)
                    ->whereNotNull('due_date')
                    ->where(function ($q) use ($user): void {
                        $q->where('visibility', '!=', 'private')
                            ->orWhereNull('visibility')
                            ->orWhere('created_by', $user->id)
                            ->orWhere('assigned_to', $user->id);
                    });
                if (! $user->hasPermission('workspace.view_all')) {
                    $tasksQ->where('department_id', $user->department_id);
                }
                foreach ($tasksQ->get() as $t) {
                    $events[] = [
                        'date' => $t->due_date->format('Y-m-d'),
                        'title' => "Deadline: {$t->title}",
                        'source' => 'Proyek',
                        'time' => null,
                        'meta' => "{$t->status} • PIC: ".($t->assignee?->name ?? '-'),
                        'url' => route('projects.index', ['dept' => $t->department_id, 'view' => 'board']),
                    ];
                }
            }

            // 5. Payroll Runs (Finance & Owner)
            if ($user->hasAnyPermission(['payroll.view', 'payroll.manage', 'payroll.approve_final'])) {
                foreach (PayrollRun::query()->where('tenant_id', $tenantId)->get() as $run) {
                    $payDate = $run->paid_at ? $run->paid_at->format('Y-m-d') : $run->period.'-25';
                    $events[] = [
                        'date' => $payDate,
                        'title' => "Payroll {$run->period} ({$run->status})",
                        'source' => 'Payroll',
                        'time' => null,
                        'meta' => 'Total Net: Rp '.number_format($run->total_net, 0, ',', '.'),
                        'url' => route('app.payroll.index', ['period' => $run->period]),
                    ];
                }
            }

            // 6. Offboarding Dates (HR & Owner)
            if ($user->hasPermission('employees.manage')) {
                foreach (OffboardingCase::query()->with('user')->where('tenant_id', $tenantId)->where('status', '!=', 'Dibatalkan')->get() as $ob) {
                    $events[] = [
                        'date' => $ob->last_working_day->format('Y-m-d'),
                        'title' => "Offboarding ({$ob->exit_type}): {$ob->user?->name}",
                        'source' => 'Offboarding',
                        'time' => null,
                        'meta' => "Status: {$ob->status}",
                        'url' => route('app.offboarding.index'),
                    ];
                }
            }
        }

        $canCreate = ! $user->isSuperadmin()
            && ! $user->isApplicant()
            && $user->hasAnyPermission(['schedule.manage', 'employees.manage', 'workspace.manage_division']);
        $departments = $user->tenant_id
            ? Department::query()->where('tenant_id', $user->tenant_id)->orderBy('name')->get()
            : collect();

        return view('portals.calendar.index', [
            'user' => $user,
            'events' => $events,
            'canCreate' => $canCreate,
            'departments' => $departments,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isSuperadmin() || $user->isApplicant() || ! $user->tenant_id, 403, 'Anda tidak diizinkan membuat agenda perusahaan.');
        abort_unless($user->hasAnyPermission(['schedule.manage', 'employees.manage', 'workspace.manage_division']), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['Agenda', 'Libur', 'Meeting', 'Shift', 'Training'])],
            'event_date' => ['required', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $user->tenant_id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $deptId = ($validated['department_id'] ?? null) ?: null;
        if (! $user->hasAnyPermission(['schedule.manage', 'employees.manage']) && $user->department_id) {
            $deptId = $user->department_id;
        }

        CalendarEvent::query()->create([
            'tenant_id' => $user->tenant_id,
            'department_id' => $deptId,
            'created_by' => $user->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'event_date' => $validated['event_date'],
            'start_time' => ! empty($validated['start_time']) ? $validated['start_time'].':00' : null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Agenda \"{$validated['title']}\" berhasil ditambahkan ke Kalender Terintegrasi.");
    }
}
