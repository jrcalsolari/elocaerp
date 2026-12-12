<?php

namespace App\Services\Field;

use App\Models\PartnerAddress;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FieldGeocodeService
{
    /**
     * Geocodifica endereço via Nominatim (uso moderado; RF localização).
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function geocodeAddress(PartnerAddress $address): ?array
    {
        $query = trim(collect([
            $address->street,
            $address->number,
            $address->neighborhood,
            $address->city,
            $address->state,
            $address->zip_code,
            'Brazil',
        ])->filter()->implode(', '));

        if ($query === '') {
            return null;
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders(['User-Agent' => 'GestaoHub/1.0 (field-service)'])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $query,
                    'format' => 'json',
                    'limit' => 1,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $first = $response->json()[0] ?? null;
            if (! is_array($first)) {
                return null;
            }

            return [
                'latitude' => (float) $first['lat'],
                'longitude' => (float) $first['lon'],
            ];
        } catch (\Throwable $e) {
            Log::warning('field.geocode_failed', ['message' => $e->getMessage()]);

            return null;
        }
    }

    public function applyToAddress(PartnerAddress $address): PartnerAddress
    {
        $coords = $this->geocodeAddress($address);
        if ($coords !== null) {
            $address->update($coords);
        }

        return $address->fresh();
    }
}
