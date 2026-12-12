<?php

namespace App\Services\Field;

use App\Models\FieldTechnician;
use App\Services\Organization\TenantSettingService;
use InvalidArgumentException;

class FieldLicenseService
{
    public const SETTING_MAX_LICENSES = 'field.max_technician_licenses';

    public function __construct(private readonly TenantSettingService $settings) {}

    public function masterMaxLicenses(): ?int
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $tenant = tenant();
        if ($tenant === null || $tenant->field_max_technician_licenses === null) {
            return null;
        }

        return max(0, (int) $tenant->field_max_technician_licenses);
    }

    public function maxLicenses(): int
    {
        $master = $this->masterMaxLicenses();
        $value = $this->settings->get(self::SETTING_MAX_LICENSES);
        $local = $value !== null ? max(0, (int) $value) : null;

        if ($master !== null) {
            if ($local === null) {
                return $master;
            }

            return min($local, $master);
        }

        return $local ?? 999;
    }

    public function activeCount(): int
    {
        return FieldTechnician::query()
            ->whereNull('archived_at')
            ->where('license_active', true)
            ->count();
    }

    public function assertCanActivateLicense(): void
    {
        if ($this->activeCount() >= $this->maxLicenses()) {
            throw new InvalidArgumentException('Limite de licenças Field Service atingido para este tenant.');
        }
    }

    public function isFieldLicensedForTenant(): bool
    {
        if (! tenancy()->initialized) {
            return false;
        }

        $tenant = tenant();
        if ($tenant === null) {
            return false;
        }

        if ($tenant->field_max_technician_licenses === null) {
            return true;
        }

        return (int) $tenant->field_max_technician_licenses > 0;
    }
}
