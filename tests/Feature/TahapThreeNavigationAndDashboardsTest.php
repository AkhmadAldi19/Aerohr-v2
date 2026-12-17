<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapThreeNavigationAndDashboardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_and_role_specific_navigation_and_distinct_dashboards_for_all_10_roles(): void
    {
        $scenarios = [
            [
                'email' => 'superadmin@aerohr.id',
                'expected_url' => '/superadmin',
                'must_see_menus' => ['Ringkasan', 'Manajemen Tenant', 'Langganan &amp; Tagihan', 'Pengaturan Platform', 'Monitoring Sistem'],
                'must_not_see' => ['Manajemen Payroll', 'Instruksi Kerja'],
                'dashboard_marker' => 'Superadmin SaaS Panel',
            ],
            [
                'email' => 'owner@nusantara.id',
                'expected_url' => '/app',
                'must_see_menus' => ['Dashboard Eksekutif', 'Struktur Organisasi', 'Manajemen Karyawan', 'Pusat Persetujuan', 'Kinerja &amp; Proyek', 'Kontrol Perusahaan'],
                'must_not_see' => ['Monitoring Sistem', 'Checklist Produksi'],
                'dashboard_marker' => 'Executive Monitoring &amp; Decision Center',
            ],
            [
                'email' => 'hr@nusantara.id',
                'expected_url' => '/app',
                'must_see_menus' => ['Dashboard HR', 'Manajemen Karyawan', 'Absensi &amp; Jadwal', 'Cuti &amp; Pengajuan', 'Rekrutmen &amp; Onboarding', 'Kompensasi &amp; Benefit', 'Kinerja &amp; Pengembangan', 'Administrasi HR'],
                'must_not_see' => ['Monitoring Sistem', 'Serah Terima Shift'],
                'dashboard_marker' => 'HR Governance &amp; Operations',
            ],
            [
                'email' => 'hrstaff@nusantara.id',
                'expected_url' => '/hr-workspace',
                'must_see_menus' => ['Ruang Kerja HR', 'Administrasi Karyawan', 'Tugas Rekrutmen', 'Tugas Onboarding', 'Administrasi Absensi', 'Administrasi Dokumen', 'Permintaan Lintas Divisi'],
                'must_not_see' => ['Administrasi HR', 'Manajemen Payroll', 'Kontrol Perusahaan'],
                'dashboard_marker' => 'HR Workspace &amp; Review Operasional',
            ],
            [
                'email' => 'finance@nusantara.id',
                'expected_url' => '/app',
                'must_see_menus' => ['Dashboard Keuangan', 'Manajemen Payroll', 'Klaim &amp; Reimbursement', 'Kompensasi Karyawan', 'Laporan Keuangan', 'Permintaan Lintas Divisi'],
                'must_not_see' => ['Administrasi HR', 'Kontrol Perusahaan', 'Checklist Produksi'],
                'dashboard_marker' => 'Finance &amp; Payroll Control',
            ],
            [
                'email' => 'manager@nusantara.id',
                'expected_url' => '/app',
                'must_see_menus' => ['Dashboard Tim', 'Manajemen Tim', 'Pusat Persetujuan', 'Tugas Tim', 'Permintaan Lintas Divisi', 'Kinerja Tim'],
                'must_not_see' => ['Manajemen Payroll', 'Serah Terima Shift', 'Administrasi HR'],
                'dashboard_marker' => 'Team Dashboard',
            ],
            [
                'email' => 'mandor@nusantara.id',
                'expected_url' => '/app',
                'must_see_menus' => ['Manajemen Shift', 'Instruksi Kerja', 'Checklist Produksi', 'Monitoring Produksi', 'Laporan Kendala &amp; K3', 'Serah Terima Shift', 'Pusat Persetujuan'],
                'must_not_see' => ['Manajemen Payroll', 'Tugas Tim', 'Administrasi HR'],
                'dashboard_marker' => 'Factory Shift Management',
            ],
            [
                'email' => 'staff@nusantara.id',
                'expected_url' => '/ess',
                'must_see_menus' => ['Beranda', 'Tugas Saya', 'Permintaan Tim', 'Proyek', 'Pengajuan Saya', 'Gaji &amp; Benefit', 'Aktivitas &amp; Kinerja', 'Profil Saya'],
                'must_not_see' => ['Instruksi Kerja', 'Checklist Produksi', 'Manajemen Payroll'],
                'dashboard_marker' => 'My Tasks Aktif',
            ],
            [
                'email' => 'operator@nusantara.id',
                'expected_url' => '/ess',
                'must_see_menus' => ['Instruksi Kerja', 'Checklist Produksi', 'Laporan Masalah', 'Keselamatan K3', 'Serah Terima Shift', 'Pengajuan Saya', 'Slip Gaji'],
                'must_not_see' => ['>Proyek<', 'Tugas Saya', 'Manajemen Payroll'],
                'dashboard_marker' => 'Mode Pabrik / Lapangan (Ringkas)',
            ],
            [
                'email' => 'pelamar@email.com',
                'expected_url' => '/career',
                'must_see_menus' => ['Karier &amp; Lamaran', 'Profil Kandidat', 'Jadwal Interview'],
                'must_not_see' => ['Manajemen Payroll', 'Tugas Saya', 'Checklist Produksi'],
                'dashboard_marker' => 'Portal Karir Pelamar',
            ],
        ];

        foreach ($scenarios as $s) {
            auth()->logout();
            $loginResp = $this->post('/login', [
                'email' => $s['email'],
                'password' => 'password',
            ]);
            $loginResp->assertRedirect(url($s['expected_url']));

            $page = $this->get($s['expected_url'])->assertOk();
            $page->assertSee($s['dashboard_marker'], false);

            foreach ($s['must_see_menus'] as $menu) {
                $page->assertSee($menu, false);
            }
            foreach ($s['must_not_see'] as $forbiddenMenu) {
                $page->assertDontSee($forbiddenMenu, false);
            }
        }

        // Verify Superadmin System Monitoring page also loads cleanly
        auth()->logout();
        $this->post('/login', ['email' => 'superadmin@aerohr.id', 'password' => 'password'])->assertRedirect();
        $this->get(route('superadmin.monitoring'))->assertOk()->assertSee('Pemantauan Kesehatan');
    }
}
