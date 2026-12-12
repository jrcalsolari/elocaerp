<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;

final class PermissionGate
{
    public static function userCan(User $user, string $permission): bool
    {
        return PermissionChecker::userCan($user, $permission);
    }

    /**
     * @param  list<string>  $permissions
     */
    public static function userCanAny(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::userCan($user, $permission)) {
                return true;
            }
        }

        return false;
    }
}

trait ChecksPermissions
{
    protected function userCan(User $user, string $permission): bool
    {
        return PermissionGate::userCan($user, $permission);
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function userCanAny(User $user, array $permissions): bool
    {
        return PermissionGate::userCanAny($user, $permissions);
    }
}
