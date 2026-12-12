<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Http\JsonResponse;

class FieldAssetLookupController extends Controller
{
    use RequiresFieldModule;

    public function byTag(string $tag): JsonResponse
    {
        $this->authorize('field.visits.view');
        $this->requireFieldModule('equipments');

        $key = UniqueKeyNormalizer::normalizeAssetTag($tag);

        $asset = Asset::query()
            ->with(['product:id,name', 'warehouse:id,name'])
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
                'warehouse' => $asset->warehouse?->name,
            ],
        ]);
    }
}
