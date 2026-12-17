<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\ApprovalAuthority;
use App\Models\AttendanceLog;
use App\Models\CalendarEvent;
use App\Models\CareerLog;
use App\Models\ClaimRequest;
use App\Models\CompanyAsset;
use App\Models\CompanyHoliday;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\DivisionMessage;
use App\Models\DivisionReport;
use App\Models\EmployeeCertification;
use App\Models\EmployeeFeedback;
use App\Models\FactorySafetyIncident;
use App\Models\FactoryShiftHandover;
use App\Models\FactoryShiftLog;
use App\Models\FactoryShiftPlan;
use App\Models\IntegrationConfig;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\OfficeLocation;
use App\Models\OvertimeRequest;
use App\Models\PerformanceReview;
use App\Models\Position;
use App\Models\ProjectTask;
use App\Models\SaasInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestActivity;
use App\Models\WorkShift;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 0. Sync Master Permissions Catalog to Database
        PermissionRegistry::syncToDatabase();

        // 1. Superadmin Platform (Role 1 — Platform Scope, terisolasi dari data operasional tenant)
        User::query()->updateOrCreate(
            ['email' => 'superadmin@aerohr.id'],
            [
                'name' => 'Akhmad Superadmin',
                'password' => 'password',
                'account_type' => 'superadmin',
                'access_scope' => 'platform',
                'position_title' => 'Platform Owner',
                'is_active' => true,
            ],
        );

        // 2. Demo Company (Multi-Mode: Kantor + Pabrik)
        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => 'nusantara-karya'],
            [
                'name' => 'PT Nusantara Karya Industri',
                'email' => 'owner@nusantara.id',
                'industry_type' => 'factory',
                'plan_slug' => 'growth',
                'max_employees' => 150,
                'is_active' => true,
            ],
        );

        // Seed 8 Default Company Roles (total 10 Roles bersama Superadmin & Pelamar)
        $roles = collect();
        foreach (PermissionRegistry::defaultRoles() as $def) {
            $role = CompanyRole::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => $def['slug']],
                [
                    'name' => $def['name'],
                    'description' => $def['description'],
                    'badge_color' => $def['badge_color'],
                    'portal_access' => $def['portal_access'],
                    'default_scope' => $def['default_scope'] ?? 'self',
                    'workspace_type' => $def['workspace_type'] ?? 'office',
                    'permissions' => $def['permissions'],
                    'is_system' => true,
                ],
            );
            $roles->put($def['slug'], $role);
        }

        // Seed 3 Divisions (2 Office + 1 Factory/Field)
        $deptIt = Department::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'IT & Produk Digital'],
            ['workspace_mode' => 'full', 'kpi_score' => 94.5],
        );
        $deptProd = Department::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Produksi Line A (Pabrik)'],
            ['workspace_mode' => 'field', 'kpi_score' => 91.2],
        );
        $deptHr = Department::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'HRGA & Finance'],
            ['workspace_mode' => 'full', 'kpi_score' => 96.0],
        );

        // Seed Demo Accounts for All 8 Company Roles (+ Superadmin & Pelamar = 10 Roles)
        $owner = User::query()->updateOrCreate(
            ['email' => 'owner@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('owner')->id,
                'department_id' => $deptHr->id,
                'name' => 'Hendra Wijaya',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'tenant',
                'employee_code' => 'EMP-001',
                'position_title' => 'Direktur Utama',
                'base_salary' => 28000000,
                'is_active' => true,
            ],
        );

        $hrMgr = User::query()->updateOrCreate(
            ['email' => 'hr@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('hr_manager')->id,
                'department_id' => $deptHr->id,
                'manager_id' => $owner->id,
                'name' => 'Fajar Pratama',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'tenant',
                'employee_code' => 'EMP-002',
                'position_title' => 'HR Manager',
                'base_salary' => 14500000,
                'is_active' => true,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'hrstaff@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('hr_staff')->id,
                'department_id' => $deptHr->id,
                'manager_id' => $hrMgr->id,
                'name' => 'Sari Dewi',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'tenant',
                'employee_code' => 'EMP-008',
                'position_title' => 'HR Operations Staff',
                'base_salary' => 7500000,
                'is_active' => true,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'finance@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('finance_payroll')->id,
                'department_id' => $deptHr->id,
                'manager_id' => $owner->id,
                'name' => 'Rina Sari',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'tenant',
                'employee_code' => 'EMP-003',
                'position_title' => 'Finance & Payroll Lead',
                'base_salary' => 13500000,
                'is_active' => true,
            ],
        );

        $mgrIt = User::query()->updateOrCreate(
            ['email' => 'manager@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('office_manager')->id,
                'department_id' => $deptIt->id,
                'manager_id' => $owner->id,
                'name' => 'Dimas Nugroho',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'department',
                'employee_code' => 'EMP-004',
                'position_title' => 'Head of IT & Product',
                'base_salary' => 16000000,
                'is_active' => true,
            ],
        );

        $mandor = User::query()->updateOrCreate(
            ['email' => 'mandor@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('factory_supervisor')->id,
                'department_id' => $deptProd->id,
                'manager_id' => $owner->id,
                'name' => 'Slamet Santoso',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'department',
                'employee_code' => 'EMP-005',
                'position_title' => 'Mandor Shift Line A',
                'base_salary' => 8500000,
                'is_active' => true,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'staff@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('office_employee')->id,
                'department_id' => $deptIt->id,
                'manager_id' => $mgrIt->id,
                'name' => 'Nadia Kusuma',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'self',
                'employee_code' => 'EMP-006',
                'position_title' => 'UI/UX Designer',
                'base_salary' => 9500000,
                'bank_name' => 'BCA',
                'bank_account' => '5270198821',
                'is_active' => true,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'operator@nusantara.id'],
            [
                'tenant_id' => $tenant->id,
                'company_role_id' => $roles->get('factory_operator')->id,
                'department_id' => $deptProd->id,
                'manager_id' => $mandor->id,
                'name' => 'Andi Saputra',
                'password' => 'password',
                'account_type' => 'company',
                'access_scope' => 'self',
                'employee_code' => 'EMP-007',
                'position_title' => 'Operator Produksi',
                'base_salary' => 5400000,
                'bank_name' => 'Mandiri',
                'bank_account' => '1320098123456',
                'is_active' => true,
            ],
        );

        // 3. Demo External Applicant
        User::query()->updateOrCreate(
            ['email' => 'pelamar@email.com'],
            [
                'name' => 'Siti Rahmawati',
                'password' => 'password',
                'account_type' => 'applicant',
                'position_title' => 'Kandidat Frontend Engineer',
                'is_active' => true,
            ],
        );

        // 4. Work Shifts (Kantor + Pabrik 3 Shift)
        $shiftOffice = WorkShift::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Reguler Kantor'],
            ['start_time' => '09:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 15, 'is_active' => true],
        );
        $shift1 = WorkShift::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Shift 1 (Pagi)'],
            ['start_time' => '07:00:00', 'end_time' => '15:00:00', 'late_tolerance_minutes' => 10, 'is_active' => true],
        );
        WorkShift::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Shift 2 (Siang)'],
            ['start_time' => '15:00:00', 'end_time' => '23:00:00', 'late_tolerance_minutes' => 10, 'is_active' => true],
        );
        WorkShift::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Shift 3 (Malam)'],
            ['start_time' => '23:00:00', 'end_time' => '07:00:00', 'late_tolerance_minutes' => 10, 'is_active' => true],
        );

        User::query()->where('tenant_id', $tenant->id)->where('department_id', $deptProd->id)->update(['work_shift_id' => $shift1->id]);
        User::query()->where('tenant_id', $tenant->id)->where('department_id', '!=', $deptProd->id)->update(['work_shift_id' => $shiftOffice->id]);

        $staff = User::query()->where('email', 'staff@nusantara.id')->first();
        $operator = User::query()->where('email', 'operator@nusantara.id')->first();

        if ($staff) {
            AttendanceLog::query()->updateOrCreate(
                ['user_id' => $staff->id, 'attendance_date' => now()->toDateString()],
                [
                    'tenant_id' => $tenant->id,
                    'work_shift_id' => $shiftOffice->id,
                    'clock_in_at' => now()->setTime(8, 52),
                    'mood' => 'semangat',
                    'status' => 'Hadir',
                ],
            );

            LeaveRequest::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $staff->id, 'type' => 'Cuti Tahunan'],
                [
                    'manager_id' => $mgrIt->id,
                    'start_date' => now()->addDays(5)->toDateString(),
                    'end_date' => now()->addDays(6)->toDateString(),
                    'days_count' => 2,
                    'reason' => 'Acara keluarga di luar kota.',
                    'status' => 'Menunggu Manager',
                ],
            );

            ClaimRequest::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $staff->id, 'category' => 'Transportasi'],
                [
                    'manager_id' => $mgrIt->id,
                    'amount' => 175000,
                    'claim_date' => now()->subDay()->toDateString(),
                    'description' => 'Transportasi kunjungan klien desain.',
                    'status' => 'Menunggu Manager',
                ],
            );

            CareerLog::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $staff->id, 'title' => 'Pengangkatan Karyawan Tetap'],
                [
                    'recorded_by' => $owner->id,
                    'category' => 'Promosi',
                    'effective_date' => now()->subMonths(4)->toDateString(),
                    'notes' => 'Lulus masa percobaan dengan kinerja sangat baik.',
                ],
            );
        }

        if ($operator) {
            AttendanceLog::query()->updateOrCreate(
                ['user_id' => $operator->id, 'attendance_date' => now()->toDateString()],
                [
                    'tenant_id' => $tenant->id,
                    'work_shift_id' => $shift1->id,
                    'clock_in_at' => now()->setTime(6, 55),
                    'mood' => 'fokus',
                    'status' => 'Hadir',
                ],
            );

            OvertimeRequest::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $operator->id, 'overtime_date' => now()->toDateString()],
                [
                    'manager_id' => $mandor->id,
                    'start_time' => '15:00:00',
                    'end_time' => '17:30:00',
                    'hours' => 2.5,
                    'reason' => 'Penyelesaian target batch produksi mingguan Line A.',
                    'status' => 'Menunggu Manager',
                ],
            );
        }

        // 5. Project Management Tasks (Office Division only: IT & Produk Digital)
        if ($staff && $mgrIt) {
            ProjectTask::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptIt->id, 'title' => 'Redesign UI Portal Karir v2'],
                [
                    'created_by' => $mgrIt->id,
                    'assigned_to' => $staff->id,
                    'project_group' => 'Sprint Q4',
                    'task_kind' => 'project',
                    'description' => 'Terapkan Plus Jakarta Sans & Dual-Theme pada halaman Portal Karir.',
                    'status' => 'Dikerjakan',
                    'priority' => 'Tinggi',
                    'start_date' => now()->subDays(2)->toDateString(),
                    'due_date' => now()->addDays(4)->toDateString(),
                    'checklist' => [
                        ['text' => 'Buat wireframe desktop & mobile', 'done' => true],
                        ['text' => 'Implementasi warna Aero Blue & Orange', 'done' => true],
                        ['text' => 'Review akhir bersama Head of IT', 'done' => false],
                    ],
                ],
            );

            ProjectTask::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptIt->id, 'title' => 'Integrasi Export CSV Payroll Bank'],
                [
                    'created_by' => $mgrIt->id,
                    'assigned_to' => $mgrIt->id,
                    'project_group' => 'Sprint Q4',
                    'status' => 'Selesai',
                    'priority' => 'Normal',
                    'start_date' => now()->subDays(5)->toDateString(),
                    'due_date' => now()->subDay()->toDateString(),
                    'checklist' => [
                        ['text' => 'Format kolom transfer bank', 'done' => true],
                        ['text' => 'Uji unduh bersama tim Finance', 'done' => true],
                    ],
                ],
            );

            ProjectTask::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptIt->id, 'title' => 'Audit Keamanan RBAC 7 Role'],
                [
                    'created_by' => $mgrIt->id,
                    'assigned_to' => $staff->id,
                    'project_group' => 'Release v2',
                    'status' => 'Review',
                    'priority' => 'Urgent',
                    'start_date' => now()->toDateString(),
                    'due_date' => now()->addDays(3)->toDateString(),
                ],
            );
        }

        // 6. Job Openings & Demo Applicant
        $jobFe = JobOpening::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Frontend Engineer (Tailwind & Blade)'],
            [
                'department_id' => $deptIt->id,
                'location' => 'Jakarta / Hybrid',
                'employment_type' => 'Full-time',
                'salary_range' => 'Rp 9 Jt – Rp 13 Jt',
                'description' => 'Membangun antarmuka produk SaaS HRIS yang modern, cepat, dan responsif.',
                'is_open' => true,
            ],
        );

        JobOpening::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Supervisor QC Produksi'],
            [
                'department_id' => $deptProd->id,
                'location' => 'Bekasi (Onsite Pabrik)',
                'employment_type' => 'Full-time',
                'salary_range' => 'Rp 7 Jt – Rp 9,5 Jt',
                'description' => 'Mengawasi standar mutu batch produksi Line A dan laporan harian shift.',
                'is_open' => true,
            ],
        );

        $applicant = User::query()->where('email', 'pelamar@email.com')->first();
        if ($applicant) {
            JobApplication::query()->firstOrCreate(
                ['job_opening_id' => $jobFe->id, 'applicant_id' => $applicant->id],
                [
                    'tenant_id' => $tenant->id,
                    'ai_score' => 94,
                    'stage' => 'Interview',
                    'cover_note' => 'Berpengalaman 3 tahun membangun dashboard SaaS responsif dengan Tailwind CSS.',
                    'offering_salary' => 11000000,
                ],
            );
        }

        // 7. Multi-Location GPS Geofence + Integrated Calendar Events + Welcome Notifications
        OfficeLocation::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Kantor Pusat Jakarta'],
            ['address' => 'Jl. Sudirman Kav. 52, Jakarta', 'latitude' => -6.2241000, 'longitude' => 106.8096000, 'radius_meters' => 200, 'is_active' => true],
        );
        OfficeLocation::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Pabrik Produksi Bekasi'],
            ['address' => 'Kawasan Industri Jababeka, Bekasi', 'latitude' => -6.2869000, 'longitude' => 107.1520000, 'radius_meters' => 300, 'is_active' => true],
        );

        CalendarEvent::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Townhall Akhir Tahun & Evaluasi KPI'],
            ['category' => 'Meeting', 'event_date' => now()->addDays(2)->toDateString(), 'start_time' => '10:00:00', 'created_by' => $owner->id, 'notes' => 'Wajib seluruh divisi kantor & perwakilan shift pabrik.'],
        );
        CalendarEvent::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Training Keselamatan Kerja (K3) Line A'],
            ['department_id' => $deptProd->id, 'category' => 'Training', 'event_date' => now()->addDays(4)->toDateString(), 'start_time' => '08:00:00', 'created_by' => $owner->id, 'notes' => 'Ruang Briefing Pabrik Bekasi.'],
        );

        AppNotification::query()->firstOrCreate(
            ['user_id' => $owner->id, 'title' => 'Selamat Datang di AEROHR v2'],
            ['tenant_id' => $tenant->id, 'category' => 'system', 'message' => 'Kalender terintegrasi, geofence multi-lokasi, & offboarding HR kini aktif.', 'action_url' => route('calendar.index')],
        );

        // 8. Priority 2 Demo Data: Announcements, Division Chat, Periodic Reports & SaaS Invoices
        Announcement::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'title' => 'Jadwal Penggajian & Penutupan Absensi Desember'],
            [
                'created_by' => $owner->id,
                'body' => 'Mohon seluruh karyawan memastikan data rekening bank sudah benar dan seluruh pengajuan cuti/lembur disetujui paling lambat tanggal 22.',
                'is_pinned' => true,
            ],
        );

        if ($mgrIt) {
            DivisionMessage::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptIt->id, 'user_id' => $mgrIt->id],
                ['message' => 'Halo tim IT & Produk, jangan lupa update progres Sprint Q4 sebelum standup besok pagi ya!'],
            );
        }

        if ($mandor) {
            DivisionReport::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptProd->id, 'period_label' => 'Minggu 2 Desember 2026'],
                [
                    'submitted_by' => $mandor->id,
                    'title' => 'Laporan Output & Kedisiplinan Shift Line A',
                    'summary' => 'Target output Line A tercapai 102% (4.250 unit) dengan zero accident. Semua 3 shift berjalan tertib.',
                    'blockers' => 'Menunggu restock label kemasan dari gudang pusat.',
                    'hiring_need' => '1 Operator Packaging tambahan untuk Shift 2',
                    'status' => 'Terkirim',
                ],
            );
        }

        SaasInvoice::query()->firstOrCreate(
            ['invoice_number' => 'INV-202611-0001'],
            [
                'tenant_id' => $tenant->id,
                'plan_slug' => 'growth',
                'billing_period' => 'November 2026',
                'amount' => 1800000,
                'status' => 'Lunas',
                'payment_note' => 'Transfer BCA #TRX-882910',
                'due_date' => now()->subMonth()->endOfMonth()->toDateString(),
                'paid_at' => now()->subMonth()->endOfMonth()->subDays(2),
            ],
        );

        SaasInvoice::query()->firstOrCreate(
            ['invoice_number' => 'INV-202612-0002'],
            [
                'tenant_id' => $tenant->id,
                'plan_slug' => 'growth',
                'billing_period' => 'Desember 2026',
                'amount' => 1800000,
                'status' => 'Belum Bayar',
                'due_date' => now()->addDays(7)->toDateString(),
            ],
        );

        // 9. Priority 3 Demo Data: Performance Reviews & Company Assets
        if ($staff && $mgrIt) {
            PerformanceReview::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $staff->id, 'period_label' => 'Q4 2026'],
                [
                    'reviewer_id' => $mgrIt->id,
                    'score' => 94,
                    'rating' => 'Sangat Baik',
                    'goals_achieved' => 'Menyelesaikan design system AEROHR v2 Dual-Theme tepat waktu dengan nol revisi mayor.',
                    'feedback' => 'Pertahankan kolaborasi aktif dengan tim engineering dan mulai mentoring desainer junior.',
                    'status' => 'Final',
                ],
            );

            CompanyAsset::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'asset_code' => 'AST-001'],
                [
                    'name' => 'MacBook Pro 14" M3',
                    'category' => 'Laptop',
                    'serial_number' => 'C02X9988AERO',
                    'assigned_to' => $staff->id,
                    'assigned_at' => now()->subMonths(3)->toDateString(),
                    'condition' => 'Baik',
                    'status' => 'Dipinjam',
                    'notes' => 'Diserahkan lengkap dengan charger & sleeve.',
                ],
            );
        }

        if ($operator && $mandor) {
            PerformanceReview::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $operator->id, 'period_label' => 'Q4 2026'],
                [
                    'reviewer_id' => $mandor->id,
                    'score' => 91,
                    'rating' => 'Sangat Baik',
                    'goals_achieved' => 'Kehadiran 100% tepat waktu Shift 1 dan target output mesin Line A selalu tercapai.',
                    'feedback' => 'Disiplin K3 sangat baik, siap mengikuti pelatihan operator senior.',
                    'status' => 'Final',
                ],
            );

            CompanyAsset::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'asset_code' => 'AST-002'],
                [
                    'name' => 'Helm Safety & Seragam APD Line A',
                    'category' => 'Seragam/APD',
                    'serial_number' => 'APD-2026-07',
                    'assigned_to' => $operator->id,
                    'assigned_at' => now()->subMonths(2)->toDateString(),
                    'condition' => 'Baik',
                    'status' => 'Dipinjam',
                    'notes' => 'Wajib dipakai selama berada di area produksi.',
                ],
            );
        }

        // 10. Tahap 2 v3 Demo Data: HR Staff Operational Task & Cross-Division Work Request
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->first();
        if ($hrMgr && $hrStaff && $staff) {
            ProjectTask::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'title' => 'Verifikasi Dokumen Onboarding & Rekening Karyawan Baru'],
                [
                    'department_id' => $deptHr->id,
                    'created_by' => $hrMgr->id,
                    'assigned_to' => $hrStaff->id,
                    'reviewer_id' => $hrMgr->id,
                    'project_group' => 'HR Operations',
                    'task_kind' => 'hr_ops',
                    'description' => 'Pastikan KTP, NPWP, BPJS, dan nomor rekening karyawan baru sudah lengkap sebelum cut-off payroll.',
                    'status' => 'Review',
                    'review_status' => 'Pending Review',
                    'priority' => 'Tinggi',
                    'start_date' => now()->subDay()->toDateString(),
                    'due_date' => now()->addDays(2)->toDateString(),
                    'recurrence_rule' => 'monthly',
                    'visibility' => 'division',
                    'linked_entity_type' => 'employee',
                    'linked_entity_id' => $staff->id,
                    'linked_entity_label' => "Karyawan: {$staff->name}",
                    'checklist' => [
                        ['text' => 'Verifikasi KTP & NPWP', 'done' => true],
                        ['text' => 'Input rekening bank ke direktori', 'done' => true],
                        ['text' => 'Kirim ke HR Manager untuk review final', 'done' => false],
                    ],
                ],
            );

            $wr = WorkRequest::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'ticket_code' => 'WR-2026-001'],
                [
                    'title' => 'Poster Lowongan Frontend Engineer & Supervisor QC',
                    'purpose' => 'Publikasi lowongan resmi perusahaan ke media sosial dan portal karir.',
                    'brief' => 'Mohon buatkan desain poster lowongan warna Aero Blue (#0066FF) & Aero Orange (#FFA000) dengan QR code menuju Portal Karir AEROHR.',
                    'expected_output' => 'PNG 1080x1350 + PDF Siap Cetak',
                    'priority' => 'Tinggi',
                    'due_date' => now()->addDays(3)->toDateString(),
                    'requester_department_id' => $deptHr->id,
                    'target_department_id' => $deptIt->id,
                    'created_by' => $hrMgr->id,
                    'owner_id' => $hrMgr->id,
                    'pic_id' => $staff->id,
                    'reviewer_id' => $hrMgr->id,
                    'collaborator_ids' => [$hrStaff->id],
                    'status' => 'Accepted',
                    'visibility' => 'involved',
                ],
            );

            WorkRequestActivity::query()->firstOrCreate(
                ['work_request_id' => $wr->id, 'action' => 'submitted'],
                [
                    'tenant_id' => $tenant->id,
                    'user_id' => $hrMgr->id,
                    'details' => 'Membuat tiket WR-2026-001 dari HRGA & Finance ke IT & Produk Digital',
                ],
            );
        }

        // 11. Tahap 3 v3 Demo Data: Project Milestones/Dependencies & Factory 5-Stage Operational Work
        $locOffice = OfficeLocation::where('tenant_id', $tenant->id)->where('name', 'Kantor Pusat Jakarta')->first();
        $locFactory = OfficeLocation::where('tenant_id', $tenant->id)->where('name', 'Pabrik Produksi Bekasi')->first();
        if ($locOffice) {
            User::where('tenant_id', $tenant->id)->where('department_id', '!=', $deptProd->id)->update(['office_location_id' => $locOffice->id]);
        }
        if ($locFactory) {
            User::where('tenant_id', $tenant->id)->where('department_id', $deptProd->id)->update(['office_location_id' => $locFactory->id]);
        }

        $projMilestone = ProjectTask::where('tenant_id', $tenant->id)->where('title', 'Integrasi Export CSV Payroll Bank')->first();
        $projDependent = ProjectTask::where('tenant_id', $tenant->id)->where('title', 'Audit Keamanan RBAC 7 Role')->first();
        if ($projMilestone) {
            $projMilestone->update(['task_kind' => 'project', 'is_milestone' => true]);
        }
        if ($projDependent && $projMilestone) {
            $projDependent->update(['task_kind' => 'project', 'depends_on_task_id' => $projMilestone->id]);
        }

        $shift2 = WorkShift::where('tenant_id', $tenant->id)->where('name', 'Shift 2 (Siang)')->first();
        if ($mandor && $operator) {
            $plan = FactoryShiftPlan::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'line_area' => 'Line A — Press & Packaging', 'plan_date' => now()->toDateString()],
                [
                    'department_id' => $deptProd->id,
                    'office_location_id' => $locFactory?->id,
                    'work_shift_id' => $shift1->id,
                    'supervisor_id' => $mandor->id,
                    'assigned_operator_ids' => [$operator->id],
                    'sop_title' => 'SOP Operasional Mesin Press #1 & Packaging Otomatis',
                    'work_instructions' => "1. Cek tekanan hidrolik mesin Press #1 (standar 120 bar).\n2. Wajib gunakan helm safety, sarung tangan anti-panas, dan earplug.\n3. Lakukan sampling QC setiap 200 unit hasil cetak.",
                    'target_output' => 1500,
                    'output_unit' => 'Unit',
                    'status' => 'Aktif',
                ],
            );

            FactoryShiftLog::query()->firstOrCreate(
                ['factory_shift_plan_id' => $plan->id, 'operator_id' => $operator->id],
                [
                    'tenant_id' => $tenant->id,
                    'actual_output' => 780,
                    'checklist_items' => [
                        ['label' => 'Kalibrasi & kesiapan mesin sebelum jalan', 'done' => true],
                        ['label' => 'Pemeriksaan kualitas sampel produksi', 'done' => true],
                        ['label' => 'Penggunaan APD & kepatuhan K3 lengkap', 'done' => true],
                        ['label' => 'Kebersihan area kerja (5R) terjaga', 'done' => true],
                    ],
                    'issue_category' => 'Material',
                    'issue_description' => 'Stok roll label kemasan tersisa 2 gulungan, perlu isi ulang sebelum jam 13:00.',
                    'issue_status' => 'Terbuka',
                ],
            );

            FactoryShiftHandover::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'department_id' => $deptProd->id, 'handover_date' => now()->toDateString()],
                [
                    'office_location_id' => $locFactory?->id,
                    'from_shift_id' => $shift1->id,
                    'to_shift_id' => $shift2?->id ?? $shift1->id,
                    'created_by' => $mandor->id,
                    'completed_summary' => 'Batch pagi Line A berjalan lancar, total 780 unit lolos QC tanpa kecelakaan kerja.',
                    'pending_tasks' => 'Lanjutkan sisa target 720 unit pada Shift 2.',
                    'unresolved_issues' => 'Menunggu restock roll label kemasan dari gudang pusat.',
                    'status' => 'Dikirim',
                ],
            );

            // 12. Tahap 4 v3 Demo Data: Leave Policy, Holiday, Certification, Safety K3, Feedback & Integrations
            LeavePolicy::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Cuti Tahunan'],
                ['annual_quota' => 12, 'accrual_type' => 'Tahunan', 'requires_attachment' => false, 'approval_flow' => 'Manager L1 -> HR Final', 'is_active' => true]
            );
            LeavePolicy::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Cuti Sakit'],
                ['annual_quota' => 14, 'accrual_type' => 'Tahunan', 'requires_attachment' => true, 'approval_flow' => 'Manager L1 -> HR Final', 'is_active' => true]
            );
            CompanyHoliday::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Hari Raya Natal', 'holiday_date' => '2026-12-25'],
                ['is_national' => true]
            );
            EmployeeCertification::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'user_id' => $operator->id, 'title' => 'Sertifikasi K3 Operator Mesin Press'],
                ['recorded_by' => $hrMgr->id, 'provider' => 'Kemnaker RI', 'category' => 'K3', 'credential_code' => 'K3-2026-881', 'issued_at' => now()->subMonths(11)->toDateString(), 'expires_at' => now()->addDays(15)->toDateString()]
            );
            FactorySafetyIncident::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'location_detail' => 'Jalur Forklift Line A'],
                ['department_id' => $deptProd->id, 'office_location_id' => $locFactory?->id, 'reported_by' => $operator->id, 'incident_type' => 'Near Miss', 'severity' => 'Sedang', 'description' => 'Ceceran oli ringan dekat jalur pejalan kaki.', 'immediate_action' => 'Sudah diberi cone peringatan dan dibersihkan.', 'status' => 'Dilaporkan']
            );
            EmployeeFeedback::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'category' => 'Pulse Check', 'mood_score' => 5],
                ['user_id' => $staff?->id, 'message' => 'Alur Work Request lintas divisi sangat membantu mengurangi miskomunikasi brief.', 'is_anonymous' => false]
            );
            IntegrationConfig::query()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'provider' => 'fingerprint_machine'],
                ['label' => 'Mesin Absensi ZKTeco Pabrik Bekasi', 'endpoint_url' => url('/integrations/attendance-push'), 'api_key' => 'aero_demo_fingerprint_key_2026', 'is_enabled' => true]
            );

            // 13. Master Positions (Jabatan terpisah dari Role Teknis) & Approval Authorities Matrix
            $posMap = [
                ['DIR-01', 'Direktur Utama', $deptHr->id, 1, 'owner@nusantara.id'],
                ['HRM-01', 'HR Manager', $deptHr->id, 2, 'hr@nusantara.id'],
                ['HRS-01', 'HR Operations Staff', $deptHr->id, 4, 'hrstaff@nusantara.id'],
                ['FIN-01', 'Finance & Payroll Lead', $deptHr->id, 2, 'finance@nusantara.id'],
                ['MGR-IT', 'Head of IT & Product', $deptIt->id, 2, 'manager@nusantara.id'],
                ['MDR-PA', 'Mandor Shift Line A', $deptProd->id, 3, 'mandor@nusantara.id'],
                ['STF-UI', 'UI/UX Designer', $deptIt->id, 4, 'staff@nusantara.id'],
                ['OPR-PA', 'Operator Produksi', $deptProd->id, 4, 'operator@nusantara.id'],
            ];
            foreach ($posMap as [$code, $posName, $posDeptId, $lvl, $empEmail]) {
                $pos = Position::query()->firstOrCreate(
                    ['tenant_id' => $tenant->id, 'code' => $code],
                    ['department_id' => $posDeptId, 'name' => $posName, 'level' => $lvl, 'is_active' => true]
                );
                User::where('email', $empEmail)->update(['position_id' => $pos->id]);
            }

            $authorities = [
                ['leave', 1, 'Approval L1 (Atasan Langsung)', 'office_manager', null, null],
                ['leave', 2, 'Approval Final HR', 'hr_manager', null, null],
                ['overtime', 1, 'Approval L1 (Manager / Mandor)', 'factory_supervisor', null, null],
                ['overtime', 2, 'Approval Final HR', 'hr_manager', null, null],
                ['claim', 1, 'Approval L1 (Atasan Langsung)', 'office_manager', null, null],
                ['claim', 2, 'Approval Final & Pencairan Finance', 'finance_payroll', 0, 5000000],
                ['payroll', 1, 'Draft & Rekonsiliasi Finance', 'finance_payroll', null, null],
                ['payroll', 2, 'Approval Final Owner', 'owner', null, null],
                ['offboarding', 1, 'Review L1 Atasan', 'office_manager', null, null],
                ['offboarding', 2, 'Finalisasi & Paklaring HR', 'hr_manager', null, null],
            ];
            foreach ($authorities as [$wf, $order, $stageName, $roleSlug, $minAmt, $maxAmt]) {
                ApprovalAuthority::query()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'workflow_type' => $wf, 'stage_order' => $order],
                    ['stage_name' => $stageName, 'approver_role_slug' => $roleSlug, 'min_amount' => $minAmt, 'max_amount' => $maxAmt, 'is_active' => true]
                );
            }
        }
    }
}
