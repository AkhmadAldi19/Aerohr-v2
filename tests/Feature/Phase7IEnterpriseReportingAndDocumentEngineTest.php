<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\CompanyDocumentSetting;
use App\Models\Department;
use App\Models\EmployeeIdentityCard;
use App\Models\OfficialDocument;
use App\Models\CompanyRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DocumentLifecycleService;
use App\Services\DocumentNumberingService;
use App\Services\EmployeeIdentityCardService;
use App\Services\EmployeePhotoService;
use App\Services\EnterpriseReportRegistry;
use App\Services\PdfRenderingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser as PdfParser;
use Tests\TestCase;

class Phase7IEnterpriseReportingAndDocumentEngineTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantWithUsers(string $slug): array
    {
        $tenant = Tenant::create([
            'name' => "PT {$slug} Nusantara",
            'slug' => $slug,
            'email' => "info@{$slug}.test",
            'plan' => 'enterprise',
            'max_employees' => 500,
            'is_active' => true,
            'timezone' => 'Asia/Jakarta',
            'enabled_modules' => ['employees', 'attendance', 'leave', 'overtime', 'payroll', 'recruitment', 'tasks', 'projects', 'factory_operations', 'performance', 'reports_basic', 'reports_advanced', 'ess'],
        ]);

        $dept = Department::create(['tenant_id' => $tenant->id, 'name' => 'Engineering', 'code' => 'ENG']);

        $ownerRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'Owner', 'slug' => 'owner', 'default_scope' => 'tenant', 'permissions' => ['*'], 'is_system' => true]);
        $hrRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'HR Manager', 'slug' => 'hr_manager', 'default_scope' => 'tenant', 'permissions' => ['employees.view', 'employees.create_edit', 'employees.manage', 'recruitment.manage'], 'is_system' => true]);
        $staffRole = CompanyRole::create(['tenant_id' => $tenant->id, 'name' => 'Karyawan Kantor', 'slug' => 'employee', 'default_scope' => 'self', 'permissions' => [], 'is_system' => true]);

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $ownerRole->id,
            'name' => "Owner {$slug}",
            'email' => "owner@{$slug}.test",
            'password' => Hash::make('Secret123!'),
            'account_type' => 'company',
            'role' => 'owner',
            'employee_code' => strtoupper($slug).'-001',
            'position_title' => 'Director',
            'is_active' => true,
        ]);

        $hr = User::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $hrRole->id,
            'name' => "HR {$slug}",
            'email' => "hr@{$slug}.test",
            'password' => Hash::make('Secret123!'),
            'account_type' => 'company',
            'role' => 'hr_manager',
            'employee_code' => strtoupper($slug).'-002',
            'position_title' => 'HR Manager',
            'is_active' => true,
        ]);

        $emp = User::create([
            'tenant_id' => $tenant->id,
            'department_id' => $dept->id,
            'company_role_id' => $staffRole->id,
            'name' => "Budi Santoso {$slug}",
            'email' => "budi@{$slug}.test",
            'password' => Hash::make('Secret123!'),
            'account_type' => 'company',
            'role' => 'employee',
            'employee_code' => strtoupper($slug).'-003',
            'position_title' => 'Senior Engineer',
            'base_salary' => 15000000,
            'bank_name' => 'BCA',
            'bank_account' => '1234567890',
            'is_active' => true,
        ]);

        return [$tenant, $dept, $owner, $hr, $emp];
    }

    private function tinyPng(): string
    {
        $im = imagecreatetruecolor(80, 80);
        $c = imagecolorallocate($im, 0, 102, 255);
        imagefilledrectangle($im, 0, 0, 79, 79, $c);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    public function test_enterprise_reporting_center_preview_pdf_xlsx_csv_and_consistency(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantWithUsers('alpha');

        AttendanceLog::create([
            'tenant_id' => $tenant->id,
            'user_id' => $emp->id,
            'attendance_date' => now()->toDateString(),
            'clock_in_at' => now()->setTime(8, 0),
            'status' => 'Hadir',
            'verification_status' => 'verified',
        ]);

        // Reporting center index
        $this->actingAs($owner)->get('/app/reports')->assertOk()->assertSee('Employee Report')->assertSee('Executive Summary Report');

        // Print Preview
        $this->actingAs($owner)->get('/app/reports/employees/preview?preset=modern_professional&paper=F4')
            ->assertOk()
            ->assertSee("Budi Santoso alpha");

        // Actual PDF download across all 4 presets + F4 paper size
        foreach (['corporate_formal', 'modern_professional', 'minimalist', 'black_and_white'] as $preset) {
            $resp = $this->actingAs($owner)->get("/app/reports/employees/pdf?preset={$preset}&paper=F4");
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('Content-Type'));
            $binary = (string) $resp->getContent();
            $this->assertStringStartsWith('%PDF-', $binary);

            $pdf = (new PdfParser())->parseContent($binary);
            $text = $pdf->getText();
            $this->assertStringContainsString('PT alpha Nusantara', $text);
            $this->assertStringContainsString('Budi Santoso alpha', $text);
        }

        // CSV & XLSX export + formula injection neutralization
        $emp->forceFill(['name' => '=CMD|calc!A0'])->save();
        $csvResp = $this->actingAs($owner)->get('/app/reports/export/employees?format=csv');
        $csvResp->assertOk();
        $this->assertStringContainsString("'=CMD|calc!A0", (string) $csvResp->getContent());

        $xlsxResp = $this->actingAs($owner)->get('/app/reports/export/employees?format=xlsx');
        $xlsxResp->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxResp->headers->get('Content-Type'));

        // Unauthorized employee blocked from payroll/employee reports
        $this->actingAs($emp)->get('/app/reports/payroll/pdf')->assertStatus(403);
        $this->actingAs($emp)->get('/app/reports/employees/pdf')->assertStatus(403);
    }

    public function test_pdf_large_row_limit_and_invalid_date_filter_rejected(): void
    {
        [$tenant, $dept, $owner] = $this->makeTenantWithUsers('limitco');

        // Invalid date range rejected with 422
        $this->actingAs($owner)->get('/app/reports/attendance/pdf?date_from=2026-12-31&date_to=2026-12-01')->assertStatus(422);

        // Enforce configurable max_pdf_rows limit (no silent truncation)
        config(['aerohr.limits.max_pdf_rows' => 10]);
        for ($i = 1; $i <= 12; $i++) {
            AttendanceLog::create([
                'tenant_id' => $tenant->id,
                'user_id' => $owner->id,
                'attendance_date' => now()->subDays($i)->toDateString(),
                'status' => 'Hadir',
            ]);
        }
        $this->actingAs($owner)->get('/app/reports/attendance/pdf')->assertStatus(422);
    }

    public function test_official_document_lifecycle_numbering_approval_immutability_versioning_and_qr(): void
    {
        [$tenantA, $deptA, $ownerA, $hrA, $empA] = $this->makeTenantWithUsers('docco');
        [$tenantB, $deptB, $ownerB] = $this->makeTenantWithUsers('otherco');

        // Configure tenant A document numbering format
        CompanyDocumentSetting::create([
            'tenant_id' => $tenantA->id,
            'legal_name' => 'PT Docco Enterprise Tbk',
            'company_code' => 'DOC',
            'number_format' => '{SEQ}/{TYPE}/{COMPANY_CODE}/{ROMAN_MONTH}/{YEAR}',
            'number_reset_policy' => 'annual',
            'sequence_padding' => 4,
            'default_preset' => 'corporate_formal',
        ]);

        // 1. Draft does NOT consume official document number
        $draft = DocumentLifecycleService::createDraft($hrA, [
            'document_type' => 'surat_keterangan_kerja',
            'employee_id' => $empA->id,
            'effective_date' => '2026-12-21',
        ]);
        $this->assertNull($draft->document_number);
        $this->assertSame('draft', $draft->status);
        $this->assertDatabaseCount('document_number_sequences', 0);

        // 2. Submit for approval
        $submitted = DocumentLifecycleService::submitForApproval($hrA, $draft);
        $this->assertSame('pending_approval', $submitted->status);

        // 3. Anti-self-approval enforced for non-owner preparer
        $this->expectException(RuntimeException::class);
        try {
            DocumentLifecycleService::approve($hrA, $submitted);
        } finally {
            // 4. Owner approves & issues -> atomic number allocated, PDF stored privately, QR verified
            $approved = DocumentLifecycleService::approve($ownerA, $submitted->fresh());
            $this->assertSame('approved', $approved->status);

            $issued = DocumentLifecycleService::issue($ownerA, $approved);
            $doc = $issued['document'];
            $plainToken = $issued['plain_verification_token'];

            $this->assertSame('issued', $doc->status);
            $this->assertStringStartsWith('0001/SKK/DOC/', (string) $doc->document_number);
            $this->assertNotEmpty($doc->pdf_sha256);
            $this->assertTrue(Storage::disk('local')->exists((string) $doc->pdf_path));

            // Parse actual issued PDF binary
            $pdfBytes = (string) Storage::disk('local')->get((string) $doc->pdf_path);
            $this->assertStringStartsWith('%PDF-', $pdfBytes);
            $parsedText = (new PdfParser())->parseContent($pdfBytes)->getText();
            $this->assertStringContainsString('PT Docco Enterprise Tbk', $parsedText);
            $this->assertStringContainsString((string) $doc->document_number, $parsedText);

            // Public QR verification shows minimal valid metadata, no salary/bank leakage
            $pubResp = $this->get("/verify-doc/{$plainToken}");
            $pubResp->assertOk()->assertSee('TERVERIFIKASI')->assertSee('PT Docco Enterprise Tbk')->assertDontSee('15000000')->assertDontSee('1234567890');
            $this->assertStringContainsString('no-store', (string) $pubResp->headers->get('Cache-Control'));

            // Cross-tenant download blocked (403)
            $this->actingAs($ownerB)->get("/app/documents/{$doc->id}/download")->assertStatus(403);

            // Revision v2 marks v1 superseded upon issuance
            $revDraft = DocumentLifecycleService::createRevision($hrA, $doc);
            $this->assertSame(2, $revDraft->version);
            DocumentLifecycleService::submitForApproval($hrA, $revDraft);
            DocumentLifecycleService::approve($ownerA, $revDraft->fresh());
            $revIssued = DocumentLifecycleService::issue($ownerA, $revDraft->fresh());
            $this->assertStringStartsWith('0002/SKK/DOC/', (string) $revIssued['document']->document_number);
            $this->assertSame('superseded', $doc->fresh()->status);

            // Voiding v2 revokes its QR verification immediately
            DocumentLifecycleService::voidDocument($ownerA, $revIssued['document'], 'Koreksi administratif');
            $voidVerify = DocumentLifecycleService::resolvePublicVerification($revIssued['plain_verification_token']);
            $this->assertFalse($voidVerify['valid']);
            $this->assertSame('voided', $voidVerify['status']);
        }
    }

    public function test_employee_biodata_pdf_digital_id_card_single_and_batch_and_offering_letter(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantWithUsers('idco');

        // Store private official photo
        EmployeePhotoService::storeOfficialPhoto($owner, $emp, $this->tinyPng());
        $cardRes = EmployeeIdentityCardService::issueCard($owner, $emp);
        $originalHash = $cardRes['card']->token_hash;

        // 1. Employee Biodata PDF (must NOT leak salary/bank by default)
        $bioResp = $this->actingAs($owner)->get("/app/employees/{$emp->id}/biodata-pdf?variant=formal");
        $bioResp->assertOk();
        $bioText = (new PdfParser())->parseContent((string) $bioResp->getContent())->getText();
        $this->assertStringContainsString('Budi Santoso idco', $bioText);
        $this->assertStringNotContainsString('1234567890', $bioText);
        $this->assertStringNotContainsString('15000000', $bioText);

        // 2. Single CR80 ID Card PDF (must NOT rotate active card token!)
        $idResp = $this->actingAs($owner)->get("/app/employees/{$emp->id}/id-card/pdf?mode=cr80&layout=landscape");
        $idResp->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $idResp->getContent());
        $this->assertSame($originalHash, EmployeeIdentityCard::find($cardRes['card']->id)->token_hash);

        // 3. Batch A4 ID Card Sheet PDF
        $batchResp = $this->actingAs($owner)->post('/app/id-cards/batch-pdf', [
            'employee_ids' => [$owner->id, $emp->id],
            'layout' => 'landscape',
            'crop_marks' => true,
        ]);
        $batchResp->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $batchResp->getContent());

        // 4. Offering Letter Foundation (Confidential — public verify masks title & hides compensation)
        $offerDraft = DocumentLifecycleService::createDraft($hr, [
            'document_type' => 'offering_letter',
            'candidate_name' => 'Rina Putri',
            'vacancy_title' => 'Staff Accountant',
            'compensation' => 'Rp 18.500.000 / bulan',
            'start_date' => '2027-01-10',
            'offer_valid_until' => '2027-01-05',
        ]);
        DocumentLifecycleService::submitForApproval($hr, $offerDraft);
        DocumentLifecycleService::approve($owner, $offerDraft->fresh());
        $offerIssued = DocumentLifecycleService::issue($owner, $offerDraft->fresh());
        $pubOffer = DocumentLifecycleService::resolvePublicVerification($offerIssued['plain_verification_token']);
        $this->assertTrue($pubOffer['valid']);
        $this->assertSame('Dokumen Rahasia (Confidential)', $pubOffer['document_type']);
        $this->assertStringNotContainsString('18.500.000', json_encode($pubOffer));
    }

    public function test_security_guards_reject_template_injection_unknown_placeholders_and_ssrf_paths(): void
    {
        [$tenant, $dept, $owner, $hr] = $this->makeTenantWithUsers('secco');

        // Template / PHP / Blade injection blocked
        try {
            DocumentLifecycleService::validateSafeText('Hello <?php system("id"); ?>');
            $this->fail('Expected PHP injection to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // Unknown placeholder blocked
        try {
            DocumentLifecycleService::validateSafeText('Hello {secret_env_key}');
            $this->fail('Expected unknown placeholder to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }

        // Invalid numbering format rejected
        try {
            DocumentNumberingService::validateFormat('{UNKNOWN}/{SEQ}');
            $this->fail('Expected invalid numbering placeholder to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak diizinkan', $e->getMessage());
        }

        // Path traversal & remote URL image resolution blocked (returns null)
        $this->assertNull(PdfRenderingService::safeTenantImageDataUri((int) $tenant->id, '../../.env'));
        $this->assertNull(PdfRenderingService::safeTenantImageDataUri((int) $tenant->id, 'http://169.254.169.254/latest/meta-data/'));
        $this->assertNull(PdfRenderingService::safeTenantImageDataUri((int) $tenant->id, 'private/tenants/999999/photos/other.jpg'));
    }

    public function test_dompdf_adversarial_renderer_blocks_file_protocol_script_and_cleans_temp_dir(): void
    {
        foreach ([
            '<html><body><img src="file:///etc/passwd"></body></html>',
            '<html><body><img src="phar:///tmp/evil.phar"></body></html>',
            '<html><body><script>alert(1)</script></body></html>',
            '<html><body><?php echo "owned"; ?></body></html>',
        ] as $malicious) {
            try {
                PdfRenderingService::renderHtml($malicious);
                $this->fail('Expected adversarial HTML payload to be blocked.');
            } catch (RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }

        // Benign render with remote URL img (allowedProtocols = data:// only) must not leak remote/canary content and cleans up temp dir
        $tmpRoot = storage_path('app/private/pdf_tmp');
        $beforeDirs = is_dir($tmpRoot) ? count(scandir($tmpRoot)) : 0;
        $pdf = PdfRenderingService::renderHtml('<html><body><p>Safe text</p><img src="http://169.254.169.254/canary.png"></body></html>');
        $this->assertStringStartsWith('%PDF-', $pdf['binary']);
        $afterDirs = is_dir($tmpRoot) ? count(scandir($tmpRoot)) : 0;
        $this->assertLessThanOrEqual(max($beforeDirs, 2), $afterDirs);
    }

    public function test_issued_document_artifact_integrity_tamper_detection_and_historical_branding_immutability(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantWithUsers('immut');

        CompanyDocumentSetting::create([
            'tenant_id' => $tenant->id,
            'legal_name' => 'PT Original Branding Tbk',
            'company_code' => 'ORG',
        ]);

        $draft = DocumentLifecycleService::createDraft($hr, ['document_type' => 'surat_keterangan_kerja', 'employee_id' => $emp->id]);
        DocumentLifecycleService::submitForApproval($hr, $draft);
        DocumentLifecycleService::approve($owner, $draft->fresh());
        $issued = DocumentLifecycleService::issue($owner, $draft->fresh());
        $doc = $issued['document'];
        $origSha = (string) $doc->pdf_sha256;

        // Mutate company branding & employee name AFTER issuance
        CompanyDocumentSetting::where('tenant_id', $tenant->id)->update(['legal_name' => 'PT Mutated Branding Ltd']);
        $emp->forceFill(['name' => 'Renamed Employee'])->save();

        // Download still serves exact original immutable bytes & hash
        $dl1 = $this->actingAs($owner)->get("/app/documents/{$doc->id}/download");
        $dl1->assertOk();
        $this->assertSame($origSha, hash('sha256', (string) $dl1->getContent()));

        // Tamper stored PDF file -> download MUST abort 409 (never silently regenerate!)
        Storage::disk('local')->put((string) $doc->pdf_path, '%PDF-1.4 TAMPERED');
        $this->actingAs($owner)->get("/app/documents/{$doc->id}/download")->assertStatus(409);

        // Missing stored PDF file -> download MUST abort 409
        Storage::disk('local')->delete((string) $doc->pdf_path);
        $this->actingAs($owner)->get("/app/documents/{$doc->id}/download")->assertStatus(409);
    }

    public function test_owner_self_approval_requires_explicit_tenant_policy_and_records_audit(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantWithUsers('pol');

        $draft = DocumentLifecycleService::createDraft($owner, [
            'document_type' => 'surat_tugas',
            'title' => 'Surat Tugas Kebijakan Approval',
            'employee_id' => $emp->id,
        ]);
        $draft = DocumentLifecycleService::submitForApproval($owner, $draft);

        // Default policy (allow_owner_self_approval = false): Owner self-approval MUST be denied (403)
        $this->actingAs($owner)->post("/app/documents/{$draft->id}/approve")->assertStatus(403);

        // Enable explicit tenant opt-in via Owner settings -> Owner self-approval ALLOWED & audited
        CompanyDocumentSetting::updateOrCreate(['tenant_id' => $tenant->id], [
            'legal_name' => 'PT Policy Test',
            'company_code' => 'POL',
            'allow_owner_self_approval' => true,
        ]);
        $approved = DocumentLifecycleService::approve($owner, $draft->fresh());
        $this->assertSame('approved', $approved->status);
        $this->assertSame('explicit_tenant_owner_self_approval', $approved->signatory_snapshot['approved_by']['policy_decision'] ?? null);

        // HR self-approval remains DENIED even when Owner opt-in is enabled
        $hrDraft = DocumentLifecycleService::createDraft($hr, ['document_type' => 'surat_tugas', 'employee_id' => $emp->id]);
        $hrDraft = DocumentLifecycleService::submitForApproval($hr, $hrDraft);
        $this->actingAs($hr)->post("/app/documents/{$hrDraft->id}/approve")->assertStatus(403);
    }

    public function test_pdf_platform_ceiling_and_extended_adversarial_css_svg_data_uri_blocking(): void
    {
        // Config override above 250 rows MUST stay capped at conservative platform ceiling (250)
        config(['aerohr.limits.max_pdf_rows' => 9999]);
        $this->assertSame(250, EnterpriseReportRegistry::maxPdfRows('employees'));
        $this->assertSame(250, EnterpriseReportRegistry::maxPdfRows('payroll'));

        foreach ([
            '<html><head><style>body{background:url(http://169.254.169.254/a.png);}</style></head><body>x</body></html>',
            '<html><head><style>@import "https://evil.invalid/x.css";</style></head><body>x</body></html>',
            '<html><body><svg><image xlink:href="https://evil.invalid/x.png"/></svg></body></html>',
            '<html><body><iframe src="data:text/html;base64,PGI+eDwvYj4="></iframe></body></html>',
            '<html><body>'.str_repeat('X', 4_100_000).'</body></html>',
        ] as $payload) {
            try {
                PdfRenderingService::renderHtml($payload, 'A4', 'portrait', false);
                $this->fail('Expected extended adversarial/oversized payload to be blocked.');
            } catch (RuntimeException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
    }

    public function test_end_to_end_workflows_filters_revision_biodata_idcards_confidential_qr_and_oversized_fallback(): void
    {
        [$tenant, $dept, $owner, $hr, $emp] = $this->makeTenantWithUsers('e2e');

        // Workflow 1: Reporting filters -> preview -> PDF / CSV / XLSX
        $this->actingAs($owner)->get("/app/reports/employees/preview?department_id={$dept->id}")->assertOk();
        $pdfResp = $this->actingAs($owner)->get("/app/reports/employees/pdf?department_id={$dept->id}&preset=modern_professional&paper=A4");
        $pdfResp->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());
        $this->actingAs($owner)->get("/app/reports/export/employees?format=csv&department_id={$dept->id}")->assertOk();
        $this->actingAs($owner)->get("/app/reports/export/employees?format=xlsx&department_id={$dept->id}")->assertOk();

        // Workflow 2: Revision -> approve -> supersede -> void
        $v1 = DocumentLifecycleService::createDraft($hr, ['document_type' => 'surat_keterangan_kerja', 'employee_id' => $emp->id]);
        $v1 = DocumentLifecycleService::submitForApproval($hr, $v1);
        $v1 = DocumentLifecycleService::approve($owner, $v1);
        $v1Issued = DocumentLifecycleService::issue($owner, $v1)['document'];

        $v2 = DocumentLifecycleService::createRevision($hr, $v1Issued);
        $this->assertSame(2, (int) $v2->version);
        $this->assertSame('issued', $v1Issued->fresh()->status); // Parent stays issued until v2 is issued!
        $v2 = DocumentLifecycleService::submitForApproval($hr, $v2);
        $v2 = DocumentLifecycleService::approve($owner, $v2);
        $v2Issued = DocumentLifecycleService::issue($owner, $v2);
        $this->assertSame('superseded', $v1Issued->fresh()->status);
        $this->assertSame('issued', $v2Issued['document']->status);

        $this->actingAs($owner)->post("/app/documents/{$v2Issued['document']->id}/void", ['void_reason' => 'E2E Void'])->assertRedirect();
        $this->assertSame('voided', $v2Issued['document']->fresh()->status);

        // Workflow 3: Employee biodata + single CR80 & batch A4 ID cards
        $bio = $this->actingAs($hr)->get("/app/employees/{$emp->id}/biodata-pdf");
        $bio->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $bio->getContent());

        $idSingle = $this->actingAs($hr)->get("/app/employees/{$emp->id}/id-card/pdf?mode=cr80&layout=landscape");
        $idSingle->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $idSingle->getContent());

        $idBatch = $this->actingAs($hr)->post('/app/id-cards/batch-pdf', ['employee_ids' => [$emp->id], 'layout' => 'landscape', 'crop_marks' => true]);
        $idBatch->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $idBatch->getContent());

        // Workflow 4: Confidential offering letter -> public QR verification masking
        $offer = DocumentLifecycleService::createDraft($hr, [
            'document_type' => 'offering_letter',
            'candidate_name' => 'Kandidat Rahasia E2E',
            'vacancy_title' => 'Principal Engineer',
            'compensation' => 'Rp 45.000.000',
        ]);
        $offer = DocumentLifecycleService::submitForApproval($hr, $offer);
        $offer = DocumentLifecycleService::approve($owner, $offer);
        $offerRes = DocumentLifecycleService::issue($owner, $offer);
        $pub = $this->get('/verify-doc/'.$offerRes['plain_verification_token']);
        $pub->assertOk();
        $pub->assertDontSee('45.000.000');
        $pub->assertDontSee('Kandidat Rahasia E2E');

        // Workflow 5: Unauthorized employee cannot access payroll/documents admin endpoints
        $this->actingAs($emp)->get('/app/reports/payroll/pdf')->assertStatus(403);
        $this->actingAs($emp)->get('/app/documents/settings')->assertStatus(403);

        // Workflow 6: Oversized PDF (>max_pdf_rows floor of 10) returns 422 while CSV/XLSX fallback succeeds
        for ($i = 1; $i <= 10; $i++) {
            User::create([
                'tenant_id' => $tenant->id,
                'department_id' => $dept->id,
                'company_role_id' => $emp->company_role_id,
                'account_type' => 'company',
                'name' => "Extra Emp {$i}",
                'email' => "extra-e2e-{$i}@test.local",
                'password' => bcrypt('Secret123!'),
                'is_active' => true,
            ]);
        }
        config(['aerohr.limits.max_pdf_rows' => 10]);
        $this->actingAs($owner)->get('/app/reports/employees/pdf')->assertStatus(422);
        $this->actingAs($owner)->get('/app/reports/export/employees?format=csv')->assertOk();
        $this->actingAs($owner)->get('/app/reports/export/employees?format=xlsx')->assertOk();
    }
}
