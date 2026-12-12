<?php

namespace App\Contracts\Field;

use App\Models\FieldVisit;
use App\Support\Field\FieldRoutingContext;
use Illuminate\Support\Collection;

interface FieldRoutingEngineInterface
{
    /**
     * @param  Collection<int, FieldVisit>  $visits
     * @return array{
     *     suggested_order: list<string>,
     *     metrics: array{total_distance_m: float, total_duration_s: float, engine: string},
     *     missing_coords: list<string>
     * }
     */
    public function optimizeVisitOrder(Collection $visits, FieldRoutingContext $context): array;

    public function supports(FieldRoutingContext $context): bool;
}
