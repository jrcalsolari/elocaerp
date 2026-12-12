<?php

namespace App\Services\Field;

use App\Models\FieldTechnician;
use App\Models\Partner;

class FieldTechnicianPartnerSyncService
{
    public function __construct(
        private readonly FieldLicenseService $licenses,
        private readonly FieldBackpackService $backpacks,
    ) {}

    /**
     * @param  array<string, mixed>  $profile
     */
    public function sync(Partner $partner, bool $isFieldTechnician, array $profile = []): void
    {
        if (! $partner->is_employee) {
            return;
        }

        $existing = FieldTechnician::query()
            ->where('partner_id', $partner->id)
            ->first();

        if (! $isFieldTechnician) {
            if ($existing !== null && $existing->archived_at === null) {
                $existing->update([
                    'archived_at' => now(),
                    'license_active' => false,
                ]);
            }

            return;
        }

        $licenseActive = (bool) ($profile['license_active'] ?? true);
        $tenantMemberId = $profile['tenant_member_id'] ?? null;
        $tenantMemberId = filled($tenantMemberId) ? $tenantMemberId : null;
        $skillIds = $profile['skill_ids'] ?? null;

        if ($existing === null) {
            if ($licenseActive) {
                $this->licenses->assertCanActivateLicense();
            }

            $technician = FieldTechnician::query()->create([
                'partner_id' => $partner->id,
                'tenant_member_id' => $tenantMemberId,
                'license_active' => $licenseActive,
                'skill_ids' => is_array($skillIds) ? $skillIds : null,
            ]);
            $this->backpacks->ensureForTechnician($technician);

            return;
        }

        if ($licenseActive && ! $existing->license_active && $existing->archived_at === null) {
            $this->licenses->assertCanActivateLicense();
        }

        if ($licenseActive && $existing->archived_at !== null) {
            $this->licenses->assertCanActivateLicense();
        }

        $existing->update([
            'tenant_member_id' => $tenantMemberId,
            'license_active' => $licenseActive,
            'skill_ids' => is_array($skillIds) ? $skillIds : $existing->skill_ids,
            'archived_at' => null,
        ]);

        $this->backpacks->ensureForTechnician($existing->fresh());
    }
}
