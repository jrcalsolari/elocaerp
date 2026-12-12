<?php

namespace App\Services\Field;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FieldOsrmClient
{
    public function baseUrl(): string
    {
        return rtrim((string) config('field.osrm_base_url', 'https://router.project-osrm.org'), '/');
    }

    /**
     * @param  list<array{lat: float, lng: float}>  $points
     * @return array<int, array<int, float|null>>
     */
    public function distanceMatrix(array $points, string $profile = 'driving'): array
    {
        if ($points === []) {
            return [];
        }

        $coordString = collect($points)
            ->map(fn (array $p) => sprintf('%.6F,%.6F', $p['lng'], $p['lat']))
            ->implode(';');

        $response = Http::timeout(20)->get("{$this->baseUrl()}/table/v1/{$profile}/{$coordString}", [
            'annotations' => 'distance,duration',
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Matriz de distâncias indisponível (OSRM).');
        }

        $payload = $response->json();
        if (($payload['code'] ?? '') !== 'Ok') {
            throw new RuntimeException('OSRM não retornou matriz válida.');
        }

        return [
            'distances' => $payload['distances'] ?? [],
            'durations' => $payload['durations'] ?? [],
        ];
    }
}
