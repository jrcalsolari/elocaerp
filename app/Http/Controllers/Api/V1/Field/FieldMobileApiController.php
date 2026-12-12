<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileApiController extends Controller
{
    public function me(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());

        if ($technician === null) {
            return response()->json([
                'technician' => null,
                'message' => 'Nenhum colaborador de campo vinculado a este usuário.',
            ]);
        }

        $technician->load(['partner:id,name', 'backpack:id,field_technician_id,is_field_backpack']);

        return response()->json([
            'technician' => [
                'id' => $technician->id,
                'name' => $technician->partner?->name,
                'license_active' => $technician->license_active,
                'backpack_warehouse_id' => $technician->backpack?->id,
                'base_latitude' => $technician->base_latitude,
                'base_longitude' => $technician->base_longitude,
                'base_location_label' => $technician->base_location_label,
            ],
        ]);
    }
}
