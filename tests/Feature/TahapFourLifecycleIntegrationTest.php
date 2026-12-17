<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\CareerLog;
use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkRequest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TahapFourLifecycleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_full_seven_step_candidate_to_employee_lifecycle_has_zero_duplication(): void
    {
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $finance = User::query()->where('email', 'finance@nusantara.id')->firstOrFail();
        $manager = User::query()->where('email', 'manager@nusantara.id')->firstOrFail();
        $applicant = User::query()->where('email', 'pelamar@email.com')->firstOrFail();

        $job = JobOpening::query()
            ->where('tenant_id', $hrManager->tenant_id)
            ->firstOrFail();

        // Ensure manager is assigned to the job's department so manager notification is verified
        $manager->update(['department_id' => $job->department_id]);

        // Candidate applies (or reuse seeded application)
        $application = JobApplication::query()->firstOrCreate(
            ['job_opening_id' => $job->id, 'applicant_id' => $applicant->id],
            [
                'tenant_id' => $hrManager->tenant_id,
                'ai_score' => 91,
                'stage' => 'Screening',
                'cover_note' => 'Siap bergabung dengan PT Nusantara.',
            ]
        );

        // Step 1: HR schedules interview, records result & accepts candidate
        $this->actingAs($hrManager)
            ->patch(route('app.recruitment.applications.stage', $application), [
                'stage' => 'Diterima',
                'offering_salary' => 9500000,
                'interview_at' => now()->addDay()->format('Y-m-d H:i:s'),
                'interview_location' => 'Google Meet',
                'interview_score' => 92,
                'interview_result' => 'Lulus',
                'interview_notes' => 'Sangat kompeten dan sesuai budaya tim.',
                'offer_status' => 'Diterima',
            ])
            ->assertRedirect();

        $application->refresh();
        $this->assertSame('Diterima', $application->stage);
        $this->assertSame('Lulus', $application->interview_result);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $applicant->id,
            'category' => 'recruitment',
        ]);

        // Step 2: Candidate submits onboarding documents & bank info at /career
        $this->actingAs($applicant)
            ->post(route('applicant.onboarding.submit', $application), [
                'bank_name' => 'BCA',
                'bank_account' => '8800112233',
                'document_title' => 'Paket Berkas Onboarding (KTP & NPWP)',
            ])
            ->assertRedirect();

        $application->refresh();
        $this->assertTrue($application->onboarding_docs_submitted);
        $this->assertDatabaseHas('employee_documents', [
            'user_id' => $applicant->id,
            'category' => 'Onboarding',
            'is_sensitive' => true,
        ]);

        // Step 3: HR Staff validates onboarding documents
        $this->actingAs($hrStaff)
            ->post(route('app.recruitment.applications.validate-onboarding', $application), [
                'hr_note' => 'KTP, NPWP, dan buku tabungan sudah lengkap.',
            ])
            ->assertRedirect();

        $application->refresh();
        $this->assertTrue($application->onboarding_docs_validated);
        $this->assertSame($hrStaff->id, $application->onboarding_validated_by);

        // HR Staff cannot finalize 1-Click Onboard (must be HR Manager / Owner with recruitment.manage)
        $this->actingAs($hrStaff)
            ->post(route('app.recruitment.applications.onboard', $application))
            ->assertForbidden();

        // Step 4-7: HR Manager finalizes onboard -> zero duplicate user + CareerLog + Finance + Manager + HR Task + IT WorkRequest
        $this->actingAs($hrManager)
            ->post(route('app.recruitment.applications.onboard', $application))
            ->assertRedirect();

        // Assert ZERO user duplication
        $this->assertSame(1, User::query()->where('email', 'pelamar@email.com')->count());

        $applicant->refresh();
        $application->refresh();
        $this->assertSame('company', $applicant->account_type);
        $this->assertSame($hrManager->tenant_id, $applicant->tenant_id);
        $this->assertSame($applicant->id, $application->onboarded_user_id);
        $this->assertSame(9500000, $applicant->base_salary);
        $this->assertSame('BCA', $applicant->bank_name);

        // CareerLog created
        $this->assertDatabaseHas('career_logs', [
            'user_id' => $applicant->id,
            'category' => 'Onboarding',
        ]);

        // Step 5: Finance notified with payroll-only data
        $this->assertTrue(
            AppNotification::query()
                ->where('user_id', $finance->id)
                ->where('category', 'payroll')
                ->where('message', 'like', '%9.500.000%')
                ->exists()
        );

        // Step 6: Division Manager notified about new team member
        $this->assertTrue(
            AppNotification::query()
                ->where('user_id', $manager->id)
                ->where('category', 'onboarding')
                ->exists()
        );

        // Step 7a: HR Staff receives onboarding ProjectTask
        $this->assertDatabaseHas('project_tasks', [
            'task_kind' => 'hr_ops',
            'assigned_to' => $hrStaff->id,
            'linked_entity_type' => 'employee',
            'linked_entity_id' => $applicant->id,
        ]);

        // Step 7b: IT / Admin receives Cross-Division WorkRequest for account & asset prep
        $this->assertTrue(
            WorkRequest::query()
                ->where('tenant_id', $hrManager->tenant_id)
                ->where('title', 'like', "%Persiapan Akun & Aset Karyawan Baru: {$applicant->name}%")
                ->exists()
        );

        // AuditLog recorded
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'recruitment.onboarded_integrated',
            'entity_id' => $applicant->id,
        ]);
    }

    public function test_employee_transfer_mutation_updates_department_career_log_and_audit(): void
    {
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $targetDept = Department::query()
            ->where('tenant_id', $hrManager->tenant_id)
            ->where('id', '!=', $staff->department_id)
            ->firstOrFail();

        // HR Staff cannot process official mutation
        $this->actingAs($hrStaff)
            ->post(route('app.employees.transfer', $staff), [
                'department_id' => $targetDept->id,
                'position_title' => 'Senior Specialist',
                'effective_date' => now()->toDateString(),
            ])
            ->assertForbidden();

        // HR Manager processes mutation
        $this->actingAs($hrManager)
            ->post(route('app.employees.transfer', $staff), [
                'department_id' => $targetDept->id,
                'position_title' => 'Senior Specialist',
                'effective_date' => now()->toDateString(),
                'reason' => 'Rotasi strategis antar divisi.',
            ])
            ->assertRedirect();

        $staff->refresh();
        $this->assertSame($targetDept->id, $staff->department_id);
        $this->assertSame('Senior Specialist', $staff->position_title);

        $this->assertDatabaseHas('career_logs', [
            'user_id' => $staff->id,
            'category' => 'Mutasi',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'employee.transferred',
            'entity_id' => $staff->id,
        ]);
    }

    public function test_attendance_correction_submitted_and_approved_updates_attendance_log(): void
    {
        $staff = User::query()->where('email', 'staff@nusantara.id')->firstOrFail();
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $targetDate = now()->subDay()->toDateString();

        $this->actingAs($staff)
            ->post(route('ess.requests.attendance-correction'), [
                'correction_date' => $targetDate,
                'requested_clock_in' => '08:05',
                'requested_clock_out' => '17:10',
                'reason' => 'Kendala sinyal GPS saat masuk pagi.',
            ])
            ->assertRedirect();

        $correction = AttendanceCorrection::query()
            ->where('user_id', $staff->id)
            ->latest()
            ->firstOrFail();
        $this->assertSame('Menunggu HR', $correction->status);

        $this->actingAs($hrManager)
            ->patch(route('app.attendance.corrections.review', $correction), [
                'status' => 'Disetujui',
                'review_note' => 'Disetujui sesuai konfirmasi atasan.',
            ])
            ->assertRedirect();

        $correction->refresh();
        $this->assertSame('Disetujui', $correction->status);
        $this->assertNotNull($correction->attendance_log_id);

        $log = AttendanceLog::query()->findOrFail($correction->attendance_log_id);
        $this->assertSame('08:05', $log->clock_in_at?->format('H:i'));
        $this->assertSame('17:10', $log->clock_out_at?->format('H:i'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'attendance.corrected',
            'entity_id' => $correction->id,
        ]);
    }

    public function test_hr_employee_report_csv_enforces_sensitive_data_rbac(): void
    {
        $hrManager = User::query()->where('email', 'hr@nusantara.id')->firstOrFail();
        $hrStaff = User::query()->where('email', 'hrstaff@nusantara.id')->firstOrFail();

        // HR Manager receives salary & bank columns
        $mgrResponse = $this->actingAs($hrManager)
            ->get(route('app.hr-reports.export-csv'))
            ->assertOk();
        $mgrCsv = $mgrResponse->getContent();
        $this->assertStringContainsString('Gaji Pokok', $mgrCsv);
        $this->assertStringContainsString('No Rekening', $mgrCsv);

        // HR Staff receives CSV WITHOUT salary & bank columns
        $staffResponse = $this->actingAs($hrStaff)
            ->get(route('app.hr-reports.export-csv'))
            ->assertOk();
        $staffCsv = $staffResponse->getContent();
        $this->assertStringContainsString('NIP,Nama,Email', $staffCsv);
        $this->assertStringNotContainsString('Gaji Pokok', $staffCsv);
        $this->assertStringNotContainsString('No Rekening', $staffCsv);
    }
}
