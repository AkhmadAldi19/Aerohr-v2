<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\CareerLog;
use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\ProjectTask;
use App\Models\User;
use App\Models\WorkRequest;
use App\Models\WorkRequestActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecruitmentV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $tenant = $request->user()->tenant;
        $search = trim((string) $request->query('q', ''));
        $deptId = $request->query('department_id');
        $statusFilter = $request->query('status');
        $has7j = \Illuminate\Support\Facades\Schema::hasTable('manpower_requests');

        $jobsQuery = JobOpening::query()
            ->with(['department', 'applications.applicant'])
            ->withCount('applications')
            ->where('tenant_id', $tenant->id)
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', "%{$search}%")->orWhere('location', 'like', "%{$search}%")))
            ->when($deptId, fn ($q) => $q->where('department_id', (int) $deptId))
            ->when($statusFilter && $has7j, fn ($q) => $q->where('status', $statusFilter))
            ->latest();

        return view('portals.app.recruitment.index', [
            'user' => $request->user(),
            'tenant' => $tenant,
            'has7j' => $has7j,
            'departments' => Department::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'jobs' => $jobsQuery->get(),
            'applications' => JobApplication::query()->with(['jobOpening.department', 'applicant', 'validator'])->where('tenant_id', $tenant->id)->orderByDesc('ai_score')->latest()->get(),
            'manpowerCount' => $has7j ? \App\Models\ManpowerRequest::where('tenant_id', $tenant->id)->count() : 0,
            'assessmentCount' => $has7j ? \App\Models\Assessment::where('tenant_id', $tenant->id)->count() : 0,
        ]);
    }

    public function storeJob(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:150'],
            'location' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', Rule::in(['Full-time', 'Kontrak', 'Magang'])],
            'salary_range' => ['nullable', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $job = JobOpening::query()->create([
            ...$validated,
            'tenant_id' => $tenant->id,
            'is_open' => true,
        ]);

        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $request->user()->id,
            'action' => 'recruitment.job_created',
            'entity_type' => 'job_opening',
            'entity_id' => $job->id,
            'target_label' => $job->title,
            'details' => "Lowongan {$job->title} ({$job->employment_type}) dipublikasikan.",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Lowongan \"{$validated['title']}\" berhasil dipublikasikan ke Portal Karir.");
    }

    public function updateStage(Request $request, JobApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_if($application->tenant_id !== $actor->tenant_id, 403);

        $validated = $request->validate([
            'stage' => ['required', Rule::in(['Screening', 'Interview', 'Offering', 'Diterima', 'Ditolak'])],
            'offering_salary' => ['nullable', 'integer', 'min:0'],
            'hr_note' => ['nullable', 'string', 'max:255'],
            'interview_at' => ['nullable', 'date'],
            'interview_location' => ['nullable', 'string', 'max:160'],
            'interview_score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'interview_result' => ['nullable', Rule::in(['Menunggu', 'Lulus', 'Cadangan', 'Tidak Lulus'])],
            'interview_notes' => ['nullable', 'string', 'max:500'],
            'offer_status' => ['nullable', Rule::in(['Belum Dikirim', 'Dikirim', 'Diterima', 'Ditolak'])],
        ]);

        $application->update([
            'stage' => $validated['stage'],
            'offering_salary' => $validated['offering_salary'] ?? $application->offering_salary,
            'hr_note' => $validated['hr_note'] ?? $application->hr_note,
            'interview_at' => $validated['interview_at'] ?? $application->interview_at,
            'interview_location' => $validated['interview_location'] ?? $application->interview_location,
            'interview_score' => $validated['interview_score'] ?? $application->interview_score,
            'interview_result' => $validated['interview_result'] ?? $application->interview_result,
            'interview_notes' => $validated['interview_notes'] ?? $application->interview_notes,
            'offer_status' => $validated['offer_status'] ?? ($validated['stage'] === 'Offering' ? 'Dikirim' : ($validated['stage'] === 'Diterima' ? 'Diterima' : $application->offer_status)),
        ]);

        $jobTitle = $application->jobOpening?->title ?? 'Posisi Terpilih';
        if (in_array($validated['stage'], ['Interview', 'Offering', 'Diterima'], true)) {
            $msg = match ($validated['stage']) {
                'Interview' => 'Anda dijadwalkan interview untuk posisi '.$jobTitle.($application->interview_at ? ' pada '.$application->interview_at->format('d M Y H:i') : '').'.',
                'Offering' => "Selamat! Anda menerima penawaran kerja (Offering) untuk posisi {$jobTitle}. Silakan cek detail & lengkapi dokumen onboarding.",
                'Diterima' => "Selamat! Anda dinyatakan DITERIMA untuk posisi {$jobTitle}. Segera lengkapi dokumen onboarding di Portal Pelamar.",
            };

            AppNotification::query()->create([
                'tenant_id' => $application->tenant_id,
                'user_id' => $application->applicant_id,
                'category' => 'recruitment',
                'title' => "Update Lamaran: {$validated['stage']}",
                'message' => $msg,
                'action_url' => route('applicant.dashboard'),
            ]);
        }

        AuditLog::query()->create([
            'tenant_id' => $application->tenant_id,
            'user_id' => $actor->id,
            'action' => 'recruitment.stage_updated',
            'entity_type' => 'job_application',
            'entity_id' => $application->id,
            'target_label' => $application->applicant?->name ?? 'Pelamar',
            'details' => "Stage diubah ke {$validated['stage']}".($application->interview_result ? " | Interview: {$application->interview_result}" : ''),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Status pelamar {$application->applicant->name} diubah ke {$validated['stage']}.");
    }

    public function applicantSubmitOnboarding(Request $request, JobApplication $application): RedirectResponse
    {
        $applicant = $request->user();
        abort_if($application->applicant_id !== $applicant->id, 403);
        abort_unless(in_array($application->stage, ['Offering', 'Diterima'], true), 422, 'Dokumen onboarding hanya tersedia untuk kandidat Offering/Diterima.');

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:60'],
            'bank_account' => ['required', 'string', 'max:60'],
            'document_title' => ['nullable', 'string', 'max:140'],
            'notes' => ['nullable', 'string', 'max:500'],
            'document' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $filePath = $request->hasFile('document')
            ? $request->file('document')->store("onboarding-docs/{$application->tenant_id}", 'local')
            : "onboarding-docs/{$application->tenant_id}/paket-onboarding-{$applicant->id}.pdf";
        $originalName = $request->hasFile('document')
            ? $request->file('document')->getClientOriginalName()
            : 'Berkas-Onboarding-KTP-NPWP-Rekening.pdf';

        $applicant->update([
            'bank_name' => $validated['bank_name'],
            'bank_account' => $validated['bank_account'],
        ]);

        EmployeeDocument::query()->create([
            'tenant_id' => $application->tenant_id,
            'user_id' => $applicant->id,
            'uploaded_by' => $applicant->id,
            'title' => $validated['document_title'] ?: 'Berkas Onboarding (KTP, NPWP & Buku Tabungan)',
            'category' => 'Onboarding',
            'file_path' => $filePath,
            'original_name' => $originalName,
            'is_sensitive' => true,
            'notes' => $validated['notes'] ?? 'Diunggah langsung oleh kandidat melalui Portal Pelamar.',
        ]);

        $application->update([
            'onboarding_docs_submitted' => true,
            'onboarding_checklist' => [
                'docs_uploaded' => true,
                'bank_submitted' => true,
                'docs_validated' => false,
                'account_converted' => false,
                'payroll_notified' => false,
                'it_asset_requested' => false,
            ],
        ]);

        $hrUsers = User::query()
            ->with('companyRole')
            ->where('tenant_id', $application->tenant_id)
            ->where('account_type', 'company')
            ->get()
            ->filter(fn (User $u) => $u->hasAnyPermission(['employees.manage', 'recruitment.assist']));

        foreach ($hrUsers as $hr) {
            AppNotification::query()->create([
                'tenant_id' => $application->tenant_id,
                'user_id' => $hr->id,
                'category' => 'onboarding',
                'title' => 'Dokumen Onboarding Kandidat Masuk',
                'message' => "{$applicant->name} telah melengkapi dokumen onboarding & rekening bank. Silakan validasi sebelum aktivasi karyawan.",
                'action_url' => route('app.recruitment.index'),
            ]);
        }

        AuditLog::query()->create([
            'tenant_id' => $application->tenant_id,
            'user_id' => $applicant->id,
            'action' => 'recruitment.onboarding_docs_submitted',
            'entity_type' => 'job_application',
            'entity_id' => $application->id,
            'target_label' => $applicant->name,
            'details' => "Kandidat melengkapi dokumen onboarding & data bank ({$validated['bank_name']}).",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Dokumen onboarding & data rekening berhasil dikirim ke tim HR untuk divalidasi.');
    }

    public function validateOnboarding(Request $request, JobApplication $application): RedirectResponse
    {
        $actor = $request->user();
        abort_if($application->tenant_id !== $actor->tenant_id, 403);

        $validated = $request->validate([
            'hr_note' => ['nullable', 'string', 'max:255'],
        ]);

        $checklist = $application->onboarding_checklist ?? [];
        $checklist['docs_validated'] = true;

        $application->update([
            'onboarding_docs_validated' => true,
            'onboarding_validated_by' => $actor->id,
            'onboarding_checklist' => $checklist,
            'hr_note' => $validated['hr_note'] ?? $application->hr_note,
        ]);

        AppNotification::query()->create([
            'tenant_id' => $application->tenant_id,
            'user_id' => $application->applicant_id,
            'category' => 'onboarding',
            'title' => 'Dokumen Onboarding Tervalidasi',
            'message' => 'Dokumen onboarding Anda telah diverifikasi oleh tim HR. Akun karyawan Anda segera diaktifkan.',
            'action_url' => route('applicant.dashboard'),
        ]);

        AuditLog::query()->create([
            'tenant_id' => $application->tenant_id,
            'user_id' => $actor->id,
            'action' => 'recruitment.onboarding_docs_validated',
            'entity_type' => 'job_application',
            'entity_id' => $application->id,
            'target_label' => $application->applicant?->name ?? 'Pelamar',
            'details' => "Dokumen onboarding divalidasi oleh {$actor->name}.",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Dokumen onboarding {$application->applicant->name} berhasil divalidasi.");
    }

    public function onboard(Request $request, JobApplication $application): RedirectResponse
    {
        $actor = $request->user();
        $tenant = $actor->tenant;
        abort_if($application->tenant_id !== $tenant->id, 403);

        $job = $application->jobOpening()->with('department')->firstOrFail();
        $targetSlug = $job->department?->isFieldMode() ? 'factory_operator' : 'office_employee';
        $employeeRole = CompanyRole::query()
            ->where('tenant_id', $tenant->id)
            ->where('slug', $targetSlug)
            ->firstOrFail();

        $applicant = $application->applicant;
        $count = User::query()->where('tenant_id', $tenant->id)->where('account_type', 'company')->count() + 1;
        $employeeCode = $applicant->employee_code ?: 'EMP-'.str_pad((string) $count, 3, '0', STR_PAD_LEFT);
        $baseSalary = $application->offering_salary ?: 7500000;

        // Tentukan atasan langsung berdasarkan manajer divisi (atau owner jika belum ada)
        $divisionManager = User::query()
            ->with('companyRole')
            ->where('tenant_id', $tenant->id)
            ->where('department_id', $job->department_id)
            ->where('account_type', 'company')
            ->get()
            ->first(fn (User $u) => in_array($u->roleSlug(), ['office_manager', 'factory_supervisor', 'hr_manager'], true));

        $fallbackOwner = User::query()
            ->with('companyRole')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->get()
            ->first(fn (User $u) => $u->roleSlug() === 'owner');

        $managerId = $divisionManager?->id ?? $fallbackOwner?->id;

        // 4. Konversi akun kandidat yang SAMA (ZERO DUPLICATION user row)
        $applicant->update([
            'tenant_id' => $tenant->id,
            'company_role_id' => $employeeRole->id,
            'department_id' => $job->department_id,
            'manager_id' => $managerId,
            'account_type' => 'company',
            'access_scope' => 'self',
            'employee_code' => $employeeCode,
            'position_title' => $job->title,
            'base_salary' => $baseSalary,
            'onboarding_stage' => 'Probation',
            'contract_type' => $job->employment_type === 'Full-time' ? 'PKWT' : 'Kontrak',
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);

        $checklist = $application->onboarding_checklist ?? [];
        $checklist['docs_validated'] = true;
        $checklist['account_converted'] = true;
        $checklist['payroll_notified'] = true;
        $checklist['it_asset_requested'] = true;

        $application->update([
            'stage' => 'Diterima',
            'offer_status' => 'Diterima',
            'onboarding_docs_validated' => true,
            'onboarding_validated_by' => $application->onboarding_validated_by ?: $actor->id,
            'onboarded_user_id' => $applicant->id,
            'onboarding_checklist' => $checklist,
        ]);

        CareerLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $applicant->id,
            'recorded_by' => $actor->id,
            'category' => 'Onboarding',
            'title' => "Bergabung sebagai {$job->title}",
            'effective_date' => now()->toDateString(),
            'notes' => "Konversi langsung dari kandidat rekrutmen tanpa duplikasi akun (NIP: {$employeeCode}).",
        ]);

        // 5. Kirim data payroll yang dibutuhkan saja ke tim Finance
        $financeUsers = User::query()
            ->with('companyRole')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->get()
            ->filter(fn (User $u) => $u->roleSlug() === 'finance_payroll');

        foreach ($financeUsers as $fin) {
            AppNotification::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $fin->id,
                'category' => 'payroll',
                'title' => 'Setup Payroll Karyawan Baru',
                'message' => "{$applicant->name} ({$employeeCode}) aktif di divisi {$job->department->name}. Gaji Pokok: Rp ".number_format($baseSalary, 0, ',', '.').' | Bank: '.($applicant->bank_name ?: 'Belum diisi').' '.($applicant->bank_account ?: '-').'.',
                'action_url' => route('app.payroll.index'),
            ]);
        }

        // 6. Beritahu Manager divisi terkait tentang anggota tim baru
        if ($divisionManager) {
            AppNotification::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $divisionManager->id,
                'category' => 'onboarding',
                'title' => 'Anggota Tim Baru Bergabung',
                'message' => "{$applicant->name} ({$job->title}) resmi bergabung di divisi {$job->department->name} dan siap menjalani onboarding.",
                'action_url' => route('app.employees.index'),
            ]);
        }

        // 7a. Buat tugas operasional onboarding otomatis untuk HR Staff
        $hrStaff = User::query()
            ->with('companyRole')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->get()
            ->first(fn (User $u) => $u->roleSlug() === 'hr_staff');

        ProjectTask::query()->create([
            'tenant_id' => $tenant->id,
            'department_id' => $actor->department_id ?? $job->department_id,
            'created_by' => $actor->id,
            'assigned_to' => $hrStaff?->id ?? $actor->id,
            'reviewer_id' => $actor->id,
            'title' => "Onboarding Karyawan Baru: {$applicant->name}",
            'project_group' => 'Onboarding Karyawan',
            'task_kind' => 'hr_ops',
            'description' => "Lengkapi orientasi, penandatanganan PKWT, dan penyerahan ID Card untuk {$applicant->name} ({$employeeCode}).",
            'status' => 'Antrian',
            'priority' => 'Tinggi',
            'start_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'visibility' => 'division',
            'linked_entity_type' => 'employee',
            'linked_entity_id' => $applicant->id,
            'linked_entity_label' => "{$applicant->name} ({$employeeCode})",
            'checklist' => [
                ['label' => 'Verifikasi dokumen & tanda tangan kontrak', 'done' => true],
                ['label' => 'Orientasi kebijakan perusahaan & absensi', 'done' => false],
                ['label' => 'Konfirmasi aktivasi payroll bersama Finance', 'done' => false],
            ],
        ]);

        // 7b. Buat Work Request lintas divisi ke IT / Admin untuk persiapan akun & aset
        $itDept = Department::query()
            ->where('tenant_id', $tenant->id)
            ->where(function ($q) {
                $q->where('name', 'like', '%IT%')
                    ->orWhere('name', 'like', '%Teknologi%')
                    ->orWhere('name', 'like', '%Engineering%');
            })
            ->first() ?? $job->department;

        $hrDeptId = $actor->department_id ?? $job->department_id;
        $ticketCode = 'WR-'.strtoupper(substr(md5((string) now()->timestamp.$applicant->id), 0, 5));

        $wr = WorkRequest::query()->create([
            'tenant_id' => $tenant->id,
            'ticket_code' => $ticketCode,
            'title' => "Persiapan Akun & Aset Karyawan Baru: {$applicant->name}",
            'purpose' => 'Provisioning akun email perusahaan, akses aplikasi, dan perangkat kerja untuk karyawan baru.',
            'brief' => "Mohon siapkan akun email kerja, akses sistem internal, dan perangkat/aset kerja untuk {$applicant->name} ({$employeeCode} - {$job->title}) di divisi {$job->department->name}.",
            'expected_output' => 'Akun aktif & berita acara serah terima aset.',
            'priority' => 'Tinggi',
            'due_date' => now()->addDays(2)->toDateString(),
            'requester_department_id' => $hrDeptId,
            'target_department_id' => $itDept->id,
            'created_by' => $actor->id,
            'owner_id' => $actor->id,
            'status' => 'Submitted',
            'visibility' => 'involved',
        ]);

        WorkRequestActivity::query()->create([
            'tenant_id' => $tenant->id,
            'work_request_id' => $wr->id,
            'user_id' => $actor->id,
            'action' => 'created_from_onboarding',
            'details' => "Tiket otomatis dibuat saat onboarding {$applicant->name} ({$employeeCode}).",
        ]);

        AuditLog::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $actor->id,
            'action' => 'recruitment.onboarded_integrated',
            'entity_type' => 'user',
            'entity_id' => $applicant->id,
            'target_label' => "{$applicant->name} ({$employeeCode})",
            'details' => "Kandidat dikonversi menjadi karyawan aktif (zero duplicate user), Finance & Manager dinotifikasi, tugas HR & Work Request IT ({$ticketCode}) dibuat.",
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "{$applicant->name} ({$employeeCode}) resmi di-onboard tanpa duplikasi akun! Finance, Manager, HR Staff, dan IT telah dinotifikasi otomatis.");
    }

    public function applicantApply(Request $request, JobOpening $jobOpening): RedirectResponse
    {
        abort_unless($jobOpening->is_open, 422, 'Lowongan sudah ditutup.');

        $validated = $request->validate([
            'cover_note' => ['nullable', 'string', 'max:1000'],
            'cv' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx'],
        ]);

        $cvPath = $request->hasFile('cv')
            ? $request->file('cv')->store("applicant-cvs/{$jobOpening->tenant_id}", 'local')
            : null;

        $profile = \Illuminate\Support\Facades\Schema::hasTable('candidate_profiles')
            ? \App\Models\CandidateProfile::where('user_id', $request->user()->id)->first()
            : null;
        $match = \App\Services\RecruitmentWorkflowService::computeExplainableMatch($jobOpening, $profile);
        $score = $match['score'] !== null ? (int) round($match['score']) : 0;

        $attrs = [
            'tenant_id' => $jobOpening->tenant_id,
            'ai_score' => $score,
            'stage' => 'Screening',
            'cover_note' => $validated['cover_note'] ?? 'Tertarik bergabung dan berkontribusi di posisi ini.',
            'cv_path' => $cvPath,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('job_applications', 'ats_status')) {
            $attrs['ats_status'] = 'submitted';
            $attrs['match_score'] = $match['score'];
            $attrs['match_breakdown'] = $match;
            $attrs['match_version'] = \App\Services\RecruitmentWorkflowService::MATCH_ENGINE_VERSION;
        }

        JobApplication::query()->firstOrCreate(
            ['job_opening_id' => $jobOpening->id, 'applicant_id' => $request->user()->id],
            $attrs,
        );

        return back()->with('success', "Lamaran untuk posisi {$jobOpening->title} berhasil dikirim!");
    }
}
