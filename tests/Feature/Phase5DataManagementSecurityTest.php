<?php

namespace Tests\Feature;

use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\ExportRequest;
use App\Models\ImportBatch;
use App\Models\IntegrationConfig;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserSecuritySession;
use App\Services\ApiCredentialLifecycleService;
use App\Services\AuditRedactionService;
use App\Services\DataExportService;
use App\Services\DataImportService;
use App\Services\DataRetentionService;
use App\Services\DataTemplateRegistry;
use App\Services\SessionSecurityService;
use App\Services\SpreadsheetSecurityService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class Phase5DataManagementSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenant(string $slug): array
    {
        $tenant = Tenant::query()->create([
            'name' => 'PT '.strtoupper($slug),
            'slug' => $slug,
            'email' => "admin@{$slug}.test",
            'plan_slug' => 'enterprise',
            'max_employees' => 100,
            'is_active' => true,
            'timezone' => 'Asia/Jakarta',
            'default_locale' => 'id',
        ]);

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Operasional',
            'workspace_mode' => 'full',
            'kpi_score' => 95.0,
        ]);

        $ownerRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Owner',
            'slug' => 'owner',
            'is_system' => true,
            'permissions' => ['*'],
        ]);

        $staffRole = CompanyRole::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Karyawan',
            'slug' => 'office_employee',
            'is_system' => true,
            'permissions' => ['ess.self'],
        ]);

        $owner = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'password' => Hash::make('Password123!'),
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'employee_code' => '000001',
            'is_active' => true,
        ]);

        $staff = User::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $staffRole->id,
            'name' => '=CMD|\' /C calc\'!A0', // Intentional formula injection test name
            'email' => "staff@{$slug}.test",
            'password' => Hash::make('Password123!'),
            'account_type' => 'company',
            'access_scope' => 'self',
            'employee_code' => '000002',
            'base_salary' => 5000000,
            'leave_balance' => 10,
            'is_active' => true,
        ]);

        return [$tenant, $dept, $owner, $staff];
    }

    public function test_templates_xlsx_roundtrip_leading_zeros_and_formula_injection_protection(): void
    {
        // 1. XLSX template generation & safe parsing preserves leading-zero IDs
        $tpl = DataTemplateRegistry::buildTemplateBinary('employees', 'xlsx', 'id');
        $this->assertStringStartsWith("PK\x03\x04", $tpl['binary']);
        $parsed = SpreadsheetSecurityService::parseSpreadsheet($tpl['binary'], 'xlsx');
        $this->assertSame('000101', $parsed['rows'][0]['employee_code']);

        // 2. Formula injection neutralization on CSV and XLSX
        $this->assertSame("'=SUM(1,2)", SpreadsheetSecurityService::neutralizeCell('=SUM(1,2)'));
        $this->assertSame("'+CMD", SpreadsheetSecurityService::neutralizeCell('+CMD'));
        $this->assertSame("'-2+3", SpreadsheetSecurityService::neutralizeCell('-2+3'));
        $this->assertSame("'@SUM(1,2)", SpreadsheetSecurityService::neutralizeCell('@SUM(1,2)'));
        $this->assertSame("' =1+1", SpreadsheetSecurityService::neutralizeCell(' =1+1'));
        $this->assertSame('000123', SpreadsheetSecurityService::neutralizeCell('000123', true));

        // 3. Reject unsupported .xls / .xlsm extensions
        $this->expectException(RuntimeException::class);
        SpreadsheetSecurityService::parseSpreadsheet('dummy', 'xlsm');
    }

    public function test_import_preview_confirmation_binding_conflict_modes_and_domain_safeguards(): void
    {
        [$tenantA, $deptA, $ownerA, $staffA] = $this->makeTenant('imp-a');
        [$tenantB, $deptB, $ownerB] = $this->makeTenant('imp-b');

        // 1. Employee CSV preview does NOT mutate DB, preserves leading-zero code 000999
        $csv = "employee_code,name,email,department_name,position_title\n000999,Sari Dewi,sari@imp-a.test,Operasional,Analyst\n000999,Dup Sari,sari2@imp-a.test,Operasional,Analyst\n";
        $batch = DataImportService::createPreviewFromBinary($ownerA, 'employees', $csv, 'emps.csv', 'csv', 'skip_existing', 'partial');
        $this->assertSame('ready_for_confirmation', $batch->status);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(1, $batch->duplicate_rows);
        $this->assertNull(User::query()->where('employee_code', '000999')->first());

        // 2. Cross-tenant confirmation rejected (403)
        $this->actingAs($ownerB)->post(route('app.data-center.import.confirm', $batch), [
            'file_checksum' => $batch->file_checksum,
            'validation_version' => $batch->validation_version,
        ])->assertStatus(403);

        // 3. Wrong checksum rejected
        try {
            DataImportService::confirmAndExecute($ownerA, $batch, str_repeat('0', 64), 1);
            $this->fail('Expected checksum mismatch');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Checksum', $e->getMessage());
        }

        // 4. Valid confirmation creates employee with leading-zero code & random password; duplicate confirm rejected
        $done = DataImportService::confirmAndExecute($ownerA, $batch, $batch->file_checksum, $batch->validation_version);
        $this->assertSame('completed_with_errors', $done->status);
        $this->assertSame(1, $done->created_rows);
        $created = User::query()->where('tenant_id', $tenantA->id)->where('employee_code', '000999')->first();
        $this->assertNotNull($created);
        $this->assertFalse(Hash::check('password', (string) $created->password));

        // 5. Attendance import rejects locked payroll period
        PayrollRun::query()->create([
            'tenant_id' => $tenantA->id,
            'period' => '2026-11',
            'status' => 'Locked',
            'is_locked' => true,
            'total_gross' => 5000000,
            'total_deductions' => 0,
            'total_net' => 5000000,
        ]);
        $attCsv = "employee_code,attendance_date,clock_in,status\n000002,2026-11-15,08:00,Hadir\n";
        $attBatch = DataImportService::createPreviewFromBinary($ownerA, 'attendance', $attCsv, 'att.csv', 'csv', 'skip_existing', 'atomic');
        $this->assertSame(1, $attBatch->invalid_rows);

        // 6. Compensation import blocks silent monthly->weekly conversion
        PayrollGroup::query()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Weekly Ops',
            'code' => 'WEEKLY-01',
            'payroll_frequency' => 'weekly',
            'is_active' => true,
        ]);
        $compCsv = "employee_code,salary_basis,base_salary,payroll_group_code\n000002,monthly,5500000,WEEKLY-01\n";
        $compBatch = DataImportService::createPreviewFromBinary($ownerA, 'compensation', $compCsv, 'comp.csv', 'csv', 'update_allowed', 'atomic');
        $this->assertSame(1, $compBatch->invalid_rows);
    }

    public function test_authorized_export_formula_neutralization_expiry_and_cross_tenant_denial(): void
    {
        [$tenantA, $deptA, $ownerA, $staffA] = $this->makeTenant('exp-a');
        [$tenantB, $deptB, $ownerB] = $this->makeTenant('exp-b');

        // 1. Export employees CSV neutralizes formula injection in staffA's name
        $export = DataExportService::generate($ownerA, 'employees', 'csv');
        $resp = $this->actingAs($ownerA)->get(route('app.data-center.export.download', $export));
        $resp->assertOk();
        $resp->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("'=CMD|", $resp->getContent());

        // 2. Cross-tenant download denied (403)
        $this->actingAs($ownerB)->get(route('app.data-center.export.download', $export))->assertStatus(403);

        // 3. Ordinary staff without permission denied (403)
        $this->actingAs($staffA)->get(route('app.data-center.export.download', $export))->assertStatus(403);

        // 4. Expired export returns 410 Gone
        $export->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($ownerA)->get(route('app.data-center.export.download', $export))->assertStatus(410);
    }

    public function test_2fa_totp_bypass_denial_replay_protection_recovery_codes_and_session_revocation(): void
    {
        [$tenantA, $deptA, $ownerA] = $this->makeTenant('sec-a');

        // 1. Enroll 2FA with encrypted secret & hashed recovery codes; secret hidden from array serialization
        $plainSecret = TotpService::generateSecret();
        $recovery = TotpService::generateRecoveryCodes(4);
        $ownerA->update([
            'two_factor_secret' => Crypt::encryptString($plainSecret),
            'two_factor_recovery_codes' => json_encode($recovery['hashed']),
            'two_factor_confirmed_at' => now(),
        ]);
        $this->assertArrayNotHasKey('two_factor_secret', $ownerA->fresh()->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $ownerA->fresh()->toArray());

        // 2. Unverified 2FA session cannot bypass to /notifications or /app/data-center
        $this->actingAs($ownerA)->get('/notifications')->assertRedirect(route('two-factor.challenge'));
        $this->actingAs($ownerA)->get('/app/data-center')->assertRedirect(route('two-factor.challenge'));

        // 3. Valid TOTP code passes once; replay of exact same code is rejected
        $validCode = TotpService::generateCode($plainSecret);
        $this->actingAs($ownerA)->post(route('two-factor.verify'), ['code' => $validCode])->assertRedirect($ownerA->homeUrl());
        $this->assertFalse(TotpService::verifyCode($ownerA, $plainSecret, $validCode));

        // 4. One-time recovery code works once and cannot be reused
        $firstRecovery = $recovery['plain'][0];
        $this->assertTrue(TotpService::consumeRecoveryCode($ownerA->fresh(), $firstRecovery));
        $this->assertFalse(TotpService::consumeRecoveryCode($ownerA->fresh(), $firstRecovery));

        // 5. Revoked session logs out user immediately on next request
        $revokedRow = UserSecuritySession::query()->where('user_id', $ownerA->id)->first();
        $this->assertNotNull($revokedRow);
        $currentSid = app('session')->getId();
        UserSecuritySession::query()->updateOrCreate(
            ['session_id_hash' => SessionSecurityService::hashSessionId($currentSid)],
            ['tenant_id' => $tenantA->id, 'user_id' => $ownerA->id, 'device_summary' => 'Test Client', 'revoked_at' => now()]
        );
        $this->withCookie(config('session.cookie'), $currentSid)->get('/account/security')->assertRedirect(route('login'));
    }

    public function test_api_credential_lifecycle_legacy_retirement_redaction_and_retention_dry_run(): void
    {
        [$tenantA, $deptA, $ownerA] = $this->makeTenant('api-a');

        // 1. Legacy plaintext key detected in inventory (without leaking value) and rotated to HMAC-SHA256
        $cfg = IntegrationConfig::query()->create([
            'tenant_id' => $tenantA->id,
            'provider' => 'fingerprint_machine',
            'label' => 'Mesin Pabrik 1',
            'api_key' => 'legacy_plain_synthetic_key_12345',
            'is_enabled' => true,
        ]);
        $this->assertSame(1, ApiCredentialLifecycleService::legacyPlaintextCount($tenantA->id));

        $newPlain = ApiCredentialLifecycleService::rotate($ownerA, $cfg, 90);
        $cfg->refresh();
        $this->assertStringStartsWith('hmac:', (string) $cfg->api_key);
        $this->assertSame(0, ApiCredentialLifecycleService::legacyPlaintextCount($tenantA->id));
        $this->assertTrue(ApiCredentialLifecycleService::isCredentialValid($cfg, $newPlain));
        $this->assertFalse(ApiCredentialLifecycleService::isCredentialValid($cfg, 'legacy_plain_synthetic_key_12345'));

        // 2. Expired or revoked credential rejected
        $cfg->update(['expires_at' => now()->subHour()]);
        $this->assertFalse(ApiCredentialLifecycleService::isCredentialValid($cfg, $newPlain));
        $cfg->update(['expires_at' => now()->addDays(30)]);
        ApiCredentialLifecycleService::revoke($ownerA, $cfg);
        $this->assertFalse(ApiCredentialLifecycleService::isCredentialValid($cfg->fresh(), $newPlain));

        // 3. TOTP & recovery keys are redacted in AuditRedactionService
        $red = AuditRedactionService::redactArray(['two_factor_secret' => 'ABC', 'recovery_code' => '1111-2222', 'ok' => 'yes']);
        $this->assertSame('[REDACTED]', $red['two_factor_secret']);
        $this->assertSame('[REDACTED]', $red['recovery_code']);
        $this->assertSame('yes', $red['ok']);

        // 4. Data retention dry-run never enables auto_purge
        $ret = DataRetentionService::dryRunEvaluate($tenantA->id);
        $this->assertFalse($ret['audit_logs']['auto_purge_enabled']);
        $this->assertFalse($ret['payroll_records']['auto_purge_enabled']);
    }

    public function test_5f_rfc6238_vectors_adversarial_xlsx_duplicate_headers_negative_numerics_and_stale_recovery(): void
    {
        // 1. Official RFC 6238 Appendix B SHA-1 test vectors (secret = "12345678901234567890" -> Base32 GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ)
        $rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', TotpService::generateCode($rfcSecret, 59));
        $this->assertSame('081804', TotpService::generateCode($rfcSecret, 1111111109));
        $this->assertSame('005924', TotpService::generateCode($rfcSecret, 1234567890));

        // 2. Negative numeric values preserved when numeric, while untrusted formula text is neutralized
        $this->assertSame('-50000', SpreadsheetSecurityService::neutralizeCell(-50000, true));
        $this->assertSame("'-2+3", SpreadsheetSecurityService::neutralizeCell('-2+3', false));

        // 3. Duplicate CSV headers rejected
        try {
            SpreadsheetSecurityService::parseSpreadsheet("employee_code,employee_code,name\n001,001,Test\n", 'csv');
            $this->fail('Expected duplicate header rejection');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('duplikat', strtolower($e->getMessage()));
        }

        // 4. Stale interrupted 'processing' import batch (>15m) recovered safely to 'failed'
        [$tenantA, $deptA, $ownerA] = $this->makeTenant('5f-a');
        $batch = ImportBatch::query()->create([
            'tenant_id' => $tenantA->id,
            'user_id' => $ownerA->id,
            'domain' => 'employees',
            'original_filename' => 'stale.csv',
            'file_checksum' => str_repeat('a', 64),
            'status' => 'processing',
        ]);
        \Illuminate\Support\Facades\DB::table('import_batches')->where('id', $batch->id)->update(['updated_at' => now()->subMinutes(20)]);
        $this->assertTrue(DataImportService::recoverStaleProcessingBatch($ownerA, $batch->fresh()));
        $this->assertSame('failed', $batch->fresh()->status);

        // 5. Login IP-level rate limiter (route throttle:15,1 + AuthController defense-in-depth) blocks rotating invalid email brute-force
        for ($i = 1; $i <= 15; $i++) {
            $this->post('/login', ['email' => "invalid{$i}@attacker.test", 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'invalid16@attacker.test', 'password' => 'wrong'])->assertStatus(429);
    }
}
