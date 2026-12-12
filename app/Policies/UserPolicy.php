<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Authorization\PermissionChecker;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return PermissionChecker::userCan($user, 'settings.users.view');
    }

    public function create(User $user): bool
    {
        return PermissionChecker::userCan($user, 'settings.users.create');
    }

    public function update(User $user, User $model): bool
    {
        return PermissionChecker::userCan($user, 'settings.users.update');
    }

    public function delete(User $user, User $model): bool
    {
        return PermissionChecker::userCan($user, 'settings.users.delete');
    }
}
