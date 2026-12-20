<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\ExportRequest;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftPlan;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkRequest;
use App\Support\AccessScope;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Centralized Authorized Data Export Service (Checkpoints 5.9–5.12 & 5.16).
 * Enforces tenant isolation, RBAC, AccessScope, module entitlement, field-level privacy,
 * CSV/XLSX formula-injection neutralization, private storage, expiration, and audit logging.
 */
class DataExportService
{
    public const MAX_EXPORT_ROWS = 5_000;

    public const EXPIRY_HOURS = 24;

    public static function maxExportRows(): int
    {
        return max(1, (int) config('aerohr.limits.max_export_rows', self::MAX_EXPORT_ROWS));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function domains(): array
    {
        return [
            'employees' => ['label' => 'Employee Directory', 'perms' => ['employees.view', 'employees.create_edit', 'employees.manage'], 'module' => 'employees'],
            'attendance' => ['label' => 'Attendance Records', 'perms' => ['attendance.view_all', 'attendance.view_team', 'employees.manage'], 'module' => 'attendance'],
            'leaves' => ['label' => 'Leave Requests', 'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'employees.manage'], 'module' => 'leave'],
            'overtimes' => ['label' => 'Overtime Requests', 'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'payroll.manage'], 'module' => 'overtime'],
            'recruitment' => ['label' => 'Recruitment Pipeline', 'perms' => ['recruitment.assist', 'recruitment.manage', 'employees.manage'], 'module' => 'recruitment'],
            'payroll' => ['label' => 'Payroll Historical Summary', 'perms' => ['payroll.view', 'payroll.manage', 'payroll.approve_final'], 'module' => 'payroll'],
            'tasks' => ['label' => 'Task Management', 'perms' => ['dashboard.hr', 'dashboard.finance', 'workspace.manage_division', 'workspace.view_all', 'employees.manage'], 'module' => 'tasks'],
            'projects' => ['label' => 'Project Management', 'perms' => ['workspace.manage_division', 'workspace.view_all', 'employees.manage'], 'module' => 'projects'],
            'work_requests' => ['label' => 'Cross-Division Work Requests', 'perms' => ['workspace.manage_division', 'workspace.view_all', 'employees.manage', 'dashboard.hr', 'dashboard.finance'], 'module' => 'work_requests'],
            'production' => ['label' => 'Factory Production & Shifts', 'perms' => ['factory.instructions', 'factory.checklist', 'dashboard.executive'], 'module' => 'factory_operations', 'advanced' => true],
            'issues' => ['label' => 'Factory Issues & Safety K3', 'perms' => ['factory.issues', 'factory.instructions', 'dashboard.executive'], 'module' => 'factory_operations', 'advanced' => true],
        ];
    }

    public static function assertAuthorized(User $user, string $domain): void
    {
        $meta = self::domains()[$domain] ?? null;
        if (! $meta) {
            throw new RuntimeException("Domain ekspor tidak dikenal: {$domain}");
        }
        if (! $user->is_active || ! $user->tenant_id || ! $user->tenant?->is_active) {
            throw new RuntimeException('Akun atau tenant tidak aktif.');
        }
        if ($user->roleSlug() !== 'owner' && ! $user->hasAnyPermission($meta['perms'])) {
            throw new RuntimeException('Anda tidak memiliki izin untuk mengekspor data ini.');
        }
        if (! EntitlementService::isModuleEnabled($user->tenant, (string) $meta['module'])) {
            throw new RuntimeException('Modul ekspor ini tidak aktif pada paket langganan perusahaan.');
        }
        if (($meta['advanced'] ?? false) && ! EntitlementService::isModuleEnabled($user->tenant, 'reports_advanced')) {
            throw new RuntimeException('Ekspor laporan lanjutan hanya tersedia pada paket Enterprise.');
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function generate(User $user, string $domain, string $format = 'csv', array $filters = []): ExportRequest
    {
        self::assertAuthorized($user, $domain);
        $fmt = strtolower($format) === 'xlsx' ? 'xlsx' : 'csv';
        $tenantId = (int) $user->tenant_id;

        [$headers, $rows, $numericIndexes] = self::collectDataset($user, $domain, $filters);

        $binary = $fmt === 'xlsx'
            ? SpreadsheetSecurityService::generateXlsx([ucfirst($domain) => ['headers' => $headers, 'rows' => $rows, 'numericIndexes' => $numericIndexes]])
            : SpreadsheetSecurityService::generateCsv($headers, $rows, $numericIndexes);

        $correlationId = Str::uuid()->toString();
        $filename = "aerohr_{$domain}_".now()->format('Ymd_His').".{$fmt}";
        $storagePath = "private/exports/tenant_{$tenantId}/".Str::uuid().".{$fmt}";
        Storage::disk('local')->put($storagePath, $binary);

        $export = ExportRequest::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'domain' => $domain,
            'format' => $fmt,
            'status' => 'completed',
            'filters' => array_merge($filters, [
                '_actor_department_id' => $user->department_id,
                '_actor_location_id' => $user->office_location_id,
                '_actor_access_scope' => $user->access_scope,
                '_actor_role_slug' => $user->roleSlug(),
                '_actor_can_salary' => $user->hasPermission('employees.view_salary'),
                '_actor_can_bank' => $user->hasPermission('employees.view_bank'),
            ]),
            'selected_columns' => $headers,
            'row_count' => count($rows),
            'storage_path' => $storagePath,
            'original_filename' => $filename,
            'file_checksum' => hash('sha256', $binary),
            'file_size' => strlen($binary),
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
            'correlation_id' => $correlationId,
        ]);

        ActivityNotificationService::audit(
            $user,
            'export.generated',
            "{$domain} ({$fmt})",
            "Ekspor {$domain} sebanyak ".count($rows).' baris',
            'ExportRequest',
            $export->id
        );

        return $export;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: list<string>, 1: list<list<mixed>>, 2: list<int>}
     */
    private static function collectDataset(User $user, string $domain, array $filters): array
    {
        $tenantId = (int) $user->tenant_id;
        $dateFrom = ! empty($filters['date_from']) ? (string) $filters['date_from'] : null;
        $dateTo = ! empty($filters['date_to']) ? (string) $filters['date_to'] : null;
        $rows = [];
        $numericIndexes = [];

        if ($domain === 'employees') {
            $canSalary = $user->hasPermission('employees.view_salary');
            $canBank = $user->hasPermission('employees.view_bank');
            $headers = ['NIP', 'Nama', 'Email', 'Divisi', 'Jabatan', 'Kontrak', 'Status'];
            if ($canSalary) {
                $headers[] = 'Gaji Pokok';
                $numericIndexes[] = count($headers) - 1;
            }
            if ($canBank) {
                $headers[] = 'Bank';
                $headers[] = 'No Rekening (Masked)';
            }
            $q = User::query()->with('department')->orderBy('name')->limit(self::maxExportRows());
            AccessScope::scopeUsersQuery($q, $user);
            if (! empty($filters['department_id'])) {
                $q->where('department_id', (int) $filters['department_id']);
            }
            foreach ($q->get() as $e) {
                $r = [$e->employee_code ?? '-', $e->name, $e->email, $e->department?->name ?? '-', $e->position_title ?? '-', $e->contract_type ?? 'PKWTT', $e->is_active ? 'Aktif' : 'Nonaktif'];
                if ($canSalary) {
                    $r[] = (int) ($e->base_salary ?? 0);
                }
                if ($canBank) {
                    $acct = (string) ($e->bank_account ?? '');
                    $masked = strlen($acct) > 4 ? str_repeat('*', strlen($acct) - 4).substr($acct, -4) : ($acct ?: '-');
                    $r[] = $e->bank_name ?? '-';
                    $r[] = $masked;
                }
                $rows[] = $r;
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'payroll') {
            $headers = ['Periode', 'Frekuensi', 'Total Gross', 'Total Potongan', 'Total Net', 'Status', 'Dikunci Pada'];
            $numericIndexes = [2, 3, 4];
            $q = PayrollRun::query()->where('tenant_id', $tenantId)->latest('period')->limit(self::maxExportRows());
            foreach ($q->get() as $p) {
                $rows[] = [
                    $p->period ?? '-',
                    $p->pay_frequency ?? 'monthly',
                    (int) ($p->total_gross ?? 0),
                    (int) ($p->total_deductions ?? 0),
                    (int) ($p->total_net ?? 0),
                    $p->status,
                    $p->locked_at?->toDateTimeString() ?? '-',
                ];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'attendance') {
            $headers = ['Tanggal', 'NIP', 'Karyawan', 'Jam Masuk', 'Jam Pulang', 'Status', 'Sumber'];
            $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
            $q = AttendanceLog::query()->with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest('attendance_date')->limit(self::maxExportRows());
            if ($dateFrom) {
                $q->whereDate('attendance_date', '>=', $dateFrom);
            }
            if ($dateTo) {
                $q->whereDate('attendance_date', '<=', $dateTo);
            }
            foreach ($q->get() as $a) {
                $rows[] = [$a->attendance_date?->toDateString() ?? '-', $a->user?->employee_code ?? '-', $a->user?->name ?? '-', $a->clock_in_at?->format('H:i') ?? '-', $a->clock_out_at?->format('H:i') ?? '-', $a->status, $a->mood ?? 'app'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'leaves') {
            $headers = ['Karyawan', 'Jenis', 'Mulai', 'Selesai', 'Hari', 'Status'];
            $numericIndexes = [4];
            $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
            foreach (LeaveRequest::query()->with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest()->limit(self::maxExportRows())->get() as $l) {
                $rows[] = [$l->user?->name ?? '-', $l->leave_type ?? '-', $l->start_date?->toDateString() ?? '-', $l->end_date?->toDateString() ?? '-', (int) ($l->days_count ?? 1), $l->status];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'overtimes') {
            $headers = ['Karyawan', 'Tanggal', 'Durasi (Jam)', 'Status'];
            $numericIndexes = [2];
            $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
            foreach (OvertimeRequest::query()->with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest()->limit(self::maxExportRows())->get() as $o) {
                $rows[] = [$o->user?->name ?? '-', $o->overtime_date?->toDateString() ?? '-', (float) ($o->duration_hours ?? 0), $o->status];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'recruitment') {
            $headers = ['Lowongan', 'Nama Kandidat', 'Email', 'Tahap', 'Tanggal Lamar'];
            foreach (JobApplication::query()->with('vacancy')->where('tenant_id', $tenantId)->latest()->limit(self::maxExportRows())->get() as $a) {
                $rows[] = [$a->vacancy?->title ?? '-', $a->applicant_name, $a->applicant_email, $a->stage ?? 'applied', $a->created_at?->toDateString() ?? '-'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'tasks') {
            $headers = ['Judul Tugas', 'Prioritas', 'Status', 'Deadline'];
            foreach (ProjectTask::query()->where('tenant_id', $tenantId)->latest()->limit(self::maxExportRows())->get() as $t) {
                $rows[] = [$t->title, $t->priority ?? 'normal', $t->status, $t->due_date?->toDateString() ?? '-'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'projects') {
            $headers = ['Nama Proyek', 'Status', 'Progres (%)', 'Target Selesai'];
            $numericIndexes = [2];
            foreach (Project::query()->where('tenant_id', $tenantId)->latest()->limit(self::maxExportRows())->get() as $p) {
                $rows[] = [$p->name, $p->status, (int) ($p->progress_percent ?? 0), $p->end_date?->toDateString() ?? '-'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'work_requests') {
            $headers = ['Referensi', 'Judul Permintaan', 'Status', 'Prioritas', 'Deadline'];
            foreach (WorkRequest::query()->where('tenant_id', $tenantId)->latest()->limit(self::maxExportRows())->get() as $w) {
                $rows[] = ['WR-'.$w->id, $w->title, $w->status, $w->priority ?? 'normal', $w->deadline?->toDateString() ?? '-'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        if ($domain === 'production') {
            $headers = ['Tanggal Shift', 'Area / Line', 'Target Output', 'Status'];
            $numericIndexes = [2];
            foreach (FactoryShiftPlan::query()->where('tenant_id', $tenantId)->latest('shift_date')->limit(self::maxExportRows())->get() as $s) {
                $rows[] = [$s->shift_date?->toDateString() ?? '-', $s->area_line ?? '-', (int) ($s->target_output ?? 0), $s->status ?? 'planned'];
            }

            return [$headers, $rows, $numericIndexes];
        }

        // issues (Factory Safety K3 — excludes raw medical/evidence paths)
        $headers = ['Tanggal', 'Kategori', 'Keparahan', 'Status', 'Ringkasan'];
        foreach (FactorySafetyIncident::query()->where('tenant_id', $tenantId)->latest()->limit(self::maxExportRows())->get() as $i) {
            $rows[] = [$i->created_at?->toDateString() ?? '-', $i->category ?? 'safety', $i->severity ?? 'medium', $i->status ?? 'open', $i->title ?? '-'];
        }

        return [$headers, $rows, $numericIndexes];
    }
}
