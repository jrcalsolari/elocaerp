<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\Field\FieldModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileVehicleApiController extends Controller
{
    public function index(Request $request, FieldModuleRegistry $modules): JsonResponse
    {
        $this->authorize('field.visits.view');

        if (! $modules->isEnabled('vehicles')) {
            return response()->json(['data' => [], 'message' => 'Módulo veículos desabilitado.']);
        }

        $rows = Asset::query()
            ->where('is_company_owned', true)
            ->where('field_fleet_enabled', true)
            ->orderBy('asset_tag')
            ->limit(100)
            ->get(['id', 'asset_tag', 'serial_number', 'model', 'manufacturer'])
            ->map(fn (Asset $a) => [
                'id' => $a->id,
                'label' => $a->asset_tag ?: $a->serial_number ?: $a->id,
                'model' => $a->model,
                'manufacturer' => $a->manufacturer,
            ]);

        return response()->json(['data' => $rows]);
    }
}
