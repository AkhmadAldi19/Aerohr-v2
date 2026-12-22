<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class Phase7KDashboardVisualEnhancementTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_kpi_card_handles_values_accents_states_and_safe_links(): void
    {
        $html = Blade::render('<x-dashboard.kpi-primary label="Total Karyawan" :value="0" icon="users" accent="blue" description="Staf aktif" href="/app/employees" />');
        $this->assertStringContainsString('data-kpi-card="primary"', $html);
        $this->assertStringContainsString('Total Karyawan', $html);
        $this->assertStringContainsString('>0<', preg_replace('/\s+/', '', $html));
        $this->assertStringContainsString('href="/app/employees"', $html);

        // Null value shows unavailable '—', never silently 0; href="#" must NOT render an anchor
        $unavail = Blade::render('<x-dashboard.kpi-primary label="Komitmen Payroll" :value="null" accent="purple" href="#" />');
        $this->assertStringContainsString('—', $unavail);
        $this->assertStringContainsString('Data belum tersedia', $unavail);
        $this->assertStringNotContainsString('href="#"', $unavail);

        // Loading and error states
        $loading = Blade::render('<x-dashboard.kpi-primary label="Loading Test" :loading="true" />');
        $this->assertStringContainsString('animate-pulse', $loading);
        $err = Blade::render('<x-dashboard.kpi-primary label="Error Test" error="Gagal memuat metrik" />');
        $this->assertStringContainsString('role="alert"', $err);
        $this->assertStringContainsString('Gagal memuat metrik', $err);
    }

    public function test_standard_kpi_card_distinguishes_zero_vs_unavailable_and_allowlists_icons(): void
    {
        $zeroHtml = Blade::render('<x-dashboard.kpi-standard label="Insiden K3" :value="0" icon="shield-alert" accent="green" status="Aman" />');
        $this->assertStringContainsString('data-kpi-card="standard"', $zeroHtml);
        $this->assertStringContainsString('Aman', $zeroHtml);
        $this->assertStringNotContainsString('Data tidak tersedia', $zeroHtml);

        $nullHtml = Blade::render('<x-dashboard.kpi-standard label="Target Belum Ada" :value="null" icon="unknown-evil-icon" accent="orange" />');
        $this->assertStringContainsString('—', $nullHtml);
        $this->assertStringContainsString('Data tidak tersedia', $nullHtml);
        $this->assertStringContainsString('aria-hidden="true"', $nullHtml);
    }

    public function test_progress_kpi_card_handles_linear_circular_over_target_and_zero_denominator(): void
    {
        // 25/100 linear
        $lin = Blade::render('<x-dashboard.kpi-progress label="Progress Shift" :actual="25" :target="100" unit="unit" variant="linear" accent="cyan" />');
        $this->assertStringContainsString('data-kpi-card="progress"', $lin);
        $this->assertStringContainsString('role="progressbar"', $lin);
        $this->assertStringContainsString('width: 25%', $lin);
        $this->assertStringContainsString('25%', $lin);

        // 125/100 over-target: preserves true 125% while clamping visual bar to 100%
        $over = Blade::render('<x-dashboard.kpi-progress label="Output Produksi" :actual="125" :target="100" unit="unit" variant="linear" accent="green" />');
        $this->assertStringContainsString('125%', $over);
        $this->assertStringContainsString('Melebihi Target', $over);
        $this->assertStringContainsString('width: 100%', $over);

        // Circular 100/100
        $circ = Blade::render('<x-dashboard.kpi-progress label="Tenant Aktif" :actual="5" :target="5" unit="tenant" variant="circular" accent="green" />');
        $this->assertStringContainsString('data-kpi-variant="circular"', $circ);
        $this->assertStringContainsString('100%', $circ);

        // 0/0 and missing denominator: NEVER fake 100%, shows explicit unavailable state
        $zeroDenom = Blade::render('<x-dashboard.kpi-progress label="Target Kosong" :actual="0" :target="0" empty-label="Target shift belum ditetapkan" />');
        $this->assertStringContainsString('Target shift belum ditetapkan', $zeroDenom);
        $this->assertStringNotContainsString('role="progressbar"', $zeroDenom);
        $this->assertStringNotContainsString('100%', $zeroDenom);
    }

    public function test_all_ten_role_dashboards_render_kpi_cards_with_strict_tenant_and_role_isolation(): void
    {
        $t1 = Tenant::create(['name' => 'PT Visual Alpha', 'slug' => 'visual-alpha', 'email' => 'alpha@aerohr.test', 'is_active' => true, 'max_employees' => 50]);
        $t2 = Tenant::create(['name' => 'PT Visual Beta Secret', 'slug' => 'visual-beta', 'email' => 'beta@aerohr.test', 'is_active' => true, 'max_employees' => 50]);

        $deptOffice = Department::create(['tenant_id' => $t1->id, 'name' => 'Operasional Kantor', 'workspace_mode' => 'office', 'kpi_score' => 88]);
        $deptFactory = Department::create(['tenant_id' => $t1->id, 'name' => 'Produksi Pabrik', 'workspace_mode' => 'field', 'kpi_score' => 92]);

        $roleConfigs = [
            'owner' => ['Owner', 'tenant', ['*'], '/app', $deptOffice->id],
            'hr_manager' => ['HR Manager', 'tenant', ['employees.view', 'employees.manage', 'recruitment.manage', 'recruitment.assist', 'settings.manage'], '/app', $deptOffice->id],
            'hr_staff' => ['HR Staff', 'tenant', ['employees.view', 'recruitment.assist'], '/app', $deptOffice->id],
            'finance_payroll' => ['Finance & Payroll', 'tenant', ['payroll.manage', 'payroll.view', 'billing.manage'], '/app', $deptOffice->id],
            'office_manager' => ['Manager Kantor', 'department', ['employees.view', 'tasks.manage'], '/app', $deptOffice->id],
            'factory_supervisor' => ['Mandor Pabrik', 'department', ['factory.instructions', 'factory.checklist', 'factory.handover'], '/app', $deptFactory->id],
            'office_employee' => ['Karyawan Kantor', 'self', ['employees.view'], '/ess', $deptOffice->id],
            'factory_operator' => ['Operator Pabrik', 'self', ['factory.execute_checklist'], '/ess', $deptFactory->id],
        ];

        $users = [];
        foreach ($roleConfigs as $slug => [$label, $scope, $perms, $url, $deptId]) {
            $role = CompanyRole::create([
                'tenant_id' => $t1->id,
                'name' => $label,
                'slug' => $slug,
                'default_scope' => $scope,
                'permissions' => $perms,
            ]);
            $users[$slug] = [
                'user' => User::create([
                    'tenant_id' => $t1->id,
                    'department_id' => $deptId,
                    'company_role_id' => $role->id,
                    'account_type' => 'company',
                    'name' => "User {$label}",
                    'email' => "{$slug}@alpha.test",
                    'password' => bcrypt('Secret123!'),
                    'base_salary' => 10000000,
                    'is_active' => true,
                ]),
                'url' => $url,
            ];
        }

        // Superadmin
        $sa = User::create(['account_type' => 'superadmin', 'name' => 'Superadmin', 'email' => 'sa@aerohr.test', 'password' => bcrypt('Secret123!'), 'is_active' => true]);
        $this->actingAs($sa)->get('/superadmin')
            ->assertOk()
            ->assertSee('data-kpi-card="primary"', false)
            ->assertSee('data-kpi-card="progress"', false);

        // All 8 company roles
        foreach ($users as $slug => $cfg) {
            $resp = $this->actingAs($cfg['user'])->get($cfg['url'])->assertOk();
            $resp->assertSee('data-kpi-card=', false);
            // Cross-tenant isolation: Tenant B name must NEVER appear in Tenant A dashboards
            $resp->assertDontSee('PT Visual Beta Secret');
            if ($slug === 'hr_staff') {
                $resp->assertSee('HR Staff Dashboard');
                $resp->assertDontSee('Komitmen Payroll Bulanan');
            }
            if ($slug === 'factory_operator') {
                $resp->assertSee('data-kpi-card="factory-action"', false);
                $resp->assertDontSee('📋');
                $resp->assertDontSee('⚠️');
            }
        }

        // Candidate (Pelamar)
        $cand = User::create(['account_type' => 'applicant', 'name' => 'Pelamar Uji', 'email' => 'cand@example.test', 'password' => bcrypt('Secret123!'), 'is_active' => true]);
        $this->actingAs($cand)->get('/career')
            ->assertOk()
            ->assertSee('Portal Karir Pelamar')
            ->assertSee('data-kpi-card="primary"', false)
            ->assertDontSee('Komitmen Payroll Bulanan')
            ->assertDontSee('PT Visual Beta Secret');
    }

    public function test_kpi_components_block_unsafe_url_schemes_escape_xss_and_clamp_aria_valuenow(): void
    {
        // Unsafe URL schemes, protocol-relative URLs, control chars & untrusted external origins must NEVER render an anchor tag
        foreach ([
            'javascript:alert(1)',
            "  JaVaScRiPt:alert(1)",
            "\x00javascript:alert(1)",
            'data:text/html,<script>alert(1)</script>',
            'vbscript:msgbox(1)',
            '//evil.example/phish',
            'https://evil.example/phish',
            '#',
        ] as $badUrl) {
            $p = Blade::render('<x-dashboard.kpi-primary label="Uji URL" :value="5" :href="$u" />', ['u' => $badUrl]);
            $s = Blade::render('<x-dashboard.kpi-standard label="Uji URL" :value="5" :href="$u" />', ['u' => $badUrl]);
            $g = Blade::render('<x-dashboard.kpi-progress label="Uji URL" :actual="5" :target="10" :href="$u" />', ['u' => $badUrl]);
            $this->assertStringNotContainsString('<a ', $p);
            $this->assertStringNotContainsString('<a ', $s);
            $this->assertStringNotContainsString('<a ', $g);
        }

        // XSS payload in label/description must be strictly HTML-escaped
        $xss = Blade::render('<x-dashboard.kpi-standard :label="$lbl" :value="1" :description="$desc" />', [
            'lbl' => '<script>window.pwn=1</script>',
            'desc' => '<img src=x onerror=alert(1)>',
        ]);
        $this->assertStringNotContainsString('<script>window.pwn=1</script>', $xss);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $xss);
        $this->assertStringContainsString('&lt;script&gt;', $xss);

        // Over-target progress keeps aria-valuenow within [0, 100] while preserving truthful 125% in aria-valuetext
        $over = Blade::render('<x-dashboard.kpi-progress label="Output" :actual="125" :target="100" unit="unit" variant="circular" />');
        $this->assertStringContainsString('aria-valuenow="100"', $over);
        $this->assertStringContainsString('aria-valuetext="125 dari 100 unit (125%)"', $over);
    }
}
