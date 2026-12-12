<?php

namespace App\Observers;

use App\Models\User;
use App\Services\Tenancy\TenantMemberSyncService;

class UserTenantMemberObserver
{
    public function __construct(
        private readonly TenantMemberSyncService $sync,
    ) {}

    public function updated(User $user): void
    {
        if (! $user->wasChanged(['name', 'email'])) {
            return;
        }

        $this->sync->syncProfileAcrossTenants($user);
    }
}
