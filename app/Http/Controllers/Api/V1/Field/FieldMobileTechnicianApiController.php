<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Services\Field\FieldGpsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileTechnicianApiController extends Controller
{
    public function locations(Request $request, FieldGpsService $gps): JsonResponse
    {
        // GPS em tempo real de todos os técnicos é informação de gestão/despacho —
        // field.visits.view (self-service) não é suficiente aqui.
        $this->authorize('field.dispatch.view');

        $hours = min(72, max(1, (int) $request->input('hours', 24)));

        return response()->json(['data' => $gps->latestLocationsByTechnician($hours)]);
    }

    public function index(): JsonResponse
    {
        $this->authorize('field.visits.view');

        $items = FieldTechnician::query()
            ->whereNull('archived_at')
            ->where('license_active', true)
            ->with('partner:id,name')
            ->limit(200)
            ->get()
            ->sortBy(fn (FieldTechnician $technician) => mb_strtolower((string) ($technician->partner?->name ?? '')))
            ->values()
            ->map(fn (FieldTechnician $technician) => [
                'id' => $technician->id,
                'name' => $technician->partner?->name ?? 'Colaborador',
            ])
            ->values();

        return response()->json(['data' => $items]);
    }
}
