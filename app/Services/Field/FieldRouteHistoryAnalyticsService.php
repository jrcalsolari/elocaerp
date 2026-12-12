<?php

namespace App\Services\Field;

use App\Models\FieldGpsPoint;
use App\Models\FieldVisit;
use Illuminate\Support\Collection;

final class FieldRouteHistoryAnalyticsService
{
    public const GPS_ACCURACY_ALERT_THRESHOLD_M = 50;

    public const GPS_IMPRECISE_RATIO_ALERT = 0.15;

    public function __construct(private readonly FieldDirectionsService $directions) {}

    /**
     * @param  Collection<int, FieldGpsPoint>  $points
     * @return array{total: int, imprecise: int, ratio: float, alert: bool}
     */
    public function gpsQuality(Collection $points): array
    {
        $withAccuracy = $points->filter(fn (FieldGpsPoint $p) => $p->accuracy_meters !== null);
        $total = $withAccuracy->count();
        if ($total === 0) {
            return ['total' => 0, 'imprecise' => 0, 'ratio' => 0.0, 'alert' => false];
        }

        $imprecise = $withAccuracy->filter(
            fn (FieldGpsPoint $p) => (int) $p->accuracy_meters > self::GPS_ACCURACY_ALERT_THRESHOLD_M,
        )->count();
        $ratio = $imprecise / $total;

        return [
            'total' => $total,
            'imprecise' => $imprecise,
            'ratio' => round($ratio, 4),
            'alert' => $ratio > self::GPS_IMPRECISE_RATIO_ALERT,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ganttSegmentsForTechnician(string $technicianId, string $date): array
    {
        $visits = FieldVisit::query()
            ->with(['address', 'serviceOrder:id,number'])
            ->where('responsible_technician_id', $technicianId)
            ->whereDate('scheduled_at', $date)
            ->whereNull('archived_at')
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->get();

        $segments = [];
        $prevEnd = null;
        $lastVisitId = null;
        foreach ($visits as $visit) {
            $start = $visit->scheduled_at;
            $end = $visit->signed_at ?? $visit->scheduled_at?->copy()->addHour();
            if ($start === null || $end === null) {
                continue;
            }
            if ($prevEnd !== null) {
                $segments[] = [
                    'type' => 'travel',
                    'from_visit_id' => $lastVisitId,
                    'to_visit_id' => $visit->id,
                    'start' => $prevEnd->toIso8601String(),
                    'end' => $start->toIso8601String(),
                ];
            }
            $segments[] = [
                'type' => 'visit',
                'visit_id' => $visit->id,
                'start' => $start->toIso8601String(),
                'end' => $end->toIso8601String(),
                'label' => $visit->serviceOrder?->number,
            ];
            $prevEnd = $end;
            $lastVisitId = $visit->id;
        }

        return $segments;
    }

    /**
     * @return array{planned_km: float, actual_km: float, deviation_pct: ?float}
     */
    public function kmComparisonForDay(string $technicianId, string $date): array
    {
        $visits = FieldVisit::query()
            ->with(['address', 'serviceOrder:id,number'])
            ->where('responsible_technician_id', $technicianId)
            ->whereDate('scheduled_at', $date)
            ->whereNull('archived_at')
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->get();

        $waypoints = [];
        foreach ($visits as $visit) {
            $lat = $visit->address?->latitude;
            $lng = $visit->address?->longitude;
            if ($lat === null || $lng === null) {
                continue;
            }
            $waypoints[] = ['lat' => (float) $lat, 'lng' => (float) $lng];
        }

        $plannedKm = 0.0;
        if (count($waypoints) >= 2) {
            try {
                $route = $this->directions->routeForWaypoints($waypoints);
                $plannedKm = round(($route['total_distance_m'] ?? 0) / 1000, 2);
            } catch (\Throwable) {
                $plannedKm = 0.0;
            }
        }

        $actualKm = round($visits->sum(fn (FieldVisit $v) => (float) ($v->traveled_km ?? 0)), 2);
        $deviation = $plannedKm > 0 ? round((($actualKm - $plannedKm) / $plannedKm) * 100, 1) : null;

        return [
            'planned_km' => $plannedKm,
            'actual_km' => $actualKm,
            'deviation_pct' => $deviation,
        ];
    }
}
