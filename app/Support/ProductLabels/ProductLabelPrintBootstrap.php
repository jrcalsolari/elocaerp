<?php

namespace App\Support\ProductLabels;

use App\Enums\EntityType;
use App\Models\ProductLabel;
use App\Models\ProductLabelPrintConfig;
use App\Services\CustomField\CustomFieldService;

class ProductLabelPrintBootstrap
{
    /**
     * @return array<string, mixed>
     */
    public static function props(): array
    {
        $customFields = app(CustomFieldService::class);
        $productDefinitions = $customFields->getDefinitions(EntityType::Product);
        $assetDefinitions = $customFields->getDefinitions(EntityType::Asset);

        return [
            'productLabels' => ProductLabel::query()
                ->active()
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'is_default', 'design']),
            'printConfigs' => ProductLabelPrintConfig::query()
                ->where('active', true)
                ->with('productLabel:id,name,is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'product_label_id', 'source_type', 'placeholder_mappings']),
            'labelFieldCatalog' => [
                'product' => ProductLabelFieldCatalog::build('product', $productDefinitions, $assetDefinitions),
                'asset' => ProductLabelFieldCatalog::build('asset', $productDefinitions, $assetDefinitions),
            ],
        ];
    }
}
