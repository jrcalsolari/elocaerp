<?php

namespace App\Services\Field;

use App\Models\FieldVisit;
use App\Support\Field\FieldLimits;
use Illuminate\Support\Collection;

class FieldRoutingService
{
    public function __construct(private readonly FieldModuleRegistry $modules) {}

    /**
     * Ordenação simples por proximidade geográfica (nearest-neighbor) a partir do primeiro ponto.
     *
     * @param  Collection<int, FieldVisit>  $visits
     * @return list<string> IDs ordenados
     */
    public function optimizeSimple(Collection $visits): array
    {
        if (! $this->modules->isEnabled('routing')) {
            return $visits->pluck('id')->all();
        }

        $remaining = $visits->values();
        if ($remaining->isEmpty()) {
            return [];
        }

        $ordered = [];
        $current = $remaining->shift();
        $ordered[] = $current->id;

        while ($remaining->isNotEmpty()) {
            $from = $this->coords($current);
            $nextIndex = 0;
            $bestDistance = PHP_FLOAT_MAX;

            foreach ($remaining as $index => $candidate) {
                $to = $this->coords($candidate);
                if ($from === null || $to === null) {
                    continue;
                }
                $distance = $this->haversineMeters($from, $to);
                if ($distance < $bestDistance) {
                    $bestDistance = $distance;
                    $nextIndex = $index;
                }
            }

            $current = $remaining->splice($nextIndex, 1)->first();
            $ordered[] = $current->id;

            if (count($ordered) > FieldLimits::SIMPLE_ROUTING_MONTHLY_QUOTA) {
                break;
            }
        }

        foreach ($remaining as $visit) {
            $ordered[] = $visit->id;
        }

        return $ordered;
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function coords(FieldVisit $visit): ?array
    {
        $address = $visit->address;
        if ($address === null || $address->latitude === null || $address->longitude === null) {
            return null;
        }

        return ['lat' => (float) $address->latitude, 'lng' => (float) $address->longitude];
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

        $h = sin($latDelta / 2) ** 2
            + cos($latFrom) * cos($latTo) * sin($lngDelta / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($h)));
    }
}
