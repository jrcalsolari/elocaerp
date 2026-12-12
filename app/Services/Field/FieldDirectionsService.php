<?php

namespace App\Services\Field;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FieldDirectionsService
{
    /**
     * @param  list<array{lat: float, lng: float}>  $waypoints
     * @param  list<string|null>  $visitIds  same length as waypoints (nullable entries)
     * @return array{
     *     coordinates: list<array{latitude: float, longitude: float}>,
     *     legs: list<array{from_visit_id: ?string, to_visit_id: ?string, distance_m: float, duration_s: float, summary: ?string}>,
     *     total_distance_m: float,
     *     total_duration_s: float
     * }
     */
    public function routeForWaypoints(array $waypoints, array $visitIds = []): array
    {
        if (count($waypoints) < 2) {
            $coordinates = array_map(
                fn (array $p) => ['latitude' => $p['lat'], 'longitude' => $p['lng']],
                $waypoints,
            );

            return [
                'coordinates' => $coordinates,
                'legs' => [],
                'total_distance_m' => 0.0,
                'total_duration_s' => 0.0,
            ];
        }

        $base = rtrim((string) config('field.osrm_base_url', 'https://router.project-osrm.org'), '/');
        $coordString = collect($waypoints)
            ->map(fn (array $p) => sprintf('%.6F,%.6F', $p['lng'], $p['lat']))
            ->implode(';');

        $url = "{$base}/route/v1/driving/{$coordString}";
        $response = Http::timeout(15)->get($url, [
            'overview' => 'full',
            'geometries' => 'geojson',
            'steps' => 'true',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Não foi possível calcular a rota de campo.');
        }

        $payload = $response->json();
        if (($payload['code'] ?? '') !== 'Ok' || empty($payload['routes'][0])) {
            throw new RuntimeException('Rota indisponível para os endereços informados.');
        }

        $route = $payload['routes'][0];
        $coordinates = [];
        foreach ($route['geometry']['coordinates'] ?? [] as $pair) {
            if (! is_array($pair) || count($pair) < 2) {
                continue;
            }
            $coordinates[] = [
                'latitude' => (float) $pair[1],
                'longitude' => (float) $pair[0],
            ];
        }

        $legs = [];
        $legRows = $route['legs'] ?? [];
        foreach ($legRows as $index => $leg) {
            $fromId = $visitIds[$index] ?? null;
            $toId = $visitIds[$index + 1] ?? null;
            $step = $leg['steps'][0]['maneuver']['instruction'] ?? null;
            $legs[] = [
                'from_visit_id' => $fromId,
                'to_visit_id' => $toId,
                'distance_m' => (float) ($leg['distance'] ?? 0),
                'duration_s' => (float) ($leg['duration'] ?? 0),
                'summary' => is_string($step) ? $step : null,
            ];
        }

        return [
            'coordinates' => $coordinates,
            'legs' => $legs,
            'total_distance_m' => (float) ($route['distance'] ?? 0),
            'total_duration_s' => (float) ($route['duration'] ?? 0),
        ];
    }
}
