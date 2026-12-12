<?php

namespace App\Services\Field;

use App\Models\FieldGpsPoint;
use App\Models\FieldTechnician;
use App\Support\Field\FieldLimits;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FieldGpsService
{
    public function __construct(private readonly FieldGeofenceAutoService $geofenceAuto) {}

    /**
     * @param  array<int, array{latitude: float, longitude: float, recorded_at: string, accuracy_meters?: int, battery_percent?: int}>  $points
     */
    public function ingestBatch(FieldTechnician $technician, array $points): int
    {
        $created = 0;
        $lastLat = null;
        $lastLng = null;
        foreach ($points as $point) {
            FieldGpsPoint::query()->create([
                'field_technician_id' => $technician->id,
                'latitude' => $point['latitude'],
                'longitude' => $point['longitude'],
                'accuracy_meters' => $point['accuracy_meters'] ?? null,
                'battery_percent' => $point['battery_percent'] ?? null,
                'recorded_at' => Carbon::parse($point['recorded_at']),
            ]);
            $lastLat = (float) $point['latitude'];
            $lastLng = (float) $point['longitude'];
            $created++;
        }

        $this->purgeOld($technician);

        if ($lastLat !== null && $lastLng !== null) {
            $this->geofenceAuto->evaluateLatestPosition($technician, $lastLat, $lastLng);
        }

        return $created;
    }

    public function purgeOld(?FieldTechnician $technician = null): void
    {
        $cutoff = now()->subDays(FieldLimits::GPS_ROUTE_RETENTION_DAYS);

        $query = FieldGpsPoint::query()->where('recorded_at', '<', $cutoff);
        if ($technician !== null) {
            $query->where('field_technician_id', $technician->id);
        }
        $query->delete();
    }

    /**
     * @return Collection<int, FieldGpsPoint>
     */
    public function routeForDay(FieldTechnician $technician, Carbon $day): Collection
    {
        return FieldGpsPoint::query()
            ->where('field_technician_id', $technician->id)
            ->whereDate('recorded_at', $day)
            ->orderBy('recorded_at')
            ->get();
    }

    /**
     * Última posição conhecida por colaborador (app mobile → ERP).
     *
     * @return list<array{
     *     field_technician_id: string,
     *     technician_name: string|null,
     *     latitude: float,
     *     longitude: float,
     *     recorded_at: string|null,
     *     accuracy_meters: int|null
     * }>
     */
    public function latestLocationsByTechnician(int $hours = 24): array
    {
        $hours = min(72, max(1, $hours));
        $since = now()->subHours($hours);

        $points = FieldGpsPoint::query()
            ->with(['technician.partner:id,name'])
            ->where('recorded_at', '>=', $since)
            ->orderByDesc('recorded_at')
            ->get();

        $latestByTechnician = [];
        foreach ($points as $point) {
            $techId = $point->field_technician_id;
            if ($techId === null || isset($latestByTechnician[$techId])) {
                continue;
            }
            $latestByTechnician[$techId] = $point;
        }

        return collect($latestByTechnician)
            ->values()
            ->map(fn (FieldGpsPoint $point) => [
                'field_technician_id' => (string) $point->field_technician_id,
                'technician_name' => $point->technician?->partner?->name,
                'latitude' => (float) $point->latitude,
                'longitude' => (float) $point->longitude,
                'recorded_at' => $point->recorded_at?->toIso8601String(),
                'accuracy_meters' => $point->accuracy_meters,
            ])
            ->values()
            ->all();
    }
}
