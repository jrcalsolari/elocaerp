<?php

namespace App\Services\Field;

use App\Models\Tenant;

class FieldLicenseSnapshotService
{
    public function __construct(private readonly FieldLicenseService $licenses) {}

    public function refreshTenant(Tenant $tenant): int
    {
        if (! $tenant->isProvisionReady()) {
            return 0;
        }

        $active = 0;

        $tenant->run(function () use (&$active) {
            $active = $this->licenses->activeCount();
        });

        Tenant::query()->whereKey($tenant->getKey())->update([
            'field_license_active_snapshot' => $active,
            'field_license_snapshot_at' => now(),
        ]);

        return $active;
    }

    /**
     * @return array{tenants: int, licenses: int}
     */
    public function refreshAll(): array
    {
        $totalLicenses = 0;
        $count = 0;

        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use (&$totalLicenses, &$count) {
            if (! $tenant->isProvisionReady()) {
                return;
            }

            $totalLicenses += $this->refreshTenant($tenant);
            $count++;
        });

        return ['tenants' => $count, 'licenses' => $totalLicenses];
    }
}
