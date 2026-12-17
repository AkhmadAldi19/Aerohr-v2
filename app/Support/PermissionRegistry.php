<?php

namespace App\Support;

class PermissionRegistry
{
    /**
     * Technical permissions separated cleanly from job titles (jabatan).
     *
     * @return array<string, array{label: string, items: array<string, string>}>
     */
    public static function groups(): array
    {
        return [
            'dashboard' => [
                'label' => 'Dashboard & Analitik',
                'items' => [
                    'dashboard.executive' => 'Ringkasan Eksekutif & Lintas Divisi',
                    'dashboard.hr' => 'Ringkasan Operasional HR',
                    'dashboard.finance' => 'Ringkasan Keuangan & Payroll',
                    'dashboard.team' => 'Ringkasan Tim Kantor',
                    'dashboard.factory' => 'Ringkasan Operasional Pabrik',
                ],
            ],
            'employees' => [
                'label' => 'Karyawan, Organisasi & Aset',
                'items' => [
                    'employees.view' => 'Lihat Direktori & Profil Karyawan',
                    'employees.create_edit' => 'Input & Perbarui Data Karyawan Harian (HR Staff)',
                    'employees.manage' => 'Kelola Penuh Karyawan, Aset & Kebijakan HR',
                    'employees.view_salary' => 'Lihat & Kelola Data Gaji Pokok (Sensitif)',
                    'employees.view_bank' => 'Lihat & Kelola Rekening Bank Karyawan (Sensitif)',
                    'documents.view_sensitive' => 'Akses Dokumen Pribadi & Kontrak Sensitif (Sensitif)',
                    'offboarding.finalize' => 'Finalisasi Offboarding / PHK & Cetak Paklaring',
                    'departments.manage' => 'Kelola Struktur Divisi & Mode Kantor/Pabrik',
                ],
            ],
            'attendance' => [
                'label' => 'Absensi & Jadwal Shift',
                'items' => [
                    'attendance.view_all' => 'Pantau Kehadiran Seluruh Perusahaan',
                    'attendance.view_team' => 'Pantau Kehadiran Divisi / Lokasi Sendiri',
                    'schedule.manage' => 'Atur Shift Kerja & Lokasi GPS Geofence',
                ],
            ],
            'approvals' => [
                'label' => 'Workflow Approval Berjenjang',
                'items' => [
                    'leave.approve_l1' => 'Approval Level 1 (Manager Kantor / Mandor Pabrik)',
                    'leave.review_hr' => 'Verifikasi Administrasi Pengajuan (HR Staff)',
                    'leave.approve_final' => 'Approval Final Cuti & Lembur (HR Manager / Owner)',
                    'claim.approve_l1' => 'Approval Klaim Level 1 (Manager / Mandor)',
                    'claim.approve_final' => 'Approval Final & Pencairan Klaim (Finance / Owner)',
                ],
            ],
            'payroll' => [
                'label' => 'Finance, Payroll & Tagihan',
                'items' => [
                    'payroll.view' => 'Lihat Daftar & Detail Kompensasi',
                    'payroll.manage' => 'Generate Draft, Adjust & Eksekusi Payroll',
                    'payroll.approve_final' => 'Approval Final & Rilis Slip Gaji (Owner)',
                    'reports.finance' => 'Akses Laporan Keuangan & Rekonsiliasi',
                    'billing.manage' => 'Paket Langganan & Tagihan SaaS',
                ],
            ],
            'recruitment' => [
                'label' => 'Rekrutmen & Onboarding',
                'items' => [
                    'recruitment.assist' => 'Bantu Screening CV & Tugas Onboarding (HR Staff)',
                    'recruitment.manage' => 'Kelola Penuh Lowongan, Offering & 1-Klik Onboard',
                ],
            ],
            'workspace' => [
                'label' => 'Ruang Kerja Kantor, Proyek & KPI',
                'items' => [
                    'workspace.view_all' => 'Pantau Ruang Kerja & Laporan Lintas Divisi',
                    'workspace.manage_division' => 'Kelola Tugas, Laporan & KPI Divisi',
                    'projects.manage' => 'Kelola Proyek & Board Tim Kantor',
                    'projects.participate' => 'Akses & Kerjakan Tugas Proyek Divisi Kantor',
                    'requests.cross_division' => 'Kirim & Tangani Request Lintas Divisi',
                    'performance.review_team' => 'Nilai Kinerja & KPI Anggota Divisi',
                ],
            ],
            'factory' => [
                'label' => 'Operasional Pabrik & Shift',
                'items' => [
                    'factory.instructions' => 'Buat & Kelola Instruksi Kerja Pabrik (Mandor)',
                    'factory.checklist' => 'Kelola & Verifikasi Checklist Produksi',
                    'factory.issues' => 'Pantau & Tindaklanjuti Laporan Kendala',
                    'factory.handover' => 'Catat & Konfirmasi Serah Terima Shift',
                    'factory.execute_checklist' => 'Isi Checklist Produksi & Laporan Output (Operator)',
                ],
            ],
            'system' => [
                'label' => 'Kontrol Perusahaan, Role & Audit',
                'items' => [
                    'roles.manage' => 'Kelola Role, Custom Role & Scope Akses',
                    'approvals.configure' => 'Atur Matriks Kewenangan Approval & Jabatan',
                    'settings.manage' => 'Konfigurasi Perusahaan, Geofence & Audit Log',
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function allKeys(): array
    {
        $keys = [];
        foreach (self::groups() as $group) {
            foreach (array_keys($group['items']) as $key) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Sensitive permission keys requiring heightened RBAC & Audit protection.
     *
     * @return list<string>
     */
    public static function sensitiveKeys(): array
    {
        return [
            'employees.view_salary',
            'employees.view_bank',
            'documents.view_sensitive',
            'payroll.manage',
            'payroll.approve_final',
            'roles.manage',
            'approvals.configure',
            'settings.manage',
            'billing.manage',
            'offboarding.finalize',
        ];
    }

    public static function syncToDatabase(): void
    {
        $sensitive = self::sensitiveKeys();
        foreach (self::groups() as $groupKey => $group) {
            foreach ($group['items'] as $key => $label) {
                \App\Models\Permission::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'group_key' => $groupKey,
                        'label' => $label,
                        'is_sensitive' => in_array($key, $sensitive, true),
                    ]
                );
            }
        }
    }

    /**
     * 8 Company-level roles (paired with platform-level Superadmin & external Applicant = 10 Roles total).
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultRoles(): array
    {
        return [
            [
                'slug' => 'owner',
                'name' => 'Owner / Direktur',
                'description' => 'Kendali penuh perusahaan, struktur organisasi, approval final, dan laporan lintas divisi.',
                'badge_color' => 'purple',
                'portal_access' => 'management',
                'default_scope' => 'tenant',
                'workspace_type' => 'all',
                'permissions' => self::allKeys(),
            ],
            [
                'slug' => 'hr_manager',
                'name' => 'HR Manager',
                'description' => 'Kebijakan HR, manajemen karyawan, rekrutmen, absensi, payroll-related HR, KPI, dan supervisi HR Staff.',
                'badge_color' => 'blue',
                'portal_access' => 'management',
                'default_scope' => 'tenant',
                'workspace_type' => 'all',
                'permissions' => [
                    'dashboard.hr', 'employees.view', 'employees.create_edit', 'employees.manage',
                    'employees.view_salary', 'employees.view_bank', 'documents.view_sensitive',
                    'offboarding.finalize', 'departments.manage',
                    'attendance.view_all', 'schedule.manage',
                    'leave.approve_l1', 'leave.review_hr', 'leave.approve_final', 'claim.approve_l1',
                    'payroll.view', 'recruitment.assist', 'recruitment.manage',
                    'workspace.view_all', 'workspace.manage_division', 'performance.review_team',
                    'roles.manage', 'approvals.configure', 'settings.manage',
                ],
            ],
            [
                'slug' => 'hr_staff',
                'name' => 'HR Staff',
                'description' => 'Operasional HR harian: administrasi data karyawan, absensi, proses pengajuan, rekrutmen & dokumen onboarding (tanpa akses kebijakan, konfigurasi & approval final).',
                'badge_color' => 'blue',
                'portal_access' => 'management',
                'default_scope' => 'tenant',
                'workspace_type' => 'all',
                'permissions' => [
                    'dashboard.hr', 'employees.view', 'employees.create_edit',
                    'attendance.view_all', 'leave.review_hr', 'recruitment.assist',
                ],
            ],
            [
                'slug' => 'finance_payroll',
                'name' => 'Finance / Payroll',
                'description' => 'Payroll, klaim/reimbursement, kompensasi karyawan, rekonsiliasi, laporan keuangan & tagihan SaaS.',
                'badge_color' => 'emerald',
                'portal_access' => 'management',
                'default_scope' => 'tenant',
                'workspace_type' => 'all',
                'permissions' => [
                    'dashboard.finance', 'employees.view', 'employees.view_salary', 'employees.view_bank',
                    'attendance.view_all', 'claim.approve_final', 'payroll.view', 'payroll.manage',
                    'reports.finance', 'billing.manage',
                ],
            ],
            [
                'slug' => 'office_manager',
                'name' => 'Manager Kantor',
                'description' => 'Pimpin tim perkantoran, pembagian tugas/proyek, request lintas divisi, approval L1 & evaluasi kinerja tim.',
                'badge_color' => 'amber',
                'portal_access' => 'management',
                'default_scope' => 'department',
                'workspace_type' => 'office',
                'permissions' => [
                    'dashboard.team', 'attendance.view_team', 'leave.approve_l1', 'claim.approve_l1',
                    'workspace.manage_division', 'projects.manage', 'projects.participate',
                    'requests.cross_division', 'performance.review_team',
                ],
            ],
            [
                'slug' => 'factory_supervisor',
                'name' => 'Mandor Pabrik',
                'description' => 'Operasional pabrik: shift & absensi, instruksi kerja, checklist produksi, laporan kendala, serah terima & approval L1.',
                'badge_color' => 'amber',
                'portal_access' => 'management',
                'default_scope' => 'department',
                'workspace_type' => 'factory',
                'permissions' => [
                    'dashboard.factory', 'attendance.view_team', 'leave.approve_l1', 'claim.approve_l1',
                    'workspace.manage_division', 'performance.review_team',
                    'factory.instructions', 'factory.checklist', 'factory.issues', 'factory.handover',
                ],
            ],
            [
                'slug' => 'office_employee',
                'name' => 'Karyawan Kantor',
                'description' => 'Tugas pribadi/tim, proyek divisi kantor, request lintas divisi, dan layanan mandiri karyawan (ESS).',
                'badge_color' => 'slate',
                'portal_access' => 'employee',
                'default_scope' => 'self',
                'workspace_type' => 'office',
                'permissions' => [
                    'projects.participate', 'requests.cross_division',
                ],
            ],
            [
                'slug' => 'factory_operator',
                'name' => 'Operator Pabrik',
                'description' => 'Instruksi kerja shift, checklist produksi, laporan output/kendala, serah terima shift, dan ESS sederhana.',
                'badge_color' => 'slate',
                'portal_access' => 'employee',
                'default_scope' => 'self',
                'workspace_type' => 'factory',
                'permissions' => [
                    'factory.execute_checklist', 'factory.issues', 'factory.handover',
                ],
            ],
        ];
    }
}
