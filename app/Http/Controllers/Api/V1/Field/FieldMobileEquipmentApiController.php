<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\FieldVisit;
use App\Models\FieldVisitAsset;
use App\Services\Field\FieldMobileEquipmentInstallService;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldTechnicianResolver;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldMobileEquipmentApiController extends Controller
{
    public function lookup(Request $request, FieldModuleRegistry $modules): JsonResponse
    {
        $this->authorize('field.visits.view');

        if (! $modules->isEnabled('equipments')) {
            return response()->json(['message' => 'Módulo equipamentos desabilitado.'], 422);
        }

        $tag = trim((string) $request->query('tag', ''));
        if ($tag === '') {
            return response()->json(['message' => 'Informe tag ou serial.'], 422);
        }

        $key = UniqueKeyNormalizer::normalizeAssetTag($tag);
        $asset = Asset::query()
            ->with('product:id,name')
            ->where(function ($query) use ($key, $tag) {
                $query->where('asset_tag_key', $key)->orWhere('serial_number', $tag);
            })
            ->first();

        if ($asset === null) {
            return response()->json(['message' => 'Equipamento não encontrado.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $asset->id,
                'asset_tag' => $asset->asset_tag,
                'serial_number' => $asset->serial_number,
                'product_name' => $asset->product?->name,
            ],
        ]);
    }

    public function install(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldMobileEquipmentInstallService $install,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'asset_id' => ['required', 'uuid', Rule::exists('assets', 'id')],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $asset = Asset::query()->findOrFail($data['asset_id']);
        $link = $install->install($technician, $visit, $asset);

        return response()->json(['data' => $link], 201);
    }

    public function indexForVisit(FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $technician = $technicians->forUser(request()->user());
        if ($technician === null || $fieldVisit->responsible_technician_id !== $technician->id) {
            abort(403);
        }

        $rows = FieldVisitAsset::query()
            ->with('asset.product:id,name')
            ->where('field_visit_id', $fieldVisit->id)
            ->get()
            ->map(fn (FieldVisitAsset $row) => [
                'id' => $row->id,
                'asset_id' => $row->asset_id,
                'asset_tag' => $row->asset?->asset_tag,
                'product_name' => $row->asset?->product?->name,
                'warranty_until' => $row->asset?->warranty_until?->toDateString(),
                'installed_at' => $row->installed_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }
}
