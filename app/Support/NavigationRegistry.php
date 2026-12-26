<?php

namespace App\Support;

use App\Models\User;
use App\Services\EntitlementService;

/**
 * Role-specific grouped sidebar navigation for AEROHR HRIS (10 Roles).
 * Default language: Indonesian ('id'), switchable to English ('en') via /locale/{locale}.
 * Every item carries a unique Lucide-compatible outline icon key and is gated by BOTH
 * backend RBAC permissions and tenant module entitlements (EntitlementService).
 */
class NavigationRegistry
{
    /**
     * @return list<array{heading: string, items: list<array{label: string, url: string, icon: string, active: bool, badge?: string|int|null}>}>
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
                        ['label' => __('nav.overview'), 'url' => route('superadmin.dashboard'), 'icon' => 'layout-dashboard', 'active' => request()->routeIs('superadmin.dashboard')],
                        ['label' => __('nav.tenant_management'), 'url' => route('superadmin.tenants.index'), 'icon' => 'building-2', 'active' => request()->routeIs('superadmin.tenants.*')],
                        ['label' => __('nav.subscription_billing'), 'url' => route('superadmin.billing.index'), 'icon' => 'credit-card', 'active' => request()->routeIs('superadmin.billing.*')],
                        ['label' => __('nav.platform_settings'), 'url' => route('superadmin.settings'), 'icon' => 'sliders', 'active' => request()->routeIs('superadmin.settings')],
                        ['label' => __('nav.system_monitoring'), 'url' => route('superadmin.monitoring'), 'icon' => 'activity', 'active' => request()->routeIs('superadmin.monitoring')],
                    ],
                ],
                [
                    'heading' => __('nav.group_website_management'),
                    'items' => [
                        ['label' => __('nav.website_overview'), 'url' => route('superadmin.website.index'), 'icon' => 'globe', 'active' => request()->routeIs('superadmin.website.index')],
                        ['label' => __('nav.website_sections'), 'url' => route('superadmin.website.sections'), 'icon' => 'layers', 'active' => request()->routeIs('superadmin.website.sections*')],
                        ['label' => __('nav.website_articles'), 'url' => route('superadmin.website.articles'), 'icon' => 'book-open', 'active' => request()->routeIs('superadmin.website.articles*')],
                        ['label' => __('nav.website_faqs'), 'url' => route('superadmin.website.faqs'), 'icon' => 'help-circle', 'active' => request()->routeIs('superadmin.website.faqs*')],
                        ['label' => __('nav.website_media'), 'url' => route('superadmin.website.media'), 'icon' => 'image', 'active' => request()->routeIs('superadmin.website.media*')],
                        ['label' => __('nav.website_leads'), 'url' => route('superadmin.website.leads'), 'icon' => 'inbox', 'active' => request()->routeIs('superadmin.website.leads*')],
                        ['label' => __('nav.website_settings'), 'url' => route('superadmin.website.settings'), 'icon' => 'settings', 'active' => request()->routeIs('superadmin.website.settings*')],
                    ],
                ],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.platform_calendar'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'icon' => 'shield-user', 'active' => request()->routeIs('profile.*')],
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
                        ['label' => __('nav.career_applications'), 'url' => route('applicant.dashboard'), 'icon' => 'briefcase', 'active' => request()->routeIs('applicant.*')],
                        ['label' => __('nav.candidate_profile'), 'url' => route('profile.show'), 'icon' => 'user-check', 'active' => request()->routeIs('profile.*')],
                        ['label' => __('nav.interview_schedule'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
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
                ['label' => __('nav.executive_dashboard'), 'url' => route('app.dashboard'), 'icon' => 'layout-dashboard', 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('roles.manage')) {
                $items[] = ['label' => __('nav.organization'), 'url' => route('app.roles'), 'icon' => 'network', 'active' => request()->routeIs('app.roles*', 'hris.suite')];
            }
            if ($user->hasPermission('employees.manage')) {
                $items[] = ['label' => __('nav.people_management'), 'url' => route('app.employees.index'), 'icon' => 'users', 'active' => request()->routeIs('app.employees*', 'app.attendance*', 'app.assets*', 'app.offboarding*', 'app.recruitment*')];
                if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()) {
                    $items[] = ['label' => __('nav.contract_lifecycle'), 'url' => route('app.contracts.overview'), 'icon' => 'file-text', 'active' => request()->routeIs('app.contracts*')];
                }
            }
            if ($user->hasAnyPermission(['leave.approve_final', 'payroll.approve_final'])) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'icon' => 'check-circle-2', 'active' => request()->routeIs('app.approvals*', 'app.payroll*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('workspace.view_all') && self::canAccessModule($user, 'projects')) {
                $items[] = ['label' => __('nav.performance_projects'), 'url' => route('projects.index'), 'icon' => 'folder-kanban', 'active' => request()->routeIs('projects*', 'app.performance*', 'tasks.*', 'work-requests.*')];
            } elseif ($user->hasPermission('performance.review_team') && self::canAccessModule($user, 'performance')) {
                $items[] = ['label' => __('nav.performance_development'), 'url' => route('app.performance.index'), 'icon' => 'trending-up', 'active' => request()->routeIs('app.performance*')];
            }
            if ($user->hasPermission('settings.manage')) {
                $items[] = ['label' => __('nav.company_control'), 'url' => route('app.settings.index'), 'icon' => 'settings', 'active' => request()->routeIs('app.settings*', 'app.billing*', 'app.integrations*')];
            }
            if (self::canAccessModule($user, 'reports_basic')) {
                $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'icon' => 'bar-chart-3', 'active' => request()->routeIs('app.reports*')];
            }

            return [
                ['heading' => __('nav.group_owner'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 3. HR MANAGER
        if ($slug === 'hr_manager') {
            $items = [
                ['label' => __('nav.hr_dashboard'), 'url' => route('app.dashboard'), 'icon' => 'layout-dashboard', 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('employees.manage')) {
                $items[] = ['label' => __('nav.employee_management'), 'url' => route('app.employees.index'), 'icon' => 'users', 'active' => request()->routeIs('app.employees*', 'app.assets*', 'app.offboarding*', 'hr.workspace')];
                if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()) {
                    $items[] = ['label' => __('nav.contract_lifecycle'), 'url' => route('app.contracts.overview'), 'icon' => 'file-text', 'active' => request()->routeIs('app.contracts*')];
                }
            }
            if ($user->hasPermission('attendance.view_all')) {
                $items[] = ['label' => __('nav.attendance_scheduling'), 'url' => route('app.attendance.index'), 'icon' => 'clock', 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('leave.approve_final')) {
                $items[] = ['label' => __('nav.leave_requests'), 'url' => route('app.approvals.index'), 'icon' => 'check-circle-2', 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('recruitment.manage') && self::canAccessModule($user, 'recruitment')) {
                $items[] = ['label' => __('nav.recruitment_onboarding'), 'url' => route('app.recruitment.index'), 'icon' => 'briefcase', 'active' => request()->routeIs('app.recruitment*')];
            }
            if ($user->hasPermission('payroll.view') && self::canAccessModule($user, 'payroll')) {
                $items[] = ['label' => __('nav.compensation_benefits'), 'url' => route('app.payroll.index'), 'icon' => 'wallet', 'active' => request()->routeIs('app.payroll*')];
            }
            if ($user->hasPermission('performance.review_team') && self::canAccessModule($user, 'performance')) {
                $items[] = ['label' => __('nav.performance_development'), 'url' => route('app.performance.index'), 'icon' => 'trending-up', 'active' => request()->routeIs('app.performance*', 'hris.suite')];
            }
            if ($user->hasPermission('settings.manage')) {
                $items[] = ['label' => __('nav.hr_administration'), 'url' => route('app.settings.index'), 'icon' => 'settings', 'active' => request()->routeIs('app.settings*', 'app.roles*', 'app.integrations*')];
            }
            if (self::canAccessModule($user, 'reports_basic')) {
                $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'icon' => 'bar-chart-3', 'active' => request()->routeIs('app.reports*')];
            }

            return [
                ['heading' => __('nav.group_hr_manager'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 4. HR STAFF
        if ($slug === 'hr_staff') {
            $items = [];
            if ($user->hasPermission('dashboard.hr')) {
                $items[] = ['label' => __('nav.hr_workspace'), 'url' => route('hr.workspace'), 'icon' => 'clipboard-list', 'active' => request()->routeIs('hr.workspace', 'app.dashboard')];
            }
            if ($user->hasPermission('employees.create_edit')) {
                $items[] = ['label' => __('nav.employee_administration'), 'url' => route('app.employees.index'), 'icon' => 'users', 'active' => request()->routeIs('app.employees*')];
                if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()) {
                    $items[] = ['label' => __('nav.contract_lifecycle'), 'url' => route('app.contracts.overview'), 'icon' => 'file-text', 'active' => request()->routeIs('app.contracts*')];
                }
            }
            if ($user->hasPermission('recruitment.assist') && self::canAccessModule($user, 'recruitment')) {
                $items[] = ['label' => __('nav.recruitment_tasks'), 'url' => route('app.recruitment.index'), 'icon' => 'briefcase', 'active' => request()->routeIs('app.recruitment*')];
            }
            if ($user->hasPermission('employees.create_edit') && self::canAccessModule($user, 'onboarding')) {
                $items[] = ['label' => __('nav.onboarding_tasks'), 'url' => route('app.assets.index'), 'icon' => 'package', 'active' => request()->routeIs('app.assets*')];
            }
            if ($user->hasPermission('attendance.view_all')) {
                $items[] = ['label' => __('nav.attendance_administration'), 'url' => route('app.attendance.index'), 'icon' => 'clock', 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('employees.create_edit')) {
                $items[] = ['label' => __('nav.document_administration'), 'url' => route('hris.suite', ['tab' => 'documents']), 'icon' => 'file-text', 'active' => request()->routeIs('hris.suite')];
            }
            if (self::canAccessModule($user, 'work_requests')) {
                $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'icon' => 'arrow-left-right', 'active' => request()->routeIs('work-requests.*')];
            }

            return [
                ['heading' => __('nav.group_hr_staff'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 5. FINANCE & PAYROLL
        if ($slug === 'finance_payroll') {
            $items = [
                ['label' => __('nav.finance_dashboard'), 'url' => route('app.dashboard'), 'icon' => 'layout-dashboard', 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('payroll.manage') && self::canAccessModule($user, 'payroll')) {
                $items[] = ['label' => __('nav.payroll_management'), 'url' => route('app.payroll.index'), 'icon' => 'wallet', 'active' => request()->routeIs('app.payroll*')];
            }
            if ($user->hasPermission('claim.approve_final') && self::canAccessModule($user, 'claims')) {
                $items[] = ['label' => __('nav.claims_reimbursements'), 'url' => route('app.approvals.index'), 'icon' => 'receipt', 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if ($user->hasPermission('employees.view')) {
                $items[] = ['label' => __('nav.employee_compensation'), 'url' => route('app.employees.index'), 'icon' => 'users', 'active' => request()->routeIs('app.employees*')];
            }
            if ($user->hasAnyPermission(['reports.finance', 'billing.manage'])) {
                $items[] = ['label' => __('nav.financial_reports'), 'url' => route('app.billing.index'), 'icon' => 'credit-card', 'active' => request()->routeIs('app.billing*')];
            }
            if (self::canAccessModule($user, 'reports_basic')) {
                $items[] = ['label' => __('nav.reporting_center'), 'url' => route('app.reports.index'), 'icon' => 'bar-chart-3', 'active' => request()->routeIs('app.reports*')];
            }
            if (self::canAccessModule($user, 'work_requests')) {
                $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'icon' => 'arrow-left-right', 'active' => request()->routeIs('work-requests.*')];
            }

            return [
                ['heading' => __('nav.group_finance'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 6. MANAGER KANTOR
        if ($slug === 'office_manager') {
            $items = [
                ['label' => __('nav.team_dashboard'), 'url' => route('app.dashboard'), 'icon' => 'layout-dashboard', 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('attendance.view_team')) {
                $items[] = ['label' => __('nav.team_management'), 'url' => route('app.attendance.index'), 'icon' => 'users', 'active' => request()->routeIs('app.attendance*')];
            }
            if ($user->hasPermission('leave.approve_l1')) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'icon' => 'check-circle-2', 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }
            if (self::canAccessModule($user, 'tasks')) {
                $items[] = ['label' => __('nav.team_tasks'), 'url' => route('tasks.index', ['view' => 'team']), 'icon' => 'check-square', 'active' => request()->routeIs('tasks.*')];
            }
            if (self::canAccessModule($user, 'projects')) {
                $items[] = ['label' => __('nav.projects'), 'url' => route('projects.index'), 'icon' => 'folder-kanban', 'active' => request()->routeIs('projects*')];
            }
            if (self::canAccessModule($user, 'work_requests')) {
                $items[] = ['label' => __('nav.work_requests'), 'url' => route('work-requests.index'), 'icon' => 'arrow-left-right', 'active' => request()->routeIs('work-requests.*')];
            }
            if ($user->hasPermission('performance.review_team') && self::canAccessModule($user, 'performance')) {
                $items[] = ['label' => __('nav.team_performance'), 'url' => route('app.performance.index'), 'icon' => 'trending-up', 'active' => request()->routeIs('app.performance*')];
                if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()) {
                    $items[] = ['label' => __('nav.contract_lifecycle'), 'url' => route('app.contracts.overview'), 'icon' => 'file-text', 'active' => request()->routeIs('app.contracts*')];
                }
            }

            return [
                ['heading' => __('nav.group_office_manager'), 'items' => $items],
                self::globalInternalGroup(),
            ];
        }

        // 7. MANDOR PABRIK
        if ($slug === 'factory_supervisor') {
            $items = [
                ['label' => __('nav.shift_management'), 'url' => route('app.dashboard'), 'icon' => 'factory', 'active' => request()->routeIs('app.dashboard')],
            ];
            if ($user->hasPermission('factory.instructions') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.work_instructions'), 'url' => route('factory.instructions'), 'icon' => 'book-open', 'active' => request()->routeIs('factory.instructions')];
            }
            if ($user->hasPermission('factory.checklist') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.production_checklist'), 'url' => route('factory.checklist'), 'icon' => 'list-checks', 'active' => request()->routeIs('factory.checklist')];
            }
            if ($user->hasPermission('attendance.view_team') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.production_monitoring'), 'url' => route('factory.monitoring'), 'icon' => 'gauge', 'active' => request()->routeIs('factory.monitoring*')];
            }
            if ($user->hasPermission('factory.issues') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.issue_k3_reports'), 'url' => route('factory.safety'), 'icon' => 'shield-alert', 'active' => request()->routeIs('factory.safety')];
            }
            if ($user->hasPermission('factory.handover') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.shift_handover'), 'url' => route('factory.handover'), 'icon' => 'repeat', 'active' => request()->routeIs('factory.handover')];
            }
            if ($user->hasPermission('leave.approve_l1')) {
                $items[] = ['label' => __('nav.approval_center'), 'url' => route('app.approvals.index'), 'icon' => 'check-circle-2', 'active' => request()->routeIs('app.approvals*'), 'badge' => $pendingApprovalCount > 0 ? $pendingApprovalCount : null];
            }

            return [
                ['heading' => __('nav.group_factory_supervisor'), 'items' => $items],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.shift_calendar'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.communication'), 'url' => route('hub.index'), 'icon' => 'message-square', 'active' => request()->routeIs('hub.*')],
                        ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'icon' => 'shield-user', 'active' => request()->routeIs('profile.*')],
                    ],
                ],
            ];
        }

        // 8. KARYAWAN KANTOR & 9. OPERATOR PABRIK (+ Custom Roles)
        return self::essMenu($user);
    }

    /**
     * @return list<array{heading: string, items: list<array{label: string, url: string, icon: string, active: bool, badge?: string|int|null}>}>
     */
    private static function essMenu(User $user): array
    {
        // 9. OPERATOR PABRIK
        if ($user->isFactoryRole()) {
            $items = [];
            if (($user->hasPermission('factory.execute_checklist') || $user->roleSlug() === 'factory_operator') && self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.work_instructions'), 'url' => route('factory.instructions'), 'icon' => 'book-open', 'active' => request()->routeIs('factory.instructions')];
                $items[] = ['label' => __('nav.production_checklist'), 'url' => route('factory.checklist'), 'icon' => 'list-checks', 'active' => request()->routeIs('factory.checklist')];
                $items[] = ['label' => __('nav.problem_report'), 'url' => route('factory.checklist').'#kendala', 'icon' => 'alert-triangle', 'active' => false];
                $items[] = ['label' => __('nav.safety_k3'), 'url' => route('factory.safety'), 'icon' => 'shield-alert', 'active' => request()->routeIs('factory.safety')];
                $items[] = ['label' => __('nav.shift_handover'), 'url' => route('factory.handover'), 'icon' => 'repeat', 'active' => request()->routeIs('factory.handover')];
            }
            $items[] = ['label' => __('nav.my_requests'), 'url' => route('ess.requests'), 'icon' => 'send', 'active' => request()->routeIs('ess.requests*')];
            if (self::canAccessModule($user, 'payroll')) {
                $items[] = ['label' => __('nav.payslip'), 'url' => route('ess.payslips.index'), 'icon' => 'receipt', 'active' => request()->routeIs('ess.payslips*')];
            }

            return [
                ['heading' => __('nav.group_factory_operator'), 'items' => $items],
                [
                    'heading' => __('nav.group_global'),
                    'items' => [
                        ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('ess.dashboard')],
                        ['label' => __('nav.shift_calendar'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
                        ['label' => __('nav.my_profile'), 'url' => route('profile.show'), 'icon' => 'shield-user', 'active' => request()->routeIs('profile.*')],
                    ],
                ],
            ];
        }

        // 8. KARYAWAN KANTOR
        $items = [
            ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('ess.dashboard')],
        ];
        if (self::canAccessModule($user, 'tasks')) {
            $items[] = ['label' => __('nav.my_tasks'), 'url' => route('tasks.index', ['view' => 'my']), 'icon' => 'check-square', 'active' => request()->routeIs('tasks.*')];
        }
        if (self::canAccessModule($user, 'work_requests')) {
            $items[] = ['label' => __('nav.team_requests'), 'url' => route('work-requests.index'), 'icon' => 'arrow-left-right', 'active' => request()->routeIs('work-requests.*')];
        }
        if (($user->hasPermission('projects.participate') || ! $user->isFactoryRole()) && self::canAccessModule($user, 'projects')) {
            $items[] = ['label' => __('nav.projects'), 'url' => route('projects.index'), 'icon' => 'folder-kanban', 'active' => request()->routeIs('projects*')];
        }
        $items[] = ['label' => __('nav.my_requests'), 'url' => route('ess.requests'), 'icon' => 'send', 'active' => request()->routeIs('ess.requests*')];
        if (self::canAccessModule($user, 'payroll')) {
            $items[] = ['label' => __('nav.salary_benefits'), 'url' => route('ess.payslips.index'), 'icon' => 'wallet', 'active' => request()->routeIs('ess.payslips*')];
        }
        if (self::canAccessModule($user, 'performance')) {
            $items[] = ['label' => __('nav.activity_performance'), 'url' => route('ess.performance.index'), 'icon' => 'trending-up', 'active' => request()->routeIs('ess.performance*')];
        }
        $items[] = ['label' => __('nav.my_profile'), 'url' => route('profile.show'), 'icon' => 'shield-user', 'active' => request()->routeIs('profile.*')];

        return [
            ['heading' => __('nav.group_office_employee'), 'items' => $items],
            [
                'heading' => __('nav.group_global'),
                'items' => [
                    ['label' => __('nav.integrated_calendar'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
                    ['label' => __('nav.employee_feedback'), 'url' => route('feedback.index'), 'icon' => 'message-circle-heart', 'active' => request()->routeIs('feedback.*', 'hub.*')],
                ],
            ],
        ];
    }

    private static function canAccessModule(User $user, string $moduleKey): bool
    {
        if (! $user->tenant) {
            return true;
        }

        return EntitlementService::isModuleEnabled($user->tenant, $moduleKey);
    }

    /**
     * Compact 4-item mobile bottom navigation for ESS & Factory Operator roles.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool}>
     */
    public static function mobileQuickItems(User $user): array
    {
        $slug = $user->roleSlug();

        if ($slug === 'factory_operator') {
            $items = [
                ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('ess.dashboard')],
            ];
            if (self::canAccessModule($user, 'factory_operations')) {
                $items[] = ['label' => __('nav.production_checklist'), 'url' => route('factory.checklist'), 'icon' => 'list-checks', 'active' => request()->routeIs('factory.checklist', 'factory.instructions')];
                $items[] = ['label' => __('nav.safety_k3'), 'url' => route('factory.safety'), 'icon' => 'shield-alert', 'active' => request()->routeIs('factory.safety')];
                $items[] = ['label' => __('nav.shift_handover'), 'url' => route('factory.handover'), 'icon' => 'repeat', 'active' => request()->routeIs('factory.handover')];
            }

            return array_slice($items, 0, 4);
        }

        if ($slug === 'office_employee') {
            $items = [
                ['label' => __('nav.home'), 'url' => route('ess.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('ess.dashboard')],
            ];
            if (self::canAccessModule($user, 'tasks')) {
                $items[] = ['label' => __('nav.my_tasks'), 'url' => route('tasks.index', ['view' => 'my']), 'icon' => 'check-square', 'active' => request()->routeIs('tasks.*')];
            }
            $items[] = ['label' => __('nav.my_requests'), 'url' => route('ess.requests'), 'icon' => 'send', 'active' => request()->routeIs('ess.requests*')];
            if (self::canAccessModule($user, 'payroll')) {
                $items[] = ['label' => __('nav.payslip'), 'url' => route('ess.payslips.index'), 'icon' => 'receipt', 'active' => request()->routeIs('ess.payslips*')];
            }

            return array_slice($items, 0, 4);
        }

        return [];
    }

    /**
     * @return array{heading: string, items: list<array{label: string, url: string, icon: string, active: bool}>}
     */
    private static function globalInternalGroup(): array
    {
        return [
            'heading' => __('nav.group_global'),
            'items' => [
                ['label' => __('nav.integrated_calendar'), 'url' => route('calendar.index'), 'icon' => 'calendar', 'active' => request()->routeIs('calendar.*')],
                ['label' => __('nav.communication'), 'url' => route('hub.index'), 'icon' => 'message-square', 'active' => request()->routeIs('hub.*')],
                ['label' => __('nav.profile_security'), 'url' => route('profile.show'), 'icon' => 'shield-user', 'active' => request()->routeIs('profile.*')],
            ],
        ];
    }
}
