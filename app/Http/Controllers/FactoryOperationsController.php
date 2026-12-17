<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftHandover;
use App\Models\FactoryShiftLog;
use App\Models\FactoryShiftPlan;
use App\Models\OfficeLocation;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\ActivityNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FactoryOperationsController extends Controller
{
    private function canManageFactory(User $user): bool
    {
        return $user->roleSlug() === 'owner' || $user->hasPermission('factory.instructions');
    }

    private function assertAreaScope(User $user, int $departmentId, ?int $locationId = null): void
    {
        if ($user->roleSlug() === 'owner') {
            return;
        }
        abort_if($user->department_id !== null && $user->department_id !== $departmentId, 403, 'Akses dibatasi pada area/line pabrik Anda.');
        if ($user->office_location_id && $locationId && $user->office_location_id !== $locationId) {
            abort(403, 'Akses dibatasi pada lokasi pabrik Anda.');
        }
    }

    public function instructions(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'workShift', 'officeLocation']);
        $tenant = $user->tenant;

        $plansQuery = FactoryShiftPlan::query()
            ->with(['department', 'shift', 'supervisor', 'location', 'logs.operator'])
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('plan_date')
            ->latest();

        if ($user->roleSlug() !== 'owner' && $user->department_id) {
            $plansQuery->where('department_id', $user->department_id);
        }
        if ($user->roleSlug() !== 'owner' && $user->office_location_id) {
            $plansQuery->where(fn ($q) => $q->whereNull('office_location_id')->orWhere('office_location_id', $user->office_location_id));
        }

        $operators = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->when($user->roleSlug() !== 'owner' && $user->department_id, fn ($q) => $q->where('department_id', $user->department_id))
            ->orderBy('name')
            ->get();

        return view('portals.factory.instructions', [
            'user' => $user,
            'plans' => $plansQuery->get(),
            'shifts' => WorkShift::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('start_time')->get(),
            'locations' => OfficeLocation::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('name')->get(),
            'operators' => $operators,
            'canCreatePlan' => $this->canManageFactory($user),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManageFactory($user), 403, 'Hanya Mandor Pabrik atau Owner yang dapat membuat Rencana Shift.');
        $tenant = $user->tenant;

        $validated = $request->validate([
            'plan_date' => ['required', 'date'],
            'work_shift_id' => ['required', 'integer', Rule::exists('work_shifts', 'id')->where('tenant_id', $tenant->id)],
            'office_location_id' => ['nullable', 'integer', Rule::exists('office_locations', 'id')->where('tenant_id', $tenant->id)],
            'line_area' => ['required', 'string', 'max:120'],
            'assigned_operator_ids' => ['nullable', 'array'],
            'assigned_operator_ids.*' => ['integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'sop_title' => ['required', 'string', 'max:180'],
            'work_instructions' => ['required', 'string', 'max:3000'],
            'material_machine_notes' => ['nullable', 'string', 'max:1500'],
            'safety_notes' => ['nullable', 'string', 'max:1500'],
            'target_output' => ['required', 'integer', 'min:1'],
            'output_unit' => ['required', 'string', 'max:40'],
        ]);

        $deptId = $user->department_id
            ?? Department::where('tenant_id', $tenant->id)->where('workspace_mode', 'field')->value('id')
            ?? Department::where('tenant_id', $tenant->id)->value('id');

        $operatorIds = array_values(array_unique(array_map('intval', $validated['assigned_operator_ids'] ?? [])));

        $plan = FactoryShiftPlan::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $deptId,
            'office_location_id' => $validated['office_location_id'] ?? $user->office_location_id,
            'work_shift_id' => $validated['work_shift_id'],
            'supervisor_id' => $user->id,
            'plan_date' => $validated['plan_date'],
            'line_area' => $validated['line_area'],
            'assigned_operator_ids' => $operatorIds,
            'sop_title' => $validated['sop_title'],
            'work_instructions' => $validated['work_instructions'],
            'material_machine_notes' => $validated['material_machine_notes'] ?? null,
            'safety_notes' => $validated['safety_notes'] ?? null,
            'target_output' => $validated['target_output'],
            'output_unit' => $validated['output_unit'],
            'status' => 'Aktif',
        ]);

        ActivityNotificationService::audit($user, 'factory.plan_created', $plan->line_area, "Rencana Shift {$plan->plan_date->format('d M Y')} — Target {$plan->target_output} {$plan->output_unit}", 'FactoryShiftPlan', $plan->id);

        foreach (User::whereIn('id', $operatorIds)->get() as $op) {
            if ($op->id !== $user->id) {
                ActivityNotificationService::notify($op, "Rencana Shift Baru: {$plan->line_area}", "Target: {$plan->target_output} {$plan->output_unit} • SOP: {$plan->sop_title}", 'factory', route('factory.instructions'));
            }
        }

        return back()->with('success', "Rencana Shift untuk {$plan->line_area} berhasil diterbitkan.");
    }

    public function updatePlanStatus(Request $request, FactoryShiftPlan $plan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManageFactory($user) && $plan->tenant_id === $user->tenant_id, 403);
        $this->assertAreaScope($user, $plan->department_id, $plan->office_location_id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Aktif', 'Berjalan', 'Selesai', 'Tertunda'])],
        ]);

        $plan->update(['status' => $validated['status']]);
        ActivityNotificationService::audit($user, 'factory.plan_status_updated', $plan->line_area, "Status shift diubah ke {$validated['status']}", 'FactoryShiftPlan', $plan->id);

        return back()->with('success', "Status shift {$plan->line_area} diperbarui menjadi {$validated['status']}.");
    }

    public function monitoring(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'officeLocation']);
        $tenant = $user->tenant;
        [$plans, $filters] = $this->filteredMonitoringPlans($request, $user);

        $totalTarget = (int) $plans->sum('target_output');
        $totalActual = (int) $plans->sum(fn (FactoryShiftPlan $p) => (int) $p->logs->sum('actual_output'));
        $totalReject = (int) $plans->sum(fn (FactoryShiftPlan $p) => (int) $p->logs->sum('reject_output'));
        $totalDowntime = (int) $plans->sum(fn (FactoryShiftPlan $p) => (int) $p->logs->sum('downtime_minutes'));
        $achievementPct = $totalTarget > 0 ? round(($totalActual / $totalTarget) * 100, 1) : 0.0;
        $goodOutput = max(0, $totalActual - $totalReject);
        $yieldPct = $totalActual > 0 ? round(($goodOutput / $totalActual) * 100, 1) : 100.0;

        $lines = FactoryShiftPlan::query()
            ->where('tenant_id', $tenant->id)
            ->when($user->roleSlug() !== 'owner' && $user->department_id, fn ($q) => $q->where('department_id', $user->department_id))
            ->distinct()
            ->orderBy('line_area')
            ->pluck('line_area');

        return view('portals.factory.monitoring', [
            'user' => $user,
            'plans' => $plans,
            'filters' => $filters,
            'shifts' => WorkShift::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('start_time')->get(),
            'locations' => OfficeLocation::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('name')->get(),
            'lines' => $lines,
            'summary' => [
                'total_target' => $totalTarget,
                'total_actual' => $totalActual,
                'total_reject' => $totalReject,
                'total_downtime' => $totalDowntime,
                'achievement_pct' => $achievementPct,
                'yield_pct' => $yieldPct,
            ],
            'canManage' => $this->canManageFactory($user),
        ]);
    }

    public function exportMonitoringCsv(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canManageFactory($user), 403, 'Ekspor rekap produksi hanya untuk Mandor Pabrik & Owner.');

        [$plans, $filters] = $this->filteredMonitoringPlans($request, $user);

        $lines = ['Tanggal,Shift,Lokasi/Area,Line,Status,Target,Actual,Reject/Defect,Pencapaian (%),Downtime (Menit),Alasan Downtime'];
        foreach ($plans as $plan) {
            $actual = (int) $plan->logs->sum('actual_output');
            $reject = (int) $plan->logs->sum('reject_output');
            $downtime = (int) $plan->logs->sum('downtime_minutes');
            $reasons = $plan->logs->pluck('downtime_reason')->filter()->unique()->implode('; ');
            $pct = $plan->target_output > 0 ? round(($actual / $plan->target_output) * 100, 1) : 0;

            $lines[] = implode(',', [
                $plan->plan_date?->toDateString() ?? '-',
                '"'.str_replace('"', '""', $plan->shift?->name ?? '-').'"',
                '"'.str_replace('"', '""', $plan->location?->name ?? ($plan->department?->name ?? '-')).'"',
                '"'.str_replace('"', '""', $plan->line_area).'"',
                $plan->status,
                $plan->target_output,
                $actual,
                $reject,
                $pct,
                $downtime,
                '"'.str_replace('"', '""', $reasons ?: '-').'"',
            ]);
        }

        ActivityNotificationService::audit(
            $user,
            'factory.monitoring_exported',
            'Rekap Produksi Pabrik CSV',
            'Baris: '.$plans->count().' | Periode: '.($filters['from_date'] ?: 'Semua').' s/d '.($filters['to_date'] ?: 'Semua'),
            'FactoryShiftPlan',
            null
        );

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-produksi-pabrik.csv"',
        ]);
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, FactoryShiftPlan>, 1: array<string, mixed>}
     */
    private function filteredMonitoringPlans(Request $request, User $user): array
    {
        $filters = [
            'shift_id' => $request->query('shift_id'),
            'location_id' => $request->query('location_id'),
            'line_area' => $request->query('line_area'),
            'from_date' => $request->query('from_date'),
            'to_date' => $request->query('to_date'),
        ];

        $query = FactoryShiftPlan::query()
            ->with(['department', 'shift', 'location', 'supervisor', 'logs.operator'])
            ->where('tenant_id', $user->tenant_id)
            ->orderByDesc('plan_date')
            ->latest();

        if ($user->roleSlug() !== 'owner' && $user->department_id) {
            $query->where('department_id', $user->department_id);
        }
        if ($user->roleSlug() !== 'owner' && $user->office_location_id) {
            $query->where(fn ($q) => $q->whereNull('office_location_id')->orWhere('office_location_id', $user->office_location_id));
        }

        if (! empty($filters['shift_id'])) {
            $query->where('work_shift_id', (int) $filters['shift_id']);
        }
        if (! empty($filters['location_id'])) {
            $query->where('office_location_id', (int) $filters['location_id']);
        }
        if (! empty($filters['line_area'])) {
            $query->where('line_area', $filters['line_area']);
        }
        if (! empty($filters['from_date'])) {
            $query->whereDate('plan_date', '>=', $filters['from_date']);
        }
        if (! empty($filters['to_date'])) {
            $query->whereDate('plan_date', '<=', $filters['to_date']);
        }

        return [$query->get(), $filters];
    }

    public function checklist(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'workShift']);
        $tenant = $user->tenant;

        $plansQuery = FactoryShiftPlan::query()
            ->with(['shift', 'supervisor'])
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('plan_date')
            ->latest();

        if ($user->roleSlug() !== 'owner' && $user->department_id) {
            $plansQuery->where('department_id', $user->department_id);
        }
        $plans = $plansQuery->take(10)->get();

        $logsQuery = FactoryShiftLog::query()
            ->with(['plan.shift', 'operator', 'reviewer'])
            ->where('tenant_id', $tenant->id)
            ->latest();

        if ($user->roleSlug() !== 'owner' && $user->department_id) {
            $logsQuery->whereHas('plan', fn ($q) => $q->where('department_id', $user->department_id));
        }

        return view('portals.factory.checklist', [
            'user' => $user,
            'plans' => $plans,
            'logs' => $logsQuery->take(20)->get(),
            'canReview' => $this->canManageFactory($user),
        ]);
    }

    public function storeLog(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'factory_shift_plan_id' => ['required', 'integer', Rule::exists('factory_shift_plans', 'id')->where('tenant_id', $tenant->id)],
            'actual_output' => ['required', 'integer', 'min:0'],
            'reject_output' => ['nullable', 'integer', 'min:0'],
            'quality_status' => ['nullable', Rule::in(['Lulus QC', 'Perlu Pengecekan', 'Reject'])],
            'downtime_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'downtime_reason' => ['nullable', 'string', 'max:255'],
            'operator_notes' => ['nullable', 'string', 'max:1000'],
            'checks' => ['nullable', 'array'],
            'checks.*' => ['string', 'max:120'],
            'issue_category' => ['nullable', Rule::in(['Mesin', 'Material', 'Kualitas', 'K3', 'Lainnya'])],
            'issue_description' => ['nullable', 'string', 'max:1500'],
            'issue_photo' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ]);

        $plan = FactoryShiftPlan::findOrFail($validated['factory_shift_plan_id']);
        $this->assertAreaScope($user, $plan->department_id, $plan->office_location_id);

        $photoPath = null;
        $photoName = null;
        if ($request->hasFile('issue_photo')) {
            $file = $request->file('issue_photo');
            $photoPath = $file->store("factory-issues/{$tenant->id}", 'local');
            $photoName = $file->getClientOriginalName();
        }

        $hasIssue = ! empty(trim((string) ($validated['issue_description'] ?? '')));

        $standardChecks = [
            'Kalibrasi & kesiapan mesin sebelum jalan',
            'Pemeriksaan kualitas sampel produksi',
            'Penggunaan APD & kepatuhan K3 lengkap',
            'Kebersihan area kerja (5R) terjaga',
        ];
        $checkedSet = $validated['checks'] ?? [];
        $checklistItems = collect($standardChecks)->map(fn ($label) => [
            'label' => $label,
            'done' => in_array($label, $checkedSet, true),
        ])->all();

        $log = FactoryShiftLog::query()->create([
            'tenant_id' => $tenant->id,
            'factory_shift_plan_id' => $plan->id,
            'operator_id' => $user->id,
            'actual_output' => $validated['actual_output'],
            'reject_output' => $validated['reject_output'] ?? 0,
            'quality_status' => $validated['quality_status'] ?? 'Lulus QC',
            'downtime_minutes' => $validated['downtime_minutes'] ?? 0,
            'downtime_reason' => $validated['downtime_reason'] ?? null,
            'operator_notes' => $validated['operator_notes'] ?? null,
            'checklist_items' => $checklistItems,
            'issue_category' => $hasIssue ? ($validated['issue_category'] ?? 'Lainnya') : null,
            'issue_description' => $hasIssue ? trim($validated['issue_description']) : null,
            'issue_photo_path' => $photoPath,
            'issue_photo_name' => $photoName,
            'issue_status' => $hasIssue ? 'Terbuka' : 'Tidak Ada',
        ]);

        if ($hasIssue && $plan->supervisor_id && $plan->supervisor_id !== $user->id) {
            $sup = User::find($plan->supervisor_id);
            if ($sup) {
                ActivityNotificationService::notify(
                    $sup,
                    "Kendala Shift ({$plan->line_area}): {$log->issue_category}",
                    "{$user->name} melaporkan kendala: {$log->issue_description}",
                    'factory',
                    route('factory.checklist')
                );
            }
        }

        return back()->with('success', "Laporan produksi ({$log->actual_output} {$plan->output_unit}) & checklist berhasil dicatat.");
    }

    public function reviewLog(Request $request, FactoryShiftLog $log): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManageFactory($user), 403, 'Hanya Mandor Pabrik atau Owner yang dapat mereview laporan operator.');
        abort_if($log->tenant_id !== $user->tenant_id, 403);
        $this->assertAreaScope($user, $log->plan->department_id, $log->plan->office_location_id);

        $validated = $request->validate([
            'issue_status' => ['required', Rule::in(['Tidak Ada', 'Terbuka', 'Ditindaklanjuti', 'Eskalasi', 'Selesai'])],
            'supervisor_review_note' => ['required', 'string', 'max:255'],
        ]);

        $log->update([
            'issue_status' => $validated['issue_status'],
            'supervisor_review_note' => $validated['supervisor_review_note'],
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ]);

        ActivityNotificationService::audit($user, 'factory.log_reviewed', $log->plan->line_area, "Status: {$validated['issue_status']} — {$validated['supervisor_review_note']}", 'FactoryShiftLog', $log->id);

        if ($log->operator && $log->operator_id !== $user->id) {
            ActivityNotificationService::notify($log->operator, "Review Mandor: {$validated['issue_status']}", "{$user->name}: {$validated['supervisor_review_note']}", 'factory', route('factory.checklist'));
        }

        if ($validated['issue_status'] === 'Eskalasi') {
            ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'dashboard.executive', "Eskalasi Kendala Pabrik ({$log->plan->line_area})", "{$user->name} mengeskalasi kendala: {$validated['supervisor_review_note']}", 'factory', route('factory.checklist'), $user->id);
        }

        return back()->with('success', "Review Mandor tersimpan ({$validated['issue_status']}).");
    }

    public function downloadPhoto(Request $request, FactoryShiftLog $log): StreamedResponse
    {
        $user = $request->user();
        abort_if($log->tenant_id !== $user->tenant_id || ! $log->issue_photo_path, 403);
        $this->assertAreaScope($user, $log->plan->department_id, $log->plan->office_location_id);

        return Storage::disk('local')->download($log->issue_photo_path, $log->issue_photo_name ?: basename($log->issue_photo_path));
    }

    public function handover(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'workShift']);
        $tenant = $user->tenant;

        $handoversQuery = FactoryShiftHandover::query()
            ->with(['department', 'fromShift', 'toShift', 'creator', 'receiver'])
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('handover_date')
            ->latest();

        if ($user->roleSlug() !== 'owner' && $user->department_id) {
            $handoversQuery->where('department_id', $user->department_id);
        }

        $openIssues = FactoryShiftLog::query()
            ->with('plan')
            ->where('tenant_id', $tenant->id)
            ->whereIn('issue_status', ['Terbuka', 'Ditindaklanjuti', 'Eskalasi'])
            ->when($user->roleSlug() !== 'owner' && $user->department_id, fn ($q) => $q->whereHas('plan', fn ($pq) => $pq->where('department_id', $user->department_id)))
            ->latest()
            ->take(5)
            ->get();

        return view('portals.factory.handover', [
            'user' => $user,
            'handovers' => $handoversQuery->get(),
            'openIssues' => $openIssues,
            'shifts' => WorkShift::query()->where('tenant_id', $tenant->id)->where('is_active', true)->orderBy('start_time')->get(),
        ]);
    }

    public function storeHandover(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'handover_date' => ['required', 'date'],
            'from_shift_id' => ['required', 'integer', Rule::exists('work_shifts', 'id')->where('tenant_id', $tenant->id)],
            'to_shift_id' => ['required', 'integer', Rule::exists('work_shifts', 'id')->where('tenant_id', $tenant->id)],
            'completed_summary' => ['required', 'string', 'max:2000'],
            'pending_tasks' => ['nullable', 'string', 'max:2000'],
            'unresolved_issues' => ['nullable', 'string', 'max:2000'],
            'machine_condition' => ['nullable', 'string', 'max:1000'],
            'quality_issues' => ['nullable', 'string', 'max:1000'],
            'safety_issues' => ['nullable', 'string', 'max:1000'],
            'operator_notes' => ['nullable', 'string', 'max:1000'],
            'supervisor_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $deptId = $user->department_id
            ?? Department::where('tenant_id', $tenant->id)->where('workspace_mode', 'field')->value('id')
            ?? Department::where('tenant_id', $tenant->id)->value('id');

        $handover = FactoryShiftHandover::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $deptId,
            'office_location_id' => $user->office_location_id,
            'from_shift_id' => $validated['from_shift_id'],
            'to_shift_id' => $validated['to_shift_id'],
            'handover_date' => $validated['handover_date'],
            'created_by' => $user->id,
            'completed_summary' => $validated['completed_summary'],
            'pending_tasks' => $validated['pending_tasks'] ?? null,
            'unresolved_issues' => $validated['unresolved_issues'] ?? null,
            'machine_condition' => $validated['machine_condition'] ?? null,
            'quality_issues' => $validated['quality_issues'] ?? null,
            'safety_issues' => $validated['safety_issues'] ?? null,
            'operator_notes' => $validated['operator_notes'] ?? null,
            'supervisor_notes' => $validated['supervisor_notes'] ?? null,
            'status' => 'Dikirim',
        ]);

        ActivityNotificationService::audit($user, 'factory.handover_created', "Handover {$handover->handover_date->format('d M Y')}", $validated['completed_summary'], 'FactoryShiftHandover', $handover->id);

        return back()->with('success', 'Catatan Handover Shift berhasil dikirim untuk shift berikutnya.');
    }

    public function acknowledgeHandover(Request $request, FactoryShiftHandover $handover): RedirectResponse
    {
        $user = $request->user();
        abort_if($handover->tenant_id !== $user->tenant_id, 403);
        $this->assertAreaScope($user, $handover->department_id, $handover->office_location_id);

        $handover->update([
            'status' => 'Diterima Shift Berikutnya',
            'received_by' => $user->id,
            'received_at' => now(),
        ]);

        if ($handover->creator && $handover->created_by !== $user->id) {
            ActivityNotificationService::notify($handover->creator, 'Handover Shift Diterima', "{$user->name} mengonfirmasi penerimaan handover shift tanggal {$handover->handover_date->format('d M Y')}.", 'factory', route('factory.handover'));
        }

        return back()->with('success', 'Handover Shift berhasil dikonfirmasi diterima.');
    }

    public function safety(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department']);
        $incidents = FactorySafetyIncident::query()
            ->with(['department', 'reporter', 'pic', 'resolver'])
            ->where('tenant_id', $user->tenant_id)
            ->when($user->roleSlug() !== 'owner' && $user->department_id, fn ($q) => $q->where('department_id', $user->department_id))
            ->latest()
            ->get();

        $teamMembers = User::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->when($user->roleSlug() !== 'owner' && $user->department_id, fn ($q) => $q->where('department_id', $user->department_id))
            ->orderBy('name')
            ->get();

        return view('portals.factory.safety', [
            'user' => $user,
            'incidents' => $incidents,
            'teamMembers' => $teamMembers,
            'canManage' => $this->canManageFactory($user),
        ]);
    }

    public function storeSafety(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'incident_type' => ['required', Rule::in(['Kerusakan Mesin', 'Masalah Produksi', 'Near Miss', 'Kecelakaan Ringan', 'Bahaya K3', 'Kerusakan APD'])],
            'severity' => ['required', Rule::in(['Rendah', 'Sedang', 'Tinggi', 'Kritis'])],
            'location_detail' => ['required', 'string', 'max:140'],
            'description' => ['required', 'string', 'max:2000'],
            'immediate_action' => ['nullable', 'string', 'max:255'],
            'pic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
        ]);

        $deptId = $user->department_id
            ?? Department::where('tenant_id', $user->tenant_id)->where('workspace_mode', 'field')->value('id')
            ?? Department::where('tenant_id', $user->tenant_id)->value('id');

        $inc = FactorySafetyIncident::query()->create([
            ...$validated,
            'tenant_id' => $user->tenant_id,
            'department_id' => $deptId,
            'office_location_id' => $user->office_location_id,
            'reported_by' => $user->id,
            'pic_id' => $validated['pic_id'] ?? null,
            'status' => 'Dilaporkan',
        ]);

        ActivityNotificationService::audit($user, 'factory.safety_reported', $inc->incident_type, "{$inc->severity} @ {$inc->location_detail}", 'FactorySafetyIncident', $inc->id);
        ActivityNotificationService::notifyPermissionHolders($user->tenant_id, 'factory.instructions', "Laporan Masalah/K3 ({$inc->severity}): {$inc->incident_type}", "{$user->name} @ {$inc->location_detail}: {$inc->description}", 'factory', route('factory.safety'), $user->id);

        return back()->with('success', "Laporan {$inc->incident_type} berhasil dikirim.");
    }

    public function updateSafety(Request $request, FactorySafetyIncident $incident): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canManageFactory($user) && $incident->tenant_id === $user->tenant_id, 403);
        $this->assertAreaScope($user, $incident->department_id, $incident->office_location_id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Investigasi', 'Tindak Lanjut', 'Ditutup'])],
            'follow_up_note' => ['required', 'string', 'max:255'],
            'pic_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $user->tenant_id)],
        ]);

        $incident->update([
            'status' => $validated['status'],
            'follow_up_note' => $validated['follow_up_note'],
            'pic_id' => $validated['pic_id'] ?? $incident->pic_id,
            'resolved_by' => $validated['status'] === 'Ditutup' ? $user->id : $incident->resolved_by,
            'resolved_at' => $validated['status'] === 'Ditutup' ? now() : $incident->resolved_at,
        ]);

        if (! empty($validated['pic_id']) && (int) $validated['pic_id'] !== $user->id) {
            $pic = User::query()->find($validated['pic_id']);
            if ($pic) {
                ActivityNotificationService::notify($pic, "Ditunjuk PIC Tindak Lanjut: {$incident->incident_type}", "{$user->name}: {$validated['follow_up_note']}", 'factory', route('factory.safety'));
            }
        }

        if ($incident->reporter && $incident->reported_by !== $user->id) {
            ActivityNotificationService::notify($incident->reporter, "Update Laporan {$incident->incident_type}: {$validated['status']}", "{$user->name}: {$validated['follow_up_note']}", 'factory', route('factory.safety'));
        }

        ActivityNotificationService::audit($user, 'factory.safety_updated', $incident->incident_type, "Status: {$validated['status']} — {$validated['follow_up_note']}", 'FactorySafetyIncident', $incident->id);

        return back()->with('success', "Status laporan diperbarui menjadi {$validated['status']}.");
    }
}
