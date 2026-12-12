<?php

namespace App\Policies;

use App\Enums\PartnerRoleKind;
use App\Models\Partner;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;

class PartnerPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        $kind = $this->roleKindFromRoute();

        if ($kind === null) {
            return null;
        }

        $permission = match ($ability) {
            'viewAny', 'view' => $kind->permission('view'),
            'create' => $kind->permission('create'),
            'update' => $kind->permission('update'),
            'delete' => $kind->permission('delete'),
            default => null,
        };

        if ($permission === null) {
            return null;
        }

        return PermissionChecker::userCan($user, $permission) ? true : false;
    }

    public function viewAny(User $user): bool
    {
        return PermissionChecker::userCan($user, 'partners.view');
    }

    public function view(User $user, Partner $partner): bool
    {
        return PermissionChecker::userCan($user, 'partners.view');
    }

    public function create(User $user): bool
    {
        return PermissionChecker::userCan($user, 'partners.create');
    }

    public function update(User $user, Partner $partner): bool
    {
        return PermissionChecker::userCan($user, 'partners.update');
    }

    public function delete(User $user, Partner $partner): bool
    {
        return PermissionChecker::userCan($user, 'partners.delete');
    }

    private function roleKindFromRoute(): ?PartnerRoleKind
    {
        $name = request()->route()?->getName();

        if (! is_string($name) || ! str_starts_with($name, 'partners.')) {
            return null;
        }

        foreach (PartnerRoleKind::cases() as $kind) {
            if (str_starts_with($name, 'partners.'.$kind->value.'.')) {
                return $kind;
            }
        }

        return null;
    }
}
