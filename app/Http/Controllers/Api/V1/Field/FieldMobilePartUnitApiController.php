<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\FieldVisit;
use App\Services\Field\FieldMobilePartUnitService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldMobilePartUnitApiController extends Controller
{
    public function store(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
        FieldMobilePartUnitService $partUnits,
    ): JsonResponse {
        $this->authorize('field.visits.update');
        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $data = $request->validate([
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'asset_tag' => ['nullable', 'string', 'max:120'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
        ]);

        $link = $partUnits->createAndInstall($technician, $fieldVisit, $data);
        $link->load('asset.product:id,name');

        return response()->json([
            'data' => [
                'id' => $link->id,
                'asset_id' => $link->asset_id,
                'serial_number' => $link->asset?->serial_number,
                'warranty_until' => $link->asset?->warranty_until?->toDateString(),
                'product_name' => $link->asset?->product?->name,
            ],
        ], 201);
    }
}
