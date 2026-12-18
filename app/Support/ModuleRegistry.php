<?php

namespace App\Support;

/**
 * Authoritative registry of AEROHR modular capabilities and their dependencies.
 * Distinguishes core security/platform protections (non-disableable) from configurable modules.
 */
class ModuleRegistry
{
    /**
     * @return array<string, array{label: string, group: string, dependencies: list<string>, core?: bool}>
     */
    public static function all(): array
    {
        return [
            // HR Management
            'employees' => ['label' => 'Employee Management', 'group' => 'hr', 'dependencies' => [], 'core' => true],
            'attendance' => ['label' => 'Attendance & Scheduling', 'group' => 'hr', 'dependencies' => ['employees']],
            'leave' => ['label' => 'Leave Management', 'group' => 'hr', 'dependencies' => ['employees']],
            'overtime' => ['label' => 'Overtime Management', 'group' => 'hr', 'dependencies' => ['attendance']],
            'payroll' => ['label' => 'Payroll Management', 'group' => 'hr', 'dependencies' => ['employees', 'attendance']],
            'recruitment' => ['label' => 'Recruitment', 'group' => 'hr', 'dependencies' => ['employees']],
            'onboarding' => ['label' => 'Onboarding', 'group' => 'hr', 'dependencies' => ['employees']],
            'offboarding' => ['label' => 'Offboarding', 'group' => 'hr', 'dependencies' => ['employees']],
            'performance' => ['label' => 'Performance Management', 'group' => 'hr', 'dependencies' => ['employees']],
            'ess' => ['label' => 'Employee Self-Service', 'group' => 'hr', 'dependencies' => ['employees']],
            'claims' => ['label' => 'Claims & Reimbursements', 'group' => 'hr', 'dependencies' => ['employees']],
            'calendar' => ['label' => 'Company Calendar', 'group' => 'hr', 'dependencies' => []],
            'branding' => ['label' => 'Company Branding', 'group' => 'hr', 'dependencies' => []],
            'approvals_configurable' => ['label' => 'Configurable Approval Workflows', 'group' => 'hr', 'dependencies' => ['employees']],
            'reports_basic' => ['label' => 'Basic Reporting', 'group' => 'hr', 'dependencies' => ['employees']],
            'reports_advanced' => ['label' => 'Advanced Reporting', 'group' => 'hr', 'dependencies' => ['reports_basic']],
            'advanced_shifts' => ['label' => 'Advanced Shift Configuration', 'group' => 'hr', 'dependencies' => ['attendance']],
            'attendance_integration' => ['label' => 'Attendance Machine Integration', 'group' => 'hr', 'dependencies' => ['attendance']],

            // Office Operations
            'tasks' => ['label' => 'Task Management', 'group' => 'office', 'dependencies' => ['employees']],
            'projects' => ['label' => 'Project Management', 'group' => 'office', 'dependencies' => ['tasks']],
            'work_requests' => ['label' => 'Work Request (Cross-Division)', 'group' => 'office', 'dependencies' => ['tasks']],
            'division_reporting' => ['label' => 'Division Reporting & Hub', 'group' => 'office', 'dependencies' => ['employees']],

            // Factory Operations
            'factory_operations' => ['label' => 'Factory Operations Suite (Shift, Checklist, Output, K3, Handover)', 'group' => 'factory', 'dependencies' => ['employees', 'attendance']],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return list<string>
     */
    public static function coreKeys(): array
    {
        return array_keys(array_filter(self::all(), fn (array $meta) => (bool) ($meta['core'] ?? false)));
    }

    /**
     * Validate that every enabled module has all its required dependencies enabled.
     *
     * @param  list<string>  $modules
     * @return list<string> Missing dependency errors
     */
    public static function validateDependencies(array $modules): array
    {
        $registry = self::all();
        $errors = [];

        foreach ($modules as $mod) {
            if (! isset($registry[$mod])) {
                $errors[] = "Modul tidak dikenal: {$mod}.";
                continue;
            }
            foreach ($registry[$mod]['dependencies'] as $dep) {
                if (! in_array($dep, $modules, true)) {
                    $errors[] = "Modul \"{$registry[$mod]['label']}\" membutuhkan modul \"{$registry[$dep]['label']}\" aktif.";
                }
            }
        }

        return $errors;
    }
}
