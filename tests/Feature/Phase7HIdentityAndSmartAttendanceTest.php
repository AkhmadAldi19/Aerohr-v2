<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\AttendanceMethodPolicy;
use App\Models\CompanyRole;
use App\Models\OfficeLocation;
use App\Models\PendingAttendanceVerification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendancePolicyResolver;
use App\Services\EmployeeIdentityCardService;
use App\Services\EmployeePhotoService;
use App\Services\PricingSimulationService;
use App\Services\SmartAttendanceService;
use App\Support\LocalQrGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class Phase7HIdentityAndSmartAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private function tinyValidPng(): string
    {
        $im = imagecreatetruecolor(32, 32);
        $bg = imagecolorallocate($im, 11, 19, 43);
        imagefill($im, 0, 0, $bg);
        ob_start();
        imagepng($im);
        $bin = (string) ob_get_clean();
        imagedestroy($im);

        return $bin;
    }

    /**
     * @return array{tenant: Tenant, owner: User, employee: User, otherTenant: Tenant, otherOwner: User, superadmin: User}
     */
    private function seedTwoTenants(): array
    {
        $t1 = Tenant::query()->create(['name' => 'PT Alpha Demo', 'slug' => 'alpha-7h', 'email' => 'a@alpha.test', 'is_active' => true, 'timezone' => 'Asia/Jakarta']);
        $t2 = Tenant::query()->create(['name' => 'PT Beta Demo', 'slug' => 'beta-7h', 'email' => 'b@beta.test', 'is_active' => true, 'timezone' => 'Asia/Jakarta']);

        $rOwner1 = CompanyRole::query()->create(['tenant_id' => $t1->id, 'name' => 'Owner', 'slug' => 'owner', 'portal_access' => 'app', 'default_scope' => 'tenant', 'workspace_type' => 'office', 'permissions' => ['employees.manage', 'attendance.manage', 'settings.manage'], 'is_system' => true]);
        $rEmp1 = CompanyRole::query()->create(['tenant_id' => $t1->id, 'name' => 'Karyawan', 'slug' => 'office_employee', 'portal_access' => 'ess', 'default_scope' => 'self', 'workspace_type' => 'office', 'permissions' => ['ess.access'], 'is_system' => true]);
        $rOwner2 = CompanyRole::query()->create(['tenant_id' => $t2->id, 'name' => 'Owner', 'slug' => 'owner', 'portal_access' => 'app', 'default_scope' => 'tenant', 'workspace_type' => 'office', 'permissions' => ['employees.manage', 'attendance.manage', 'settings.manage'], 'is_system' => true]);

        $owner1 = User::query()->create(['tenant_id' => $t1->id, 'company_role_id' => $rOwner1->id, 'name' => 'Owner Alpha', 'email' => 'owner@alpha.test', 'password' => Hash::make('StrongPass123!'), 'account_type' => 'company', 'access_scope' => 'tenant', 'is_active' => true]);
        $emp1 = User::query()->create(['tenant_id' => $t1->id, 'company_role_id' => $rEmp1->id, 'name' => 'Budi Alpha', 'email' => 'budi@alpha.test', 'password' => Hash::make('StrongPass123!'), 'account_type' => 'company', 'access_scope' => 'self', 'employee_code' => 'EMP-701', 'position_title' => 'Staff IT', 'is_active' => true]);
        $owner2 = User::query()->create(['tenant_id' => $t2->id, 'company_role_id' => $rOwner2->id, 'name' => 'Owner Beta', 'email' => 'owner@beta.test', 'password' => Hash::make('StrongPass123!'), 'account_type' => 'company', 'access_scope' => 'tenant', 'is_active' => true]);
        $sa = User::query()->create(['name' => 'Platform SA', 'email' => 'sa7h@aerohr.test', 'password' => Hash::make('StrongPass123!'), 'account_type' => 'superadmin', 'is_active' => true]);

        return ['tenant' => $t1, 'owner' => $owner1, 'employee' => $emp1, 'otherTenant' => $t2, 'otherOwner' => $owner2, 'superadmin' => $sa];
    }

    public function test_official_photo_validation_private_storage_and_cross_tenant_isolation(): void
    {
        Storage::fake('local');
        $ctx = $this->seedTwoTenants();

        // Reject SVG & PHP script payloads
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '<?php echo 1; ?>', 'not-an-image'] as $bad) {
            try {
                EmployeePhotoService::validateImagePayload($bad);
                $this->fail('Expected malicious/invalid image payload to be rejected');
            } catch (RuntimeException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }

        // Valid PNG stores main + thumb privately
        $stored = EmployeePhotoService::storeOfficialPhoto($ctx['owner'], $ctx['employee'], $this->tinyValidPng(), false);
        Storage::disk('local')->assertExists($stored['photo_path']);
        Storage::disk('local')->assertExists($stored['thumb_path']);
        $this->assertSame('approved', $stored['status']);

        // Same-tenant owner & employee can view private photo
        $this->actingAs($ctx['owner'])
            ->get(route('app.employees.photo.serve', ['member' => $ctx['employee']->id, 'variant' => 'thumb']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Cross-tenant owner & Superadmin CANNOT access private employee photo
        $this->actingAs($ctx['otherOwner'])
            ->get(route('app.employees.photo.serve', ['member' => $ctx['employee']->id, 'variant' => 'thumb']))
            ->assertStatus(403);
        $this->actingAs($ctx['superadmin'])
            ->get(route('app.employees.photo.serve', ['member' => $ctx['employee']->id, 'variant' => 'thumb']))
            ->assertStatus(403);
    }

    public function test_digital_id_card_lifecycle_local_qr_and_minimum_disclosure_public_verify(): void
    {
        $ctx = $this->seedTwoTenants();

        $first = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $this->assertStringStartsWith('AEROID-', $first['plain_token']);
        $this->assertSame('active', $first['card']->status);

        // Local QR SVG generator produces offline SVG without external URLs
        $svg = LocalQrGenerator::svg(route('public.verify-id', ['token' => $first['plain_token']]));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('data-qr-local="1"', $svg);
        $this->assertStringNotContainsString('chart.googleapis.com', $svg);

        // Public verification uses minimum disclosure (hides employee name by default), no-store, noindex, zero attendance created
        $pub = $this->get(route('public.verify-id', ['token' => $first['plain_token']]));
        $pub->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($ctx['tenant']->name)
            ->assertDontSee($ctx['employee']->name);
        $this->assertSame(0, AttendanceLog::withoutTenantScope()->count());

        // Reissuing card atomically invalidates prior active card
        $second = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $this->assertSame('replaced', $first['card']->fresh()->status);
        $this->assertSame('active', $second['card']->status);

        // Revoking card invalidates public verification
        EmployeeIdentityCardService::revokeCard($ctx['owner'], $second['card'], 'Kartu hilang');
        $revokedPayload = EmployeeIdentityCardService::publicVerificationPayload($second['plain_token']);
        $this->assertFalse($revokedPayload['valid']);
        $this->assertSame('revoked', $revokedPayload['status']);
    }

    public function test_attendance_policy_precedence_prevents_downgrading_required_method(): void
    {
        $ctx = $this->seedTwoTenants();

        // Default legacy policy keeps personal_selfie enabled and disables two_step until configured
        $defaultPol = AttendancePolicyResolver::resolveForEmployee($ctx['employee']);
        $this->assertTrue(AttendancePolicyResolver::isMethodPermitted($defaultPol, 'personal_selfie'));
        $this->assertFalse(AttendancePolicyResolver::isMethodPermitted($defaultPol, 'two_step_qr_selfie_gps'));

        // Company requires Two-Step Attendance
        AttendanceMethodPolicy::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'scope_type' => 'company',
            'enabled_methods' => ['two_step_qr_selfie_gps', 'qr_card_only', 'personal_selfie'],
            'required_method' => 'two_step_qr_selfie_gps',
            'is_active' => true,
        ]);

        // Employee-level override tries to downgrade required_method to weaker qr_card_only -> MUST NOT weaken!
        AttendanceMethodPolicy::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'scope_type' => 'employee',
            'scope_id' => $ctx['employee']->id,
            'enabled_methods' => ['two_step_qr_selfie_gps', 'qr_card_only'],
            'required_method' => 'qr_card_only',
            'is_active' => true,
        ]);

        $resolved = AttendancePolicyResolver::resolveForEmployee($ctx['employee']);
        $this->assertSame('two_step_qr_selfie_gps', $resolved['required_method']);
        $this->assertTrue(AttendancePolicyResolver::isMethodPermitted($resolved, 'two_step_qr_selfie_gps'));
        $this->assertFalse(AttendancePolicyResolver::isMethodPermitted($resolved, 'qr_card_only'));
    }

    public function test_two_step_attendance_device_auth_geofence_expiry_replay_and_isolation(): void
    {
        Storage::fake('local');
        $ctx = $this->seedTwoTenants();

        $loc = OfficeLocation::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'name' => 'HQ Jakarta',
            'latitude' => -6.2000000,
            'longitude' => 106.8166667,
            'radius_meters' => 150,
            'is_active' => true,
        ]);

        AttendanceMethodPolicy::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'scope_type' => 'company',
            'enabled_methods' => ['two_step_qr_selfie_gps', 'qr_card_only'],
            'required_method' => 'two_step_qr_selfie_gps',
            'geofence_radius_m' => 150,
            'max_gps_accuracy_m' => 100,
            'verification_timeout_min' => 5,
            'is_active' => true,
        ]);

        $issued = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $enrolled = SmartAttendanceService::enrollDevice($ctx['owner'], 'Tablet Lobby', 'Lobby Lt 1', $loc->id);

        // 1. Unauthenticated / wrong secret kiosk scan rejected (401)
        $this->postJson(route('kiosk.scan'), ['qr_token' => $issued['plain_token']], [
            'X-Aero-Device-Code' => $enrolled['device']->device_code,
            'X-Aero-Device-Secret' => 'WRONG-SECRET',
        ])->assertStatus(401);

        // 2. Valid kiosk scan creates atomic pending verification + returns fast acknowledgment
        $scan1 = $this->postJson(route('kiosk.scan'), [
            'qr_token' => $issued['plain_token'],
            'method' => 'two_step_qr_selfie_gps',
        ], [
            'X-Aero-Device-Code' => $enrolled['device']->device_code,
            'X-Aero-Device-Secret' => $enrolled['plain_secret'],
        ])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('mode', 'pending');

        $verId = $scan1->json('verification_id');
        $firstExp = $scan1->json('expires_at');

        // 3. Repeated scan recovers existing pending verification WITHOUT extending expires_at
        $scan2 = $this->postJson(route('kiosk.scan'), [
            'qr_token' => $issued['plain_token'],
            'method' => 'two_step_qr_selfie_gps',
        ], [
            'X-Aero-Device-Code' => $enrolled['device']->device_code,
            'X-Aero-Device-Secret' => $enrolled['plain_secret'],
        ])->assertOk()->assertJsonPath('reused', true);
        $this->assertSame($verId, $scan2->json('verification_id'));
        $this->assertSame($firstExp, $scan2->json('expires_at'));

        // Pending verification has NOT created official attendance yet
        $this->assertSame(0, AttendanceLog::withoutTenantScope()->count());

        $verification = PendingAttendanceVerification::withoutTenantScope()->findOrFail($verId);

        // 4. Cross-employee / cross-tenant completion rejected
        try {
            SmartAttendanceService::completePendingVerification($ctx['otherOwner'], $verification, $this->tinyValidPng(), -6.2000000, 106.8166667, 15);
            $this->fail('Expected cross-tenant completion to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bukan milik akun Anda', $e->getMessage());
        }

        // 5. Low GPS accuracy rejected
        try {
            SmartAttendanceService::completePendingVerification($ctx['employee'], $verification, $this->tinyValidPng(), -6.2000000, 106.8166667, 500);
            $this->fail('Expected low GPS accuracy to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Akurasi GPS terlalu rendah', $e->getMessage());
        }

        // 6. Valid selfie + in-geofence GPS completes atomically & writes canonical AttendanceLog
        $log = SmartAttendanceService::completePendingVerification($ctx['employee'], $verification, $this->tinyValidPng(), -6.2000500, 106.8166667, 18);
        $this->assertSame('two_step_qr_selfie_gps', $log->attendance_method);
        $this->assertSame('verified', $log->verification_status);
        $this->assertNotNull($log->scanned_at);
        $this->assertNotNull($log->verification_completed_at);
        // Official photo remains untouched by attendance selfie
        $this->assertNull($ctx['employee']->fresh()->official_photo_path);

        // 7. Replay / double completion rejected atomically (still exactly 1 AttendanceLog)
        try {
            SmartAttendanceService::completePendingVerification($ctx['employee'], $verification->fresh(), $this->tinyValidPng(), -6.2000500, 106.8166667, 18);
            $this->fail('Expected replay completion to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('completed', $e->getMessage());
        }
        $this->assertSame(1, AttendanceLog::withoutTenantScope()->count());

        // 8. Revoked device rejected on subsequent scans
        SmartAttendanceService::revokeDevice($ctx['owner'], $enrolled['device']);
        $this->postJson(route('kiosk.scan'), ['qr_token' => $issued['plain_token']], [
            'X-Aero-Device-Code' => $enrolled['device']->device_code,
            'X-Aero-Device-Secret' => $enrolled['plain_secret'],
        ])->assertStatus(401);
    }

    public function test_optional_hardware_and_installation_service_simulator_isolation(): void
    {
        $res = PricingSimulationService::simulateOptionalHardwareServices([
            ['charge_type' => 'one_time_hardware', 'quantity' => 2, 'unit_price_idr' => 2500000, 'unit_cost_idr' => 1800000],
            ['charge_type' => 'one_time_installation', 'quantity' => 2, 'unit_price_idr' => 750000, 'unit_cost_idr' => 300000],
            ['charge_type' => 'monthly_addon', 'quantity' => 2, 'unit_price_idr' => 150000, 'unit_cost_idr' => 25000],
        ]);

        $this->assertSame(5000000, $res['one_time_hardware_revenue']);
        $this->assertSame(1500000, $res['one_time_installation_revenue']);
        $this->assertSame(300000, $res['recurring_addon_revenue']);
        $this->assertSame(3600000, $res['hardware_procurement_cost']);
        $this->assertSame(600000, $res['installation_cost']);
        $this->assertSame(50000, $res['maintenance_cost']);
        $this->assertSame(6800000, $res['total_service_revenue']);
        $this->assertSame(4250000, $res['total_service_cost']);
        $this->assertSame(2550000, $res['estimated_gross_profit']);
    }

    public function test_photo_removal_id_card_presets_and_method_c_two_step_without_gps(): void
    {
        Storage::fake('local');
        $ctx = $this->seedTwoTenants();

        // 1. Photo upload & authorized removal (cross-tenant removal blocked 403)
        $stored = EmployeePhotoService::storeOfficialPhoto($ctx['owner'], $ctx['employee'], $this->tinyValidPng(), false);
        $this->actingAs($ctx['otherOwner'])
            ->delete(route('app.employees.photo.remove', $ctx['employee']))
            ->assertStatus(403);
        $this->actingAs($ctx['owner'])
            ->delete(route('app.employees.photo.remove', $ctx['employee']))
            ->assertRedirect();
        Storage::disk('local')->assertMissing($stored['photo_path']);
        $this->assertNull($ctx['employee']->fresh()->official_photo_path);

        // 2. Three structured ID Card presets exist & branding resolves cleanly
        $presets = EmployeeIdentityCardService::templatePresets();
        $this->assertArrayHasKey('corporate_professional', $presets);
        $this->assertArrayHasKey('modern_minimalist', $presets);
        $this->assertArrayHasKey('industrial_workforce', $presets);

        // 3. Method C (two_step_qr_selfie) completes with selfie only (no GPS required)
        AttendanceMethodPolicy::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'scope_type' => 'company',
            'enabled_methods' => ['two_step_qr_selfie', 'two_step_qr_selfie_gps'],
            'verification_timeout_min' => 5,
            'id_card_branding' => ['preset' => 'industrial_workforce', 'layout' => 'portrait', 'footer_text' => 'PT Alpha Plant'],
            'is_active' => true,
        ]);
        $branding = EmployeeIdentityCardService::brandingForTenant($ctx['tenant']->id);
        $this->assertSame('industrial_workforce', $branding['preset']);
        $this->assertSame('portrait', $branding['layout']);

        $card = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $dev = SmartAttendanceService::enrollDevice($ctx['owner'], 'Gate Plant A', 'Gate A');
        $scan = SmartAttendanceService::handleKioskScan($dev['device'], $card['plain_token'], 'two_step_qr_selfie');
        $ver = PendingAttendanceVerification::withoutTenantScope()->findOrFail($scan['verification_id']);
        $log = SmartAttendanceService::completePendingVerification($ctx['employee'], $ver, $this->tinyValidPng(), null, null, null);
        $this->assertSame('two_step_qr_selfie', $log->attendance_method);
        $this->assertSame('verified', $log->verification_status);
    }

    public function test_public_no_referrer_and_authorized_qr_verification_isolation(): void
    {
        $ctx = $this->seedTwoTenants();
        $issued = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);

        // Public verification enforces no-referrer, no-store, noindex and hides employee name
        $this->get(route('public.verify-id', ['token' => $issued['plain_token']]))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee($ctx['employee']->name);

        // Authorized same-tenant owner sees full identity details
        $this->actingAs($ctx['owner'])
            ->get(route('app.identity.verify', ['token' => $issued['plain_token']]))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee($ctx['employee']->name)
            ->assertSee($ctx['employee']->employee_code);

        // Unauthorized regular employee, cross-tenant owner, and Superadmin are denied
        $this->actingAs($ctx['employee'])
            ->get(route('app.identity.verify', ['token' => $issued['plain_token']]))
            ->assertStatus(403);
        $this->actingAs($ctx['otherOwner'])
            ->get(route('app.identity.verify', ['token' => $issued['plain_token']]))
            ->assertStatus(404);
        $this->actingAs($ctx['superadmin'])
            ->get(route('app.identity.verify', ['token' => $issued['plain_token']]))
            ->assertStatus(403);
    }

    public function test_effective_timestamp_policy_scan_vs_completion_and_revocation_expiry_guards(): void
    {
        Storage::fake('local');
        $ctx = $this->seedTwoTenants();
        $card = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $dev = SmartAttendanceService::enrollDevice($ctx['owner'], 'Gate Timestamps', 'Lobby');

        $scanTime = \Illuminate\Support\Carbon::parse('2026-12-21 07:58:00', 'Asia/Jakarta');
        $completeTime = \Illuminate\Support\Carbon::parse('2026-12-21 08:02:00', 'Asia/Jakarta');

        // 1. Scan Time Policy: scan 07:58, complete 08:02 -> effective clock_in_at = 07:58
        $verScan = PendingAttendanceVerification::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'user_id' => $ctx['employee']->id,
            'employee_identity_card_id' => $card['card']->id,
            'attendance_device_id' => $dev['device']->id,
            'token_hash' => hash('sha256', 'tx-scan-policy'),
            'action' => 'check_in',
            'method' => 'two_step_qr_selfie',
            'status' => 'pending',
            'scanned_at' => $scanTime,
            'expires_at' => $completeTime->copy()->addMinutes(5),
            'policy_snapshot' => ['effective_timestamp_policy' => 'scan_time'],
        ]);

        \Illuminate\Support\Carbon::setTestNow($completeTime);
        $log1 = SmartAttendanceService::completePendingVerification($ctx['employee'], $verScan, $this->tinyValidPng());
        $this->assertSame('07:58:00', $log1->clock_in_at->setTimezone('Asia/Jakarta')->format('H:i:s'));
        $this->assertSame('08:02:00', $log1->verification_completed_at->setTimezone('Asia/Jakarta')->format('H:i:s'));

        // 2. Completion Time Policy: scan 07:58, complete 08:02 on next day -> effective clock_in_at = 08:02
        $scanTime2 = \Illuminate\Support\Carbon::parse('2026-12-22 07:58:00', 'Asia/Jakarta');
        $completeTime2 = \Illuminate\Support\Carbon::parse('2026-12-22 08:02:00', 'Asia/Jakarta');
        $verComp = PendingAttendanceVerification::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'user_id' => $ctx['employee']->id,
            'employee_identity_card_id' => $card['card']->id,
            'attendance_device_id' => $dev['device']->id,
            'token_hash' => hash('sha256', 'tx-comp-policy'),
            'action' => 'check_in',
            'method' => 'two_step_qr_selfie',
            'status' => 'pending',
            'scanned_at' => $scanTime2,
            'expires_at' => $completeTime2->copy()->addMinutes(5),
            'policy_snapshot' => ['effective_timestamp_policy' => 'completion_time'],
        ]);
        \Illuminate\Support\Carbon::setTestNow($completeTime2);
        $log2 = SmartAttendanceService::completePendingVerification($ctx['employee'], $verComp, $this->tinyValidPng());
        $this->assertSame('08:02:00', $log2->clock_in_at->setTimezone('Asia/Jakarta')->format('H:i:s'));

        // 3. Expired verification rejected & never creates attendance
        $verExp = PendingAttendanceVerification::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'user_id' => $ctx['employee']->id,
            'employee_identity_card_id' => $card['card']->id,
            'attendance_device_id' => $dev['device']->id,
            'token_hash' => hash('sha256', 'tx-expired'),
            'action' => 'check_in',
            'method' => 'two_step_qr_selfie',
            'status' => 'pending',
            'scanned_at' => $completeTime2->copy()->subMinutes(10),
            'expires_at' => $completeTime2->copy()->subMinute(),
            'policy_snapshot' => ['effective_timestamp_policy' => 'scan_time'],
        ]);
        try {
            SmartAttendanceService::completePendingVerification($ctx['employee'], $verExp, $this->tinyValidPng());
            $this->fail('Expected expired verification to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Batas waktu verifikasi', $e->getMessage());
        }
        $this->assertSame('expired', $verExp->fresh()->status);

        // 4. Device revoked while pending blocks completion
        $verDevRev = PendingAttendanceVerification::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'user_id' => $ctx['employee']->id,
            'employee_identity_card_id' => $card['card']->id,
            'attendance_device_id' => $dev['device']->id,
            'token_hash' => hash('sha256', 'tx-dev-revoked'),
            'action' => 'check_in',
            'method' => 'two_step_qr_selfie',
            'status' => 'pending',
            'scanned_at' => $completeTime2,
            'expires_at' => $completeTime2->copy()->addMinutes(5),
            'policy_snapshot' => ['effective_timestamp_policy' => 'scan_time'],
        ]);
        SmartAttendanceService::revokeDevice($ctx['owner'], $dev['device']);
        try {
            SmartAttendanceService::completePendingVerification($ctx['employee'], $verDevRev->fresh('device'), $this->tinyValidPng());
            $this->fail('Expected revoked device during pending to block completion');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Perangkat scanner telah dicabut', $e->getMessage());
        }

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_qr_kiosk_selfie_layered_rate_limits_and_transaction_rollback_recovery(): void
    {
        Storage::fake('local');
        $ctx = $this->seedTwoTenants();

        AttendanceMethodPolicy::query()->create([
            'tenant_id' => $ctx['tenant']->id,
            'scope_type' => 'company',
            'enabled_methods' => ['qr_kiosk_selfie', 'two_step_qr_selfie_gps'],
            'is_active' => true,
        ]);

        $card = EmployeeIdentityCardService::issueCard($ctx['owner'], $ctx['employee']);
        $dev1 = SmartAttendanceService::enrollDevice($ctx['owner'], 'Kiosk Tablet 1', 'Lobby');
        $dev2 = SmartAttendanceService::enrollDevice($ctx['owner'], 'Kiosk Tablet 2', 'Gate 2');

        // 1. Session-only (no device headers) rejected 401 with strict 30/min IP limit
        $this->actingAs($ctx['owner'])
            ->postJson(route('kiosk.scan'), ['qr_token' => $card['plain_token'], 'method' => 'qr_kiosk_selfie'])
            ->assertStatus(401)
            ->assertHeader('X-RateLimit-Limit', '30');

        // 2. Valid device scan gets device-specific 120/min bucket & returns kiosk_selfie challenge
        $scan = $this->postJson(route('kiosk.scan'), [
            'qr_token' => $card['plain_token'],
            'method' => 'qr_kiosk_selfie',
        ], [
            'X-Aero-Device-Code' => $dev1['device']->device_code,
            'X-Aero-Device-Secret' => $dev1['plain_secret'],
        ])->assertOk()
            ->assertHeader('X-RateLimit-Limit', '120')
            ->assertJsonPath('mode', 'kiosk_selfie');

        $verId = $scan->json('verification_id');
        $challenge = $scan->json('kiosk_challenge_token');
        $ver = PendingAttendanceVerification::withoutTenantScope()->findOrFail($verId);

        // 3. Cross-device completion rejected
        try {
            SmartAttendanceService::completeKioskSelfie($dev2['device'], $ver, $challenge, $this->tinyValidPng());
            $this->fail('Expected cross-device kiosk selfie completion to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak cocok dengan perangkat', $e->getMessage());
        }

        // 4. Simulated DB transaction failure after claim -> atomic rollback leaves pending & deletes orphan selfie
        AttendanceLog::creating(function (): void {
            throw new RuntimeException('Simulated DB failure before AttendanceLog commit');
        });
        try {
            SmartAttendanceService::completeKioskSelfie($dev1['device'], $ver->fresh(), $challenge, $this->tinyValidPng());
            $this->fail('Expected simulated DB failure to throw');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Simulated DB failure', $e->getMessage());
        } finally {
            AttendanceLog::flushEventListeners();
        }
        $this->assertSame('pending', $ver->fresh()->status);
        $this->assertSame(0, AttendanceLog::withoutTenantScope()->count());

        // 5. Safe retry succeeds cleanly after rollback & single-use replay rejected
        $log = SmartAttendanceService::completeKioskSelfie($dev1['device'], $ver->fresh(), $challenge, $this->tinyValidPng());
        $this->assertSame('qr_kiosk_selfie', $log->attendance_method);
        $this->assertSame('completed', $ver->fresh()->status);
        $this->assertSame(1, AttendanceLog::withoutTenantScope()->count());

        try {
            SmartAttendanceService::completeKioskSelfie($dev1['device'], $ver->fresh(), $challenge, $this->tinyValidPng());
            $this->fail('Expected single-use kiosk selfie replay to be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('completed', $e->getMessage());
        }
    }

    public function test_bounded_transient_lock_retry_and_permanent_exception_classification(): void
    {
        // 1. Transient SQLite lock recovers on attempt 3
        $attempts = 0;
        $result = SmartAttendanceService::runWithTransientLockRetry(function () use (&$attempts): string {
            $attempts++;
            if ($attempts < 3) {
                throw new RuntimeException('SQLSTATE[HY000]: General error: 5 database is locked');
            }

            return 'recovered';
        }, 5, 5);
        $this->assertSame('recovered', $result);
        $this->assertSame(3, $attempts);

        // 2. Retry budget exhausted throws controlled 503 message without raw SQL leakage
        $exhaustAttempts = 0;
        try {
            SmartAttendanceService::runWithTransientLockRetry(function () use (&$exhaustAttempts): void {
                $exhaustAttempts++;
                throw new RuntimeException('SQLSTATE[HY000]: General error: 5 database is locked (SQL: insert into secret_table)');
            }, 3, 5);
            $this->fail('Expected controlled 503 RuntimeException when retry budget is exhausted');
        } catch (RuntimeException $e) {
            $this->assertSame(503, $e->getCode());
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
            $this->assertStringNotContainsString('secret_table', $e->getMessage());
        }
        $this->assertSame(3, $exhaustAttempts);

        // 3. Permanent / authorization error is NEVER retried (executes exactly once)
        $permAttempts = 0;
        try {
            SmartAttendanceService::runWithTransientLockRetry(function () use (&$permAttempts): void {
                $permAttempts++;
                throw new RuntimeException('Kartu identitas telah dicabut.');
            }, 5, 5);
            $this->fail('Expected permanent business error to propagate immediately');
        } catch (RuntimeException $e) {
            $this->assertSame('Kartu identitas telah dicabut.', $e->getMessage());
        }
        $this->assertSame(1, $permAttempts);

        // 4. Wall-clock elapsed retry budget stops early even if maxAttempts not reached (FV-01)
        $budgetAttempts = 0;
        try {
            SmartAttendanceService::runWithTransientLockRetry(function () use (&$budgetAttempts): void {
                $budgetAttempts++;
                usleep(25000); // 25ms
                throw new RuntimeException('SQLSTATE[HY000]: General error: 5 database is locked');
            }, 10, 5, 20);
            $this->fail('Expected wall-clock budget cap to stop retries with 503');
        } catch (RuntimeException $e) {
            $this->assertSame(503, $e->getCode());
        }
        $this->assertSame(1, $budgetAttempts);
    }
}
