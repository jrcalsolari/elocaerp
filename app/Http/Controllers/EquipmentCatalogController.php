<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Asset\CatalogStoreAssetRequest;
use App\Http\Requests\Asset\UpdateAssetRequest;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Asset\AssetCatalogSummaryService;
use App\Services\Asset\AssetService;
use App\Services\Asset\AssetStateMachine;
use App\Services\CustomField\CustomFieldService;
use App\Services\Form\FormRequiredFieldService;
use App\Services\Stock\StockLedger;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\ProductStockRules;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EquipmentCatalogController extends Controller
{
    use HandlesModelDeletion;

    public function __construct(
        private readonly AssetCatalogSummaryService $summaryService,
    ) {}

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        AssetStateMachine $stateMachine,
    ): Response {
        $fields = TqlRelationValues::enrichAssetFields(AssetTqlFields::definitions());
        $fields['status']['values'] = collect(AssetStatus::cases())
            ->map(fn (AssetStatus $status) => ['id' => $status->value, 'name' => $status->label()])
            ->all();

        $query = Asset::query()->with([
            'product:id,name,sku,category_id',
            'product.category:id,name',
            'warehouse:id,name',
            'branch:id,name',
        ]);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            AssetTqlFields::labels(),
            ['serial_number', 'asset_tag'],
        );

        $summary = $this->summaryService->summarize(clone $query);
        $summary['trends'] = $this->summaryService->trends(clone $query);
        $charts = $this->summaryService->charts(clone $query);
        $highlights = $this->summaryService->highlights(clone $query, $summary);
        $this->summaryService->applyCardFilter($query, $request->input('summary_card'));

        $items = ListQuery::paginate(
            $query,
            $request,
            ['serial_number', 'asset_tag', 'status', 'created_at'],
            'serial_number',
            'asc',
        );
        $items->setCollection($this->summaryService->presentRows($items->getCollection()));

        return Inertia::render('Equipments/Index', [
            'items' => $items,
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'summary' => $summary,
            'charts' => $charts,
            'highlights' => $highlights,
            'assetStatusCatalog' => AssetStatus::catalog(),
            'modalProps' => $this->modalProps($request, $stateMachine),
        ]);
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = Asset::query()
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection($models, 'Equipamentos removidos.');
    }

    public function store(CatalogStoreAssetRequest $request, AssetService $service): RedirectResponse
    {
        $product = Product::query()->findOrFail($request->validated('product_id'));
        abort_unless(ProductStockRules::eligibleForEquipmentCatalog($product), 404);

        $service->create(array_merge(
            $request->safe()->except('product_id'),
            [
                'product_id' => $product->id,
                'status' => $request->input('status', 'available'),
            ],
        ));

        return back()->with('success', 'Equipamento cadastrado.');
    }

    public function update(UpdateAssetRequest $request, Asset $asset, AssetService $service): RedirectResponse
    {
        abort_unless($asset->product && ProductStockRules::eligibleForEquipmentCatalog($asset->product), 404);

        $service->update($asset, $request->validated());

        return back()->with('success', 'Equipamento atualizado.');
    }

    public function destroy(Asset $asset): RedirectResponse
    {
        return $this->deleteModel($asset, 'Equipamento removido.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function modalProps(Request $request, AssetStateMachine $stateMachine): ?array
    {
        $modal = $request->input('_modal');

        if (! in_array($modal, ['create', 'edit', 'show'], true)) {
            return null;
        }

        $lookups = $this->formLookups();

        if ($modal === 'create') {
            return ['record' => null, ...$lookups];
        }

        $asset = Asset::query()
            ->with(['product:id,name,sku,control_mode,rental_enabled,sale_enabled', 'warehouse', 'branch', 'assetType'])
            ->find($request->input('_record'));

        if (! $asset || ! $asset->product) {
            return null;
        }

        if ($modal === 'edit') {
            $asset->loadCount('stockMovements as ledger_movements_count');

            return [
                'record' => $asset,
                'product' => $asset->product,
                ...$lookups,
            ];
        }

        $asset->load(['meters' => fn ($query) => $query->latest('read_at')->limit(10)]);
        $ledger = app(StockLedger::class);

        return [
            'record' => $asset,
            'product' => $asset->product->only(['id', 'name', 'sku', 'control_mode', 'rental_enabled', 'sale_enabled']),
            'transitions' => $stateMachine->availableTransitions($asset),
            'saleReversal' => app(AssetService::class)->mistakenSaleReversal($asset),
            'hasLedgerHistory' => $ledger->hasLedgerHistory($asset),
            'canTransfer' => ($asset->status ?? 'available') === 'available',
            'warehouses' => $lookups['warehouses'],
            'branches' => $lookups['branches'],
            'customFieldDefinitions' => $lookups['customFieldDefinitions'],
            'assetStatusCatalog' => $lookups['assetStatusCatalog'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formLookups(): array
    {
        return [
            'products' => Product::query()
                ->where('control_mode', ControlMode::Serialized)
                ->where('is_service', false)
                ->orderBy('name')
                ->get(['id', 'name', 'sku']),
            'fieldFleetFormProps' => [
                'canManage' => request()->user()?->can('field.vehicles.update') ?? false,
            ],
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(),
            'assetTypes' => AssetType::query()->where('active', true)->orderBy('sort_order')->get(['id', 'key', 'name', 'field_groups']),
            'requiredFields' => app(FormRequiredFieldService::class)->resolvedKeys(EntityType::Asset, FormRequiredScope::Asset),
            'customFieldDefinitions' => app(CustomFieldService::class)->getDefinitions(EntityType::Asset)->values()->all(),
            'assetStatusCatalog' => AssetStatus::catalog(),
        ];
    }
}
