<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\PayrollRun;
use App\Models\ProjectTask;
use App\Models\ProjectTaskComment;
use App\Models\TaskActivityLog;
use App\Models\User;
use App\Services\ActivityNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaskManagementController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderWorkspace($request, $request->query('view', 'my'), false);
    }

    public function hrWorkspace(Request $request): View
    {
        $user = $request->user();
        abort_unless(
            in_array($user->roleSlug(), ['owner', 'hr_manager', 'hr_staff'], true)
            || $user->hasAnyPermission(['dashboard.hr', 'employees.create_edit', 'employees.manage']),
            403,
            'Halaman HR Workspace hanya untuk tim HR & Owner.'
        );

        return $this->renderWorkspace($request, 'hr_ops', true);
    }

    private function renderWorkspace(Request $request, string $view, bool $isHrWorkspace): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        if (! in_array($view, ['my', 'team', 'board', 'overdue', 'hr_ops'], true)) {
            $view = 'my';
        }

        $query = ProjectTask::query()
            ->with(['assignee', 'creator', 'reviewer', 'department', 'project', 'workRequest', 'escalatedToUser', 'comments.user', 'activities.actor'])
            ->where('tenant_id', $tenant->id)
            ->orderByRaw("CASE priority WHEN 'Urgent' THEN 1 WHEN 'Tinggi' THEN 2 WHEN 'Normal' THEN 3 ELSE 4 END")
            ->orderBy('due_date');

        if ($isHrWorkspace || $view === 'hr_ops') {
            $query->where('task_kind', 'hr_ops');
        } else {
            $query->whereIn('task_kind', ['daily', 'hr_ops', 'project']);
        }

        if ($view === 'my') {
            $query->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id));
        } elseif (! $user->hasAnyPermission(['workspace.view_all', 'employees.manage']) && $user->department_id) {
            $query->where(function ($q) use ($user): void {
                $q->where('department_id', $user->department_id)
                    ->orWhere('assigned_to', $user->id)
                    ->orWhere('created_by', $user->id)
                    ->orWhere('reviewer_id', $user->id);
            });
        }

        $allVisible = $query->get()->filter(fn (ProjectTask $t) => $this->canViewTask($user, $t))->values();
        $overdueCount = $allVisible->filter(fn (ProjectTask $t) => $t->isOverdue())->count();
        $escalatedCount = $allVisible->filter(fn (ProjectTask $t) => $t->escalated_at !== null)->count();

        $tasks = $view === 'overdue'
            ? $allVisible->filter(fn (ProjectTask $t) => $t->isOverdue() || $t->escalated_at !== null)->values()
            : $allVisible;

        $employees = User::query()
            ->with(['department', 'companyRole'])
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $departments = Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get();
        $locations = OfficeLocation::query()->where('tenant_id', $tenant->id)->orderBy('name')->get();
        $payrollRuns = PayrollRun::query()->where('tenant_id', $tenant->id)->latest()->take(6)->get();
        $leaveRequests = LeaveRequest::query()->with('user')->where('tenant_id', $tenant->id)->latest()->take(10)->get();

        return view('portals.tasks.index', [
            'user' => $user,
            'view' => $view,
            'isHrWorkspace' => $isHrWorkspace,
            'tasks' => $tasks,
            'overdueCount' => $overdueCount,
            'escalatedCount' => $escalatedCount,
            'employees' => $employees,
            'departments' => $departments,
            'locations' => $locations,
            'payrollRuns' => $payrollRuns,
            'leaveRequests' => $leaveRequests,
            'canAssignTeam' => $user->hasAnyPermission(['employees.manage', 'workspace.manage_division', 'dashboard.hr', 'dashboard.finance']),
            'canReviewHr' => $user->hasAnyPermission(['employees.manage', 'leave.approve_final', 'workspace.manage_division']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'task_kind' => ['required', Rule::in(['daily', 'hr_ops', 'project'])],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'reviewer_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'priority' => ['required', Rule::in(['Rendah', 'Normal', 'Tinggi', 'Urgent'])],
            'due_date' => ['nullable', 'date'],
            'recurrence_rule' => ['required', Rule::in(['none', 'daily', 'weekly', 'monthly'])],
            'visibility' => ['required', Rule::in(['private', 'division', 'involved'])],
            'linked_entity_type' => ['nullable', Rule::in(['employee', 'leave_request', 'payroll_run', 'department', 'office_location'])],
            'linked_entity_id' => ['nullable', 'integer'],
            'checklist_lines' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $deptId = $validated['department_id'] ?? $user->department_id ?? Department::where('tenant_id', $tenant->id)->value('id');
        $assigneeId = $validated['assigned_to'] ?? $user->id;
        $reviewerId = $validated['reviewer_id'] ?? ($validated['task_kind'] === 'hr_ops' ? $user->id : null);

        $checklist = [];
        if (! empty($validated['checklist_lines'])) {
            foreach (preg_split('/\r?\n/', trim($validated['checklist_lines'])) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $checklist[] = ['text' => $line, 'done' => false];
                }
            }
        }

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store("task-attachments/{$tenant->id}", 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        [$linkedType, $linkedId, $linkedLabel] = $this->resolveLinkedEntity(
            $tenant->id,
            $validated['linked_entity_type'] ?? null,
            $validated['linked_entity_id'] ?? null
        );

        $task = ProjectTask::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $deptId,
            'created_by' => $user->id,
            'assigned_to' => $assigneeId,
            'reviewer_id' => $reviewerId,
            'title' => $validated['title'],
            'project_group' => $validated['task_kind'] === 'hr_ops' ? 'HR Operations' : 'Tugas Rutin',
            'task_kind' => $validated['task_kind'],
            'description' => $validated['description'] ?? null,
            'status' => 'Belum Mulai',
            'priority' => $validated['priority'],
            'start_date' => now()->toDateString(),
            'due_date' => $validated['due_date'] ?? null,
            'recurrence_rule' => $validated['recurrence_rule'],
            'visibility' => $validated['visibility'],
            'linked_entity_type' => $linkedType,
            'linked_entity_id' => $linkedId,
            'linked_entity_label' => $linkedLabel,
            'checklist' => $checklist ?: null,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        $this->logActivity($task, $user, 'created', "Membuat tugas ({$task->task_kind}) dengan prioritas {$task->priority}".($linkedLabel ? " • Tertaut ke {$linkedLabel}" : ''));

        if ($assigneeId && $assigneeId !== $user->id) {
            $assignee = User::find($assigneeId);
            if ($assignee) {
                ActivityNotificationService::notify(
                    $assignee,
                    "Tugas Baru: {$task->title}",
                    "{$user->name} menugaskan pekerjaan kepada Anda".($task->due_date ? " (deadline {$task->due_date->format('d M Y')})." : '.'),
                    'task',
                    $task->task_kind === 'hr_ops' ? route('hr.workspace') : route('tasks.index', ['view' => 'my'])
                );
            }
        }

        return back()->with('success', "Tugas \"{$task->title}\" berhasil dibuat.");
    }

    public function updateStatus(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'])],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
        ]);

        $oldStatus = $task->status;
        $oldPicId = $task->assigned_to;
        $newPicId = array_key_exists('assigned_to', $validated) && $validated['assigned_to'] ? (int) $validated['assigned_to'] : $oldPicId;

        $updatePayload = ['status' => $validated['status']];
        if ($validated['status'] === 'Review' && $task->reviewer_id) {
            $updatePayload['review_status'] = 'Pending Review';
        }
        if ($newPicId !== $oldPicId) {
            $updatePayload['assigned_to'] = $newPicId;
        }

        $task->update($updatePayload);

        if ($oldStatus !== $validated['status']) {
            $this->logActivity($task, $user, 'status_changed', "Status berubah: {$oldStatus} → {$validated['status']}");
        }

        // Never allow silent PIC change: log activity + audit + in-app notification
        if ($newPicId !== $oldPicId) {
            $newPic = User::find($newPicId);
            $oldPic = $oldPicId ? User::find($oldPicId) : null;
            $detail = 'PIC dialihkan dari '.($oldPic?->name ?? '-').' ke '.($newPic?->name ?? '-');
            $this->logActivity($task, $user, 'pic_changed', $detail);
            ActivityNotificationService::audit($user, 'task.pic_changed', $task->title, $detail, 'ProjectTask', $task->id);

            if ($newPic && $newPic->id !== $user->id) {
                ActivityNotificationService::notify($newPic, "Pengalihan PIC Tugas: {$task->title}", "{$user->name} menunjuk Anda sebagai PIC tugas ini.", 'task', route('tasks.index', ['view' => 'my']));
            }
            if ($oldPic && $oldPic->id !== $user->id) {
                ActivityNotificationService::notify($oldPic, "PIC Tugas Dialihkan: {$task->title}", $detail, 'task', route('tasks.index', ['view' => 'team']));
            }
        }

        // Notify reviewer when submitted for review
        if ($validated['status'] === 'Review' && $task->reviewer_id && $task->reviewer_id !== $user->id) {
            $reviewer = User::find($task->reviewer_id);
            if ($reviewer) {
                ActivityNotificationService::notify(
                    $reviewer,
                    "Menunggu Review: {$task->title}",
                    "{$user->name} mengirim tugas ini untuk direview.",
                    'task',
                    $task->task_kind === 'hr_ops' ? route('hr.workspace') : route('tasks.index', ['view' => 'team'])
                );
            }
        }

        // Recurring Task Engine: spawn next occurrence upon completion
        if ($oldStatus !== 'Selesai' && $validated['status'] === 'Selesai' && $task->recurrence_rule && $task->recurrence_rule !== 'none') {
            $nextDue = $task->due_date ? $task->due_date->copy() : now();
            $nextDue = match ($task->recurrence_rule) {
                'daily' => $nextDue->addDay(),
                'weekly' => $nextDue->addWeek(),
                'monthly' => $nextDue->addMonth(),
                default => $nextDue,
            };

            $nextChecklist = collect($task->checklist ?? [])->map(fn ($c) => ['text' => $c['text'], 'done' => false])->all();

            $nextTask = ProjectTask::query()->create([
                'tenant_id' => $task->tenant_id,
                'department_id' => $task->department_id,
                'created_by' => $task->created_by,
                'assigned_to' => $task->assigned_to,
                'reviewer_id' => $task->reviewer_id,
                'title' => $task->title,
                'project_group' => $task->project_group,
                'task_kind' => $task->task_kind,
                'description' => $task->description,
                'status' => 'Belum Mulai',
                'priority' => $task->priority,
                'start_date' => now()->toDateString(),
                'due_date' => $nextDue->toDateString(),
                'recurrence_rule' => $task->recurrence_rule,
                'visibility' => $task->visibility,
                'linked_entity_type' => $task->linked_entity_type,
                'linked_entity_id' => $task->linked_entity_id,
                'linked_entity_label' => $task->linked_entity_label,
                'checklist' => $nextChecklist ?: null,
            ]);

            $this->logActivity($nextTask, $user, 'recurring_spawned', "Tugas berulang ({$task->recurrence_rule}) dibuat otomatis untuk deadline {$nextDue->format('d M Y')}");
        }

        return back()->with('success', "Tugas \"{$task->title}\" diperbarui.");
    }

    public function review(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);
        abort_unless(
            $task->reviewer_id === $user->id || $user->hasAnyPermission(['employees.manage', 'leave.approve_final', 'workspace.manage_division']),
            403,
            'Anda tidak berwenang mereview tugas ini.'
        );

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'revision'])],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['decision'] === 'revision' && empty(trim((string) ($validated['review_note'] ?? '')))) {
            return back()->withErrors(['review_note' => 'Catatan revisi wajib diisi saat meminta revisi tugas.']);
        }

        if ($validated['decision'] === 'approve') {
            $task->update([
                'status' => 'Selesai',
                'review_status' => 'Approved',
                'review_note' => $validated['review_note'] ?? 'Disetujui oleh reviewer.',
            ]);
            $this->logActivity($task, $user, 'review_approved', 'Disetujui reviewer: '.($validated['review_note'] ?? 'OK'));
            ActivityNotificationService::audit($user, 'task.review_approved', $task->title, 'Tugas disetujui reviewer', 'ProjectTask', $task->id);
        } else {
            $task->update([
                'status' => 'Dikerjakan',
                'review_status' => 'Revision',
                'review_note' => $validated['review_note'],
            ]);
            $this->logActivity($task, $user, 'review_revision', 'Diminta revisi: '.$validated['review_note']);
            ActivityNotificationService::audit($user, 'task.review_revision', $task->title, $validated['review_note'], 'ProjectTask', $task->id);
        }

        if ($task->assigned_to && $task->assigned_to !== $user->id) {
            $assignee = User::find($task->assigned_to);
            if ($assignee) {
                $title = $validated['decision'] === 'approve' ? "Tugas Disetujui: {$task->title}" : "Revisi Tugas: {$task->title}";
                $msg = $validated['decision'] === 'approve'
                    ? "{$user->name} menyetujui hasil pekerjaan Anda."
                    : "{$user->name} meminta revisi: {$validated['review_note']}";
                ActivityNotificationService::notify($assignee, $title, $msg, 'task', $task->task_kind === 'hr_ops' ? route('hr.workspace') : route('tasks.index', ['view' => 'my']));
            }
        }

        return back()->with('success', $validated['decision'] === 'approve' ? 'Tugas disetujui & selesai.' : 'Permintaan revisi dikirim ke pelaksana.');
    }

    public function toggleChecklist(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);

        $index = (int) $request->validate(['index' => ['required', 'integer', 'min:0']])['index'];
        $items = $task->checklist ?? [];
        if (isset($items[$index])) {
            $items[$index]['done'] = ! ($items[$index]['done'] ?? false);
            $task->update(['checklist' => $items]);
            $this->logActivity($task, $user, 'checklist_updated', ($items[$index]['done'] ? 'Selesai: ' : 'Buka lagi: ').$items[$index]['text']);
        }

        return back();
    }

    public function storeComment(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);

        $validated = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        ProjectTaskComment::query()->create([
            'tenant_id' => $task->tenant_id,
            'project_task_id' => $task->id,
            'user_id' => $user->id,
            'body' => trim($validated['body']),
        ]);
        $this->logActivity($task, $user, 'commented', 'Menambahkan komentar baru');

        return back()->with('success', 'Komentar tugas ditambahkan.');
    }

    public function downloadAttachment(Request $request, ProjectTask $task): StreamedResponse
    {
        abort_unless($this->canViewTask($request->user(), $task) && $task->attachment_path, 403);

        return Storage::disk('local')->download($task->attachment_path, $task->attachment_name ?: basename($task->attachment_path));
    }

    public function sendReminder(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);

        $task->update(['last_reminded_at' => now()]);

        $target = $task->assignee ?? $task->creator;
        if ($target) {
            ActivityNotificationService::notify(
                $target,
                'Pengingat Deadline Tugas',
                "{$user->name} mengirimkan pengingat untuk tugas \"{$task->title}\"".($task->due_date ? ' (Deadline: '.$task->due_date->format('d M Y').')' : '').'.',
                'task',
                route('tasks.index', ['view' => 'my'])
            );
        }

        $this->logActivity($task, $user, 'reminded', 'Mengirim pengingat deadline ke '.($target?->name ?? 'PIC'));
        ActivityNotificationService::audit($user, 'task.reminded', $task->title, 'Pengingat dikirim ke '.($target?->name ?? 'PIC'), 'ProjectTask', $task->id);

        return back()->with('success', "Pengingat deadline untuk \"{$task->title}\" berhasil dikirim.");
    }

    public function escalate(Request $request, ProjectTask $task): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canViewTask($user, $task), 403);

        $validated = $request->validate([
            'escalation_reason' => ['required', 'string', 'max:255'],
            'escalated_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
        ]);

        $escalationTarget = ! empty($validated['escalated_to'])
            ? User::query()->find($validated['escalated_to'])
            : ($task->assignee?->manager
                ?? User::query()->with('companyRole')->where('tenant_id', $task->tenant_id)->where('account_type', 'company')->get()->first(fn (User $u) => in_array($u->roleSlug(), ['office_manager', 'owner'], true)));

        $task->update([
            'escalated_at' => now(),
            'escalated_to' => $escalationTarget?->id,
            'escalation_reason' => $validated['escalation_reason'],
            'priority' => 'Urgent',
        ]);

        if ($escalationTarget) {
            ActivityNotificationService::notify(
                $escalationTarget,
                "Eskalasi Tugas: {$task->title}",
                "{$user->name} mengeskalasi tugas ini: {$validated['escalation_reason']}",
                'task',
                route('tasks.index', ['view' => 'overdue'])
            );
        }
        if ($task->assignee && $task->assignee->id !== $user->id) {
            ActivityNotificationService::notify(
                $task->assignee,
                "Tugas Dieskalasi: {$task->title}",
                "Dieskalasi ke ".($escalationTarget?->name ?? 'Manajemen').": {$validated['escalation_reason']}",
                'task',
                route('tasks.index', ['view' => 'my'])
            );
        }

        $this->logActivity($task, $user, 'escalated', 'Dieskalasi ke '.($escalationTarget?->name ?? 'Manajemen').': '.$validated['escalation_reason']);
        ActivityNotificationService::audit($user, 'task.escalated', $task->title, 'Eskalasi ke '.($escalationTarget?->name ?? 'Manajemen').' | Alasan: '.$validated['escalation_reason'], 'ProjectTask', $task->id);

        return back()->with('success', "Tugas \"{$task->title}\" berhasil dieskalasi ke ".($escalationTarget?->name ?? 'Manajemen').'.');
    }

    private function canViewTask(User $user, ProjectTask $task): bool
    {
        if (! $user->tenant_id || $user->tenant_id !== $task->tenant_id) {
            return false;
        }
        if ($user->roleSlug() === 'owner') {
            return true;
        }
        if (in_array($user->id, [$task->created_by, $task->assigned_to, $task->reviewer_id], true)) {
            return true;
        }
        if ($task->visibility === 'private') {
            return false;
        }
        if ($task->task_kind === 'hr_ops' && $user->hasAnyPermission(['dashboard.hr', 'employees.manage', 'employees.create_edit'])) {
            return true;
        }
        if ($task->visibility === 'division') {
            return $user->department_id === $task->department_id || $user->hasPermission('workspace.view_all');
        }

        return false;
    }

    /**
     * @return array{0: ?string, 1: ?int, 2: ?string}
     */
    private function resolveLinkedEntity(int $tenantId, ?string $type, ?int $id): array
    {
        if (! $type || ! $id) {
            return [null, null, null];
        }

        $label = match ($type) {
            'employee' => optional(User::where('tenant_id', $tenantId)->find($id), fn ($u) => "Karyawan: {$u->name}"),
            'leave_request' => optional(LeaveRequest::with('user')->where('tenant_id', $tenantId)->find($id), fn ($l) => "Cuti: {$l->user?->name} ({$l->type})"),
            'payroll_run' => optional(PayrollRun::where('tenant_id', $tenantId)->find($id), fn ($p) => "Payroll: {$p->period}"),
            'department' => optional(Department::where('tenant_id', $tenantId)->find($id), fn ($d) => "Divisi: {$d->name}"),
            'office_location' => optional(OfficeLocation::where('tenant_id', $tenantId)->find($id), fn ($o) => "Lokasi: {$o->name}"),
            default => null,
        };

        return $label ? [$type, $id, $label] : [null, null, null];
    }

    private function logActivity(ProjectTask $task, User $actor, string $action, string $details): void
    {
        TaskActivityLog::query()->create([
            'tenant_id' => $task->tenant_id,
            'project_task_id' => $task->id,
            'user_id' => $actor->id,
            'action' => $action,
            'details' => substr($details, 0, 250),
        ]);
    }
}
