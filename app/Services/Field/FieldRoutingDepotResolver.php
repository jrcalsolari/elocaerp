<?php

namespace App\Services\Field;

use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Support\Field\FieldRoutingContext;

final class FieldRoutingDepotResolver
{
    /**
     * @return array{lat: float, lng: float}|null
     */
    public function resolveStart(FieldRoutingContext $context, ?FieldTechnician $technician): ?array
    {
        if ($context->startDepot !== null) {
            return $context->startDepot;
        }

        return $this->resolveKind($context->startDepotKind, $technician);
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function resolveEnd(FieldRoutingContext $context, ?FieldTechnician $technician): ?array
    {
        if ($context->endDepot !== null) {
            return $context->endDepot;
        }

        return $this->resolveKind($context->endDepotKind, $technician);
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function resolveKind(string $kind, ?FieldTechnician $technician): ?array
    {
        if ($technician === null) {
            return null;
        }

        return match ($kind) {
            'home', 'base' => $this->technicianBase($technician),
            'gps_last' => $this->lastGps($technician),
            default => $this->technicianBase($technician),
        };
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function technicianBase(FieldTechnician $technician): ?array
    {
        if ($technician->base_latitude === null || $technician->base_longitude === null) {
            return null;
        }

        return [
            'lat' => (float) $technician->base_latitude,
            'lng' => (float) $technician->base_longitude,
        ];
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function lastGps(FieldTechnician $technician): ?array
    {
        $point = FieldGpsPoint::query()
            ->where('field_technician_id', $technician->id)
            ->orderByDesc('recorded_at')
            ->first(['latitude', 'longitude']);

        if ($point === null) {
            return null;
        }

        return ['lat' => (float) $point->latitude, 'lng' => (float) $point->longitude];
    }
}
