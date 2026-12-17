<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectTask;
use App\Models\ProjectTaskComment;
use App\Models\User;
use App\Services\ActivityNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProjectWorkspaceController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        $canViewAll = $user->hasPermission('workspace.view_all');

        if (! $canViewAll && $user->department?->isFieldMode()) {
            return redirect()->route('ess.dashboard')
                ->with('success', 'Divisi Anda menggunakan Mode Pabrik / Lapangan sehingga difokuskan pada Absen Shift, Jadwal, dan Pengajuan.');
        }

        $departments = $canViewAll
            ? Department::query()->where('tenant_id', $tenant->id)->where('workspace_mode', 'full')->orderBy('name')->get()
            : Department::query()->where('id', $user->department_id)->get();

        $selectedDeptId = (int) $request->query('dept', $departments->first()?->id ?? 0);
        $activeDept = $departments->firstWhere('id', $selectedDeptId) ?? $departments->first();

        $projects = Project::query()
            ->with(['projectManager', 'department', 'members', 'tasks.assignee', 'documents'])
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->get()
            ->filter(fn (Project $p) => $p->canBeViewedBy($user))
            ->values();

        $selectedProjectId = (int) $request->query('project', 0);
        $activeProject = $selectedProjectId > 0 ? $projects->firstWhere('id', $selectedProjectId) : null;

        $tasksQuery = ProjectTask::query()
            ->with(['assignee', 'creator', 'dependsOn', 'project'])
            ->withCount(['comments', 'assets'])
            ->where('tenant_id', $tenant->id)
            ->where('task_kind', 'project')
            ->latest();

        if ($activeProject) {
            $tasksQuery->where('project_id', $activeProject->id);
        } elseif ($activeDept) {
            $tasksQuery->where('department_id', $activeDept->id);
        } else {
            $tasksQuery->whereRaw('1 = 0');
        }
        $tasks = $tasksQuery->get();

        $assetsQuery = ProjectAsset::query()
            ->with(['uploader', 'task', 'project'])
            ->where('tenant_id', $tenant->id)
            ->latest();

        if ($activeProject) {
            $assetsQuery->where('project_id', $activeProject->id);
        } elseif ($activeDept) {
            $assetsQuery->where('department_id', $activeDept->id);
        } else {
            $assetsQuery->whereRaw('1 = 0');
        }
        $assets = $assetsQuery->get();

        $members = $activeProject
            ? $activeProject->members
            : ($activeDept
                ? User::query()->where('tenant_id', $tenant->id)->where('department_id', $activeDept->id)->orderBy('name')->get()
                : collect());

        $allEmployees = User::query()
            ->with('department')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $viewMode = $request->query('view', 'overview');
        if (! in_array($viewMode, ['overview', 'board', 'list', 'gantt', 'assets', 'reports'], true)) {
            $viewMode = 'overview';
        }

        return view('portals.projects.index', [
            'user' => $user,
            'tenant' => $tenant,
            'departments' => $departments,
            'activeDept' => $activeDept,
            'projects' => $projects,
            'activeProject' => $activeProject,
            'tasks' => $tasks,
            'assets' => $assets,
            'members' => $members,
            'allEmployees' => $allEmployees,
            'viewMode' => $viewMode,
        ]);
    }

    public function storeProject(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'project_manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'status' => ['nullable', Rule::in(['Perencanaan', 'Berjalan', 'Review', 'Selesai', 'Ditunda'])],
            'start_date' => ['nullable', 'date'],
            'target_end_date' => ['nullable', 'date'],
            'visibility' => ['nullable', Rule::in(['cross_division', 'division', 'private'])],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $seq = Project::query()->where('tenant_id', $tenant->id)->count() + 1;
        $code = 'PRJ-'.now()->format('Y').'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        $pmId = $validated['project_manager_id'] ?? $user->id;

        $project = Project::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $validated['department_id'] ?? $user->department_id,
            'code' => $code,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'project_manager_id' => $pmId,
            'status' => $validated['status'] ?? 'Berjalan',
            'start_date' => $validated['start_date'] ?? now()->toDateString(),
            'target_end_date' => $validated['target_end_date'] ?? now()->addMonth()->toDateString(),
            'visibility' => $validated['visibility'] ?? 'cross_division',
        ]);

        $memberSync = [$pmId => ['member_role' => 'Project Manager']];
        foreach ($validated['member_ids'] ?? [] as $mid) {
            if ((int) $mid !== (int) $pmId) {
                $memberSync[(int) $mid] = ['member_role' => 'Member'];
            }
        }
        $project->members()->syncWithoutDetaching($memberSync);

        foreach (array_keys($memberSync) as $memberId) {
            if ((int) $memberId !== $user->id) {
                $member = User::query()->find($memberId);
                if ($member) {
                    ActivityNotificationService::notify(
                        $member,
                        "Undangan Proyek: {$project->name}",
                        "{$user->name} menambahkan Anda ke workspace proyek {$project->code} ({$project->name}).",
                        'project',
                        route('projects.index', ['project' => $project->id])
                    );
                }
            }
        }

        ActivityNotificationService::audit($user, 'project.created', "{$project->code} - {$project->name}", 'Anggota: '.count($memberSync), 'Project', $project->id);

        return redirect()->route('projects.index', ['project' => $project->id])
            ->with('success', "Project Workspace \"{$project->name}\" ({$project->code}) berhasil dibuat.");
    }

    public function addMember(Request $request, Project $project): RedirectResponse
    {
        $user = $request->user();
        abort_unless($project->tenant_id === $user->tenant_id && $project->canBeViewedBy($user), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $project->tenant_id)],
            'member_role' => ['required', Rule::in(['Project Manager', 'Member', 'Viewer'])],
        ]);

        $project->members()->syncWithoutDetaching([
            (int) $validated['user_id'] => ['member_role' => $validated['member_role']],
        ]);

        $member = User::query()->find($validated['user_id']);
        if ($member && $member->id !== $user->id) {
            ActivityNotificationService::notify(
                $member,
                "Ditambahkan ke Proyek {$project->code}",
                "{$user->name} menambahkan Anda sebagai {$validated['member_role']} di proyek \"{$project->name}\".",
                'project',
                route('projects.index', ['project' => $project->id])
            );
        }

        ActivityNotificationService::audit($user, 'project.member_added', $project->code, "{$member?->name} ({$validated['member_role']})", 'Project', $project->id);

        return back()->with('success', "{$member?->name} berhasil ditambahkan ke proyek {$project->name}.");
    }

    public function exportReportCsv(Request $request, Project $project): Response
    {
        $user = $request->user();
        abort_unless($project->tenant_id === $user->tenant_id && $project->canBeViewedBy($user), 403);

        $project->load(['projectManager', 'department', 'members', 'tasks.assignee']);

        $lines = [
            'Kode Proyek,Nama Proyek,Project Manager,Status,Progres (%),Total Anggota,Total Tugas,Tugas Selesai,Tugas Overdue',
            implode(',', [
                $project->code,
                '"'.str_replace('"', '""', $project->name).'"',
                '"'.str_replace('"', '""', $project->projectManager?->name ?? '-').'"',
                $project->status,
                $project->progressPercent(),
                $project->members->count(),
                $project->tasks->count(),
                $project->tasks->where('status', 'Selesai')->count(),
                $project->tasks->filter(fn (ProjectTask $t) => $t->isOverdue())->count(),
            ]),
            '',
            'Tugas,Milestone,PIC,Prioritas,Status,Deadline,Overdue',
        ];

        foreach ($project->tasks as $t) {
            $lines[] = implode(',', [
                '"'.str_replace('"', '""', $t->title).'"',
                $t->is_milestone ? 'Ya' : 'Tidak',
                '"'.str_replace('"', '""', $t->assignee?->name ?? '-').'"',
                $t->priority,
                $t->status,
                $t->due_date?->toDateString() ?? '-',
                $t->isOverdue() ? 'Ya' : 'Tidak',
            ]);
        }

        ActivityNotificationService::audit($user, 'project.report_exported', $project->code, "Ekspor laporan progres proyek {$project->name}", 'Project', $project->id);

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="project-report-'.$project->code.'.csv"',
        ]);
    }

    public function showTask(Request $request, ProjectTask $task): JsonResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);
        $task->load(['department', 'assignee', 'creator', 'comments.user', 'assets.uploader']);

        $members = User::query()
            ->where('tenant_id', $task->tenant_id)
            ->where('department_id', $task->department_id)
            ->orderBy('name')
            ->get()
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'position' => $m->position_title ?? 'Anggota'])
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'task' => $this->serializeTask($task),
            'members' => $members,
        ]);
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:180'],
            'project_group' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'priority' => ['required', Rule::in(['Normal', 'Tinggi', 'Urgent'])],
            'status' => ['required', Rule::in(['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'])],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'is_milestone' => ['nullable', 'boolean'],
            'depends_on_task_id' => ['nullable', 'integer', Rule::exists('project_tasks', 'id')->where('tenant_id', $tenant->id)],
            'checklist_text' => ['nullable', 'string', 'max:1500'],
        ]);

        $checklist = collect(preg_split('/\r\n|\r|\n/', trim((string) ($validated['checklist_text'] ?? ''))) ?: [])
            ->map(fn ($line) => trim($line))
            ->filter()
            ->map(fn ($line) => ['text' => $line, 'done' => false])
            ->values()
            ->all();

        ProjectTask::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $validated['department_id'],
            'project_id' => $validated['project_id'] ?? null,
            'created_by' => $user->id,
            'assigned_to' => $validated['assigned_to'] ?? null,
            'title' => $validated['title'],
            'project_group' => $validated['project_group'] ?? null,
            'task_kind' => 'project',
            'is_milestone' => $request->boolean('is_milestone'),
            'depends_on_task_id' => $validated['depends_on_task_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'priority' => $validated['priority'],
            'status' => $validated['status'],
            'start_date' => $validated['start_date'] ?? now()->toDateString(),
            'due_date' => $validated['due_date'] ?? now()->addDays(4)->toDateString(),
            'checklist' => $checklist ?: null,
        ]);

        return back()->with('success', "Tugas \"{$validated['title']}\" berhasil ditambahkan.");
    }

    public function updateTask(Request $request, ProjectTask $task): JsonResponse|RedirectResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'project_group' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $task->tenant_id)],
            'priority' => ['sometimes', Rule::in(['Normal', 'Tinggi', 'Urgent'])],
            'status' => ['sometimes', Rule::in(['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'])],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
        ]);

        $task->update($validated);
        $task->load(['department', 'assignee', 'creator', 'comments.user', 'assets.uploader']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'task' => $this->serializeTask($task)]);
        }

        return back()->with('success', "Detail tugas \"{$task->title}\" diperbarui.");
    }

    public function updateStatus(Request $request, ProjectTask $task): JsonResponse|RedirectResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Belum Mulai', 'Dikerjakan', 'Review', 'Selesai'])],
        ]);

        $task->update(['status' => $validated['status']]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'status' => $task->status]);
        }

        return back()->with('success', "Status \"{$task->title}\" diubah menjadi {$validated['status']}.");
    }

    public function toggleChecklist(Request $request, ProjectTask $task): JsonResponse|RedirectResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);

        $action = $request->input('action', 'toggle');
        $items = collect($task->checklist ?? [])->values()->all();

        if ($action === 'add') {
            $text = trim((string) $request->input('text', ''));
            if ($text !== '') {
                $items[] = ['text' => substr($text, 0, 200), 'done' => false];
            }
        } elseif ($action === 'remove') {
            $idx = (int) $request->input('index', -1);
            if (isset($items[$idx])) {
                array_splice($items, $idx, 1);
            }
        } else {
            $idx = (int) $request->input('index', -1);
            if (isset($items[$idx])) {
                $items[$idx]['done'] = ! (bool) ($items[$idx]['done'] ?? false);
            }
        }

        $task->update(['checklist' => array_values($items)]);
        $task->load(['department', 'assignee', 'creator', 'comments.user', 'assets.uploader']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'task' => $this->serializeTask($task)]);
        }

        return back();
    }

    public function destroyTask(Request $request, ProjectTask $task): JsonResponse|RedirectResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);
        $task->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Tugas berhasil dihapus.');
    }

    public function storeComment(Request $request, ProjectTask $task): JsonResponse|RedirectResponse
    {
        abort_if($task->tenant_id !== $request->user()->tenant_id, 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1500'],
        ]);

        $comment = ProjectTaskComment::query()->create([
            'tenant_id' => $task->tenant_id,
            'project_task_id' => $task->id,
            'user_id' => $request->user()->id,
            'body' => trim($validated['body']),
        ])->load('user');

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'comment' => [
                    'id' => $comment->id,
                    'author' => $comment->user?->name ?? 'Anggota',
                    'initials' => $comment->user?->initials() ?? 'U',
                    'body' => $comment->body,
                    'time_ago' => $comment->created_at?->diffForHumans() ?? 'Baru saja',
                ],
            ], 201);
        }

        return back()->with('success', 'Komentar ditambahkan.');
    }

    public function storeAsset(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'project_task_id' => ['nullable', 'integer', Rule::exists('project_tasks', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['nullable', 'string', 'max:180'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,gif,doc,docx,xls,xlsx,ppt,pptx,csv,txt,zip'],
        ]);

        $file = $request->file('file');
        $mime = (string) ($file->getMimeType() ?? 'application/octet-stream');
        $ext = strtolower($file->getClientOriginalExtension());
        $category = match (true) {
            str_starts_with($mime, 'image/') => 'Gambar',
            str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/') => 'Media',
            in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt'], true) => 'Dokumen',
            default => 'Lainnya',
        };

        $stored = $file->store("project-assets/{$tenant->id}/{$validated['department_id']}", 'local');
        $orig = $file->getClientOriginalName();
        $title = trim((string) ($validated['title'] ?? '')) !== '' ? trim((string) $validated['title']) : pathinfo($orig, PATHINFO_FILENAME);

        $asset = ProjectAsset::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $validated['department_id'],
            'project_id' => $request->input('project_id') ?: null,
            'project_task_id' => $validated['project_task_id'] ?? null,
            'uploaded_by' => $user->id,
            'title' => substr($title, 0, 175),
            'original_name' => substr($orig, 0, 250),
            'file_path' => $stored,
            'mime_type' => $mime,
            'file_size' => (int) ($file->getSize() ?? 0),
            'category' => $category,
        ])->load(['uploader', 'task']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'asset' => $this->serializeAsset($asset)], 201);
        }

        return back()->with('success', "File \"{$asset->title}\" berhasil diunggah ke Pustaka Aset.");
    }

    public function downloadAsset(Request $request, ProjectAsset $asset): BinaryFileResponse
    {
        abort_if($asset->tenant_id !== $request->user()->tenant_id, 403);
        abort_unless(Storage::disk('local')->exists($asset->file_path), 404);

        $full = Storage::disk('local')->path($asset->file_path);
        if ($request->boolean('inline') && ($asset->isImage() || $asset->mime_type === 'application/pdf')) {
            return response()->file($full);
        }

        return response()->download($full, $asset->original_name);
    }

    public function destroyAsset(Request $request, ProjectAsset $asset): JsonResponse|RedirectResponse
    {
        abort_if($asset->tenant_id !== $request->user()->tenant_id, 403);
        if ($asset->file_path && Storage::disk('local')->exists($asset->file_path)) {
            Storage::disk('local')->delete($asset->file_path);
        }
        $asset->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Aset berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTask(ProjectTask $task): array
    {
        return [
            'id' => $task->id,
            'department_id' => $task->department_id,
            'department_name' => $task->department?->name,
            'title' => $task->title,
            'project_group' => $task->project_group,
            'description' => $task->description,
            'status' => $task->status,
            'priority' => $task->priority,
            'assigned_to' => $task->assigned_to,
            'creator_name' => $task->creator?->name ?? 'Tim',
            'start_date' => $task->start_date?->format('Y-m-d'),
            'due_date' => $task->due_date?->format('Y-m-d'),
            'checklist' => array_values($task->checklist ?? []),
            'comments' => $task->comments->map(fn ($c) => [
                'id' => $c->id,
                'author' => $c->user?->name ?? 'Anggota',
                'initials' => $c->user?->initials() ?? 'U',
                'body' => $c->body,
                'time_ago' => $c->created_at?->diffForHumans() ?? 'Baru saja',
            ])->values()->all(),
            'assets' => $task->assets->map(fn ($a) => $this->serializeAsset($a))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAsset(ProjectAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'title' => $asset->title,
            'category' => $asset->category,
            'is_image' => $asset->isImage(),
            'formatted_size' => $asset->formattedSize(),
            'uploader' => $asset->uploader?->name ?? 'Anggota',
            'download_url' => route('projects.assets.download', $asset),
            'preview_url' => route('projects.assets.download', ['asset' => $asset, 'inline' => 1]),
            'delete_url' => route('projects.assets.destroy', $asset),
        ];
    }
}
