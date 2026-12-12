<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldVisit;
use App\Services\Field\FieldDirectionsService;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldRoutingDepotResolver;
use App\Services\Field\FieldRoutingOrchestrator;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Field\FieldVisitAgendaOrderService;
use App\Support\Field\FieldRoutingContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FieldMobileAgendaRouteApiController extends Controller
{
    public function suggestOptimize(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldRoutingOrchestrator $orchestrator,
        FieldModuleRegistry $modules,
    ): JsonResponse {
        $this->authorize('field.visits.view');

        if (! $modules->isEnabled('routing')) {
            return response()->json(['message' => 'Módulo de roteirização não habilitado.'], 422);
        }

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_depot' => ['nullable', 'string', 'in:home,base,gps_last'],
            'travel_profile' => ['nullable', 'string'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'date' => ['Colaborador de campo não vinculado ao usuário.'],
            ]);
        }

        $preview = $orchestrator->preview([
            'date' => $data['date'],
            'technician_id' => $technician->id,
            'start_depot' => $data['start_depot'] ?? 'home',
            'travel_profile' => $data['travel_profile'] ?? 'driving',
        ]);

        $withCoords = collect($preview['visits'] ?? [])->filter(
            fn ($v) => $v['lat'] !== null && $v['lng'] !== null,
        )->count();

        return response()->json([
            'date' => $preview['date'],
            'current_order' => $preview['current_order'],
            'suggested_order' => $preview['suggested_order'],
            'changed' => $preview['changed'],
            'missing_coords' => $preview['missing_coords'],
            'metrics' => array_merge($preview['metrics'], [
                'stops' => count($preview['current_order']),
                'with_coords' => $withCoords,
            ]),
            'usage' => $preview['usage'],
        ]);
    }

    public function applyOptimize(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldVisitAgendaOrderService $agenda,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'visit_ids' => ['required', 'array', 'min:1'],
            'visit_ids.*' => ['uuid', 'exists:field_visits,id'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'visit_ids' => ['Colaborador de campo não vinculado ao usuário.'],
            ]);
        }

        try {
            $count = $agenda->reorderForTechnician(
                $technician->id,
                $data['date'],
                $data['visit_ids'],
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['visit_ids' => [$exception->getMessage()]]);
        }

        return response()->json(['ok' => true, 'reordered' => $count]);
    }

    public function dayRoute(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldDirectionsService $directions,
        FieldVisitAgendaOrderService $agenda,
        FieldRoutingDepotResolver $depots,
    ): JsonResponse {
        $this->authorize('field.visits.view');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'origin_lat' => ['nullable', 'numeric'],
            'origin_lng' => ['nullable', 'numeric'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'date' => ['Colaborador de campo não vinculado ao usuário.'],
            ]);
        }

        $visits = $agenda->openVisitsForDay($technician->id, $data['date']);
        if ($visits->isEmpty()) {
            $visits = FieldVisit::query()
                ->with('address')
                ->where('responsible_technician_id', $technician->id)
                ->whereDate('scheduled_at', $data['date'])
                ->whereNull('archived_at')
                ->orderByRaw('CASE WHEN sequence IS NULL THEN 1 ELSE 0 END')
                ->orderBy('sequence')
                ->orderBy('scheduled_at')
                ->get();
        }

        $visitIds = $visits->pluck('id')->all();
        $waypoints = [];
        $waypointVisitIds = [];

        $originLat = $data['origin_lat'] ?? null;
        $originLng = $data['origin_lng'] ?? null;
        if ($originLat === null || $originLng === null) {
            $base = $depots->resolveStart(
                new FieldRoutingContext(
                    date: $data['date'],
                    technicianId: $technician->id,
                    startDepotKind: 'home',
                ),
                $technician,
            );
            if ($base !== null) {
                $originLat = $base['lat'];
                $originLng = $base['lng'];
            }
        }

        if ($originLat !== null && $originLng !== null) {
            $waypoints[] = ['lat' => (float) $originLat, 'lng' => (float) $originLng];
            $waypointVisitIds[] = null;
        }

        foreach ($visits as $visit) {
            $lat = $visit->address?->latitude;
            $lng = $visit->address?->longitude;
            if ($lat === null || $lng === null) {
                continue;
            }
            $waypoints[] = ['lat' => (float) $lat, 'lng' => (float) $lng];
            $waypointVisitIds[] = $visit->id;
        }

        try {
            $route = $directions->routeForWaypoints($waypoints, $waypointVisitIds);
        } catch (\Throwable) {
            return response()->json(['message' => 'Não foi possível calcular a rota do dia.'], 422);
        }

        return response()->json([
            'date' => $data['date'],
            'visit_ids' => $visitIds,
            'legs' => $route['legs'],
            'coordinates' => $route['coordinates'],
            'total_distance_m' => $route['total_distance_m'],
            'total_duration_s' => $route['total_duration_s'],
        ]);
    }
}
