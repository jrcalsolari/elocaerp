<?php

namespace App\Services\Field;

use App\Contracts\Field\FieldRoutingEngineInterface;
use App\Events\Field\FieldRouteOptimized;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Support\Field\FieldRoutingContext;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class FieldRoutingOrchestrator
{
    public function __construct(
        private readonly FieldModuleRegistry $modules,
        private readonly FieldOsrmTspRoutingEngine $osrmTsp,
        private readonly FieldVroomRoutingEngine $vroom,
        private readonly FieldDirectionsService $directions,
        private readonly FieldRoutingDepotResolver $depots,
        private readonly FieldRoutingQuotaService $quota,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function preview(array $input, bool $consumeQuota = true): array
    {
        $this->assertRoutingEnabled();

        $context = $this->contextFromInput($input);
        $visits = $this->loadVisits($context);
        if ($visits->isEmpty()) {
            throw ValidationException::withMessages([
                'date' => ['Nenhuma visita para otimizar neste dia.'],
            ]);
        }

        if ($consumeQuota) {
            $this->quota->consume();
        }

        $engine = $this->resolveEngine($context);
        $result = $engine->optimizeVisitOrder($visits, $context);

        $currentOrder = $visits->pluck('id')->all();
        $suggestedOrder = $result['suggested_order'];
        $routeMetrics = $this->routeMetricsForOrder($visits, $suggestedOrder, $context);

        return [
            'date' => $context->date,
            'technician_id' => $context->technicianId,
            'technician_ids' => $context->technicianIds,
            'current_order' => $currentOrder,
            'suggested_order' => $suggestedOrder,
            'assignments' => $result['assignments'] ?? null,
            'changed' => $currentOrder !== $suggestedOrder,
            'missing_coords' => $result['missing_coords'],
            'metrics' => array_merge($result['metrics'], $routeMetrics),
            'usage' => $this->quota->usage(),
            'visits' => $this->visitSummaries($visits),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{reordered: int, assignments: ?array<string, string>}
     */
    public function apply(array $input): array
    {
        $this->assertRoutingEnabled();

        $context = $this->contextFromInput($input);
        $visitIds = array_values(array_unique(array_filter($input['visit_ids'] ?? [])));
        if ($visitIds === []) {
            throw ValidationException::withMessages([
                'visit_ids' => ['Informe a ordem das visitas.'],
            ]);
        }

        $assignments = $input['assignments'] ?? null;
        if (is_array($assignments) && $assignments !== []) {
            return $this->applyWithReassign($context->date, $assignments);
        }

        if ($context->technicianId === null) {
            throw ValidationException::withMessages([
                'technician_id' => ['Informe o colaborador.'],
            ]);
        }

        $reordered = 0;
        foreach ($visitIds as $index => $id) {
            $updated = FieldVisit::query()
                ->whereKey($id)
                ->where('responsible_technician_id', $context->technicianId)
                ->whereDate('scheduled_at', $context->date)
                ->update(['sequence' => $index + 1]);
            $reordered += $updated;
        }

        event(new FieldRouteOptimized($context->technicianId, $context->date));

        return ['reordered' => $reordered, 'assignments' => null];
    }

    /**
     * @param  array<string, string>  $assignments  visit_id => technician_id
     * @return array{reordered: int, assignments: array<string, string>}
     */
    private function applyWithReassign(string $date, array $assignments): array
    {
        if (! $this->modules->isEnabled('routing_advanced')) {
            throw ValidationException::withMessages([
                'assignments' => ['Roteirização avançada não está habilitada.'],
            ]);
        }

        $reordered = 0;
        $byTech = [];
        foreach ($assignments as $visitId => $techId) {
            $byTech[$techId][] = $visitId;
        }

        foreach ($byTech as $techId => $ids) {
            foreach (array_values($ids) as $index => $visitId) {
                $updated = FieldVisit::query()
                    ->whereKey($visitId)
                    ->whereDate('scheduled_at', $date)
                    ->update([
                        'responsible_technician_id' => $techId,
                        'sequence' => $index + 1,
                    ]);
                $reordered += $updated;
            }
        }

        event(new FieldRouteOptimized(null, $date));

        return ['reordered' => $reordered, 'assignments' => $assignments];
    }

    private function assertRoutingEnabled(): void
    {
        if (! $this->modules->isEnabled('routing')) {
            throw ValidationException::withMessages([
                'routing' => ['Módulo de roteirização não habilitado.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function contextFromInput(array $input): FieldRoutingContext
    {
        $advanced = (bool) ($input['advanced'] ?? false)
            && $this->modules->isEnabled('routing_advanced');

        $technicianIds = array_values(array_filter($input['technician_ids'] ?? []));
        $technicianId = $input['technician_id'] ?? ($technicianIds[0] ?? null);

        $startDepot = null;
        if (isset($input['start_lat'], $input['start_lng'])) {
            $startDepot = ['lat' => (float) $input['start_lat'], 'lng' => (float) $input['start_lng']];
        }

        return new FieldRoutingContext(
            date: (string) $input['date'],
            technicianId: is_string($technicianId) ? $technicianId : null,
            technicianIds: $technicianIds,
            travelProfile: (string) ($input['travel_profile'] ?? 'driving'),
            startDepotKind: (string) ($input['start_depot'] ?? 'home'),
            endDepotKind: (string) ($input['end_depot'] ?? 'home'),
            startDepot: $startDepot,
            endDepot: null,
            advanced: $advanced,
        );
    }

    /**
     * @return Collection<int, FieldVisit>
     */
    private function loadVisits(FieldRoutingContext $context): Collection
    {
        $query = FieldVisit::query()
            ->with(['address', 'responsibleTechnician'])
            ->whereNull('archived_at')
            ->whereDate('scheduled_at', $context->date);

        if ($context->advanced && $context->technicianIds !== []) {
            $query->whereIn('responsible_technician_id', $context->technicianIds);
        } elseif ($context->technicianId !== null) {
            $query->where('responsible_technician_id', $context->technicianId);
        }

        return $query
            ->with('address.partner:id,name')
            ->orderByRaw('CASE WHEN sequence IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->get();
    }

    private function resolveEngine(FieldRoutingContext $context): FieldRoutingEngineInterface
    {
        if ($this->vroom->supports($context)) {
            return $this->vroom;
        }

        return $this->osrmTsp;
    }

    /**
     * @param  Collection<int, FieldVisit>  $visits
     * @param  list<string>  $order
     * @return array{legs: list<array<string, mixed>>, total_distance_m: float, total_duration_s: float}
     */
    private function routeMetricsForOrder(Collection $visits, array $order, FieldRoutingContext $context): array
    {
        $byId = $visits->keyBy('id');
        $technician = $context->technicianId !== null
            ? FieldTechnician::query()->find($context->technicianId)
            : null;

        $waypoints = [];
        $visitIds = [];
        $start = $this->depots->resolveStart($context, $technician);
        if ($start !== null) {
            $waypoints[] = $start;
            $visitIds[] = null;
        }

        foreach ($order as $id) {
            $visit = $byId->get($id);
            if ($visit === null) {
                continue;
            }
            $lat = $visit->address?->latitude;
            $lng = $visit->address?->longitude;
            if ($lat === null || $lng === null) {
                continue;
            }
            $waypoints[] = ['lat' => (float) $lat, 'lng' => (float) $lng];
            $visitIds[] = $id;
        }

        if (count($waypoints) < 2) {
            return ['legs' => [], 'total_distance_m' => 0.0, 'total_duration_s' => 0.0];
        }

        try {
            $route = $this->directions->routeForWaypoints($waypoints, $visitIds);

            return [
                'legs' => $route['legs'],
                'total_distance_m' => $route['total_distance_m'],
                'total_duration_s' => $route['total_duration_s'],
            ];
        } catch (\Throwable) {
            return ['legs' => [], 'total_distance_m' => 0.0, 'total_duration_s' => 0.0];
        }
    }

    /**
     * @param  Collection<int, FieldVisit>  $visits
     * @return list<array<string, mixed>>
     */
    private function visitSummaries(Collection $visits): array
    {
        return $visits->map(fn (FieldVisit $v) => [
            'id' => $v->id,
            'sequence' => $v->sequence,
            'scheduled_at' => $v->scheduled_at?->toIso8601String(),
            'partner_name' => $v->address?->partner?->name,
            'lat' => $v->address?->latitude !== null ? (float) $v->address->latitude : null,
            'lng' => $v->address?->longitude !== null ? (float) $v->address->longitude : null,
            'technician_id' => $v->responsible_technician_id,
        ])->values()->all();
    }
}
