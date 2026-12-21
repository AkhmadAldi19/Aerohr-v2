<?php

namespace App\Services;

use App\Models\AttendanceMethodPolicy;
use App\Models\User;

/**
 * Deterministic 5-Level Attendance Policy Precedence Resolver (Checkpoints 7H.6–7H.7).
 * Precedence: Platform/Security -> Subscription Entitlement -> Company -> Dept/Location/Shift -> Employee.
 * Lower-level overrides can NEVER weaken a stronger required method.
 */
class AttendancePolicyResolver
{
    /**
     * Resolve effective attendance policy snapshot for a specific employee.
     *
     * @return array<string, mixed>
     */
    public static function resolveForEmployee(User $employee): array
    {
        $tenant = $employee->tenant;
        $tenantId = (int) $employee->tenant_id;

        // Legacy-safe defaults: personal_selfie & personal_selfie_gps enabled; new QR/Two-Step disabled until explicitly configured
        $effective = [
            'enabled_methods' => ['personal_selfie', 'personal_selfie_gps', 'manual_authorized'],
            'required_method' => null,
            'geofence_radius_m' => 150,
            'max_gps_accuracy_m' => 100,
            'verification_timeout_min' => 5,
            'grace_period_min' => 15,
            'effective_timestamp_policy' => 'scan_time',
            'allow_fallback' => false,
            'fallback_method' => null,
            'resolved_from' => ['default'],
        ];

        if (! $tenant || ! EntitlementService::isModuleEnabled($tenant, 'attendance')) {
            $effective['enabled_methods'] = [];

            return $effective;
        }

        $policies = AttendanceMethodPolicy::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get();

        $layers = [
            $policies->firstWhere('scope_type', 'company'),
            $employee->department_id ? $policies->first(fn ($p) => $p->scope_type === 'department' && (int) $p->scope_id === (int) $employee->department_id) : null,
            $employee->work_shift_id ? $policies->first(fn ($p) => $p->scope_type === 'shift' && (int) $p->scope_id === (int) $employee->work_shift_id) : null,
            $policies->first(fn ($p) => $p->scope_type === 'employee' && (int) $p->scope_id === (int) $employee->id),
        ];

        $companyMethods = null;
        foreach ($layers as $layer) {
            if (! $layer) {
                continue;
            }
            $effective['resolved_from'][] = $layer->scope_type.':'.($layer->scope_id ?? 'all');

            if (is_array($layer->enabled_methods) && $layer->enabled_methods !== []) {
                $valid = array_values(array_intersect($layer->enabled_methods, AttendanceMethodPolicy::ALL_METHODS));
                if ($layer->scope_type === 'company') {
                    $companyMethods = $valid;
                    $effective['enabled_methods'] = $valid;
                } elseif ($companyMethods !== null) {
                    // Lower layers can only restrict within company-enabled methods, never enable disallowed ones
                    $effective['enabled_methods'] = array_values(array_intersect($valid, $companyMethods));
                } else {
                    $effective['enabled_methods'] = $valid;
                }
            }

            // Strength monotonicity: lower level CANNOT weaken a stronger required method
            if ($layer->required_method && in_array($layer->required_method, AttendanceMethodPolicy::ALL_METHODS, true)) {
                $curStrength = $effective['required_method']
                    ? (AttendanceMethodPolicy::METHOD_STRENGTH[$effective['required_method']] ?? 0)
                    : 0;
                $newStrength = AttendanceMethodPolicy::METHOD_STRENGTH[$layer->required_method] ?? 0;

                if ($newStrength >= $curStrength) {
                    $effective['required_method'] = $layer->required_method;
                }
            }

            $effective['geofence_radius_m'] = (int) $layer->geofence_radius_m;
            $effective['max_gps_accuracy_m'] = (int) $layer->max_gps_accuracy_m;
            $effective['verification_timeout_min'] = in_array((int) $layer->verification_timeout_min, [1, 3, 5, 10, 15], true)
                ? (int) $layer->verification_timeout_min
                : 5;
            $effective['grace_period_min'] = (int) $layer->grace_period_min;
            $effective['effective_timestamp_policy'] = in_array((string) ($layer->effective_timestamp_policy ?? 'scan_time'), ['scan_time', 'completion_time'], true)
                ? (string) $layer->effective_timestamp_policy
                : 'scan_time';
            $effective['allow_fallback'] = (bool) $layer->allow_fallback;
            $effective['fallback_method'] = $layer->fallback_method;
        }

        return $effective;
    }

    /**
     * Assert that an employee is permitted to use the requested attendance method (prevents downgrade attacks).
     */
    public static function isMethodPermitted(array $policy, string $method): bool
    {
        if (! in_array($method, $policy['enabled_methods'] ?? [], true)) {
            return false;
        }

        $required = $policy['required_method'] ?? null;
        if ($required !== null) {
            $reqStrength = AttendanceMethodPolicy::METHOD_STRENGTH[$required] ?? 0;
            $attemptStrength = AttendanceMethodPolicy::METHOD_STRENGTH[$method] ?? 0;
            if ($attemptStrength < $reqStrength) {
                if (! empty($policy['allow_fallback']) && ($policy['fallback_method'] ?? null) === $method) {
                    return true;
                }

                return false;
            }
        }

        return true;
    }
}
