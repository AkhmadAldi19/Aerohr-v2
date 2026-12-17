<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\ProjectTask;
use App\Models\TaskActivityLog;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestActivity;
use App\Models\WorkRequestComment;
use App\Services\ActivityNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkRequestController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        $box = $request->query('box', 'all'); // all | incoming | outgoing

        $all = WorkRequest::query()
            ->with([
                'requesterDepartment', 'targetDepartment',
                'creator', 'owner', 'pic', 'reviewer', 'approver', 'linkedTask.assignee',
                'comments.author', 'activities.actor',
            ])
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->get()
            ->filter(fn (WorkRequest $wr) => $wr->canBeViewedBy($user))
            ->values();

        $requests = match ($box) {
            'incoming' => $all->filter(fn (WorkRequest $wr) => $wr->target_department_id === $user->department_id || $wr->pic_id === $user->id)->values(),
            'outgoing' => $all->filter(fn (WorkRequest $wr) => $wr->requester_department_id === $user->department_id || $wr->created_by === $user->id)->values(),
            default => $all,
        };

        return view('portals.work-requests.index', [
            'user' => $user,
            'box' => $box,
            'workRequests' => $requests,
            'departments' => Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'employees' => User::query()->with('department')->where('tenant_id', $tenant->id)->where('account_type', 'company')->where('is_active', true)->orderBy('name')->get(),
            'statuses' => WorkRequest::STATUSES,
            'categories' => WorkRequest::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:60'],
            'purpose' => ['required', 'string', 'max:255'],
            'brief' => ['required', 'string', 'max:3000'],
            'expected_output' => ['required', 'string', 'max:180'],
            'priority' => ['required', Rule::in(['Rendah', 'Normal', 'Tinggi', 'Urgent'])],
            'due_date' => ['nullable', 'date'],
            'target_department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'pic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'reviewer_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'collaborator_ids' => ['nullable', 'array'],
            'collaborator_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'visibility' => ['required', Rule::in(['private', 'division', 'involved'])],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $reqDeptId = $user->department_id ?? Department::where('tenant_id', $tenant->id)->value('id');
        $seq = WorkRequest::where('tenant_id', $tenant->id)->count() + 1;
        $ticketCode = 'WR-'.now()->format('Y').'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store("work-request-attachments/{$tenant->id}", 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        $wr = WorkRequest::query()->create([
            'tenant_id' => $tenant->id,
            'ticket_code' => $ticketCode,
            'title' => $validated['title'],
            'category' => $validated['category'] ?? 'Operasional Umum',
            'purpose' => $validated['purpose'],
            'brief' => $validated['brief'],
            'expected_output' => $validated['expected_output'],
            'priority' => $validated['priority'],
            'due_date' => $validated['due_date'] ?? null,
            'requester_department_id' => $reqDeptId,
            'target_department_id' => $validated['target_department_id'],
            'created_by' => $user->id,
            'owner_id' => $user->id,
            'pic_id' => $validated['pic_id'] ?? null,
            'reviewer_id' => $validated['reviewer_id'] ?? $user->id,
            'collaborator_ids' => array_values(array_unique(array_map('intval', $validated['collaborator_ids'] ?? []))),
            'status' => 'Submitted',
            'visibility' => $validated['visibility'],
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        $targetDept = Department::find($wr->target_department_id);
        $this->logActivity($wr, $user, 'submitted', "Membuat tiket {$wr->ticket_code} ke divisi {$targetDept?->name} (Visibilitas: {$wr->visibility})");
        ActivityNotificationService::audit($user, 'work_request.created', $wr->ticket_code, "{$wr->title} -> {$targetDept?->name}", 'WorkRequest', $wr->id);

        // Notify assigned PIC or target department managers
        if ($wr->pic_id && $wr->pic_id !== $user->id) {
            $pic = User::find($wr->pic_id);
            if ($pic) {
                ActivityNotificationService::notify(
                    $pic,
                    "Work Request Baru ({$wr->ticket_code})",
                    "{$user->name} mengajukan permintaan: {$wr->title} (Output: {$wr->expected_output}).",
                    'request',
                    route('work-requests.index', ['box' => 'incoming'])
                );
            }
        } else {
            $targetLeads = User::query()
                ->where('tenant_id', $tenant->id)
                ->where('department_id', $wr->target_department_id)
                ->where('id', '!=', $user->id)
                ->where('is_active', true)
                ->get();
            foreach ($targetLeads as $lead) {
                ActivityNotificationService::notify(
                    $lead,
                    "Work Request Masuk ({$wr->ticket_code})",
                    "Permintaan lintas divisi baru: {$wr->title}.",
                    'request',
                    route('work-requests.index', ['box' => 'incoming'])
                );
            }
        }

        return back()->with('success', "Work Request {$wr->ticket_code} berhasil dikirim ke {$targetDept?->name}.");
    }

    public function updateStatus(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($workRequest->canBeViewedBy($user), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(WorkRequest::STATUSES)],
            'status_reason' => ['nullable', 'string', 'max:255'],
            'linked_task_id' => ['nullable', 'integer', Rule::exists('project_tasks', 'id')->where('tenant_id', $workRequest->tenant_id)],
        ]);

        $newStatus = $validated['status'];
        $reason = trim((string) ($validated['status_reason'] ?? ''));

        if (in_array($newStatus, WorkRequest::REASON_REQUIRED_STATUSES, true) && $reason === '') {
            return back()->withErrors([
                'status_reason' => "Alasan wajib diisi untuk status {$newStatus}.",
            ]);
        }

        $oldStatus = $workRequest->status;
        $updatePayload = [
            'status' => $newStatus,
            'status_reason' => $reason !== '' ? $reason : null,
        ];
        if ($newStatus === 'Accepted' && ! $workRequest->pic_id) {
            $updatePayload['pic_id'] = $user->id;
        }
        if ($newStatus === 'Completed') {
            $updatePayload['approved_by'] = $user->id;
            $updatePayload['approved_at'] = now();
        }
        $workRequest->update($updatePayload);

        // ALUR WAJIB: Sinkronisasi otomatis Work Request <-> Execution Task
        $linkedTask = null;
        if (! empty($validated['linked_task_id'])) {
            $linkedTask = ProjectTask::query()->where('tenant_id', $workRequest->tenant_id)->find($validated['linked_task_id']);
            if ($linkedTask) {
                $linkedTask->update(['work_request_id' => $workRequest->id]);
                $workRequest->update(['linked_task_id' => $linkedTask->id]);
            }
        } elseif ($workRequest->linked_task_id) {
            $linkedTask = ProjectTask::query()->find($workRequest->linked_task_id);
        }

        if (in_array($newStatus, ['Accepted', 'In Progress'], true) && ! $linkedTask) {
            $linkedTask = ProjectTask::query()->create([
                'tenant_id' => $workRequest->tenant_id,
                'department_id' => $workRequest->target_department_id,
                'work_request_id' => $workRequest->id,
                'created_by' => $user->id,
                'assigned_to' => $workRequest->pic_id ?: $user->id,
                'reviewer_id' => $workRequest->reviewer_id ?: $workRequest->created_by,
                'title' => "[{$workRequest->ticket_code}] {$workRequest->title}",
                'project_group' => "Work Request: {$workRequest->category}",
                'task_kind' => 'daily',
                'description' => "Eksekusi Work Request {$workRequest->ticket_code} ({$workRequest->category}).\nOutput: {$workRequest->expected_output}\nBrief: {$workRequest->brief}",
                'status' => $newStatus === 'In Progress' ? 'Dikerjakan' : 'Belum Mulai',
                'priority' => $workRequest->priority,
                'start_date' => now()->toDateString(),
                'due_date' => $workRequest->due_date?->toDateString() ?? now()->addDays(3)->toDateString(),
                'visibility' => $workRequest->visibility,
                'linked_entity_type' => 'department',
                'linked_entity_id' => $workRequest->requester_department_id,
                'linked_entity_label' => "Work Request {$workRequest->ticket_code}",
            ]);

            $workRequest->update(['linked_task_id' => $linkedTask->id]);

            TaskActivityLog::query()->create([
                'tenant_id' => $workRequest->tenant_id,
                'project_task_id' => $linkedTask->id,
                'user_id' => $user->id,
                'action' => 'created_from_work_request',
                'details' => "Task eksekusi otomatis dibuat saat {$workRequest->ticket_code} diterima.",
            ]);
            $this->logActivity($workRequest, $user, 'task_linked', "Task eksekusi #{$linkedTask->id} otomatis dibuat/dihubungkan.");
        } elseif ($linkedTask) {
            if ($newStatus === 'In Progress' && $linkedTask->status !== 'Dikerjakan') {
                $linkedTask->update(['status' => 'Dikerjakan']);
            } elseif ($newStatus === 'In Review') {
                $linkedTask->update(['status' => 'Review', 'review_status' => 'Menunggu Review']);
            } elseif ($newStatus === 'Revision') {
                $linkedTask->update([
                    'status' => 'Dikerjakan',
                    'review_status' => 'Perlu Revisi',
                    'review_note' => $reason,
                ]);
                TaskActivityLog::query()->create([
                    'tenant_id' => $workRequest->tenant_id,
                    'project_task_id' => $linkedTask->id,
                    'user_id' => $user->id,
                    'action' => 'revision_requested',
                    'details' => "Dikembalikan untuk revisi dari {$workRequest->ticket_code}: {$reason}",
                ]);
            } elseif ($newStatus === 'Completed') {
                $linkedTask->update([
                    'status' => 'Selesai',
                    'review_status' => 'Disetujui',
                    'review_note' => $reason !== '' ? $reason : 'Disetujui & ditutup melalui Completion Review.',
                ]);
                TaskActivityLog::query()->create([
                    'tenant_id' => $workRequest->tenant_id,
                    'project_task_id' => $linkedTask->id,
                    'user_id' => $user->id,
                    'action' => 'completed_from_work_request',
                    'details' => "Task selesai & disetujui bersama penutupan {$workRequest->ticket_code}.",
                ]);
            }
        }

        $detail = "Status berubah: {$oldStatus} → {$newStatus}".($reason !== '' ? " (Alasan: {$reason})" : '');
        $this->logActivity($workRequest, $user, 'status_changed', $detail);
        ActivityNotificationService::audit($user, 'work_request.status_changed', $workRequest->ticket_code, $detail, 'WorkRequest', $workRequest->id);

        // Notify requester, owner, PIC, and reviewer
        $recipientIds = array_unique(array_filter([
            $workRequest->created_by,
            $workRequest->owner_id,
            $workRequest->pic_id,
            $workRequest->reviewer_id,
        ]));
        foreach ($recipientIds as $rid) {
            if ((int) $rid === $user->id) {
                continue;
            }
            $recipient = User::find($rid);
            if ($recipient) {
                ActivityNotificationService::notify(
                    $recipient,
                    "{$workRequest->ticket_code}: {$newStatus}",
                    "{$user->name} mengubah status \"{$workRequest->title}\" menjadi {$newStatus}".($reason !== '' ? " — {$reason}" : '.'),
                    'request',
                    route('work-requests.index')
                );
            }
        }

        return back()->with('success', "Status {$workRequest->ticket_code} diperbarui menjadi {$newStatus}.");
    }

    public function reassign(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($workRequest->canBeViewedBy($user), 403);

        $validated = $request->validate([
            'pic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
            'visibility' => ['nullable', Rule::in(['private', 'division', 'involved'])],
        ]);

        $changes = [];
        $notifyUsers = [];

        if (array_key_exists('pic_id', $validated) && (int) ($validated['pic_id'] ?? 0) !== (int) ($workRequest->pic_id ?? 0)) {
            $oldPic = $workRequest->pic_id ? User::find($workRequest->pic_id) : null;
            $newPic = $validated['pic_id'] ? User::find($validated['pic_id']) : null;
            $changes[] = 'PIC: '.($oldPic?->name ?? 'Belum ada').' → '.($newPic?->name ?? 'Dikosongkan');
            if ($oldPic) {
                $notifyUsers[$oldPic->id] = $oldPic;
            }
            if ($newPic) {
                $notifyUsers[$newPic->id] = $newPic;
            }
            $workRequest->pic_id = $validated['pic_id'] ?: null;
        }

        if (array_key_exists('owner_id', $validated) && $validated['owner_id'] && (int) $validated['owner_id'] !== (int) ($workRequest->owner_id ?? 0)) {
            $oldOwner = $workRequest->owner_id ? User::find($workRequest->owner_id) : null;
            $newOwner = User::find($validated['owner_id']);
            $changes[] = 'Owner: '.($oldOwner?->name ?? '-').' → '.($newOwner?->name ?? '-');
            if ($oldOwner) {
                $notifyUsers[$oldOwner->id] = $oldOwner;
            }
            if ($newOwner) {
                $notifyUsers[$newOwner->id] = $newOwner;
            }
            $workRequest->owner_id = $validated['owner_id'];
        }

        if (! empty($validated['visibility']) && $validated['visibility'] !== $workRequest->visibility) {
            $changes[] = "Visibilitas: {$workRequest->visibility} → {$validated['visibility']}";
            $workRequest->visibility = $validated['visibility'];
        }

        if ($changes !== []) {
            $workRequest->save();
            $summary = implode(' | ', $changes);
            $this->logActivity($workRequest, $user, 'reassigned', $summary);
            ActivityNotificationService::audit($user, 'work_request.reassigned', $workRequest->ticket_code, $summary, 'WorkRequest', $workRequest->id);

            foreach ($notifyUsers as $targetUser) {
                if ($targetUser->id !== $user->id) {
                    ActivityNotificationService::notify(
                        $targetUser,
                        "Perubahan PIC/Owner {$workRequest->ticket_code}",
                        "{$user->name} memperbarui penanggung jawab ({$summary}).",
                        'request',
                        route('work-requests.index')
                    );
                }
            }
        }

        return back()->with('success', "Penanggung jawab & visibilitas {$workRequest->ticket_code} diperbarui (tercatat di Audit Log).");
    }

    public function storeComment(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($workRequest->canBeViewedBy($user), 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1500'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store("work-request-attachments/{$workRequest->tenant_id}", 'local');
            $attachmentName = $file->getClientOriginalName();
        }

        WorkRequestComment::query()->create([
            'tenant_id' => $workRequest->tenant_id,
            'work_request_id' => $workRequest->id,
            'user_id' => $user->id,
            'body' => trim($validated['body']),
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
        ]);

        $this->logActivity($workRequest, $user, 'commented', 'Menambahkan komentar'.($attachmentName ? " + lampiran {$attachmentName}" : ''));

        return back()->with('success', 'Komentar tiket ditambahkan.');
    }

    public function downloadAttachment(Request $request, WorkRequest $workRequest): StreamedResponse
    {
        abort_unless($workRequest->canBeViewedBy($request->user()) && $workRequest->attachment_path, 403);

        return Storage::disk('local')->download($workRequest->attachment_path, $workRequest->attachment_name ?: basename($workRequest->attachment_path));
    }

    public function uploadDeliverable(Request $request, WorkRequest $workRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($workRequest->canBeViewedBy($user), 403);

        $validated = $request->validate([
            'deliverable_note' => ['required', 'string', 'max:1500'],
            'deliverable' => ['nullable', 'file', 'max:10240'],
        ]);

        $path = $workRequest->deliverable_path;
        $name = $workRequest->deliverable_name;
        if ($request->hasFile('deliverable')) {
            $file = $request->file('deliverable');
            $path = $file->store("work-request-deliverables/{$workRequest->tenant_id}", 'local');
            $name = $file->getClientOriginalName();
        }

        $workRequest->update([
            'deliverable_path' => $path,
            'deliverable_name' => $name,
            'deliverable_note' => trim($validated['deliverable_note']),
            'status' => 'In Review',
            'status_reason' => null,
        ]);

        if ($workRequest->linked_task_id) {
            $task = ProjectTask::query()->find($workRequest->linked_task_id);
            if ($task) {
                $task->update([
                    'status' => 'Review',
                    'review_status' => 'Menunggu Review',
                ]);
                TaskActivityLog::query()->create([
                    'tenant_id' => $workRequest->tenant_id,
                    'project_task_id' => $task->id,
                    'user_id' => $user->id,
                    'action' => 'deliverable_submitted',
                    'details' => 'Hasil pekerjaan diunggah untuk Completion Review ('.($name ?: 'Catatan hasil').').',
                ]);
            }
        }

        $this->logActivity($workRequest, $user, 'deliverable_uploaded', 'Mengunggah hasil pekerjaan'.($name ? " ({$name})" : '').' → status In Review');
        ActivityNotificationService::audit($user, 'work_request.deliverable_uploaded', $workRequest->ticket_code, 'Hasil diunggah: '.($name ?: 'Catatan hasil'), 'WorkRequest', $workRequest->id);

        foreach (array_unique(array_filter([$workRequest->created_by, $workRequest->reviewer_id])) as $rid) {
            if ((int) $rid !== $user->id) {
                $recipient = User::query()->find($rid);
                if ($recipient) {
                    ActivityNotificationService::notify(
                        $recipient,
                        "Hasil Pekerjaan Siap Direview ({$workRequest->ticket_code})",
                        "{$user->name} telah mengunggah hasil untuk \"{$workRequest->title}\". Silakan periksa & setujui atau minta revisi.",
                        'request',
                        route('work-requests.index', ['box' => 'outgoing'])
                    );
                }
            }
        }

        return back()->with('success', "Hasil pekerjaan {$workRequest->ticket_code} berhasil diunggah & menunggu Completion Review.");
    }

    public function downloadDeliverable(Request $request, WorkRequest $workRequest): StreamedResponse
    {
        abort_unless($workRequest->canBeViewedBy($request->user()) && $workRequest->deliverable_path, 403);

        return Storage::disk('local')->download($workRequest->deliverable_path, $workRequest->deliverable_name ?: basename($workRequest->deliverable_path));
    }

    private function logActivity(WorkRequest $wr, User $actor, string $action, string $details): void
    {
        WorkRequestActivity::query()->create([
            'tenant_id' => $wr->tenant_id,
            'work_request_id' => $wr->id,
            'user_id' => $actor->id,
            'action' => $action,
            'details' => substr($details, 0, 250),
        ]);
    }
}
