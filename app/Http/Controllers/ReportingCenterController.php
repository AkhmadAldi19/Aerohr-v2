<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftPlan;
use App\Models\JobApplication;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\EntitlementService;
use App\Support\AccessScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportingCenterController extends Controller
{
    public const REPORTS = [
        'employees' => ['label' => 'Employee Reports', 'desc' => 'Direktori karyawan aktif, kontrak, divisi & jabatan (dengan proteksi privasi gaji/bank).', 'perms' => ['employees.view', 'employees.create_edit', 'employees.manage'], 'module' => 'employees'],
        'attendance' => ['label' => 'Attendance Reports', 'desc' => 'Rekap kehadiran, jam masuk/pulang, dan keterlambatan.', 'perms' => ['attendance.view_all', 'attendance.view_team', 'employees.manage'], 'module' => 'attendance'],
        'leaves' => ['label' => 'Leave Reports', 'desc' => 'Rekap pengajuan cuti, durasi hari, dan status persetujuan.', 'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'employees.manage'], 'module' => 'leave'],
        'overtimes' => ['label' => 'Overtime Reports', 'desc' => 'Rekap jam lembur karyawan dan status persetujuan.', 'perms' => ['leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'payroll.manage'], 'module' => 'overtime'],
        'recruitment' => ['label' => 'Recruitment Reports', 'desc' => 'Pipeline kandidat, AI score, jadwal interview, dan status onboarding.', 'perms' => ['recruitment.assist', 'recruitment.manage', 'employees.manage'], 'module' => 'recruitment'],
        'payroll' => ['label' => 'Payroll Reports', 'desc' => 'Rekap periode penggajian, total gross, potongan, net & status kunci.', 'perms' => ['payroll.view', 'payroll.manage', 'payroll.approve_final'], 'module' => 'payroll'],
        'tasks' => ['label' => 'Task Reports', 'desc' => 'Rekap tugas harian/operasional, prioritas, deadline, overdue & eskalasi.', 'perms' => ['dashboard.hr', 'dashboard.finance', 'workspace.manage_division', 'workspace.view_all', 'employees.manage'], 'module' => 'tasks'],
        'projects' => ['label' => 'Project Reports', 'desc' => 'Ringkasan workspace proyek kolaboratif, PM, jumlah anggota & progres.', 'perms' => ['workspace.manage_division', 'workspace.view_all', 'employees.manage'], 'module' => 'projects'],
        'production' => ['label' => 'Production Reports', 'desc' => 'Rekap produksi pabrik: target vs actual, reject/defect, dan downtime.', 'perms' => ['factory.instructions', 'factory.checklist', 'dashboard.executive'], 'module' => 'factory_operations', 'advanced' => true],
        'issues' => ['label' => 'Issue & K3 Reports', 'desc' => 'Rekap laporan kerusakan mesin, masalah produksi, insiden K3 & Near Miss.', 'perms' => ['factory.issues', 'factory.instructions', 'dashboard.executive'], 'module' => 'factory_operations', 'advanced' => true],
    ];

    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'companyRole', 'department']);
        $tenant = $user->tenant;
        $tenantId = $user->tenant_id;

        $available = collect(self::REPORTS)
            ->filter(fn (array $meta) => ($user->roleSlug() === 'owner' || $user->hasAnyPermission($meta['perms']))
                && $tenant
                && EntitlementService::isModuleEnabled($tenant, $meta['module'])
                && (! ($meta['advanced'] ?? false) || EntitlementService::isModuleEnabled($tenant, 'reports_advanced')))
            ->map(function (array $meta, string $key) use ($tenantId): array {
                $count = match ($key) {
                    'employees' => User::where('tenant_id', $tenantId)->where('account_type', 'company')->count(),
                    'attendance' => AttendanceLog::where('tenant_id', $tenantId)->count(),
                    'leaves' => LeaveRequest::where('tenant_id', $tenantId)->count(),
                    'overtimes' => OvertimeRequest::where('tenant_id', $tenantId)->count(),
                    'recruitment' => JobApplication::where('tenant_id', $tenantId)->count(),
                    'payroll' => PayrollRun::where('tenant_id', $tenantId)->count(),
                    'tasks' => ProjectTask::where('tenant_id', $tenantId)->count(),
                    'projects' => Project::where('tenant_id', $tenantId)->count(),
                    'production' => FactoryShiftPlan::where('tenant_id', $tenantId)->count(),
                    'issues' => FactorySafetyIncident::where('tenant_id', $tenantId)->count(),
                    default => 0,
                };

                return [...$meta, 'key' => $key, 'count' => $count];
            })
            ->values();

        return view('portals.app.reports.index', [
            'user' => $user,
            'reports' => $available,
        ]);
    }

    public function export(Request $request, string $type): Response
    {
        $user = $request->user();
        abort_unless(isset(self::REPORTS[$type]), 404);
        $meta = self::REPORTS[$type];
        abort_unless($user->roleSlug() === 'owner' || $user->hasAnyPermission($meta['perms']), 403, 'Anda tidak memiliki izin untuk mengakses laporan ini.');
        abort_unless($user->tenant && EntitlementService::isModuleEnabled($user->tenant, $meta['module']), 403, 'Modul laporan ini tidak aktif atau tidak termasuk dalam paket langganan perusahaan Anda.');
        if ($meta['advanced'] ?? false) {
            abort_unless(EntitlementService::isModuleEnabled($user->tenant, 'reports_advanced'), 403, 'Laporan lanjutan (Advanced Reporting) hanya tersedia pada paket Enterprise.');
        }

        $tenantId = $user->tenant_id;
        $lines = [];

        switch ($type) {
            case 'employees':
                $canSalary = $user->hasPermission('employees.view_salary');
                $canBank = $user->hasPermission('employees.view_bank');
                $headers = ['NIP', 'Nama', 'Email', 'Divisi', 'Jabatan', 'Kontrak', 'Status'];
                if ($canSalary) {
                    $headers[] = 'Gaji Pokok';
                }
                if ($canBank) {
                    $headers[] = 'Bank';
                    $headers[] = 'No Rekening';
                }
                $lines[] = implode(',', $headers);
                $q = User::query()->with('department')->orderBy('name');
                AccessScope::scopeUsersQuery($q, $user);
                foreach ($q->get() as $e) {
                    $row = [$e->employee_code ?? '-', $this->csv($e->name), $e->email, $this->csv($e->department?->name ?? '-'), $this->csv($e->position_title ?? '-'), $e->contract_type ?? 'PKWTT', $e->is_active ? 'Aktif' : 'Nonaktif'];
                    if ($canSalary) {
                        $row[] = (string) ($e->base_salary ?? 0);
                    }
                    if ($canBank) {
                        $row[] = $this->csv($e->bank_name ?? '-');
                        $row[] = $this->csv($e->bank_account ?? '-');
                    }
                    $lines[] = implode(',', $row);
                }
                break;

            case 'attendance':
                $lines[] = 'Tanggal,Karyawan,Divisi,Jam Masuk,Jam Pulang,Status';
                $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
                foreach (AttendanceLog::with('user.department')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest('attendance_date')->take(500)->get() as $a) {
                    $lines[] = implode(',', [$a->attendance_date?->toDateString() ?? '-', $this->csv($a->user?->name ?? '-'), $this->csv($a->user?->department?->name ?? '-'), $a->clock_in_at?->format('H:i') ?? '-', $a->clock_out_at?->format('H:i') ?? '-', $a->status]);
                }
                break;

            case 'leaves':
                $lines[] = 'Karyawan,Jenis Cuti,Mulai,Selesai,Jumlah Hari,Status';
                $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
                foreach (LeaveRequest::with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest()->take(500)->get() as $l) {
                    $lines[] = implode(',', [$this->csv($l->user?->name ?? '-'), $this->csv($l->type), $l->start_date?->toDateString() ?? '-', $l->end_date?->toDateString() ?? '-', $l->days_count, $l->status]);
                }
                break;

            case 'overtimes':
                $lines[] = 'Karyawan,Tanggal,Jam,Alasan,Status';
                $scopedIds = AccessScope::scopeUsersQuery(User::query(), $user)->pluck('id');
                foreach (OvertimeRequest::with('user')->where('tenant_id', $tenantId)->whereIn('user_id', $scopedIds)->latest()->take(500)->get() as $o) {
                    $lines[] = implode(',', [$this->csv($o->user?->name ?? '-'), $o->overtime_date?->toDateString() ?? '-', $o->hours, $this->csv($o->reason), $o->status]);
                }
                break;

            case 'recruitment':
                $lines[] = 'Kandidat,Lowongan,AI Score,Stage,Hasil Interview,Onboarding Tervalidasi';
                foreach (JobApplication::with(['applicant', 'jobOpening'])->where('tenant_id', $tenantId)->latest()->take(500)->get() as $app) {
                    $lines[] = implode(',', [$this->csv($app->applicant?->name ?? '-'), $this->csv($app->jobOpening?->title ?? '-'), $app->ai_score, $app->stage, $app->interview_result ?? '-', $app->onboarding_docs_validated ? 'Ya' : 'Belum']);
                }
                break;

            case 'payroll':
                $lines[] = 'Periode,Status,Terkunci,Validasi HR,Total Gross,Total Potongan,Total Net';
                foreach (PayrollRun::where('tenant_id', $tenantId)->orderByDesc('period')->get() as $pr) {
                    $lines[] = implode(',', [$pr->period, $pr->status, $pr->is_locked ? 'Ya' : 'Tidak', $pr->hr_validated_at ? 'Tervalidasi' : 'Belum', $pr->total_gross, $pr->total_deductions, $pr->total_net]);
                }
                break;

            case 'tasks':
                $lines[] = 'Judul,Jenis,PIC,Prioritas,Status,Deadline,Eskalasi';
                foreach (ProjectTask::with('assignee')->where('tenant_id', $tenantId)->latest()->take(500)->get() as $t) {
                    $lines[] = implode(',', [$this->csv($t->title), $t->task_kind, $this->csv($t->assignee?->name ?? '-'), $t->priority, $t->status, $t->due_date?->toDateString() ?? '-', $t->escalated_at ? 'Ya' : 'Tidak']);
                }
                break;

            case 'projects':
                $lines[] = 'Kode,Nama Proyek,PM,Status,Total Anggota,Total Tugas,Progres (%)';
                foreach (Project::with(['projectManager', 'members', 'tasks'])->where('tenant_id', $tenantId)->latest()->get() as $p) {
                    $lines[] = implode(',', [$p->code, $this->csv($p->name), $this->csv($p->projectManager?->name ?? '-'), $p->status, $p->members->count(), $p->tasks->count(), $p->progressPercent()]);
                }
                break;

            case 'production':
                $lines[] = 'Tanggal,Line,Shift,Target,Actual,Reject,Downtime (Menit),Status';
                foreach (FactoryShiftPlan::with(['shift', 'logs'])->where('tenant_id', $tenantId)->latest('plan_date')->take(500)->get() as $sp) {
                    $lines[] = implode(',', [$sp->plan_date?->toDateString() ?? '-', $this->csv($sp->line_area), $this->csv($sp->shift?->name ?? '-'), $sp->target_output, $sp->logs->sum('actual_output'), $sp->logs->sum('reject_output'), $sp->logs->sum('downtime_minutes'), $sp->status]);
                }
                break;

            case 'issues':
                $lines[] = 'Tanggal,Jenis,Severity,Lokasi,Pelapor,PIC,Status';
                foreach (FactorySafetyIncident::with(['reporter', 'pic'])->where('tenant_id', $tenantId)->latest()->take(500)->get() as $inc) {
                    $lines[] = implode(',', [$inc->created_at?->toDateString() ?? '-', $this->csv($inc->incident_type), $inc->severity, $this->csv($inc->location_detail), $this->csv($inc->reporter?->name ?? '-'), $this->csv($inc->pic?->name ?? '-'), $inc->status]);
                }
                break;
        }

        ActivityNotificationService::audit($user, 'report.exported', $meta['label'], "Ekspor CSV laporan {$type} (".max(0, count($lines) - 1).' baris)', 'Report', null);

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"aerohr-report-{$type}.csv\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function csv(string $value): string
    {
        $safe = \App\Services\SpreadsheetSecurityService::neutralizeCell($value, false);

        return '"'.str_replace('"', '""', $safe).'"';
    }
}
