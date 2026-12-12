<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileBasePointApiController extends Controller
{
    public function update(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'base_latitude' => ['required', 'numeric', 'between:-90,90'],
            'base_longitude' => ['required', 'numeric', 'between:-180,180'],
            'base_location_label' => ['nullable', 'string', 'max:255'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $technician->update($data);

        return response()->json([
            'data' => [
                'base_latitude' => $technician->base_latitude,
                'base_longitude' => $technician->base_longitude,
                'base_location_label' => $technician->base_location_label,
            ],
        ]);
    }
}
