<?php

use App\Http\Controllers\AdvancedRecruitmentController;
use App\Http\Controllers\AppPortalController;
use App\Http\Controllers\ApprovalCenterController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingV2Controller;
use App\Http\Controllers\CalendarV2Controller;
use App\Http\Controllers\CandidatePortalController;
use App\Http\Controllers\CommunicationHubController;
use App\Http\Controllers\CompanyAssetV2Controller;
use App\Http\Controllers\DataManagementV5Controller;
use App\Http\Controllers\ContractLifecycleController;
use App\Http\Controllers\EmployeeDirectoryController;
use App\Http\Controllers\EmployeeIdentityController;
use App\Http\Controllers\EnterpriseDocumentController;
use App\Http\Controllers\EssOperationsController;
use App\Http\Controllers\FactoryOperationsController;
use App\Http\Controllers\FoundationPlaceholderController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\HrisSuiteV3Controller;
use App\Http\Controllers\IntegrationV3Controller;
use App\Http\Controllers\NotificationV2Controller;
use App\Http\Controllers\OffboardingV2Controller;
use App\Http\Controllers\PayrollV2Controller;
use App\Http\Controllers\PerformanceV2Controller;
use App\Http\Controllers\ProfileV2Controller;
use App\Http\Controllers\ProjectWorkspaceController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Controllers\RecruitmentV2Controller;
use App\Http\Controllers\ReportingCenterController;
use App\Http\Controllers\SaasBillingV6Controller;
use App\Http\Controllers\SecurityAccountV5Controller;
use App\Http\Controllers\SettingsV2Controller;
use App\Http\Controllers\ShiftAttendanceController;
use App\Http\Controllers\SmartAttendanceController;
use App\Http\Controllers\SuperadminPlatformController;
use App\Http\Controllers\SuperadminWebsiteController;
use App\Http\Controllers\TaskManagementController;
use App\Http\Controllers\WorkRequestController;
use Illuminate\Support\Facades\Route;

// Phase 7L: Premium Public Website, Career Portal, Resource Center, Pricing Calculator & Request Demo
Route::get('/', [PublicWebsiteController::class, 'landing'])->name('home');
Route::get('/careers', [PublicWebsiteController::class, 'careers'])->name('public.careers.index');
Route::get('/careers/{jobOpening}', [PublicWebsiteController::class, 'careerShow'])->whereNumber('jobOpening')->name('public.careers.show');
Route::get('/careers/{jobOpening}/apply', [PublicWebsiteController::class, 'careerApplyIntent'])->whereNumber('jobOpening')->name('public.careers.apply');
Route::get('/resources', [PublicWebsiteController::class, 'resources'])->name('public.resources.index');
Route::get('/resources/docs', [PublicWebsiteController::class, 'docs'])->name('public.resources.docs');
Route::get('/resources/{slug}', [PublicWebsiteController::class, 'articleShow'])->name('public.resources.show');
Route::get('/api/public/pricing-estimate', [PublicWebsiteController::class, 'calculatePricing'])
    ->middleware('throttle:60,1')
    ->name('public.pricing.estimate');
Route::post('/request-demo', [PublicWebsiteController::class, 'submitDemoRequest'])
    ->middleware('throttle:10,1')
    ->name('public.demo.submit');
Route::get('/public-media/{media}', [PublicWebsiteController::class, 'servePublicMedia'])
    ->whereNumber('media')
    ->name('public.media.show');
Route::get('/sitemap.xml', [PublicWebsiteController::class, 'sitemap'])->name('public.sitemap');
Route::get('/health', HealthCheckController::class)->middleware('throttle:60,1')->name('health');

// Phase 7H: Public QR Identity Verification (Minimum disclosure, throttled, no-store, noindex — NEVER creates attendance)
Route::get('/verify-id/{token}', [EmployeeIdentityController::class, 'publicVerify'])
    ->middleware('throttle:60,1')
    ->name('public.verify-id');

// Phase 7I: Public QR Official Document Verification (Minimum disclosure, throttled, no-store, noindex)
Route::get('/verify-doc/{token}', [EnterpriseDocumentController::class, 'publicVerify'])
    ->middleware('throttle:60,1')
    ->name('documents.public-verify');

