<?php

namespace App\Support\Field;

final class FieldRoutingContext
{
    /**
     * @param  array{lat: float, lng: float}|null  $startDepot
     * @param  array{lat: float, lng: float}|null  $endDepot
     */
    public function __construct(
        public string $date,
        public ?string $technicianId = null,
        /** @var list<string> */
        public array $technicianIds = [],
        public string $travelProfile = 'driving',
        public string $startDepotKind = 'home',
        public string $endDepotKind = 'home',
        public ?array $startDepot = null,
        public ?array $endDepot = null,
        public bool $advanced = false,
    ) {}

    public function osrmProfile(): string
    {
        return match ($this->travelProfile) {
            'bicycle', 'bike' => 'cycling',
            'pedestrian', 'foot' => 'foot',
            default => 'driving',
        };
    }
}
