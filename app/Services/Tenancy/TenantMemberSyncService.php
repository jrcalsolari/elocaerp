<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Support\Carbon;

class TenantMemberSyncService
{
    public function upsertForTenant(string $tenantId, User $user): TenantMember
    {
        return $this->runInTenant($tenantId, function () use ($user) {
            return TenantMember::query()->updateOrCreate(
                ['id' => $user->getKey()],
                [
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => true,
                    'synced_at' => Carbon::now(),
                ],
            );
        });
    }

    public function deactivateForTenant(string $tenantId, string $userId): void
    {
        $this->runInTenant($tenantId, function () use ($userId) {
            TenantMember::query()
                ->whereKey($userId)
                ->update([
                    'is_active' => false,
                    'synced_at' => Carbon::now(),
                ]);
        });
    }

    public function syncProfileAcrossTenants(User $user): void
    {
        $tenantIds = $user->tenants()->pluck('tenants.id');

        foreach ($tenantIds as $tenantId) {
            $this->upsertForTenant((string) $tenantId, $user);
        }
    }

    public function backfillTenant(Tenant $tenant): int
    {
        $count = 0;

        $tenant->users()->each(function (User $user) use ($tenant, &$count) {
            $this->upsertForTenant($tenant->getKey(), $user);
            $count++;
        });

        return $count;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function runInTenant(string $tenantId, callable $callback): mixed
    {
        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant) {
            throw new \InvalidArgumentException("Tenant {$tenantId} não encontrado.");
        }

        $wasInitialized = tenancy()->initialized;
        $previousTenant = tenant();

        if ($wasInitialized && tenant()?->getKey() !== $tenantId) {
            tenancy()->end();
        }

        if (! tenancy()->initialized) {
            tenancy()->initialize($tenant);
        }

        try {
            return $callback();
        } finally {
            if (! $wasInitialized) {
                tenancy()->end();
            } elseif ($previousTenant && $previousTenant->getKey() !== $tenantId) {
                tenancy()->initialize($previousTenant);
            }
        }
    }
}
