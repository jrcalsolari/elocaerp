<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldTechnician;
use App\Services\Field\FieldGpsService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldGpsApiController extends Controller
{
    public function store(Request $request, FieldGpsService $gps, FieldTechnicianResolver $technicians): JsonResponse
    {
        $data = $request->validate([
            'field_technician_id' => ['required', 'uuid', 'exists:field_technicians,id'],
            'points' => ['required', 'array', 'min:1'],
            'points.*.latitude' => ['required', 'numeric'],
            'points.*.longitude' => ['required', 'numeric'],
            'points.*.recorded_at' => ['required', 'date'],
            'points.*.accuracy_meters' => ['nullable', 'integer'],
            'points.*.battery_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $technician = FieldTechnician::query()->findOrFail($data['field_technician_id']);
        $ownTechnician = $technicians->forUser($request->user());

        if ($ownTechnician !== null && $ownTechnician->id === $technician->id) {
            $this->authorize('field.visits.view');
        } else {
            $this->authorize('field.technicians.update');
        }

        $count = $gps->ingestBatch($technician, $data['points']);

        return response()->json(['ingested' => $count]);
    }
}
