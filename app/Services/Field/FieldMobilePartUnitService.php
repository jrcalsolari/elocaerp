<?php

namespace App\Services\Field;

use App\Models\Asset;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAsset;
use App\Models\Product;
use App\Support\UniqueKeyNormalizer;
use Illuminate\Support\Str;

class FieldMobilePartUnitService
{
    public function __construct(
        private readonly FieldMobileEquipmentInstallService $install,
    ) {}

    /**
     * Cria unidade serializada (patrimônio) e vincula à visita — paridade FC part unit.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAndInstall(FieldTechnician $technician, FieldVisit $visit, array $data): FieldVisitAsset
    {
        if ($visit->responsible_technician_id !== $technician->id) {
            abort(403);
        }

        $product = Product::query()->findOrFail($data['product_id']);
        $serial = trim((string) ($data['serial_number'] ?? ''));
        if ($serial === '') {
            $serial = 'PU-'.Str::upper(Str::random(8));
        }

        $asset = Asset::query()->create([
            'product_id' => $product->id,
            'serial_number' => $serial,
            'asset_tag' => $data['asset_tag'] ?? $serial,
            'asset_tag_key' => UniqueKeyNormalizer::normalizeAssetTag($data['asset_tag'] ?? $serial),
            'status' => 'active',
            'warranty_months' => isset($data['warranty_months']) ? (int) $data['warranty_months'] : null,
            'warranty_until' => isset($data['warranty_months'])
                ? now()->addMonths((int) $data['warranty_months'])->toDateString()
                : null,
        ]);

        return $this->install->install($technician, $visit, $asset);
    }
}
