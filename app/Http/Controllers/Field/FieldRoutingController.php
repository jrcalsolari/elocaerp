<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Services\Field\FieldRoutingOrchestrator;
use App\Services\Field\FieldRoutingQuotaService;
use App\Services\Field\FieldSuggestAssignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldRoutingController extends Controller
{
    use RequiresFieldModule;

    public function preview(Request $request, FieldRoutingOrchestrator $orchestrator): JsonResponse
    {
        $this->authorize('field.dispatch.view');
        $this->requireFieldModule('routing');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'technician_id' => ['nullable', 'uuid', 'exists:field_technicians,id'],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => ['uuid', 'exists:field_technicians,id'],
            'travel_profile' => ['nullable', 'string', 'in:driving,bicycle,bike,pedestrian,foot'],
            'start_depot' => ['nullable', 'string', 'in:home,base,gps_last,custom,company'],
            'end_depot' => ['nullable', 'string', 'in:home,base,gps_last,custom,company'],
            'start_lat' => ['nullable', 'numeric'],
            'start_lng' => ['nullable', 'numeric'],
            'advanced' => ['nullable', 'boolean'],
        ]);

        return response()->json($orchestrator->preview($data));
    }

    public function apply(Request $request, FieldRoutingOrchestrator $orchestrator): JsonResponse
    {
        $this->authorize('field.dispatch.view');
        $this->requireFieldModule('routing');

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'technician_id' => ['nullable', 'uuid', 'exists:field_technicians,id'],
            'visit_ids' => ['required', 'array', 'min:1'],
            'visit_ids.*' => ['uuid', 'exists:field_visits,id'],
            'assignments' => ['nullable', 'array'],
        ]);

        $result = $orchestrator->apply($data);

        return response()->json(['ok' => true, ...$result]);
    }

    public function usage(FieldRoutingQuotaService $quota): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        return response()->json($quota->usage());
    }

    public function suggestAssign(Request $request, FieldSuggestAssignService $suggest): JsonResponse
    {
        $this->authorize('field.dispatch.view');
        $this->requireFieldModule('routing');

        $data = $request->validate([
            'visit_id' => ['required', 'uuid', 'exists:field_visits,id'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        return response()->json([
            'visit_id' => $data['visit_id'],
            'suggestions' => $suggest->nearestTechniciansForVisit(
                $data['visit_id'],
                (int) ($data['limit'] ?? 5),
            ),
        ]);
    }
}
