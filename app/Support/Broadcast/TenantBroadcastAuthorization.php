<?php

namespace App\Support\Broadcast;

use App\Models\User;
use App\Support\Authorization\PermissionChecker;

final class TenantBroadcastAuthorization
{
    public static function sameUser(User $user, string $userId): bool
    {
        return (string) $user->id === (string) $userId;
    }

    public static function tenantMember(User $user, string $tenantId): bool
    {
        if (! tenancy()->initialized || tenant('id') !== $tenantId) {
            return false;
        }

        return $user->canAccessTenant($tenantId);
    }

    public static function tenantMemberWithPermission(User $user, string $tenantId, string $permission): bool
    {
        return self::tenantMember($user, $tenantId)
            && PermissionChecker::userCan($user, $permission);
    }
}
