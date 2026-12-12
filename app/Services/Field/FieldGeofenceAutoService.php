<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;

class FieldGeofenceAutoService
{
    public function __construct(
        private readonly TenantSettingService $tenantSettings,
        private readonly FieldVisitService $visits,
    ) {}

    public function evaluateLatestPosition(FieldTechnician $technician, float $latitude, float $longitude): void
    {
        $policy = FieldMobilePolicy::forTechnician($this->tenantSettings, $technician);
        if (! ($policy['auto_geofence_checkin'] ?? false)) {
            return;
        }

        $radius = max(50, min(2000, (int) ($policy['check_in_radius_meters'] ?? 300)));

        $candidates = FieldVisit::query()
            ->where('responsible_technician_id', $technician->id)
            ->where('status', FieldVisitStatus::EnRoute->value)
            ->whereDate('scheduled_at', today())
            ->whereNull('archived_at')
            ->with('address:id,latitude,longitude')
            ->get();

        foreach ($candidates as $visit) {
            $address = $visit->address;
            if ($address?->latitude === null || $address?->longitude === null) {
                continue;
            }

            $meters = $this->haversineMeters(
                $latitude,
                $longitude,
                (float) $address->latitude,
                (float) $address->longitude,
            );

            if ($meters <= $radius) {
                $this->visits->transition(
                    $visit,
                    FieldVisitStatus::InProgress,
                    null,
                    true,
                    ['geofence_auto' => true],
                );
            }
        }
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($a)));
    }
}
