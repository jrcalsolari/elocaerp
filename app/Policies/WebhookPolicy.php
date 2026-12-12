<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Webhook;
use App\Support\Authorization\PermissionChecker;

class WebhookPolicy
{
    public function viewAny(User $user): bool
    {
        return PermissionChecker::userCan($user, 'platform.webhooks.view');
    }

    public function view(User $user, Webhook $webhook): bool
    {
        return PermissionChecker::userCan($user, 'platform.webhooks.view');
    }

    public function create(User $user): bool
    {
        return PermissionChecker::userCan($user, 'platform.webhooks.create');
    }

    public function update(User $user, Webhook $webhook): bool
    {
        return PermissionChecker::userCan($user, 'platform.webhooks.update');
    }

    public function delete(User $user, Webhook $webhook): bool
    {
        return PermissionChecker::userCan($user, 'platform.webhooks.delete');
    }
}
