<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Enforces Tenant Isolation + Access Scope (division, location, manager-subordinate)
 * at the backend/query level for AEROHR v3.
 */
class AccessScope
{
    public const PLATFORM = 'platform';
    public const TENANT = 'tenant';
    public const DEPARTMENT = 'department';
    public const LOCATION = 'location';
    public const DIRECT_REPORTS = 'direct_reports';
    public const SELF = 'self';

    public static function effectiveScope(User $user): string
    {
        if ($user->isSuperadmin()) {
            return self::PLATFORM;
        }
        if ($user->isApplicant()) {
            return self::SELF;
        }

        if ($user->access_scope && $user->access_scope !== self::SELF) {
            return $user->access_scope;
        }

        return $user->companyRole?->default_scope ?? self::SELF;
    }

    /**
     * Strict Tenant Isolation + Scope check when an actor reads/acts on a target user.
     * Superadmin is intentionally DENIED free access to tenant operational user records.
     */
    public static function canAccessUser(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return true;
        }

        if ($actor->isSuperadmin() || $actor->isApplicant()) {
            return false;
        }

        // Strict tenant boundary
        if (! $actor->tenant_id || $actor->tenant_id !== $target->tenant_id) {
            return false;
        }

        $scope = self::effectiveScope($actor);

        return match ($scope) {
            self::TENANT => true,
            self::DEPARTMENT => ($actor->department_id !== null && $actor->department_id === $target->department_id)
                || $target->manager_id === $actor->id,
            self::LOCATION => ($actor->office_location_id !== null && $actor->office_location_id === $target->office_location_id)
                || $target->manager_id === $actor->id,
            self::DIRECT_REPORTS => $target->manager_id === $actor->id,
            default => false,
        };
    }

    /**
     * Applies strict Tenant Isolation + Role Scope to any Eloquent query on users.
     */
    public static function scopeUsersQuery(Builder $query, User $actor): Builder
    {
        if ($actor->isSuperadmin() || $actor->isApplicant() || ! $actor->tenant_id) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('tenant_id', $actor->tenant_id)
            ->where('account_type', 'company');

        $scope = self::effectiveScope($actor);

        return match ($scope) {
            self::TENANT => $query,
            self::DEPARTMENT => $query->where(function (Builder $q) use ($actor): void {
                if ($actor->department_id) {
                    $q->where('department_id', $actor->department_id);
                }
                $q->orWhere('manager_id', $actor->id)->orWhere('id', $actor->id);
            }),
            self::LOCATION => $query->where(function (Builder $q) use ($actor): void {
                if ($actor->office_location_id) {
                    $q->where('office_location_id', $actor->office_location_id);
                }
                $q->orWhere('manager_id', $actor->id)->orWhere('id', $actor->id);
            }),
            self::DIRECT_REPORTS => $query->where(function (Builder $q) use ($actor): void {
                $q->where('manager_id', $actor->id)->orWhere('id', $actor->id);
            }),
            default => $query->where('id', $actor->id),
        };
    }
}
