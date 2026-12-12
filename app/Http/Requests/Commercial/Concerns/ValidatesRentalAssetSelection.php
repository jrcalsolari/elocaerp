<?php

namespace App\Http\Requests\Commercial\Concerns;

use App\Models\Asset;
use App\Models\Product;
use App\Services\Operation\ShipmentAvailabilityService;
use App\Services\Organization\TenantSettingService;
use App\Support\ProductStockRules;
use Illuminate\Validation\Validator;

trait ValidatesRentalAssetSelection
{
    protected function rentalAssetSelectionRules(): array
    {
        $settings = app(TenantSettingService::class)->rentalAssetSelection();

        if (! $settings['enabled']) {
            return [];
        }

        return [
            'enabled' => true,
            'required' => $settings['required'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function validateRentalAssetSelection(Validator $validator, array $data): void
    {
        $rules = $this->rentalAssetSelectionRules();

        if ($rules === []) {
            return;
        }

        $items = $data['items'] ?? [];

        if (! is_array($items)) {
            return;
        }

        $productIds = collect($items)
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($productIds === []) {
            return;
        }

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get(['id', 'control_mode', 'rental_enabled', 'is_service'])
            ->keyBy('id');

        $usedAssetIds = [];

        foreach ($items as $index => $item) {
            $productId = $item['product_id'] ?? null;

            if (! $productId) {
                continue;
            }

            $product = $products->get($productId);

            if ($product === null || ! ProductStockRules::hasRentalFleet($product)) {
                continue;
            }

            $assetIds = collect($item['asset_ids'] ?? [])
                ->when(empty($item['asset_ids']) && ! empty($item['asset_id']), fn ($collection) => $collection->push($item['asset_id']))
                ->filter()
                ->values()
                ->all();

            $slots = max(1, (int) round((float) ($item['quantity'] ?? 1)));

            if ($rules['required']) {
                if (count($assetIds) !== $slots) {
                    $validator->errors()->add(
                        "items.{$index}.asset_ids",
                        'Selecione o bem para cada unidade do produto seriado.',
                    );

                    continue;
                }

                if (in_array('', $assetIds, true)) {
                    $validator->errors()->add(
                        "items.{$index}.asset_ids",
                        'Selecione o bem para cada unidade do produto seriado.',
                    );
                }
            }

            foreach ($assetIds as $assetIndex => $assetId) {
                $assetKey = (string) $assetId;

                if ($assetId === null || $assetId === '') {
                    continue;
                }

                if (isset($usedAssetIds[$assetKey])) {
                    $validator->errors()->add(
                        "items.{$index}.asset_ids.{$assetIndex}",
                        'Cada bem só pode ser selecionado uma vez na locação.',
                    );

                    continue;
                }

                $usedAssetIds[$assetKey] = true;

                $asset = Asset::query()->find($assetId);

                if ($asset === null) {
                    continue;
                }

                try {
                    app(ShipmentAvailabilityService::class)->assertAssetAssignable($asset);
                } catch (\InvalidArgumentException $e) {
                    $validator->errors()->add(
                        "items.{$index}.asset_ids.{$assetIndex}",
                        $e->getMessage(),
                    );
                }
            }
        }
    }
}