// Phase 7H: Dedicated Kiosk Mode (Restricted Device Auth via X-Aero-Device-Code & X-Aero-Device-Secret; NOT HR/Owner session)
Route::get('/kiosk', [SmartAttendanceController::class, 'kioskView'])->name('kiosk.scanner');
Route::post('/kiosk/scan', [SmartAttendanceController::class, 'kioskScan'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:kiosk-scan')
    ->name('kiosk.scan');
Route::post('/kiosk/selfie-complete', [SmartAttendanceController::class, 'kioskSelfieComplete'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->middleware('throttle:kiosk-scan')
    ->name('kiosk.selfie-complete');

// External Machine / Fingerprint Integration API (secured via X-Aero-Integration-Key header + rate limit)
Route::post('/integrations/attendance-push', [IntegrationV3Controller::class, 'pushAttendanceMachine'])
    ->middleware('throttle:attendance-webhook')
    ->name('integrations.attendance-push');

// Phase 6: Provider-Independent Payment Webhook Endpoint (HMAC-SHA256 verified, idempotent)
Route::post('/webhooks/saas-payment/{provider}', [SaasBillingV6Controller::class, 'handlePaymentWebhook'])
    ->middleware('throttle:60,1')
    ->name('webhooks.saas-payment');

// Switch Bahasa (Default: Indonesia 'id' | Opsi: English 'en')
Route::get('/locale/{locale}', function (string $locale) {
    $selected = in_array($locale, ['id', 'en'], true) ? $locale : 'id';
    session(['locale' => $selected]);

    return back()->cookie('aerohr_locale', $selected, 60 * 24 * 365);
})->name('locale.switch');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1')->name('login.attempt');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'registerCompany'])->middleware('throttle:10,1')->name('register.attempt');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Notifications Center, Preferences, Integrated Calendar, Profile & Global Quick Search (Active Account & Tenant Protected)
    Route::middleware('active.account')->group(function (): void {
        Route::get('/notifications', [NotificationV2Controller::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{notification}/read', [NotificationV2Controller::class, 'markRead'])->name('notifications.read');
        Route::post('/notifications/{notification}/unread', [NotificationV2Controller::class, 'markUnread'])->name('notifications.unread');
        Route::post('/notifications/{notification}/archive', [NotificationV2Controller::class, 'archive'])->name('notifications.archive');
        Route::post('/notifications/read-all', [NotificationV2Controller::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/preferences', [NotificationV2Controller::class, 'updatePreferences'])->name('notifications.preferences.update');
        Route::middleware('module:calendar')->group(function (): void {
            Route::get('/calendar', [CalendarV2Controller::class, 'index'])->name('calendar.index');
            Route::post('/calendar/events', [CalendarV2Controller::class, 'store'])->name('calendar.events.store');
        });
        Route::get('/evidence/{type}/{id}', [EssOperationsController::class, 'viewEvidence'])->name('evidence.show');
        Route::get('/profile', [ProfileV2Controller::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProfileV2Controller::class, 'updateProfile'])->name('profile.update');
        Route::patch('/profile/password', [ProfileV2Controller::class, 'updatePassword'])->name('profile.password');
        Route::get('/search', [ProfileV2Controller::class, 'quickSearch'])->name('search.quick');
    });

    // Portal Manajemen Adaptif (Owner, HR Manager, HR Staff, Finance/Payroll, Manager Kantor, Mandor Pabrik, Custom Roles)
    Route::middleware(['account:company', 'tenant.isolated'])->prefix('app')->name('app.')->group(function (): void {
        Route::get('/', [AppPortalController::class, 'dashboard'])->name('dashboard');

        // Phase 7M: Employee Contract Lifecycle, Training/Probation, Evaluations, Renewals, Smart Alerts & Reports
        Route::prefix('contracts')->name('contracts.')->group(function (): void {
            Route::get('/', [ContractLifecycleController::class, 'overview'])->name('overview');
            Route::get('/list', [ContractLifecycleController::class, 'index'])->name('index');
            Route::get('/create', [ContractLifecycleController::class, 'create'])->name('create');
            Route::post('/', [ContractLifecycleController::class, 'store'])->name('store');
            Route::get('/lifecycle', [ContractLifecycleController::class, 'lifecycle'])->name('lifecycle');
            Route::post('/lifecycle', [ContractLifecycleController::class, 'storeLifecyclePeriod'])->name('lifecycle.store');
            Route::patch('/lifecycle/{period}', [ContractLifecycleController::class, 'updateLifecyclePeriod'])->name('lifecycle.update');
            Route::get('/evaluations', [ContractLifecycleController::class, 'evaluations'])->name('evaluations');
            Route::post('/evaluations', [ContractLifecycleController::class, 'storeEvaluation'])->name('evaluations.store');
            Route::get('/renewals', [ContractLifecycleController::class, 'renewals'])->name('renewals');
            Route::post('/renewals', [ContractLifecycleController::class, 'storeRenewal'])->name('renewals.store');
            Route::post('/renewals/{renewal}/decide', [ContractLifecycleController::class, 'decideRenewal'])->name('renewals.decide');
            Route::get('/reminders', [ContractLifecycleController::class, 'reminderSettings'])->name('reminders');
            Route::put('/reminders', [ContractLifecycleController::class, 'updateReminderSettings'])->name('reminders.update');
            Route::post('/reminders/run', [ContractLifecycleController::class, 'runRemindersNow'])->name('reminders.run');
            Route::get('/reports', [ContractLifecycleController::class, 'reports'])->name('reports');
            Route::post('/reconcile/{member}', [ContractLifecycleController::class, 'reconcileLegacy'])->whereNumber('member')->name('reconcile');
            Route::get('/{contract}', [ContractLifecycleController::class, 'show'])->whereNumber('contract')->name('show');
            Route::patch('/{contract}', [ContractLifecycleController::class, 'update'])->whereNumber('contract')->name('update');
            Route::post('/{contract}/transition', [ContractLifecycleController::class, 'transition'])->whereNumber('contract')->name('transition');
            Route::get('/{contract}/document', [ContractLifecycleController::class, 'downloadDocument'])->whereNumber('contract')->name('document');
            Route::delete('/{contract}/document', [ContractLifecycleController::class, 'deleteDocument'])->whereNumber('contract')->name('document.delete');
            Route::get('/{contract}/pdf', [ContractLifecycleController::class, 'exportPdf'])->whereNumber('contract')->name('pdf');
        });

        // Karyawan & Log Karir (HR Staff diizinkan input/edit harian; Offboarding/PHK dibatasi HR Manager & Owner)
        Route::middleware('permission:employees.view,employees.create_edit,employees.manage')->group(function (): void {
            Route::get('/employees', [EmployeeDirectoryController::class, 'index'])->name('employees.index');
            Route::get('/employees/{member}', [EmployeeDirectoryController::class, 'show'])->name('employees.show');
            Route::get('/hr-reports/export-csv', [HrisSuiteV3Controller::class, 'exportEmployeeReportCsv'])->name('hr-reports.export-csv');
        });
        Route::middleware('permission:employees.manage')->group(function (): void {
            Route::post('/employees/{member}/transfer', [EmployeeDirectoryController::class, 'transfer'])->name('employees.transfer');
        });
        Route::middleware('permission:employees.create_edit,employees.manage')->group(function (): void {
            Route::post('/employees', [EmployeeDirectoryController::class, 'store'])->name('employees.store');
            Route::patch('/employees/{member}', [EmployeeDirectoryController::class, 'update'])->name('employees.update');
            Route::post('/employees/{member}/career-logs', [EmployeeDirectoryController::class, 'storeCareerLog'])->name('employees.career-logs.store');

            // Inventaris & Dokumen Onboarding (HR Staff, HR Manager & Owner)
            Route::get('/assets', [CompanyAssetV2Controller::class, 'index'])->name('assets.index');
            Route::post('/assets', [CompanyAssetV2Controller::class, 'store'])->name('assets.store');
            Route::patch('/assets/{asset}', [CompanyAssetV2Controller::class, 'update'])->name('assets.update');
        });
        Route::middleware(['module:offboarding', 'permission:offboarding.finalize,employees.manage'])->group(function (): void {
            // Offboarding & PHK (Khusus HR Manager & Owner — HR Staff diblokir 403)
            Route::get('/offboarding', [OffboardingV2Controller::class, 'index'])->name('offboarding.index');
            Route::post('/offboarding/initiate', [OffboardingV2Controller::class, 'initiate'])->name('offboarding.initiate');
            Route::patch('/offboarding/{offboardingCase}/checklist', [OffboardingV2Controller::class, 'toggleChecklist'])->name('offboarding.checklist');
            Route::post('/offboarding/{offboardingCase}/finalize', [OffboardingV2Controller::class, 'finalize'])->name('offboarding.finalize');
            Route::get('/offboarding/{offboardingCase}/paklaring', [OffboardingV2Controller::class, 'paklaring'])->name('offboarding.paklaring');
        });

        // Evaluasi Kinerja & KPI (Manager Kantor, Mandor Pabrik, HR Manager, Owner)
        Route::middleware(['module:performance', 'permission:employees.manage,performance.review_team,workspace.manage_division,workspace.view_all'])->group(function (): void {
            Route::get('/performance', [PerformanceV2Controller::class, 'index'])->name('performance.index');
            Route::post('/performance', [PerformanceV2Controller::class, 'store'])->name('performance.store');
        });

        Route::middleware('permission:leave.approve_l1,employees.manage')->group(function (): void {
            Route::patch('/offboarding/{offboardingCase}/l1-review', [OffboardingV2Controller::class, 'reviewL1'])->name('offboarding.l1-review');
        });

        // Absensi & Jadwal Shift
        Route::middleware(['module:attendance', 'permission:attendance.view_all,attendance.view_team,schedule.manage,workspace.manage_division'])->group(function (): void {
            Route::get('/attendance', [ShiftAttendanceController::class, 'index'])->name('attendance.index');
        });
        Route::middleware(['module:attendance', 'permission:attendance.view_all,schedule.manage'])->group(function (): void {
            Route::patch('/attendance/corrections/{correction}', [ShiftAttendanceController::class, 'reviewCorrection'])->name('attendance.corrections.review');
        });
        Route::middleware(['module:attendance', 'permission:schedule.manage'])->group(function (): void {
            Route::post('/attendance/shifts', [ShiftAttendanceController::class, 'storeShift'])->name('attendance.shifts.store');
        });

        // Approval Center Berjenjang (Manager/Mandor L1 -> HR Review -> HR Manager/Finance/Owner Final)
        Route::middleware('permission:leave.approve_l1,leave.review_hr,leave.approve_final,claim.approve_l1,claim.approve_final')->group(function (): void {
            Route::get('/approvals', [ApprovalCenterController::class, 'index'])->name('approvals.index');
            Route::patch('/approvals/leaves/{leave}', [ApprovalCenterController::class, 'reviewLeave'])->middleware('module:leave')->name('approvals.leaves.review');
            Route::patch('/approvals/overtimes/{overtime}', [ApprovalCenterController::class, 'reviewOvertime'])->middleware('module:overtime')->name('approvals.overtimes.review');
            Route::patch('/approvals/claims/{claim}', [ApprovalCenterController::class, 'reviewClaim'])->middleware('module:claims')->name('approvals.claims.review');
        });

        // Finance & Payroll (Alur 13 Langkah: Formula -> Generate -> Validasi HR -> Rekonsiliasi -> Approval & Kunci -> Transfer/Gagal -> Slip)
        Route::middleware(['module:payroll', 'permission:payroll.view,payroll.manage,payroll.approve_final'])->group(function (): void {
            Route::get('/payroll', [PayrollV2Controller::class, 'index'])->name('payroll.index');
            Route::get('/payroll/groups/{payrollGroup}/preview', [PayrollV2Controller::class, 'previewGroupPeriods'])->name('payroll.groups.preview');
            Route::get('/payroll/{payrollRun}/export-csv', [PayrollV2Controller::class, 'exportCsv'])->name('payroll.export-csv');
            Route::get('/payroll/{payrollRun}/reconcile', [PayrollV2Controller::class, 'reconcile'])->name('payroll.reconcile');
        });
        Route::middleware('permission:employees.manage,payroll.view,payroll.approve_final')->group(function (): void {
            Route::post('/payroll/{payrollRun}/hr-validate', [PayrollV2Controller::class, 'hrValidate'])->name('payroll.hr-validate');
        });
        Route::middleware('permission:payroll.manage')->group(function (): void {
            Route::post('/payroll/generate', [PayrollV2Controller::class, 'generate'])->name('payroll.generate');
            Route::patch('/payroll/items/{payrollItem}', [PayrollV2Controller::class, 'adjustItem'])->name('payroll.items.adjust');
            Route::post('/payroll/{payrollRun}/submit', [PayrollV2Controller::class, 'submitToOwner'])->name('payroll.submit');
        });
        Route::middleware('permission:payroll.approve_final')->group(function (): void {
            Route::post('/payroll/{payrollRun}/owner-review', [PayrollV2Controller::class, 'ownerReview'])->name('payroll.owner-review');
        });
        Route::middleware(['module:payroll', 'permission:payroll.manage,payroll.approve_final'])->group(function (): void {
            Route::post('/payroll/config', [PayrollV2Controller::class, 'updateConfig'])->name('payroll.config.update');
            Route::post('/payroll/groups', [PayrollV2Controller::class, 'storeGroup'])->name('payroll.groups.store');
            Route::patch('/payroll/groups/{payrollGroup}', [PayrollV2Controller::class, 'updateGroup'])->name('payroll.groups.update');
            Route::post('/payroll/groups/assign', [PayrollV2Controller::class, 'assignGroupEmployee'])->name('payroll.groups.assign');
            Route::post('/payroll/{payrollRun}/reopen', [PayrollV2Controller::class, 'reopen'])->name('payroll.reopen');
            Route::patch('/payroll/items/{payrollItem}/transfer', [PayrollV2Controller::class, 'recordTransfer'])->name('payroll.items.transfer');
            Route::post('/payroll/{payrollRun}/pay', [PayrollV2Controller::class, 'pay'])->name('payroll.pay');
        });

        // Rekrutmen ATS Enterprise (Phase 7J + Backward-Compatible Phase 1-7I Routes)
        Route::middleware(['module:recruitment', 'permission:recruitment.assist,recruitment.manage'])->group(function (): void {
            Route::get('/recruitment', [RecruitmentV2Controller::class, 'index'])->name('recruitment.index');
            Route::get('/recruitment/vacancies/{vacancy}', [AdvancedRecruitmentController::class, 'vacancyWorkspace'])->name('recruitment.vacancies.show');
            Route::get('/recruitment/assessments', [AdvancedRecruitmentController::class, 'assessmentsIndex'])->name('recruitment.assessments.index');
            Route::post('/recruitment/manpower', [AdvancedRecruitmentController::class, 'storeManpower'])->name('recruitment.manpower.store');
            Route::post('/recruitment/applications/{application}/screening-draft', [AdvancedRecruitmentController::class, 'saveScreeningDraft'])->name('recruitment.screening.draft');
            Route::post('/recruitment/vacancies/{vacancy}/bulk-screening', [AdvancedRecruitmentController::class, 'finalizeBulkScreening'])->name('recruitment.screening.bulk');
            Route::post('/recruitment/applications/{application}/invite-assessment', [AdvancedRecruitmentController::class, 'inviteAssessment'])->name('recruitment.assessments.invite');
            Route::post('/recruitment/attempts/{attempt}/grade', [AdvancedRecruitmentController::class, 'gradeAttempt'])->name('recruitment.attempts.grade');
            Route::post('/recruitment/applications/{application}/interviews', [AdvancedRecruitmentController::class, 'scheduleInterview'])->name('recruitment.interviews.schedule');
            Route::post('/recruitment/interviews/{schedule}/scorecard', [AdvancedRecruitmentController::class, 'submitScorecard'])->name('recruitment.interviews.scorecard');
            Route::patch('/recruitment/applications/{application}', [RecruitmentV2Controller::class, 'updateStage'])->name('recruitment.applications.stage');
            Route::post('/recruitment/applications/{application}/validate-onboarding', [RecruitmentV2Controller::class, 'validateOnboarding'])->middleware('module:onboarding')->name('recruitment.applications.validate-onboarding');
            Route::post('/recruitment/onboarding/{checklist}/item', [AdvancedRecruitmentController::class, 'updateOnboardingItem'])->middleware('module:onboarding')->name('recruitment.onboarding.item');
        });
        Route::middleware(['module:recruitment', 'permission:recruitment.manage'])->group(function (): void {
            Route::post('/recruitment/jobs', [RecruitmentV2Controller::class, 'storeJob'])->name('recruitment.jobs.store');
            Route::post('/recruitment/manpower/{manpowerRequest}/approve', [AdvancedRecruitmentController::class, 'approveManpower'])->name('recruitment.manpower.approve');
            Route::post('/recruitment/manpower/{manpowerRequest}/create-vacancy', [AdvancedRecruitmentController::class, 'createVacancyFromManpower'])->name('recruitment.manpower.create-vacancy');
            Route::post('/recruitment/vacancies/{vacancy}/close', [AdvancedRecruitmentController::class, 'closeVacancy'])->name('recruitment.vacancies.close');
            Route::post('/recruitment/questions', [AdvancedRecruitmentController::class, 'storeQuestion'])->name('recruitment.questions.store');
            Route::post('/recruitment/assessments', [AdvancedRecruitmentController::class, 'storeAssessment'])->name('recruitment.assessments.store');
            Route::post('/recruitment/applications/{application}/final-selection', [AdvancedRecruitmentController::class, 'recordFinalSelection'])->name('recruitment.final-selection');
            Route::post('/recruitment/applications/{application}/offers', [AdvancedRecruitmentController::class, 'createOffer'])->name('recruitment.offers.store');
            Route::post('/recruitment/offers/{offer}/{action}', [AdvancedRecruitmentController::class, 'transitionOffer'])->name('recruitment.offers.transition');
            Route::post('/recruitment/applications/{application}/medical', [AdvancedRecruitmentController::class, 'updateMedical'])->name('recruitment.medical.update');
            Route::post('/recruitment/applications/{application}/onboarding/init', [AdvancedRecruitmentController::class, 'initOnboarding'])->middleware('module:onboarding')->name('recruitment.onboarding.init');
            Route::post('/recruitment/applications/{application}/activate', [AdvancedRecruitmentController::class, 'activateEmployee'])->middleware('module:onboarding')->name('recruitment.activate');
            Route::post('/recruitment/activations/{activation}/complete-effective', [AdvancedRecruitmentController::class, 'completeEffectiveActivation'])->middleware('module:onboarding')->name('recruitment.activations.complete-effective');
            Route::post('/recruitment/activations/{activation}/preboarding', [AdvancedRecruitmentController::class, 'managePreBoarding'])->middleware('module:onboarding')->name('recruitment.activations.preboarding');
            Route::post('/recruitment/notifications/reconcile', [AdvancedRecruitmentController::class, 'reconcileNotifications'])->name('recruitment.notifications.reconcile');
            Route::post('/recruitment/applications/{application}/onboard', [RecruitmentV2Controller::class, 'onboard'])->middleware('module:onboarding')->name('recruitment.applications.onboard');
        });

        // Role, Jabatan & Kewenangan Approval (RBAC v3 — HR Staff diblokir 403)
        Route::middleware('permission:roles.manage')->group(function (): void {
            Route::get('/roles', [AppPortalController::class, 'roles'])->name('roles');
            Route::post('/roles', [AppPortalController::class, 'storeRole'])->name('roles.store');
            Route::patch('/roles/users/{member}', [AppPortalController::class, 'assignRole'])->name('roles.assign');
            Route::patch('/roles/departments/{department}/mode', [AppPortalController::class, 'updateDepartmentMode'])->name('roles.department-mode');
            Route::post('/roles/positions', [AppPortalController::class, 'storePosition'])->name('roles.positions.store');
        });
        Route::middleware(['module:approvals_configurable', 'permission:approvals.configure,roles.manage'])->group(function (): void {
            Route::post('/roles/approval-authorities', [AppPortalController::class, 'storeApprovalAuthority'])->name('roles.approval-authorities.store');
        });

        // Pengaturan Perusahaan, Multi-Lokasi GPS Geofence, Integrasi & Audit Log (HR Staff diblokir 403)
        Route::get('/settings/logo', [SettingsV2Controller::class, 'serveLogo'])->name('settings.logo');
        Route::middleware('permission:settings.manage')->group(function (): void {
            Route::get('/settings', [SettingsV2Controller::class, 'index'])->name('settings.index');
            Route::patch('/settings/company', [SettingsV2Controller::class, 'updateCompany'])->name('settings.company');
            Route::patch('/settings/attendance-policy', [SettingsV2Controller::class, 'updateAttendancePolicy'])->name('settings.attendance-policy');
            Route::patch('/settings/modules', [SettingsV2Controller::class, 'updateModules'])->name('settings.modules');
            Route::post('/settings/departments', [SettingsV2Controller::class, 'storeDepartment'])->name('settings.departments.store');
            Route::patch('/settings/departments/{department}', [SettingsV2Controller::class, 'updateDepartment'])->name('settings.departments.update');
            Route::post('/settings/locations', [SettingsV2Controller::class, 'storeLocation'])->name('settings.locations.store');
            Route::delete('/settings/locations/{officeLocation}', [SettingsV2Controller::class, 'destroyLocation'])->name('settings.locations.destroy');
            Route::middleware('module:attendance_integration')->group(function (): void {
                Route::get('/integrations', [IntegrationV3Controller::class, 'index'])->name('integrations.index');
                Route::post('/integrations', [IntegrationV3Controller::class, 'store'])->name('integrations.store');
                Route::post('/integrations/run-reminders', [IntegrationV3Controller::class, 'runExpiryReminders'])->name('integrations.reminders');
                Route::get('/integrations/calendar.ics', [IntegrationV3Controller::class, 'exportCalendarIcs'])->name('integrations.ics');
            });
        });

        // Unified Enterprise Reporting Center & PDF Engine (Phase 7I — RBAC, Module Entitlement, Print Preview, PDF/XLSX/CSV & Audit Log)
        Route::middleware('module:reports_basic')->group(function (): void {
            Route::get('/reports', [EnterpriseDocumentController::class, 'reportsIndex'])->name('reports.index');
            Route::get('/reports/{type}/preview', [EnterpriseDocumentController::class, 'reportPreview'])->name('reports.preview');
            Route::get('/reports/{type}/pdf', [EnterpriseDocumentController::class, 'reportPdf'])->name('reports.pdf');
            Route::get('/reports/export/{type}', [EnterpriseDocumentController::class, 'reportSpreadsheet'])->name('reports.export');
        });

        // Phase 4: Operational Activity Log, Append-Only Security Audit Trail & Safe Reminder Automations
        Route::get('/activity-log', [NotificationV2Controller::class, 'activityLog'])
            ->middleware('permission:employees.view,employees.manage,attendance.view_team,attendance.view_all,settings.manage')
            ->name('activity-log.index');
        Route::get('/audit-trail', [NotificationV2Controller::class, 'auditTrail'])
            ->middleware('permission:settings.manage,roles.manage,payroll.approve_final')
            ->name('audit-trail.index');
        Route::middleware('permission:settings.manage,payroll.manage,employees.manage')->group(function (): void {
            Route::get('/automations', [NotificationV2Controller::class, 'automationsIndex'])->name('automations.index');
            Route::post('/automations/rules', [NotificationV2Controller::class, 'storeReminderRule'])->name('automations.rules.store');
            Route::patch('/automations/rules/{reminderRule}/toggle', [NotificationV2Controller::class, 'toggleReminderRule'])->name('automations.rules.toggle');
        });

        // Paket & Tagihan SaaS (Finance & Owner)
        Route::middleware('permission:billing.manage')->group(function (): void {
            Route::get('/billing', [BillingV2Controller::class, 'index'])->name('billing.index');
            Route::post('/billing/{invoice}/confirm', [BillingV2Controller::class, 'confirmPayment'])->name('billing.confirm');
            Route::get('/billing/{invoice}/print', [BillingV2Controller::class, 'printInvoice'])->name('billing.print');
        });
    });

    // Development-only internal Design System showcase (strictly disabled outside local environment)
    if (app()->environment('local')) {
        Route::get('/dev/ui-kit', fn () => view('dev.ui-kit'))->name('dev.ui-kit');
    }

    // Hub Komunikasi & Laporan Divisi (Isolasi Tenant Ketat + Module Entitlement)
    Route::middleware(['account:company', 'tenant.isolated', 'module:division_reporting'])->prefix('hub')->name('hub.')->group(function (): void {
        Route::get('/', [CommunicationHubController::class, 'index'])->name('index');
        Route::post('/announcements', [CommunicationHubController::class, 'storeAnnouncement'])->name('announcements.store');
        Route::post('/chat', [CommunicationHubController::class, 'storeMessage'])->name('chat.store');
        Route::post('/reports', [CommunicationHubController::class, 'storeReport'])->name('reports.store');
        Route::patch('/reports/{report}', [CommunicationHubController::class, 'reviewReport'])->name('reports.review');
    });

    // Tahap 2: Unified Task Management (Shared Foundation) & HR Staff Workspace
    Route::middleware(['account:company', 'tenant.isolated'])->group(function (): void {
        Route::get('/hr-workspace', [TaskManagementController::class, 'hrWorkspace'])->name('hr.workspace');

        Route::middleware('module:tasks')->prefix('tasks')->name('tasks.')->group(function (): void {
            Route::get('/', [TaskManagementController::class, 'index'])->name('index');
            Route::post('/', [TaskManagementController::class, 'store'])->name('store');
            Route::patch('/{task}/status', [TaskManagementController::class, 'updateStatus'])->name('status');
            Route::post('/{task}/review', [TaskManagementController::class, 'review'])->name('review');
            Route::patch('/{task}/checklist', [TaskManagementController::class, 'toggleChecklist'])->name('checklist');
            Route::post('/{task}/comments', [TaskManagementController::class, 'storeComment'])->name('comments.store');
            Route::get('/{task}/attachment', [TaskManagementController::class, 'downloadAttachment'])->name('attachment');
            Route::post('/{task}/remind', [TaskManagementController::class, 'sendReminder'])->name('remind');
            Route::post('/{task}/escalate', [TaskManagementController::class, 'escalate'])->name('escalate');
        });

        // Tahap 2 & 5: Cross-Division Work Request (Permintaan Lintas Divisi <-> Execution Task)
        Route::middleware('module:work_requests')->prefix('work-requests')->name('work-requests.')->group(function (): void {
            Route::get('/', [WorkRequestController::class, 'index'])->name('index');
            Route::post('/', [WorkRequestController::class, 'store'])->name('store');
            Route::patch('/{workRequest}/status', [WorkRequestController::class, 'updateStatus'])->name('status');
            Route::patch('/{workRequest}/reassign', [WorkRequestController::class, 'reassign'])->name('reassign');
            Route::post('/{workRequest}/comments', [WorkRequestController::class, 'storeComment'])->name('comments.store');
            Route::get('/{workRequest}/attachment', [WorkRequestController::class, 'downloadAttachment'])->name('attachment');
            Route::post('/{workRequest}/deliverable', [WorkRequestController::class, 'uploadDeliverable'])->name('deliverable.upload');
            Route::get('/{workRequest}/deliverable', [WorkRequestController::class, 'downloadDeliverable'])->name('deliverable.download');
        });

        // Tahap 4: HRIS Suite (Org Chart, Dokumen Privasi, Leave Policy, Learning) & Employee Feedback
        Route::prefix('hris')->name('hris.')->group(function (): void {
            Route::get('/suite', [HrisSuiteV3Controller::class, 'suite'])->name('suite');
            Route::post('/documents', [HrisSuiteV3Controller::class, 'storeDocument'])->name('documents.store');
            Route::get('/documents/{document}/download', [HrisSuiteV3Controller::class, 'downloadDocument'])->name('documents.download');
            Route::patch('/lifecycle/{member}', [HrisSuiteV3Controller::class, 'updateLifecycle'])->name('lifecycle.update');
            Route::post('/leave-policies', [HrisSuiteV3Controller::class, 'storeLeavePolicy'])->middleware('module:leave')->name('leave-policies.store');
            Route::post('/holidays', [HrisSuiteV3Controller::class, 'storeHoliday'])->middleware('module:leave')->name('holidays.store');
            Route::post('/certifications', [HrisSuiteV3Controller::class, 'storeCertification'])->name('certifications.store');
        });

        Route::prefix('feedback')->name('feedback.')->group(function (): void {
            Route::get('/', [HrisSuiteV3Controller::class, 'feedbackIndex'])->name('index');
            Route::post('/', [HrisSuiteV3Controller::class, 'storeFeedback'])->name('store');
            Route::patch('/{feedback}/respond', [HrisSuiteV3Controller::class, 'respondFeedback'])->name('respond');
        });
    });

    // Tahap 3, 4 & 6: Operational Work, Production Monitoring & Safety K3 Khusus Pabrik (Mandor, Operator & Owner — Isolasi Area/Lokasi)
    Route::middleware(['account:company', 'tenant.isolated', 'module:factory_operations', 'permission:factory.instructions,factory.checklist,factory.execute_checklist,factory.handover'])->prefix('factory')->name('factory.')->group(function (): void {
        Route::get('/instructions', [FactoryOperationsController::class, 'instructions'])->name('instructions');
        Route::post('/plans', [FactoryOperationsController::class, 'storePlan'])->name('plans.store');
        Route::patch('/plans/{plan}/status', [FactoryOperationsController::class, 'updatePlanStatus'])->name('plans.status');
        Route::get('/monitoring', [FactoryOperationsController::class, 'monitoring'])->name('monitoring');
        Route::get('/monitoring/export-csv', [FactoryOperationsController::class, 'exportMonitoringCsv'])->name('monitoring.export-csv');
        Route::get('/checklist', [FactoryOperationsController::class, 'checklist'])->name('checklist');
        Route::post('/logs', [FactoryOperationsController::class, 'storeLog'])->name('logs.store');
        Route::patch('/logs/{log}/review', [FactoryOperationsController::class, 'reviewLog'])->name('logs.review');
        Route::get('/logs/{log}/photo', [FactoryOperationsController::class, 'downloadPhoto'])->name('logs.photo');
        Route::get('/handover', [FactoryOperationsController::class, 'handover'])->name('handover');
        Route::post('/handover', [FactoryOperationsController::class, 'storeHandover'])->name('handover.store');
        Route::patch('/handover/{handover}/ack', [FactoryOperationsController::class, 'acknowledgeHandover'])->name('handover.ack');
        Route::get('/safety', [FactoryOperationsController::class, 'safety'])->name('safety');
        Route::post('/safety', [FactoryOperationsController::class, 'storeSafety'])->name('safety.store');
        Route::patch('/safety/{incident}', [FactoryOperationsController::class, 'updateSafety'])->name('safety.update');
    });

    // Portal Karyawan Mobile-First (ESS — Isolasi Tenant Ketat + Module Entitlement)
    Route::middleware(['account:company', 'tenant.isolated', 'module:ess'])->prefix('ess')->name('ess.')->group(function (): void {
        Route::get('/', [AppPortalController::class, 'essDashboard'])->name('dashboard');
        Route::post('/clock', [EssOperationsController::class, 'clock'])->middleware('module:attendance')->name('clock');
        Route::get('/requests', [EssOperationsController::class, 'requests'])->name('requests');
        Route::post('/requests/leave', [EssOperationsController::class, 'storeLeave'])->middleware('module:leave')->name('requests.leave');
        Route::post('/requests/overtime', [EssOperationsController::class, 'storeOvertime'])->middleware('module:overtime')->name('requests.overtime');
        Route::post('/requests/claim', [EssOperationsController::class, 'storeClaim'])->middleware('module:claims')->name('requests.claim');
        Route::post('/requests/attendance-correction', [EssOperationsController::class, 'storeAttendanceCorrection'])->middleware('module:attendance')->name('requests.attendance-correction');
        Route::post('/requests/resign', [OffboardingV2Controller::class, 'submitResign'])->middleware('module:offboarding')->name('requests.resign');
        Route::get('/payslips', [PayrollV2Controller::class, 'essPayslips'])->middleware('module:payroll')->name('payslips.index');
        Route::get('/payslips/{payrollItem}', [PayrollV2Controller::class, 'essPayslipShow'])->middleware('module:payroll')->name('payslips.show');
        Route::get('/performance', [PerformanceV2Controller::class, 'essIndex'])->middleware('module:performance')->name('performance.index');
    });

    // Project Management Monu-Style (Divisi Kantor & Lintas Divisi — Isolasi Tenant Ketat)
    Route::middleware(['account:company', 'tenant.isolated', 'module:projects'])->prefix('projects')->name('projects.')->group(function (): void {
        Route::get('/', [ProjectWorkspaceController::class, 'index'])->name('index');
        Route::post('/workspaces', [ProjectWorkspaceController::class, 'storeProject'])->name('workspaces.store');
        Route::post('/workspaces/{project}/members', [ProjectWorkspaceController::class, 'addMember'])->name('workspaces.members.store');
        Route::get('/workspaces/{project}/report-csv', [ProjectWorkspaceController::class, 'exportReportCsv'])->name('workspaces.report-csv');
        Route::get('/tasks/{task}', [ProjectWorkspaceController::class, 'showTask'])->name('tasks.show');
        Route::post('/tasks', [ProjectWorkspaceController::class, 'storeTask'])->name('tasks.store');
        Route::patch('/tasks/{task}', [ProjectWorkspaceController::class, 'updateTask'])->name('tasks.update');
        Route::patch('/tasks/{task}/status', [ProjectWorkspaceController::class, 'updateStatus'])->name('tasks.status');
        Route::patch('/tasks/{task}/checklist', [ProjectWorkspaceController::class, 'toggleChecklist'])->name('tasks.checklist');
        Route::delete('/tasks/{task}', [ProjectWorkspaceController::class, 'destroyTask'])->name('tasks.destroy');
        Route::post('/tasks/{task}/comments', [ProjectWorkspaceController::class, 'storeComment'])->name('tasks.comments.store');
        Route::post('/assets', [ProjectWorkspaceController::class, 'storeAsset'])->name('assets.store');
        Route::get('/assets/{asset}/download', [ProjectWorkspaceController::class, 'downloadAsset'])->name('assets.download');
        Route::delete('/assets/{asset}', [ProjectWorkspaceController::class, 'destroyAsset'])->name('assets.destroy');
    });

    // Phase 5: Two-Factor Challenge, Account Security & Session Management (All authenticated roles)
    Route::get('/two-factor/challenge', [SecurityAccountV5Controller::class, 'showTwoFactorChallenge'])->name('two-factor.challenge');
    Route::post('/two-factor/challenge', [SecurityAccountV5Controller::class, 'verifyTwoFactorChallenge'])->name('two-factor.verify');

    Route::prefix('account/security')->name('account.security')->group(function (): void {
        Route::get('/', [SecurityAccountV5Controller::class, 'index']);
        Route::post('/2fa/begin', [SecurityAccountV5Controller::class, 'beginTwoFactorEnrollment'])->name('.2fa.begin');
        Route::post('/2fa/confirm', [SecurityAccountV5Controller::class, 'confirmTwoFactorEnrollment'])->name('.2fa.confirm');
        Route::post('/2fa/recovery', [SecurityAccountV5Controller::class, 'regenerateRecoveryCodes'])->name('.2fa.recovery');
        Route::delete('/2fa', [SecurityAccountV5Controller::class, 'disableTwoFactor'])->name('.2fa.disable');
        Route::delete('/sessions/{session}', [SecurityAccountV5Controller::class, 'revokeSession'])->name('.sessions.revoke');
        Route::post('/sessions/revoke-others', [SecurityAccountV5Controller::class, 'revokeOtherSessions'])->name('.sessions.revoke-others');
        Route::post('/api-credentials/{config}/rotate', [SecurityAccountV5Controller::class, 'rotateIntegrationKey'])->middleware(['account:company', 'tenant.isolated'])->name('.api.rotate');
        Route::post('/api-credentials/{config}/revoke', [SecurityAccountV5Controller::class, 'revokeIntegrationKey'])->middleware(['account:company', 'tenant.isolated'])->name('.api.revoke');
    });

    // Phase 5: Enterprise Data Center (Import/Export, Templates, Retention & Privacy — Tenant Isolated)
    Route::middleware(['account:company', 'tenant.isolated'])->prefix('app/data-center')->name('app.data-center')->group(function (): void {
        Route::get('/', [DataManagementV5Controller::class, 'index']);
        Route::get('/templates/{domain}', [DataManagementV5Controller::class, 'downloadTemplate'])->name('.template');
        Route::post('/import/preview', [DataManagementV5Controller::class, 'uploadPreview'])->name('.import.preview');
        Route::post('/import/{batch}/confirm', [DataManagementV5Controller::class, 'confirmImport'])->name('.import.confirm');
        Route::post('/import/{batch}/cancel', [DataManagementV5Controller::class, 'cancelImport'])->name('.import.cancel');
        Route::get('/import/{batch}/errors', [DataManagementV5Controller::class, 'downloadImportErrors'])->name('.import.errors');
        Route::post('/export', [DataManagementV5Controller::class, 'generateExport'])->name('.export.generate');
        Route::get('/export/{export}/download', [DataManagementV5Controller::class, 'downloadExport'])->name('.export.download');
        Route::post('/retention', [DataManagementV5Controller::class, 'updateRetentionPolicy'])->name('.retention.update');
        Route::post('/privacy-requests', [DataManagementV5Controller::class, 'storePrivacyRequest'])->name('.privacy.store');
    });

    // Phase 6: Tenant Owner Billing Portal (Strictly isolated from platform expenses & simulator)
    Route::middleware(['account:company', 'tenant.isolated'])->prefix('app/billing-portal')->name('app.billing-portal')->group(function (): void {
        Route::get('/', [SaasBillingV6Controller::class, 'tenantPortal']);
        Route::post('/invoices/{invoice}/manual-payment', [SaasBillingV6Controller::class, 'submitTenantManualPayment'])->name('.manual-payment');
    });

    // Phase 7H: Employee Official Photo, Digital ID Card, Smart Attendance Policy, Devices & Two-Step Verification
    Route::middleware(['account:company', 'tenant.isolated'])->group(function (): void {
        Route::post('/app/employees/{member}/photo', [EmployeeIdentityController::class, 'uploadPhoto'])->name('app.employees.photo.upload');
        Route::post('/app/employees/{member}/photo/approve', [EmployeeIdentityController::class, 'approvePhoto'])->name('app.employees.photo.approve');
        Route::delete('/app/employees/{member}/photo', [EmployeeIdentityController::class, 'removePhoto'])->name('app.employees.photo.remove');
        Route::get('/app/employees/{member}/photo/{variant?}', [EmployeeIdentityController::class, 'servePhoto'])->name('app.employees.photo.serve');
        Route::post('/app/employees/{member}/id-card/issue', [EmployeeIdentityController::class, 'issueCard'])->name('app.employees.id-card.issue');
        Route::post('/app/id-cards/{card}/revoke', [EmployeeIdentityController::class, 'revokeCard'])->name('app.id-cards.revoke');
        Route::get('/app/employees/{member}/id-card/print', [EmployeeIdentityController::class, 'printCard'])->name('app.employees.id-card.print');
        Route::get('/app/identity-verify/{token}', [EmployeeIdentityController::class, 'authorizedVerify'])->name('app.identity.verify');

        Route::get('/app/smart-attendance', [SmartAttendanceController::class, 'settingsAndDevices'])->name('app.smart-attendance.index');
        Route::post('/app/smart-attendance/policy', [SmartAttendanceController::class, 'savePolicy'])->name('app.smart-attendance.policy.save');
        Route::post('/app/smart-attendance/devices', [SmartAttendanceController::class, 'enrollDevice'])->name('app.smart-attendance.devices.enroll');
        Route::post('/app/smart-attendance/devices/{device}/rotate', [SmartAttendanceController::class, 'rotateDevice'])->name('app.smart-attendance.devices.rotate');
        Route::post('/app/smart-attendance/devices/{device}/revoke', [SmartAttendanceController::class, 'revokeDevice'])->name('app.smart-attendance.devices.revoke');

        Route::get('/ess/my-id-card', [EmployeeIdentityController::class, 'myCard'])->name('ess.my-id-card');
        Route::get('/ess/attendance-verify/pending', [SmartAttendanceController::class, 'myPendingJson'])->name('ess.attendance-verify.pending');
        Route::get('/ess/attendance-verify/{verification}', [SmartAttendanceController::class, 'showPendingVerification'])->name('ess.attendance-verify.show');
        Route::post('/ess/attendance-verify/{verification}/complete', [SmartAttendanceController::class, 'completePendingVerification'])->name('ess.attendance-verify.complete');

        // Phase 7I: Employee Biodata PDF, Single/Batch Digital ID Card PDF, Payslip PDF, Document Branding & Official HR Document Lifecycle
        Route::get('/app/employees/{member}/biodata-pdf', [EnterpriseDocumentController::class, 'employeeBiodataPdf'])->name('app.employees.biodata-pdf');
        Route::get('/app/employees/{member}/id-card/pdf', [EnterpriseDocumentController::class, 'employeeIdCardPdf'])->name('app.employees.id-card.pdf');
        Route::post('/app/id-cards/batch-pdf', [EnterpriseDocumentController::class, 'batchIdCardsPdf'])->name('app.id-cards.batch-pdf');
        Route::get('/app/payslips/{payrollItem}/pdf', [EnterpriseDocumentController::class, 'payslipPdf'])->name('app.payslips.pdf');

        Route::get('/app/documents/settings', [EnterpriseDocumentController::class, 'settingsIndex'])->name('app.documents.settings');
        Route::post('/app/documents/settings', [EnterpriseDocumentController::class, 'saveSettings'])->name('app.documents.settings.save');
        Route::post('/app/documents/signatories', [EnterpriseDocumentController::class, 'storeSignatory'])->name('app.documents.signatories.store');

        Route::get('/app/documents', [EnterpriseDocumentController::class, 'documentsIndex'])->name('app.documents.index');
        Route::post('/app/documents', [EnterpriseDocumentController::class, 'storeDraft'])->name('app.documents.store');
        Route::get('/app/documents/{document}/preview', [EnterpriseDocumentController::class, 'previewDocument'])->name('app.documents.preview');
        Route::get('/app/documents/{document}/download', [EnterpriseDocumentController::class, 'downloadDocumentPdf'])->name('app.documents.download');
        Route::post('/app/documents/{document}/submit', [EnterpriseDocumentController::class, 'submitDocument'])->name('app.documents.submit');
        Route::post('/app/documents/{document}/approve', [EnterpriseDocumentController::class, 'approveDocument'])->name('app.documents.approve');
        Route::post('/app/documents/{document}/issue', [EnterpriseDocumentController::class, 'issueDocument'])->name('app.documents.issue');
        Route::post('/app/documents/{document}/revise', [EnterpriseDocumentController::class, 'reviseDocument'])->name('app.documents.revise');
        Route::post('/app/documents/{document}/void', [EnterpriseDocumentController::class, 'voidDocument'])->name('app.documents.void');
    });

    // Portal Pelamar Kerja
    Route::middleware('account:applicant')->prefix('career')->name('applicant.')->group(function (): void {
        Route::get('/', [AppPortalController::class, 'applicantDashboard'])->name('dashboard');
        Route::post('/apply/{jobOpening}', [RecruitmentV2Controller::class, 'applicantApply'])->name('apply');
        Route::post('/onboarding/{application}', [RecruitmentV2Controller::class, 'applicantSubmitOnboarding'])->name('onboarding.submit');
        Route::post('/profile', [CandidatePortalController::class, 'updateProfile'])->name('profile.update');
        Route::post('/assessments/{invitation}/start', [CandidatePortalController::class, 'startAssessment'])->name('assessments.start');
        Route::get('/attempts/{attempt}', [CandidatePortalController::class, 'takeAssessment'])->name('assessments.take');
        Route::post('/attempts/{attempt}/autosave', [CandidatePortalController::class, 'autosaveAnswer'])->name('assessments.autosave');
        Route::post('/attempts/{attempt}/submit', [CandidatePortalController::class, 'submitAssessment'])->name('assessments.submit');
        Route::post('/interviews/{schedule}/respond', [CandidatePortalController::class, 'respondInterview'])->name('interviews.respond');
        Route::post('/offers/{offer}/respond', [CandidatePortalController::class, 'respondOffer'])->name('offers.respond');
        Route::get('/offers/{offer}/download', [CandidatePortalController::class, 'downloadOfferPdf'])->name('offers.download');
        Route::post('/onboarding-checklist/{checklist}/item', [CandidatePortalController::class, 'updateOnboardingItem'])->name('onboarding.item');
    });

    // Portal Superadmin Platform (Terisolasi dari data operasional tenant)
    Route::middleware('account:superadmin')->prefix('superadmin')->name('superadmin.')->group(function (): void {
        Route::get('/', [AppPortalController::class, 'superadminDashboard'])->name('dashboard');
    Route::get('/tenants', [AppPortalController::class, 'superadminTenants'])->name('tenants.index');
        Route::get('/settings', [SuperadminPlatformController::class, 'settings'])->name('settings');
        Route::patch('/settings/rate-bounds', [SuperadminPlatformController::class, 'updatePlatformBounds'])->name('settings.rate-bounds');
        Route::post('/settings/plans', [SuperadminPlatformController::class, 'savePlan'])->name('settings.plans.save');
        Route::patch('/tenants/{tenant}/plan', [SuperadminPlatformController::class, 'assignTenantPlan'])->name('tenants.plan');
        Route::get('/monitoring', [AppPortalController::class, 'superadminMonitoring'])->name('monitoring');
        Route::patch('/tenants/{tenant}', [AppPortalController::class, 'superadminUpdateTenant'])->name('tenants.update');
        Route::post('/invoices', [BillingV2Controller::class, 'superadminStoreInvoice'])->name('invoices.store');
        Route::post('/invoices/{invoice}/verify', [BillingV2Controller::class, 'superadminVerify'])->name('invoices.verify');
        Route::get('/invoices/{invoice}/print', [BillingV2Controller::class, 'printInvoice'])->name('invoices.print');

        // Phase 6: Superadmin Enterprise Billing Hub & Pricing/Profit Simulator
        Route::prefix('billing')->name('billing.')->group(function (): void {
            Route::get('/', [SaasBillingV6Controller::class, 'superadminOverview'])->name('index');
            Route::get('/simulator', [SaasBillingV6Controller::class, 'simulator'])->name('simulator');
            Route::post('/simulator/scenarios', [SaasBillingV6Controller::class, 'saveScenario'])->name('simulator.save');
            Route::get('/simulator/scenarios/{scenario}/export', [SaasBillingV6Controller::class, 'exportScenario'])->name('simulator.export');
            Route::post('/pricing/draft', [SaasBillingV6Controller::class, 'storePricingDraft'])->name('pricing.draft');
            Route::post('/pricing/{version}/publish', [SaasBillingV6Controller::class, 'publishPricingVersion'])->name('pricing.publish');
            Route::post('/payments/{payment}/verify', [SaasBillingV6Controller::class, 'verifyPayment'])->name('payments.verify');
        });

        // Phase 7L: Superadmin Website Management Engine (Strictly Platform Superadmin Only)
        Route::prefix('website')->name('website.')->group(function (): void {
            Route::get('/', [SuperadminWebsiteController::class, 'overview'])->name('index');
            Route::get('/preview', [SuperadminWebsiteController::class, 'previewHomepage'])->name('preview');

            Route::get('/sections', [SuperadminWebsiteController::class, 'sections'])->name('sections');
            Route::patch('/sections/{section}/draft', [SuperadminWebsiteController::class, 'saveSectionDraft'])->name('sections.draft');
            Route::post('/sections/{section}/publish', [SuperadminWebsiteController::class, 'publishSection'])->name('sections.publish');
            Route::post('/sections/{section}/unpublish', [SuperadminWebsiteController::class, 'unpublishSection'])->name('sections.unpublish');
            Route::post('/sections/{section}/restore', [SuperadminWebsiteController::class, 'restoreSection'])->name('sections.restore');

            Route::get('/articles', [SuperadminWebsiteController::class, 'articles'])->name('articles');
            Route::post('/articles', [SuperadminWebsiteController::class, 'storeArticle'])->name('articles.store');
            Route::patch('/articles/{article}', [SuperadminWebsiteController::class, 'updateArticle'])->name('articles.update');

            Route::get('/faqs', [SuperadminWebsiteController::class, 'faqs'])->name('faqs');
            Route::post('/faqs', [SuperadminWebsiteController::class, 'storeFaq'])->name('faqs.store');
            Route::patch('/faqs/{faq}', [SuperadminWebsiteController::class, 'updateFaq'])->name('faqs.update');

            Route::get('/media', [SuperadminWebsiteController::class, 'media'])->name('media');
            Route::post('/media', [SuperadminWebsiteController::class, 'uploadMedia'])->name('media.upload');
            Route::post('/media/{media}/approve', [SuperadminWebsiteController::class, 'approveMedia'])->name('media.approve');
            Route::get('/media/{media}/preview', [SuperadminWebsiteController::class, 'previewMedia'])->name('media.preview');
            Route::delete('/media/{media}', [SuperadminWebsiteController::class, 'deleteMedia'])->name('media.delete');

            Route::get('/leads', [SuperadminWebsiteController::class, 'leads'])->name('leads');
            Route::patch('/leads/{lead}', [SuperadminWebsiteController::class, 'updateLead'])->name('leads.update');
            Route::get('/leads/export-csv', [SuperadminWebsiteController::class, 'exportLeadsCsv'])->name('leads.export-csv');

            Route::get('/settings', [SuperadminWebsiteController::class, 'settings'])->name('settings');
            Route::patch('/settings', [SuperadminWebsiteController::class, 'updateSettings'])->name('settings.update');
            Route::post('/settings/publish', [SuperadminWebsiteController::class, 'publishSettings'])->name('settings.publish');
            Route::post('/settings/restore', [SuperadminWebsiteController::class, 'restoreSettings'])->name('settings.restore');
        });
    });
});
