<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\TenantMember;
use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

final class TenantMemberAuthorizer
{
    public static function member(?User $user = null): ?TenantMember
    {
        $user ??= auth()->user();

        if ($user === null || ! tenancy()->initialized) {
            return null;
        }

        $member = TenantMember::query()->find($user->getKey());

        if ($member === null || ! $member->is_active) {
            return null;
        }

        return $member;
    }

    public static function ensureMember(User $user): TenantMember
    {
        $member = self::member($user);

        if ($member !== null) {
            return $member;
        }

        return app(TenantMemberSyncService::class)->upsertForTenant(tenant('id'), $user);
    }

    /**
     * @param  string|list<string>  $roles
     */
    public static function syncRoles(User $user, string|array $roles): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $roles = is_array($roles) ? $roles : [$roles];
        $roles = array_values(array_filter($roles));

        self::ensureMember($user)->syncRoles($roles);
    }

    /**
     * @return Collection<int, Permission>
     */
    public static function permissions(User $user): Collection
    {
        return self::member($user)?->getAllPermissions() ?? collect();
    }
}
