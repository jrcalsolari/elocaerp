<?php

namespace App\Services\Field;

use App\Models\FieldGpsPoint;
use App\Models\FieldVisit;

class FieldVisitTraveledKmService
{
    public function estimateForVisit(FieldVisit $visit): ?float
    {
        if ($visit->traveled_km !== null) {
            return (float) $visit->traveled_km;
        }

        $technicianId = $visit->responsible_technician_id;
        if ($technicianId === null) {
            return null;
        }

        $windowStart = $visit->scheduled_at ?? $visit->created_at;
        $windowEnd = $visit->signed_at ?? $visit->updated_at ?? now();

        if ($windowStart === null) {
            return null;
        }

        $points = FieldGpsPoint::query()
            ->where('field_technician_id', $technicianId)
            ->whereBetween('recorded_at', [$windowStart, $windowEnd])
            ->orderBy('recorded_at')
            ->get(['latitude', 'longitude']);

        if ($points->count() < 2) {
            return null;
        }

        $meters = 0.0;
        $prev = null;
        foreach ($points as $point) {
            if ($prev !== null) {
                $meters += $this->haversineMeters(
                    (float) $prev->latitude,
                    (float) $prev->longitude,
                    (float) $point->latitude,
                    (float) $point->longitude,
                );
            }
            $prev = $point;
        }

        return round($meters / 1000, 2);
    }

    public function persistEstimate(FieldVisit $visit): FieldVisit
    {
        $km = $this->estimateForVisit($visit);
        if ($km !== null) {
            $visit->update(['traveled_km' => $km]);
        }

        return $visit->fresh();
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
