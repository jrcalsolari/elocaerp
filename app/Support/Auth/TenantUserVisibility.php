<?php

namespace App\Support\Auth;

use App\Models\User;

final class TenantUserVisibility
{
    /**
     * Aborts with 404 if $user isn't a master and doesn't belong to the current tenant.
     * $user is a central-connection model shared across all tenants — route-model-binding
     * by UUID alone would otherwise let any tenant member touch another tenant's user record.
     */
    public static function assertVisible(User $user): void
    {
        if ($user->isMaster()) {
            return;
        }

        if (! $user->canAccessTenant(tenant())) {
            abort(404);
        }
    }

    /**
     * Stricter than assertVisible(): a non-master actor must never be able to mutate
     * a master (platform-admin) account's own record, even though that master may
     * legitimately be visible/listable within the tenant (e.g. as commercialResponsible).
     */
    public static function assertMutable(User $actor, User $target): void
    {
        if ($target->isMaster() && ! $actor->isMaster()) {
            abort(403);
        }

        self::assertVisible($target);
    }
}
