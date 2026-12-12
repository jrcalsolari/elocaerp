<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Authorization\PermissionCatalog;
use App\Models\TenantMember;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

final class PermissionChecker
{
    /**
     * @return list<string>
     */
    public static function permissionsForUser(User $user): array
    {
        if ($user->isMaster()) {
            return PermissionCatalog::allPermissionNames();
        }

        $member = TenantMemberAuthorizer::member($user);

        if ($member === null) {
            return [];
        }

        if (SystemRoles::memberHasFullAccess($member)) {
            return PermissionCatalog::allPermissionNames();
        }

        $expanded = $member->getAllPermissions()->pluck('name')->all();

        foreach (LegacyPermissionMigrator::replacementMap() as $legacy => $granular) {
            if (self::memberHas($member, $legacy) || self::memberHasAny($member, $granular)) {
                $expanded = array_merge($expanded, $granular);
            }
        }

        foreach (FinancialTitlePermissions::implications() as $umbrella => $directional) {
            if (self::memberHas($member, $umbrella)) {
                $expanded = array_merge($expanded, $directional);
            }

            if (self::memberHasAny($member, $directional)) {
                $expanded[] = $umbrella;
            }
        }

        sort($expanded);

        return array_values(array_unique($expanded));
    }

    public static function userCan(User $user, string $permission): bool
    {
        if ($user->isMaster()) {
            return true;
        }

        $member = TenantMemberAuthorizer::member($user);

        if ($member === null) {
            return false;
        }

        if (SystemRoles::memberHasFullAccess($member)) {
            return true;
        }

        if (self::memberHas($member, $permission)) {
            return true;
        }

        foreach (FinancialTitlePermissions::implications() as $umbrella => $directional) {
            if ($permission === $umbrella && self::memberHasAny($member, $directional)) {
                return true;
            }

            if (in_array($permission, $directional, true) && self::memberHas($member, $umbrella)) {
                return true;
            }
        }

        foreach (LegacyPermissionMigrator::replacementMap() as $legacy => $granular) {
            if ($permission === $legacy && self::memberHasAny($member, $granular)) {
                return true;
            }

            if (self::memberHas($member, $legacy) && in_array($permission, $granular, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $permissions
     */
    private static function memberHasAny(TenantMember $member, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::memberHas($member, $permission)) {
                return true;
            }
        }

        return false;
    }

    private static function memberHas(TenantMember $member, string $permission): bool
    {
        try {
            return $member->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }
}
