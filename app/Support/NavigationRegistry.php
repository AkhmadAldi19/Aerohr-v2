<?php

namespace App\Support;

use App\Models\User;

/**
 * Role-specific grouped sidebar navigation for AEROHR v3 (10 Roles).
 * Default language: Indonesian ('id'), switchable to English ('en') via /locale/{locale}.
 * Every item is gated by backend permissions so unauthorized menus never render.
 */
class NavigationRegistry
{
    /**
     * @return list<array{heading: string, items: list<array{label: string, url: string, active: bool, badge?: string|int|null}>}>
     */
    public static function forUser(User $user, int $pendingApprovalCount = 0): array
    {
        $slug = $user->roleSlug();
        $inEss = request()->routeIs('ess.*');

        // 1. SUPERADMIN PLATFORM
        if ($slug === 'superadmin') {
            return [
                [
                    'heading' => __('nav.group_superadmin'),
                    'items' => [
                        ['label' => __('nav.overview'), 'url' => route('superadmin.dashboard'), 'active' => request()->routeIs('superadmin.dashboard')],
                        ['label' => __('nav.tenant_management'), 'url' => route('superadmin.dashboard').'#tenants', 'active' => false],
                        ['label' => __('nav.subscription_billing'), 'url' => route('superadmin.dashboard').'#billing', 'active' => false],
                        ['label' => __('nav.platform_settings'), 'url' => route('superadmin.settings'), 'active' => request()->routeIs('superadmin.settings')],
                        ['label' => __('nav.system_monitoring'), 'url' => route('superadmin.monitoring'), 'active' => request()->routeIs('superadmin.monitoring')],
                    ],
                ],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.platform_calendar'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')],
                    ],
                ],
            ];
        }

        // 10. PELAMAR
        if ($slug === 'applicant') {
            return [
                [
                    'heading' => __('nav.group_applicant'),
                    'items' => [
                        ['label' => __('nav.career_applications'), 'url' => route('applicant.dashboard'), 'active' => request()->routeIs('applicant.*')],
                        ['label' => __('nav.candidate_profile'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')],
                        ['label' => __('nav.interview_schedule'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                    ],
                ],
            ];
        }

        // Management users switched into personal ESS mode
        if ($inEss && $user->isManagementPortal()) {
            return self::essMenu($user);
        }

        // 2. OWNER / DIRECTOR
        if ($slug === 'owner') {
            $items = [
                ['label' => __('nav.executive_dashboard'), 'url' => route('app.dashboard'), 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('roles.manage')) {
                $items[] = ['label' => __('nav.organization'), 'url' => route('app.roles'), 'active' => request()->routeIs('app.roles*', 'hris.suite')];
            }
            if ($user->hasPermission('employees.manage')) {
                $items[] = ['label' => __('nav.people_management'), 'url' => route('app.employees.index'), 'active' => request()->routeIs('app.employees*', 'app.attendance*', 'app.assets*', 'app.offboarding*', 'app.recruitment*')];
            }
            if ($user->hasAnyPermission(['leave.approve_final', 'payroll.approve_final'])) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'active' => request()->routeIs('app.approvals*', 'app.payroll*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('workspace.view_all')) {
                $items[] = ['label' => __('nav.performance_projects'), 'url' => route('projects.index'), 'active' => request()->routeIs('projects*', 'app.performance*', 'tasks.*', 'work-requests.*')];
            }
            if ($user->hasPermission('settings.manage')) {
                $items[] = ['label' => __('nav.company_control'), 'url' => route('app.settings.index'), 'active' => request()->routeIs('app.settings*', 'app.billing*', 'app.integrations*')];
            }
            $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'active' => request()->routeIs('app.reports*')];

            return [
                ['heading' => __('nav.group_owner'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 3. HR MANAGER
        if ($slug === 'hr_manager') {
            $items = [
                ['label' => __('nav.hr_dashboard'), 'url' => route('app.dashboard'), 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('employees.manage')) {
                $items[] = ['label' => __('nav.employee_management'), 'url' => route('app.employees.index'), 'active' => request()->routeIs('app.employees*', 'app.assets*', 'app.offboarding*', 'hr.workspace')];
            }
            if ($user->hasPermission('attendance.view_all')) {
                $items[] = ['label' => __('nav.attendance_scheduling'), 'url' => route('app.attendance.index'), 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('leave.approve_final')) {
                $items[] = ['label' => __('nav.leave_requests'), 'url' => route('app.approvals.index'), 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('recruitment.manage')) {
                $items[] = ['label' => __('nav.recruitment_onboarding'), 'url' => route('app.recruitment.index'), 'active' => request()->routeIs('app.recruitment*')];
            }
            if ($user->hasPermission('payroll.view')) {
                $items[] = ['label' => __('nav.compensation_benefits'), 'url' => route('app.payroll.index'), 'active' => request()->routeIs('app.payroll*')];
            }
            if ($user->hasPermission('performance.review_team')) {
                $items[] = ['label' => __('nav.performance_development'), 'url' => route('app.performance.index'), 'active' => request()->routeIs('app.performance*', 'hris.suite')];
            }
            if ($user->hasPermission('settings.manage')) {
                $items[] = ['label' => __('nav.hr_administration'), 'url' => route('app.settings.index'), 'active' => request()->routeIs('app.settings*', 'app.roles*', 'app.integrations*')];
            }
            $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'active' => request()->routeIs('app.reports*')];

            return [
                ['heading' => __('nav.group_hr_manager'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 4. HR STAFF
        if ($slug === 'hr_staff') {
            $items = [];
            if ($user->hasPermission('dashboard.hr')) {
                $items[] = ['label' => __('nav.hr_workspace'), 'url' => route('hr.workspace'), 'active' => request()->routeIs('hr.workspace', 'app.dashboard')];
            }
            if ($user->hasPermission('employees.create_edit')) {
                $items[] = ['label' => __('nav.employee_administration'), 'url' => route('app.employees.index'), 'active' => request()->routeIs('app.employees*')];
            }
            if ($user->hasPermission('recruitment.assist')) {
                $items[] = ['label' => __('nav.recruitment_tasks'), 'url' => route('app.recruitment.index'), 'active' => request()->routeIs('app.recruitment*')];
            }
            if ($user->hasPermission('employees.create_edit')) {
                $items[] = ['label' => __('nav.onboarding_tasks'), 'url' => route('app.assets.index'), 'active' => request()->routeIs('app.assets*')];
            }
            if ($user->hasPermission('attendance.view_all')) {
                $items[] = ['label' => __('nav.attendance_administration'), 'url' => route('app.attendance.index'), 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('employees.create_edit')) {
                $items[] = ['label' => __('nav.document_administration'), 'url' => route('hris.suite', ['tab' => 'documents']), 'active' => request()->routeIs('hris.suite')];
            }
            $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'active' => request()->routeIs('work-requests.*')];

            return [
                ['heading' => __('nav.group_hr_staff'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 5. FINANCE & PAYROLL
        if ($slug === 'finance_payroll') {
            $items = [
                ['label' => __('nav.finance_dashboard'), 'url' => route('app.dashboard'), 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('payroll.manage')) {
                $items[] = ['label' => __('nav.payroll_management'), 'url' => route('app.payroll.index'), 'active' => request()->routeIs('app.payroll*')];
            }
            if ($user->hasPermission('claim.approve_final')) {
                $items[] = ['label' => __('nav.claims_reimbursements'), 'url' => route('app.approvals.index'), 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('employees.view')) {
                $items[] = ['label' => __('nav.employee_compensation'), 'url' => route('app.employees.index'), 'active' => request()->routeIs('app.employees*')];
            }
            if ($user->hasAnyPermission(['reports.finance', 'billing.manage'])) {
                $items[] = ['label' => __('nav.financial_reports'), 'url' => route('app.billing.index'), 'active' => request()->routeIs('app.billing*')];
            }
            $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'active' => request()->routeIs('app.reports*')];
            $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'active' => request()->routeIs('work-requests.*')];

            return [
                ['heading' => __('nav.group_finance'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 6. MANAGER KANTOR
        if ($slug === 'office_manager') {
            $items = [
                ['label' => __('nav.team_dashboard'), 'url' => route('app.dashboard'), 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('attendance.view_team')) {
                $items[] = ['label' => __('nav.team_management'), 'url' => route('app.attendance.index'), 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('leave.approve_l1')) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            $items[] = ['label' => __('nav.team_tasks'), 'url' => route('tasks.index', ['view' => 'team']), 'active' => request()->routeIs('tasks.*')];
            $items[] = ['label' => __('nav.projects'), 'url' => route('projects.index'), 'active' => request()->routeIs('projects*')];
            $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'active' => request()->routeIs('work-requests.*')];
            if ($user->hasPermission('performance.review_team')) {
                $items[] = ['label' => __('nav.team_performance'), 'url' => route('app.performance.index'), 'active' => request()->routeIs('app.performance*')];
            }

            return [
                ['heading' => __('nav.group_office_manager'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 7. MANDOR PABRIK
        if ($slug === 'factory_supervisor') {
            $items = [
                ['label' => __('nav.shift_management'), 'url' => route('app.dashboard'), 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('factory.instructions')) {
                $items[] = ['label' => __('nav.work_instructions'), 'url' => route('factory.instructions'), 'active' => request()->routeIs('factory.instructions')];
            }
            if ($user->hasPermission('factory.checklist')) {
                $items[] = ['label' => __('nav.production_checklist'), 'url' => route('factory.checklist'), 'active' => request()->routeIs('factory.checklist')];
            }
            if ($user->hasPermission('attendance.view_team')) {
                $items[] = ['label' => __('nav.production_monitoring'), 'url' => route('factory.monitoring'), 'active' => request()->routeIs('factory.monitoring*')];
            }
            if ($user->hasPermission('factory.issues')) {
                $items[] = ['label' => __('nav.issue_k3_reports'), 'url' => route('factory.safety'), 'active' => request()->routeIs('factory.safety')];
            }
            if ($user->hasPermission('factory.handover')) {
                $items[] = ['label' => __('nav.shift_handover'), 'url' => route('factory.handover'), 'active' => request()->routeIs('factory.handover')];
            }
            if ($user->hasPermission('leave.approve_l1')) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }

            return [
                ['heading' => __('nav.group_factory_supervisor'), 'items' => $items],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.shift_calendar'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.communication'), 'url' => route('hub.index'), 'active' => request()->routeIs('hub.*')],
                        ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')],
                    ],
                ],
            ];
        }

        // 8. KARYAWAN KANTOR & 9. OPERATOR PABRIK (+ Custom Roles)
        return self::essMenu($user);
    }

    /**
     * @return list<array{heading: string, items: list<array{label: string, url: string, active: bool, badge?: string|int|null}>}>
     */
    private static function essMenu(User $user): array
    {
        // 9. OPERATOR PABRIK
        if ($user->isFactoryRole()) {
            $items = [];
            if ($user->hasPermission('factory.execute_checklist') || $user->roleSlug() === 'factory_operator') {
                $items[] = ['label' => __('nav.work_instructions'), 'url' => route('factory.instructions'), 'active' => request()->routeIs('factory.instructions')];
                $items[] = ['label' => __('nav.production_checklist'), 'url' => route('factory.checklist'), 'active' => request()->routeIs('factory.checklist')];
                $items[] = ['label' => __('nav.problem_report'), 'url' => route('factory.checklist').'#kendala', 'active' => false];
                $items[] = ['label' => __('nav.safety_k3'), 'url' => route('factory.safety'), 'active' => request()->routeIs('factory.safety')];
                $items[] = ['label' => __('nav.shift_handover'), 'url' => route('factory.handover'), 'active' => request()->routeIs('factory.handover')];
            }
            $items[] = ['label' => __('nav.my_requests'), 'url' => route('ess.requests'), 'active' => request()->routeIs('ess.requests*')];
            $items[] = ['label' => __('nav.payslip'), 'url' => route('ess.payslips.index'), 'active' => request()->routeIs('ess.payslips*')];

            return [
                ['heading' => __('nav.group_factory_operator'), 'items' => $items],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'active' => request()->routeIs('ess.dashboard')],
                        ['label' => __('nav.shift_calendar'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.my_profile'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')],
                    ],
                ],
            ];
        }

        // 8. KARYAWAN KANTOR
        $items = [
            ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'active' => request()->routeIs('ess.dashboard')],
            ['label' => __('nav.my_tasks'), 'url' => route('tasks.index', ['view' => 'my']), 'active' => request()->routeIs('tasks.*')],
            ['label' => __('nav.team_requests'), 'url' => route('work-requests.index'), 'active' => request()->routeIs('work-requests.*')],
        ];
        if ($user->hasPermission('projects.participate') || ! $user->isFactoryRole()) {
            $items[] = ['label' => __('nav.projects'), 'url' => route('projects.index'), 'active' => request()->routeIs('projects*')];
        }
        $items[] = ['label' => __('nav.my_requests'), 'url' => route('ess.requests'), 'active' => request()->routeIs('ess.requests*')];
        $items[] = ['label' => __('nav.salary_benefits'), 'url' => route('ess.payslips.index'), 'active' => request()->routeIs('ess.payslips*')];
        $items[] = ['label' => __('nav.activity_performance'), 'url' => route('ess.performance.index'), 'active' => request()->routeIs('ess.performance*')];
        $items[] = ['label' => __('nav.my_profile'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')];

        return [
            ['heading' => __('nav.group_office_employee'), 'items' => $items],
            [
                'heading' => __('nav.group_global'),
                'items' => [
                    ['label' => __('nav.integrated_calendar'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                    ['label' => __('nav.employee_feedback'), 'url' => route('feedback.index'), 'active' => request()->routeIs('feedback.*', 'hub.*')],
                ],
            ],
        ];
    }

    /**
     * @return array{heading: string, items: list<array{label: string, url: string, active: bool}>}
     */
    private static function globalInternalGroup(): array
    {
        return [
            'heading' => __('nav.group_global'),
            'items' => [
                ['label' => __('nav.integrated_calendar'), 'url' => route('calendar.index'), 'active' => request()->routeIs('calendar.*')],
                ['label' => __('nav.communication'), 'url' => route('hub.index'), 'active' => request()->routeIs('hub.*')],
                ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'active' => request()->routeIs('profile.*')],
            ],
        ];
    }
}
