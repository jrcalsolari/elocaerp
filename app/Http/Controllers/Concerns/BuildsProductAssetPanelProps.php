<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\AssetStatus;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Asset\AssetService;
use App\Services\Asset\AssetStateMachine;
use App\Services\CustomField\CustomFieldService;
use App\Services\Form\FormRequiredFieldService;
use App\Services\Stock\StockLedger;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\ProductLabels\ProductLabelPrintBootstrap;
use App\Support\ProductStockRules;
use App\Support\RelatedRecords\RelatedRecordTabRegistry;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\Request;

trait BuildsProductAssetPanelProps
{
    /**
     * @return array<string, mixed>
     */
    protected function productAssetPanelProps(
        Request $request,
        Product $product,
        SimpleFieldQlService $tql,
        AssetStateMachine $stateMachine,
    ): array {
        abort_unless(ProductStockRules::hasRentalFleet($product), 404);

        $fields = TqlRelationValues::enrichAssetFields(
            app(CustomFieldService::class)->injectTqlFields(
                EntityType::Asset,
                AssetTqlFields::definitions(),
            ),
        );
        $fieldLabels = app(CustomFieldService::class)->mergeTqlLabels(
            EntityType::Asset,
            AssetTqlFields::labels(),
        );
        $fields['status']['values'] = collect(AssetStatus::cases())
            ->map(fn (AssetStatus $status) => ['id' => $status->value, 'name' => $status->label()])
            ->all();

        $query = Asset::query()
            ->where('product_id', $product->id)
            ->with(['warehouse', 'branch', 'assetType'])
            ->withCount('stockMovements as ledger_movements_count');

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            $fieldLabels,
            ['serial_number', 'asset_tag'],
        );

        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get();
        $branches = Branch::query()->where('active', true)->orderBy('name')->get();
        $assetTypes = AssetType::query()->where('active', true)->orderBy('sort_order')->get(['id', 'key', 'name', 'field_groups']);
        $assetRequiredFields = app(FormRequiredFieldService::class)->resolvedKeys(
            EntityType::Asset,
            FormRequiredScope::Asset,
        );
        $assetRequiredFieldMeta = app(FormRequiredFieldService::class)->resolvedMeta(
            EntityType::Asset,
            FormRequiredScope::Asset,
        );
        $customFieldDefinitions = app(CustomFieldService::class)
            ->getDefinitions(EntityType::Asset)
            ->values()
            ->all();
        $formLookups = [
            'product' => $product->only(['id', 'name', 'sku', 'control_mode', 'rental_enabled', 'sale_enabled']),
            'warehouses' => $warehouses,
            'branches' => $branches,
            'assetTypes' => $assetTypes,
            'requiredFields' => $assetRequiredFields,
            'requiredFieldMeta' => $assetRequiredFieldMeta,
            'requiredFieldEntity' => 'asset',
            'customFieldDefinitions' => $customFieldDefinitions,
            'assetStatusCatalog' => AssetStatus::catalog(),
        ];

        return array_merge([
            'assets' => ListQuery::paginate(
                $query,
                $request,
                ['serial_number', 'asset_tag', 'status', 'warehouse_id', 'branch_id', 'created_at'],
                'serial_number',
                'asc',
                20,
            ),
            'assetFilters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'assetTqlSchema' => $tqlProps['tqlSchema'],
            'assetFieldLabels' => $tqlProps['fieldLabels'],
            'assetWarehouses' => $warehouses,
            'assetBranches' => $branches,
            'assetTypes' => $assetTypes,
            'assetRequiredFields' => $assetRequiredFields,
            'assetRequiredFieldMeta' => $assetRequiredFieldMeta,
            'assetCustomFieldDefinitions' => $customFieldDefinitions,
            'assetStatusCatalog' => AssetStatus::catalog(),
            ...ProductLabelPrintBootstrap::props(),
            'assetModalProps' => $this->resolveProductAssetModalProps($request, $product, $formLookups, $stateMachine),
            'assetRelatedTabs' => RelatedRecordTabRegistry::frontendTabsForAsset(),
        ], $this->resolveProductAssetRelatedProps($request, $tql));
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProductAssetRelatedProps(Request $request, SimpleFieldQlService $tql): array
    {
        $assetRecordId = $request->input('_asset_record');

        if ($request->input('_asset_modal') !== 'edit' || ! $assetRecordId) {
            return [];
        }

        if (! method_exists($this, 'relatedRecordTabProps')) {
            return [];
        }

        return array_merge(
            $this->relatedRecordTabProps($request, $tql, 'asset', (string) $assetRecordId),
            [
                'assetInitialTab' => $request->query('asset_tab'),
                'relatedModalProps' => method_exists($this, 'relatedShowModalProps')
                    ? $this->relatedShowModalProps($request)
                    : null,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $formLookups
     * @return array<string, mixed>|null
     */
    protected function resolveProductAssetModalProps(
        Request $request,
        Product $product,
        array $formLookups,
        AssetStateMachine $stateMachine,
    ): ?array {
        $modalType = $request->input('_asset_modal') ?? $request->input('_modal');
        $recordId = $request->input('_asset_record') ?? $request->input('_record');

        if ($request->input('_modal') === 'edit' && ! $request->input('_asset_modal')) {
            return null;
        }

        return match ($modalType) {
            'create' => ['record' => null, ...$formLookups],
            'edit' => $this->resolveProductAssetRecordModalProps($recordId, $product, $formLookups),
            'show' => $this->resolveProductAssetShowModalProps($recordId, $product, $stateMachine),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $formLookups
     * @return array<string, mixed>|null
     */
    protected function resolveProductAssetRecordModalProps(
        mixed $recordId,
        Product $product,
        array $formLookups,
    ): ?array {
        $asset = $this->findProductAssetById($recordId, $product);

        if (! $asset) {
            return null;
        }

        return ['record' => $asset, ...$formLookups];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveProductAssetShowModalProps(
        mixed $recordId,
        Product $product,
        AssetStateMachine $stateMachine,
    ): ?array {
        $asset = $this->findProductAssetById($recordId, $product);

        if (! $asset) {
            return null;
        }

        $asset->load(['warehouse', 'branch', 'assetType', 'meters' => fn ($q) => $q->latest('read_at')->limit(10)]);

        $ledger = app(StockLedger::class);

        return [
            'record' => $asset,
            'product' => $product->only(['id', 'name', 'sku', 'control_mode', 'rental_enabled', 'sale_enabled']),
            'transitions' => $stateMachine->availableTransitions($asset),
            'saleReversal' => app(AssetService::class)->mistakenSaleReversal($asset),
            'hasLedgerHistory' => $ledger->hasLedgerHistory($asset),
            'canTransfer' => ($asset->status ?? 'available') === 'available',
            'customFieldDefinitions' => app(CustomFieldService::class)
                ->getDefinitions(EntityType::Asset)
                ->values()
                ->all(),
        ];
    }

    protected function findProductAssetById(mixed $recordId, Product $product): ?Asset
    {
        if (! $recordId) {
            return null;
        }

        return Asset::query()
            ->where('product_id', $product->id)
            ->find($recordId);
    }
}
