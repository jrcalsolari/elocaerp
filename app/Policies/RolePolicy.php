<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return PermissionChecker::userCan($user, 'settings.roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return PermissionChecker::userCan($user, 'settings.roles.create');
    }

    public function update(User $user, Role $role): bool
    {
        return PermissionChecker::userCan($user, 'settings.roles.update');
    }

    public function delete(User $user, Role $role): bool
    {
        return PermissionChecker::userCan($user, 'settings.roles.delete');
    }
}
