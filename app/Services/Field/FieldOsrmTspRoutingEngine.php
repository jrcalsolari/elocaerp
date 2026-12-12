<?php

namespace App\Services\Field;

use App\Contracts\Field\FieldRoutingEngineInterface;
use App\Models\FieldTechnician;
use App\Support\Field\FieldRoutingContext;
use Illuminate\Support\Collection;

final class FieldOsrmTspRoutingEngine implements FieldRoutingEngineInterface
{
    public function __construct(
        private readonly FieldOsrmClient $osrm,
        private readonly FieldRoutingDepotResolver $depots,
        private readonly FieldRoutingService $fallback,
    ) {}

    public function supports(FieldRoutingContext $context): bool
    {
        return ! $context->advanced;
    }

    public function optimizeVisitOrder(Collection $visits, FieldRoutingContext $context): array
    {
        $technician = $context->technicianId !== null
            ? FieldTechnician::query()->find($context->technicianId)
            : $visits->first()?->responsibleTechnician;

        $withCoords = [];
        $missing = [];
        foreach ($visits as $visit) {
            $lat = $visit->address?->latitude;
            $lng = $visit->address?->longitude;
            if ($lat === null || $lng === null) {
                $missing[] = $visit->id;

                continue;
            }
            $withCoords[] = $visit;
        }

        if (count($withCoords) < 2) {
            $order = $visits->pluck('id')->all();

            return [
                'suggested_order' => $order,
                'metrics' => [
                    'total_distance_m' => 0.0,
                    'total_duration_s' => 0.0,
                    'engine' => 'noop',
                ],
                'missing_coords' => $missing,
            ];
        }

        $start = $this->depots->resolveStart($context, $technician);
        $points = [];
        $indexToVisitId = [];

        if ($start !== null) {
            $points[] = $start;
            $indexToVisitId[0] = null;
        }

        foreach ($withCoords as $visit) {
            $idx = count($points);
            $points[] = [
                'lat' => (float) $visit->address->latitude,
                'lng' => (float) $visit->address->longitude,
            ];
            $indexToVisitId[$idx] = $visit->id;
        }

        try {
            $matrix = $this->osrm->distanceMatrix($points, $context->osrmProfile());
            $distances = $matrix['distances'] ?? [];
            $durations = $matrix['durations'] ?? [];
            $startIndex = $start !== null ? 0 : 0;
            $visitIndices = array_keys(array_filter($indexToVisitId, fn ($id) => $id !== null));
            $orderedIndices = $this->nearestNeighborTour($distances, $startIndex, $visitIndices);

            $suggested = [];
            $totalM = 0.0;
            $totalS = 0.0;
            $prev = $startIndex;
            foreach ($orderedIndices as $idx) {
                $visitId = $indexToVisitId[$idx] ?? null;
                if ($visitId !== null) {
                    $suggested[] = $visitId;
                }
                $totalM += (float) ($distances[$prev][$idx] ?? 0);
                $totalS += (float) ($durations[$prev][$idx] ?? 0);
                $prev = $idx;
            }

            foreach ($visits as $visit) {
                if (in_array($visit->id, $missing, true) && ! in_array($visit->id, $suggested, true)) {
                    $suggested[] = $visit->id;
                }
            }

            return [
                'suggested_order' => $suggested,
                'metrics' => [
                    'total_distance_m' => round($totalM, 2),
                    'total_duration_s' => round($totalS, 2),
                    'engine' => 'osrm_tsp',
                ],
                'missing_coords' => $missing,
            ];
        } catch (\Throwable) {
            $order = $this->fallback->optimizeSimple($visits);
            foreach ($visits as $visit) {
                if (in_array($visit->id, $missing, true) && ! in_array($visit->id, $order, true)) {
                    $order[] = $visit->id;
                }
            }

            return [
                'suggested_order' => $order,
                'metrics' => [
                    'total_distance_m' => 0.0,
                    'total_duration_s' => 0.0,
                    'engine' => 'haversine_fallback',
                ],
                'missing_coords' => $missing,
            ];
        }
    }

    /**
     * @param  array<int, array<int, float|null>>  $distances
     * @param  list<int>  $visitIndices
     * @return list<int>
     */
    private function nearestNeighborTour(array $distances, int $startIndex, array $visitIndices): array
    {
        $remaining = $visitIndices;
        $current = $startIndex;
        $tour = [];

        while ($remaining !== []) {
            $bestIdx = null;
            $bestDist = PHP_FLOAT_MAX;
            foreach ($remaining as $candidate) {
                $d = $distances[$current][$candidate] ?? null;
                if ($d === null) {
                    continue;
                }
                if ($d < $bestDist) {
                    $bestDist = (float) $d;
                    $bestIdx = $candidate;
                }
            }
            if ($bestIdx === null) {
                $bestIdx = array_shift($remaining);
            } else {
                $remaining = array_values(array_filter($remaining, fn ($i) => $i !== $bestIdx));
            }
            $tour[] = $bestIdx;
            $current = $bestIdx;
        }

        return $tour;
    }
}
