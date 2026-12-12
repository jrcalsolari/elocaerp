<?php

namespace App\Services\Field;

use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;

final class FieldSuggestAssignService
{
    public function __construct(private readonly FieldOsrmClient $osrm) {}

    /**
     * @return list<array{technician_id: string, technician_name: ?string, distance_m: float, duration_s: float}>
     */
    public function nearestTechniciansForVisit(string $visitId, int $limit = 5): array
    {
        $visit = FieldVisit::query()->with('address')->findOrFail($visitId);
        $lat = $visit->address?->latitude;
        $lng = $visit->address?->longitude;
        if ($lat === null || $lng === null) {
            return [];
        }

        $destination = ['lat' => (float) $lat, 'lng' => (float) $lng];
        $technicians = FieldTechnician::query()
            ->whereNull('archived_at')
            ->with('partner:id,name')
            ->get();

        $candidates = [];
        foreach ($technicians as $tech) {
            $origin = $this->originForTechnician($tech);
            if ($origin === null) {
                continue;
            }
            $candidates[] = ['tech' => $tech, 'origin' => $origin];
        }

        if ($candidates === []) {
            return [];
        }

        $points = array_merge(
            array_column($candidates, 'origin'),
            [$destination],
        );

        try {
            $matrix = $this->osrm->distanceMatrix($points);
            $distances = $matrix['distances'] ?? [];
            $durations = $matrix['durations'] ?? [];
            $destIndex = count($points) - 1;

            $rows = [];
            foreach ($candidates as $index => $row) {
                $rows[] = [
                    'technician_id' => $row['tech']->id,
                    'technician_name' => $row['tech']->partner?->name,
                    'distance_m' => (float) ($distances[$index][$destIndex] ?? PHP_FLOAT_MAX),
                    'duration_s' => (float) ($durations[$index][$destIndex] ?? 0),
                ];
            }

            usort($rows, fn ($a, $b) => $a['distance_m'] <=> $b['distance_m']);

            return array_slice($rows, 0, max(1, $limit));
        } catch (\Throwable) {
            return $this->haversineFallback($candidates, $destination, $limit);
        }
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function originForTechnician(FieldTechnician $tech): ?array
    {
        if ($tech->base_latitude !== null && $tech->base_longitude !== null) {
            return ['lat' => (float) $tech->base_latitude, 'lng' => (float) $tech->base_longitude];
        }

        $point = FieldGpsPoint::query()
            ->where('field_technician_id', $tech->id)
            ->orderByDesc('recorded_at')
            ->first(['latitude', 'longitude']);

        if ($point === null) {
            return null;
        }

        return ['lat' => (float) $point->latitude, 'lng' => (float) $point->longitude];
    }

    /**
     * @param  list<array{tech: FieldTechnician, origin: array{lat: float, lng: float}}>  $candidates
     * @param  array{lat: float, lng: float}  $destination
     * @return list<array{technician_id: string, technician_name: ?string, distance_m: float, duration_s: float}>
     */
    private function haversineFallback(array $candidates, array $destination, int $limit): array
    {
        $rows = [];
        foreach ($candidates as $row) {
            $m = $this->haversineMeters($row['origin'], $destination);
            $rows[] = [
                'technician_id' => $row['tech']->id,
                'technician_name' => $row['tech']->partner?->name,
                'distance_m' => $m,
                'duration_s' => 0.0,
            ];
        }
        usort($rows, fn ($a, $b) => $a['distance_m'] <=> $b['distance_m']);

        return array_slice($rows, 0, max(1, $limit));
    }

    /**
     * @param  array{lat: float, lng: float}  $a
     * @param  array{lat: float, lng: float}  $b
     */
    private function haversineMeters(array $a, array $b): float
    {
        $earth = 6371000;
        $latFrom = deg2rad($a['lat']);
        $latTo = deg2rad($b['lat']);
        $latDelta = deg2rad($b['lat'] - $a['lat']);
        $lngDelta = deg2rad($b['lng'] - $a['lng']);
        $h = sin($latDelta / 2) ** 2 + cos($latFrom) * cos($latTo) * sin($lngDelta / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($h)));
    }
}
