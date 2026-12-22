<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftPlan;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Centralized Enterprise Report Registry & Shared Authorized Data Provider (Checkpoints 7I.02, 7I.09, 7I.10).
 * Single source of truth for Print Preview, PDF, CSV, and XLSX exports — enforces tenant isolation,
 * RBAC, AccessScope, module entitlement, field-level salary/bank privacy, and server-side filter validation.
 */
class EnterpriseReportRegistry
{
    public const DEFAULT_MAX_PDF_ROWS = 250;

    public const PLATFORM_CEILING_PDF_ROWS = 250;

    public const DEFAULT_MAX_CSV_ROWS = 5000;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'employees' => [
                'key' => 'employees',
                'label' => 'Employee Report',
                'desc' => 'Direktori karyawan aktif, divisi, jabatan, kontrak & status kerja (proteksi privasi gaji/rekening).',
                'category' => 'HR & People',
                'icon' => 'users',
                'accent' => '#0066FF',
                'perms' => ['employees.view', 'employees.create_edit', 'employees.manage'],
                'module' => 'employees',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['department_id', 'status', 'search'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'attendance' => [
                'key' => 'attendance',
                'label' => 'Attendance Report',
                'desc' => 'Rekap kehadiran kanonis, jam masuk/pulang, metode absensi & status verifikasi.',
                'category' => 'Attendance & Time',
                'icon' => 'clock',
                'accent' => '#0EA5E9',
                'perms' => ['attendance.view_all', 'attendance.view_team', 'employees.manage'],
                'module' => 'attendance',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['date_from', 'date_to', 'department_id', 'status'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'leaves' => [
                'key' => 'leaves',
                'label' => 'Leave Report',
                'desc' => 'Rekap pengajuan cuti karyawan, jenis cuti, durasi hari & status persetujuan.',
                'category' => 'Attendance & Time',
                'icon' => 'calendar',
                'accent' => '#8B5CF6',
                'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'employees.manage'],
                'module' => 'leave',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['date_from', 'date_to', 'status'],
                'classification' => 'internal',
                'default_orientation' => 'portrait',
                'max_pdf_rows' => 500,
            ],
            'overtimes' => [
                'key' => 'overtimes',
                'label' => 'Overtime Report',
                'desc' => 'Rekap jam lembur karyawan, tanggal, alasan & status persetujuan.',
                'category' => 'Attendance & Time',
                'icon' => 'timer',
                'accent' => '#F59E0B',
                'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'payroll.manage'],
                'module' => 'overtime',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['date_from', 'date_to', 'status'],
                'classification' => 'internal',
                'default_orientation' => 'portrait',
                'max_pdf_rows' => 500,
            ],
            'recruitment' => [
                'key' => 'recruitment',
                'label' => 'Recruitment Report',
                'desc' => 'Pipeline kandidat, lowongan, AI score, tahap seleksi & status onboarding.',
                'category' => 'Recruitment',
                'icon' => 'briefcase',
                'accent' => '#EC4899',
                'perms' => ['recruitment.assist', 'recruitment.manage', 'employees.manage'],
                'module' => 'recruitment',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['status'],
                'classification' => 'confidential',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'payroll' => [
                'key' => 'payroll',
                'label' => 'Payroll Summary Report',
                'desc' => 'Rekap periode penggajian, total gross, potongan, net & status penguncian.',
                'category' => 'Finance & Payroll',
                'icon' => 'wallet',
                'accent' => '#10B981',
                'perms' => ['payroll.view', 'payroll.manage', 'payroll.approve_final'],
                'module' => 'payroll',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['period', 'status'],
                'classification' => 'confidential',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'tasks' => [
                'key' => 'tasks',
                'label' => 'Task Management Report',
                'desc' => 'Rekap tugas operasional harian, PIC, prioritas, deadline & status eskalasi.',
                'category' => 'Operations & Work',
                'icon' => 'check-square',
                'accent' => '#6366F1',
                'perms' => ['dashboard.hr', 'dashboard.finance', 'workspace.manage_division', 'workspace.view_all', 'employees.manage'],
                'module' => 'tasks',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['status'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'projects' => [
                'key' => 'projects',
                'label' => 'Project Portfolio Report',
                'desc' => 'Ringkasan workspace proyek lintas divisi, PM, jumlah anggota & persentase progres.',
                'category' => 'Operations & Work',
                'icon' => 'folder',
                'accent' => '#14B8A6',
                'perms' => ['workspace.manage_division', 'workspace.view_all', 'employees.manage'],
                'module' => 'projects',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['status'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'production' => [
                'key' => 'production',
                'label' => 'Production Report',
                'desc' => 'Rekap produksi pabrik: rencana shift, target vs actual, reject & downtime.',
                'category' => 'Manufacturing & K3',
                'icon' => 'factory',
                'accent' => '#F97316',
                'perms' => ['factory.instructions', 'factory.checklist', 'dashboard.executive'],
                'module' => 'factory_operations',
                'advanced' => true,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['date_from', 'date_to', 'status'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'issues' => [
                'key' => 'issues',
                'label' => 'Issue & K3 Safety Report',
                'desc' => 'Rekap laporan kerusakan mesin, insiden K3, Near Miss, severity & tindak lanjut.',
                'category' => 'Manufacturing & K3',
                'icon' => 'shield-alert',
                'accent' => '#EF4444',
                'perms' => ['factory.issues', 'factory.instructions', 'dashboard.executive'],
                'module' => 'factory_operations',
                'advanced' => true,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['date_from', 'date_to', 'status'],
                'classification' => 'internal',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
            'performance' => [
                'key' => 'performance',
                'label' => 'Performance Review Report',
                'desc' => 'Rekap penilaian KPI/OKR karyawan, periode evaluasi, skor akhir & catatan reviewer.',
                'category' => 'HR & People',
                'icon' => 'award',
                'accent' => '#A855F7',
                'perms' => ['employees.manage', 'dashboard.hr', 'dashboard.executive'],
                'module' => 'performance',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'xlsx', 'csv'],
                'filters' => ['period'],
                'classification' => 'confidential',
                'default_orientation' => 'portrait',
                'max_pdf_rows' => 500,
            ],
            'executive' => [
                'key' => 'executive',
                'label' => 'Executive Summary Report',
                'desc' => 'Ringkasan metrik lintas modul aktual (headcount, kehadiran, cuti, proyek & payroll).',
                'category' => 'Executive & Governance',
                'icon' => 'bar-chart',
                'accent' => '#0B132B',
                'perms' => ['dashboard.executive', 'settings.manage'],
                'module' => 'reports_basic',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'csv'],
                'filters' => ['date_from', 'date_to'],
                'classification' => 'confidential',
                'default_orientation' => 'portrait',
                'max_pdf_rows' => 100,
            ],
            'audit' => [
                'key' => 'audit',
                'label' => 'Security Audit Trail Report',
                'desc' => 'Jejak audit aktivitas sensitif perusahaan (append-only, data sensitif teredaksi).',
                'category' => 'Executive & Governance',
                'icon' => 'file-check',
                'accent' => '#475569',
                'perms' => ['settings.manage', 'roles.manage', 'payroll.approve_final'],
                'module' => 'reports_basic',
                'advanced' => false,
                'formats' => ['preview', 'pdf', 'csv'],
                'filters' => ['date_from', 'date_to', 'search'],
                'classification' => 'restricted',
                'default_orientation' => 'landscape',
                'max_pdf_rows' => 500,
            ],
        ];
    }

    public static function maxPdfRows(string $reportKey): int
    {
        $def = self::definitions()[$reportKey] ?? null;
        $configCap = (int) config('aerohr.limits.max_pdf_rows', self::DEFAULT_MAX_PDF_ROWS);
        $reportDefault = (int) ($def['max_pdf_rows'] ?? self::DEFAULT_MAX_PDF_ROWS);

        return max(10, min(self::PLATFORM_CEILING_PDF_ROWS, $configCap, $reportDefault));
    }

    public static function assertAuthorized(User $user, string $reportKey): array
    {
        $meta = self::definitions()[$reportKey] ?? null;
        if (! $meta) {
            throw new RuntimeException("Laporan tidak dikenal: {$reportKey}", 404);
        }
        if (! $user->is_active || ! $user->tenant_id || ! $user->tenant?->is_active) {
            throw new RuntimeException('Akun atau tenant tidak aktif.', 403);
        }
        if ($user->roleSlug() !== 'owner' && ! $user->hasAnyPermission($meta['perms'])) {
            throw new RuntimeException('Anda tidak memiliki izin untuk mengakses laporan ini.', 403);
        }
        if (! EntitlementService::isModuleEnabled($user->tenant, (string) $meta['module'])) {
            throw new RuntimeException('Modul laporan ini tidak aktif pada paket langganan perusahaan Anda.', 403);
        }
        if (($meta['advanced'] ?? false) && ! EntitlementService::isModuleEnabled($user->tenant, 'reports_advanced')) {
            throw new RuntimeException('Laporan lanjutan hanya tersedia pada paket yang mendukung Advanced Reporting.', 403);
        }

        return $meta;
    }

    /**
     * List all reports visible to the given user with live authorized row counts.
     *
     * @return list<array<string, mixed>>
     */
    public static function availableForUser(User $user): array
    {
        $tenant = $user->tenant;
        if (! $tenant || ! $tenant->is_active) {
            return [];
        }
        $tenantId = (int) $user->tenant_id;
        $out = [];

        foreach (self::definitions() as $key => $meta) {
            if ($user->roleSlug() !== 'owner' && ! $user->hasAnyPermission($meta['perms'])) {
                continue;
            }
            if (! EntitlementService::isModuleEnabled($tenant, (string) $meta['module'])) {
                continue;
            }
            if (($meta['advanced'] ?? false) && ! EntitlementService::isModuleEnabled($tenant, 'reports_advanced')) {
                continue;
            }

            $count = match ($key) {
                'employees' => AccessScope::scopeUsersQuery(User::query()->where('tenant_id', $tenantId)->where('account_type', 'company'), $user)->count(),
                'attendance' => AttendanceLog::where('tenant_id', $tenantId)->count(),
                'leaves' => LeaveRequest::where('tenant_id', $tenantId)->count(),
                'overtimes' => OvertimeRequest::where('tenant_id', $tenantId)->count(),
                'recruitment' => JobApplication::where('tenant_id', $tenantId)->count(),
                'payroll' => PayrollRun::where('tenant_id', $tenantId)->count(),
                'tasks' => ProjectTask::where('tenant_id', $tenantId)->count(),
                'projects' => Project::where('tenant_id', $tenantId)->count(),
                'production' => FactoryShiftPlan::where('tenant_id', $tenantId)->count(),
                'issues' => FactorySafetyIncident::where('tenant_id', $tenantId)->count(),
                'performance' => PerformanceReview::where('tenant_id', $tenantId)->count(),
                'executive' => 6,
                'audit' => AuditLog::where('tenant_id', $tenantId)->count(),
                default => 0,
            };

            $out[] = [...$meta, 'count' => $count];
        }

        return $out;
    }

    /**
     * Validate and sanitize filter input (never trusts tenant_id from request).
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array<string, mixed>
     */
    public static function sanitizeFilters(array $rawFilters): array
    {
        $clean = [];
        if (! empty($rawFilters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $rawFilters['date_from'])) {
            $clean['date_from'] = (string) $rawFilters['date_from'];
        }
        if (! empty($rawFilters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $rawFilters['date_to'])) {
            $clean['date_to'] = (string) $rawFilters['date_to'];
        }
        if (! empty($clean['date_from']) && ! empty($clean['date_to']) && $clean['date_from'] > $clean['date_to']) {
            throw new RuntimeException('Rentang tanggal tidak valid: tanggal mulai lebih besar dari tanggal selesai.', 422);
        }
        if (! empty($rawFilters['department_id']) && is_numeric($rawFilters['department_id'])) {
            $clean['department_id'] = (int) $rawFilters['department_id'];
        }
        if (! empty($rawFilters['status']) && is_string($rawFilters['status'])) {
            $clean['status'] = mb_substr(trim(strip_tags($rawFilters['status'])), 0, 40);
        }
        if (! empty($rawFilters['period']) && is_string($rawFilters['period'])) {
            $clean['period'] = mb_substr(trim(strip_tags($rawFilters['period'])), 0, 32);
        }
        if (! empty($rawFilters['search']) && is_string($rawFilters['search'])) {
            $clean['search'] = mb_substr(trim(strip_tags($rawFilters['search'])), 0, 80);
        }

        return $clean;
    }

    /**
     * Shared authorized dataset builder used by Preview, PDF, CSV, and XLSX.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{
     *     meta: array<string, mixed>,
     *     headers: list<string>,
     *     rows: list<list<string>>,
     *     numeric_indexes: list<int>,
     *     summary_metrics: list<array{label: string, value: string}>,
     *     applied_filters: array<string, mixed>,
     *     total_matched: int,
     *     row_count: int
     * }
     */
    public static function fetchDataset(User $user, string $reportKey, array $rawFilters = [], bool $forPdf = false): array
    {
        $meta = self::assertAuthorized($user, $reportKey);
        $filters = self::sanitizeFilters($rawFilters);
        $tenantId = (int) $user->tenant_id;
        $limit = $forPdf ? self::maxPdfRows($reportKey) : self::DEFAULT_MAX_CSV_ROWS;

        $headers = [];
        $rows = [];
        $numericIndexes = [];
        $summaryMetrics = [];
        $totalMatched = 0;

        switch ($reportKey) {
            case 'employees':
                $canSalary = $user->hasPermission('employees.view_salary');
                $canBank = $user->hasPermission('employees.view_bank');
                $headers = ['ID Karyawan', 'Nama', 'Email', 'Divisi', 'Jabatan', 'Kontrak', 'Status'];
                if ($canSalary) {
                    $headers[] = 'Gaji Pokok';
                    $numericIndexes[] = count($headers) - 1;
                }
                if ($canBank) {
                    $headers[] = 'Bank';
                    $headers[] = 'No Rekening';
                }

                $q = User::query()->with('department')->where('tenant_id', $tenantId)->where('account_type', 'company')->orderBy('name');
                AccessScope::scopeUsersQuery($q, $user);
                if (! empty($filters['department_id'])) {
                    $q->where('department_id', $filters['department_id']);
                }
                if (isset($filters['status']) && $filters['status'] !== '') {
                    $q->where('is_active', in_array(strtolower($filters['status']), ['aktif', 'active', '1'], true));
                }
                if (! empty($filters['search'])) {
                    $term = $filters['search'];
                    $q->where(fn ($sub) => $sub->where('name', 'like', "%{$term}%")->orWhere('employee_code', 'like', "%{$term}%"));
                }

                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris ({$totalMatched}) melebihi batas maksimum PDF ({$limit} baris). Persempit filter atau gunakan ekspor XLSX/CSV.", 422);
                }
                $items = $q->take($limit)->get();
                $activeCount = 0;
                foreach ($items as $e) {
                    if ($e->is_active) {
                        $activeCount++;
                    }
                    $r = [$e->employee_code ?? '-', $e->name, $e->email, $e->department?->name ?? '-', $e->position_title ?? '-', $e->contract_type ?? 'PKWTT', $e->is_active ? 'Aktif' : 'Nonaktif'];
                    if ($canSalary) {
                        $r[] = number_format((float) ($e->base_salary ?? 0), 0, ',', '.');
                    }
                    if ($canBank) {
                        $r[] = $e->bank_name ?? '-';
                        $r[] = $e->bank_account ?? '-';
                    }
                    $rows[] = $r;
                }
                $summaryMetrics = [
                    ['label' => 'Total Karyawan', 'value' => (string) count($rows)],
                    ['label' => 'Aktif', 'value' => (string) $activeCount],
                    ['label' => 'Nonaktif', 'value' => (string) (count($rows) - $activeCount)],
                ];
                break;

            case 'attendance':
                $headers = ['Tanggal', 'Karyawan', 'Divisi', 'Jam Masuk', 'Jam Pulang', 'Metode', 'Status'];
                $scopedIds = AccessScope::scopeUsersQuery(User::query()->where('tenant_id', $tenantId), $user)->pluck('id');
                $q = AttendanceLog::with('user.department')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('user_id', $scopedIds)
                    ->orderByDesc('attendance_date');
                if (! empty($filters['date_from'])) {
                    $q->whereDate('attendance_date', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $q->whereDate('attendance_date', '<=', $filters['date_to']);
                }
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris kehadiran ({$totalMatched}) melebihi batas maksimum PDF ({$limit} baris). Persempit rentang tanggal atau gunakan ekspor XLSX/CSV.", 422);
                }
                $items = $q->take($limit)->get();
                $hadir = 0;
                $terlambat = 0;
                foreach ($items as $a) {
                    if ($a->status === 'Hadir') {
                        $hadir++;
                    }
                    if ($a->status === 'Terlambat') {
                        $terlambat++;
                    }
                    $rows[] = [
                        $a->attendance_date?->toDateString() ?? '-',
                        $a->user?->name ?? '-',
                        $a->user?->department?->name ?? '-',
                        $a->clock_in_at?->format('H:i') ?? '-',
                        $a->clock_out_at?->format('H:i') ?? '-',
                        $a->attendance_method ?? 'standard',
                        $a->status ?? '-',
                    ];
                }
                $summaryMetrics = [
                    ['label' => 'Total Log Kanonis', 'value' => (string) count($rows)],
                    ['label' => 'Hadir', 'value' => (string) $hadir],
                    ['label' => 'Terlambat', 'value' => (string) $terlambat],
                ];
                break;

            case 'leaves':
                $headers = ['Karyawan', 'Jenis Cuti', 'Mulai', 'Selesai', 'Hari', 'Status'];
                $numericIndexes = [4];
                $scopedIds = AccessScope::scopeUsersQuery(User::query()->where('tenant_id', $tenantId), $user)->pluck('id');
                $q = LeaveRequest::with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest();
                if (! empty($filters['date_from'])) {
                    $q->whereDate('start_date', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $q->whereDate('end_date', '<=', $filters['date_to']);
                }
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris cuti ({$totalMatched}) melebihi batas PDF ({$limit}). Gunakan filter lebih sempit atau XLSX/CSV.", 422);
                }
                $totalDays = 0;
                foreach ($q->take($limit)->get() as $l) {
                    $totalDays += (int) $l->days_count;
                    $rows[] = [$l->user?->name ?? '-', $l->type, $l->start_date?->toDateString() ?? '-', $l->end_date?->toDateString() ?? '-', (string) $l->days_count, $l->status];
                }
                $summaryMetrics = [
                    ['label' => 'Total Pengajuan', 'value' => (string) count($rows)],
                    ['label' => 'Total Hari Cuti', 'value' => (string) $totalDays],
                ];
                break;

            case 'overtimes':
                $headers = ['Karyawan', 'Tanggal', 'Jam', 'Alasan', 'Status'];
                $numericIndexes = [2];
                $scopedIds = AccessScope::scopeUsersQuery(User::query()->where('tenant_id', $tenantId), $user)->pluck('id');
                $q = OvertimeRequest::with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest();
                if (! empty($filters['date_from'])) {
                    $q->whereDate('overtime_date', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $q->whereDate('overtime_date', '<=', $filters['date_to']);
                }
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris lembur ({$totalMatched}) melebihi batas PDF ({$limit}).", 422);
                }
                $totalHours = 0.0;
                foreach ($q->take($limit)->get() as $o) {
                    $totalHours += (float) $o->hours;
                    $rows[] = [$o->user?->name ?? '-', $o->overtime_date?->toDateString() ?? '-', (string) $o->hours, $o->reason ?? '-', $o->status];
                }
                $summaryMetrics = [
                    ['label' => 'Total Pengajuan', 'value' => (string) count($rows)],
                    ['label' => 'Total Jam Lembur', 'value' => number_format($totalHours, 1)],
                ];
                break;

            case 'recruitment':
                $headers = ['Kandidat', 'Lowongan', 'AI Score', 'Stage', 'Hasil Interview', 'Onboarding'];
                $numericIndexes = [2];
                $q = JobApplication::with(['applicant', 'jobOpening'])->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['status'])) {
                    $q->where('stage', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris rekrutmen ({$totalMatched}) melebihi batas PDF ({$limit}).", 422);
                }
                foreach ($q->take($limit)->get() as $app) {
                    $rows[] = [$app->applicant?->name ?? '-', $app->jobOpening?->title ?? '-', (string) ($app->ai_score ?? 0), $app->stage, $app->interview_result ?? '-', $app->onboarding_docs_validated ? 'Tervalidasi' : 'Belum'];
                }
                $summaryMetrics = [
                    ['label' => 'Total Lamaran', 'value' => (string) count($rows)],
                ];
                break;

            case 'payroll':
                $headers = ['Periode', 'Status', 'Terkunci', 'Validasi HR', 'Total Gross (IDR)', 'Total Potongan (IDR)', 'Total Net (IDR)'];
                $numericIndexes = [4, 5, 6];
                $q = PayrollRun::where('tenant_id', $tenantId)->orderByDesc('period');
                if (! empty($filters['period'])) {
                    $q->where('period', 'like', '%'.$filters['period'].'%');
                }
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                $sumGross = 0.0;
                $sumDed = 0.0;
                $sumNet = 0.0;
                foreach ($q->take($limit)->get() as $pr) {
                    $sumGross += (float) $pr->total_gross;
                    $sumDed += (float) $pr->total_deductions;
                    $sumNet += (float) $pr->total_net;
                    $rows[] = [
                        $pr->period,
                        $pr->status,
                        $pr->is_locked ? 'Ya' : 'Tidak',
                        $pr->hr_validated_at ? 'Tervalidasi' : 'Belum',
                        number_format((float) $pr->total_gross, 0, ',', '.'),
                        number_format((float) $pr->total_deductions, 0, ',', '.'),
                        number_format((float) $pr->total_net, 0, ',', '.'),
                    ];
                }
                $summaryMetrics = [
                    ['label' => 'Periode Payroll', 'value' => (string) count($rows)],
                    ['label' => 'Akumulasi Gross', 'value' => 'Rp '.number_format($sumGross, 0, ',', '.')],
                    ['label' => 'Akumulasi Net', 'value' => 'Rp '.number_format($sumNet, 0, ',', '.')],
                ];
                break;

            case 'tasks':
                $headers = ['Judul Tugas', 'Jenis', 'PIC', 'Prioritas', 'Status', 'Deadline', 'Eskalasi'];
                $q = ProjectTask::with('assignee')->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                foreach ($q->take($limit)->get() as $t) {
                    $rows[] = [$t->title, $t->task_kind ?? 'task', $t->assignee?->name ?? '-', $t->priority ?? '-', $t->status ?? '-', $t->due_date?->toDateString() ?? '-', $t->escalated_at ? 'Ya' : 'Tidak'];
                }
                $summaryMetrics = [['label' => 'Total Tugas', 'value' => (string) count($rows)]];
                break;

            case 'projects':
                $headers = ['Kode', 'Nama Proyek', 'Project Manager', 'Status', 'Anggota', 'Tugas', 'Progres (%)'];
                $numericIndexes = [4, 5, 6];
                $q = Project::with(['projectManager', 'members', 'tasks'])->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                foreach ($q->take($limit)->get() as $p) {
                    $rows[] = [$p->code, $p->name, $p->projectManager?->name ?? '-', $p->status, (string) $p->members->count(), (string) $p->tasks->count(), (string) $p->progressPercent()];
                }
                $summaryMetrics = [['label' => 'Total Proyek', 'value' => (string) count($rows)]];
                break;

            case 'production':
                $headers = ['Tanggal', 'Line / Area', 'Shift', 'Target', 'Actual', 'Reject', 'Downtime (m)', 'Status'];
                $numericIndexes = [3, 4, 5, 6];
                $q = FactoryShiftPlan::with(['shift', 'logs'])->where('tenant_id', $tenantId)->latest('plan_date');
                if (! empty($filters['date_from'])) {
                    $q->whereDate('plan_date', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $q->whereDate('plan_date', '<=', $filters['date_to']);
                }
                $totalMatched = (clone $q)->count();
                foreach ($q->take($limit)->get() as $sp) {
                    $rows[] = [
                        $sp->plan_date?->toDateString() ?? '-',
                        $sp->line_area ?? '-',
                        $sp->shift?->name ?? '-',
                        (string) $sp->target_output,
                        (string) $sp->logs->sum('actual_output'),
                        (string) $sp->logs->sum('reject_output'),
                        (string) $sp->logs->sum('downtime_minutes'),
                        $sp->status,
                    ];
                }
                $summaryMetrics = [['label' => 'Total Rencana Shift', 'value' => (string) count($rows)]];
                break;

            case 'issues':
                $headers = ['Tanggal', 'Jenis Insiden', 'Severity', 'Lokasi', 'Pelapor', 'PIC', 'Status'];
                $q = FactorySafetyIncident::with(['reporter', 'pic'])->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['status'])) {
                    $q->where('status', $filters['status']);
                }
                $totalMatched = (clone $q)->count();
                foreach ($q->take($limit)->get() as $inc) {
                    $rows[] = [$inc->created_at?->toDateString() ?? '-', $inc->incident_type, $inc->severity, $inc->location_detail ?? '-', $inc->reporter?->name ?? '-', $inc->pic?->name ?? '-', $inc->status];
                }
                $summaryMetrics = [['label' => 'Total Laporan K3/Issue', 'value' => (string) count($rows)]];
                break;

            case 'performance':
                $headers = ['Karyawan', 'Periode', 'Skor KPI', 'Rating', 'Reviewer', 'Status'];
                $numericIndexes = [2];
                $q = PerformanceReview::with(['employee', 'reviewer'])->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['period'])) {
                    $q->where('period', 'like', '%'.$filters['period'].'%');
                }
                $totalMatched = (clone $q)->count();
                foreach ($q->take($limit)->get() as $rev) {
                    $rows[] = [
                        $rev->employee?->name ?? '-',
                        $rev->period ?? '-',
                        (string) ($rev->score ?? $rev->final_score ?? 0),
                        (string) ($rev->rating ?? '-'),
                        $rev->reviewer?->name ?? '-',
                        (string) ($rev->status ?? 'submitted'),
                    ];
                }
                $summaryMetrics = [['label' => 'Total Evaluasi', 'value' => (string) count($rows)]];
                break;

            case 'executive':
                $headers = ['Domain', 'Metrik Aktual', 'Nilai', 'Catatan'];
                $empActive = User::where('tenant_id', $tenantId)->where('account_type', 'company')->where('is_active', true)->count();
                $attCount = AttendanceLog::where('tenant_id', $tenantId)->count();
                $leavePending = LeaveRequest::where('tenant_id', $tenantId)->where('status', 'pending')->count();
                $projCount = Project::where('tenant_id', $tenantId)->count();
                $payrollRuns = PayrollRun::where('tenant_id', $tenantId)->count();
                $payrollNet = (float) PayrollRun::where('tenant_id', $tenantId)->sum('total_net');
                $rows = [
                    ['SDM & Organisasi', 'Karyawan Aktif', (string) $empActive, 'Data akun company aktif tenant'],
                    ['Kehadiran', 'Total Log Absensi Kanonis', (string) $attCount, 'Hanya log kanonis terverifikasi'],
                    ['Cuti & Izin', 'Pengajuan Cuti Menunggu', (string) $leavePending, 'Status pending approval'],
                    ['Proyek', 'Workspace Proyek Terdaftar', (string) $projCount, 'Lintas divisi'],
                    ['Payroll', 'Total Periode Penggajian', (string) $payrollRuns, 'Riwayat periode payroll'],
                    ['Payroll', 'Akumulasi Net Payroll', 'Rp '.number_format($payrollNet, 0, ',', '.'), 'Total net seluruh periode tercatat'],
                ];
                $totalMatched = count($rows);
                $summaryMetrics = [
                    ['label' => 'Karyawan Aktif', 'value' => (string) $empActive],
                    ['label' => 'Log Absensi', 'value' => (string) $attCount],
                    ['label' => 'Periode Payroll', 'value' => (string) $payrollRuns],
                ];
                break;

            case 'audit':
                $headers = ['Waktu', 'Aktor', 'Event', 'Target', 'Ringkasan'];
                $q = AuditLog::with('actor')->where('tenant_id', $tenantId)->latest();
                if (! empty($filters['date_from'])) {
                    $q->whereDate('created_at', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $q->whereDate('created_at', '<=', $filters['date_to']);
                }
                if (! empty($filters['search'])) {
                    $term = $filters['search'];
                    $q->where(fn ($sub) => $sub->where('action', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%"));
                }
                $totalMatched = (clone $q)->count();
                if ($forPdf && $totalMatched > $limit) {
                    throw new RuntimeException("Jumlah baris audit ({$totalMatched}) melebihi batas PDF ({$limit}). Persempit rentang tanggal.", 422);
                }
                foreach ($q->take($limit)->get() as $al) {
                    $rows[] = [
                        $al->created_at ? Carbon::parse($al->created_at)->format('Y-m-d H:i') : '-',
                        $al->actor?->name ?? 'System',
                        (string) $al->action,
                        (string) ($al->target_label ?? $al->auditable_type ?? '-'),
                        mb_substr((string) ($al->description ?? '-'), 0, 120),
                    ];
                }
                $summaryMetrics = [['label' => 'Total Audit Event', 'value' => (string) count($rows)]];
                break;
        }

        return [
            'meta' => $meta,
            'headers' => $headers,
            'rows' => $rows,
            'numeric_indexes' => $numericIndexes,
            'summary_metrics' => $summaryMetrics,
            'applied_filters' => $filters,
            'total_matched' => $totalMatched,
            'row_count' => count($rows),
        ];
    }

    /**
     * Authorized single-payslip dataset for PDF generation.
     *
     * @return array<string, mixed>
     */
    public static function fetchPayslipData(User $actor, PayrollItem $item): array
    {
        $item->loadMissing(['payrollRun', 'user.department']);
        $isOwnerOrPayroll = $actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['payroll.view', 'payroll.manage', 'payroll.approve_final']);
        $isSelf = (int) $item->user_id === (int) $actor->id;

        if ((int) $item->tenant_id !== (int) $actor->tenant_id || (! $isOwnerOrPayroll && ! $isSelf)) {
            throw new RuntimeException('Anda tidak memiliki izin mengakses slip gaji ini.', 403);
        }

        return [
            'item' => $item,
            'run' => $item->payrollRun,
            'employee' => $item->user,
        ];
    }
}
