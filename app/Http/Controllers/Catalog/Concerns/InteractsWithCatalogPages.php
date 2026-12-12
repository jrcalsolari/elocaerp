<?php

namespace App\Http\Controllers\Catalog\Concerns;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\ServiceActivity;
use App\Models\TaxGroup;
use App\Services\CustomField\CustomFieldService;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Services\Form\FormRequiredFieldService;
use App\Services\Status\StatusService;
use App\Support\RelatedRecords\RelatedRecordTabRegistry;

trait InteractsWithCatalogPages
{
    /**
     * @return array<string, mixed>
     */
    protected function productFormProps(CustomFieldService $customFields, StatusService $statuses, ?Product $product = null): array
    {
        $formRequired = app(FormRequiredFieldService::class);

        return [
            'categories' => ProductCategory::query()->where('active', true)->orderBy('name')->get(),
            'productUnits' => ProductUnit::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'taxGroups' => TaxGroup::query()->where('active', true)->orderBy('name')->get(),
            'statusDefinitions' => $statuses->getDefinitions(EntityType::Product),
            'customFieldDefinitions' => $customFields->getDefinitions(EntityType::Product),
            'requiredFields' => $formRequired->resolvedKeys(
                EntityType::Product,
                FormRequiredScope::Product,
            ),
            'requiredFieldMeta' => $formRequired->resolvedMeta(
                EntityType::Product,
                FormRequiredScope::Product,
            ),
            'requiredFieldEntity' => 'product',
            'supplierPartners' => Partner::query()->where('is_supplier', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name']),
            'componentProducts' => Product::query()
                ->catalogProducts()
                ->when($product, fn ($q) => $q->where('id', '!=', $product->id))
                ->orderBy('name')
                ->get(['id', 'name', 'sku']),
            'merchandiseOrigins' => app(TaxSituationCodeCache::class)->optionsFor('origin'),
            'relatedTabs' => RelatedRecordTabRegistry::frontendTabsForProduct(),
            'fieldCatalogFormProps' => [
                'canManage' => request()->user()?->can('field.catalog.update') ?? false,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serviceFormProps(CustomFieldService $customFields, StatusService $statuses): array
    {
        return [
            'categories' => ProductCategory::query()->where('active', true)->orderBy('name')->get(),
            'productUnits' => ProductUnit::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'serviceActivities' => ServiceActivity::query()->where('active', true)->orderBy('description')->get(),
            'statusDefinitions' => $statuses->getDefinitions(EntityType::Product),
            'customFieldDefinitions' => $customFields->getDefinitions(EntityType::Product),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function productEditModalProps(
        ?string $productId,
        CustomFieldService $customFields,
        StatusService $statuses,
    ): array {
        abort_unless($productId, 404);

        $product = Product::query()->catalogProducts()->findOrFail($productId);
        $product->load(['category', 'defaultTaxGroup', 'ncm', 'variants', 'suppliers', 'bomItems', 'attachments']);
        $payload = $product->toArray();
        $payload['bom_items'] = $product->bomItems;

        return [
            'product' => $payload,
            'attachments' => $product->attachments,
            ...$this->productFormProps($customFields, $statuses, $product),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serviceEditModalProps(
        ?string $serviceId,
        CustomFieldService $customFields,
        StatusService $statuses,
    ): array {
        abort_unless($serviceId, 404);

        $service = Product::query()->catalogServices()->findOrFail($serviceId);
        $service->load(['category', 'serviceActivity']);

        return [
            'service' => $service->toArray(),
            ...$this->serviceFormProps($customFields, $statuses),
        ];
    }
}
