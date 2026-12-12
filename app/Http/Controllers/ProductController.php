<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Catalog\Concerns\InteractsWithCatalogPages;
use App\Http\Controllers\Concerns\BuildsProductAssetPanelProps;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithRelatedRecordTabs;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Product;
use App\Services\Asset\AssetStateMachine;
use App\Services\CustomField\CustomFieldService;
use App\Services\Product\ProductService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\ProductLabels\ProductLabelPrintBootstrap;
use App\Support\ProductStockRules;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    use BuildsProductAssetPanelProps;
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithCatalogPages;
    use InteractsWithRelatedRecordTabs;

    public function __construct()
    {
        $this->authorizeResource(Product::class, 'product');
    }

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        CustomFieldService $customFields,
        StatusService $statuses,
        AssetStateMachine $stateMachine,
    ): Response {
        $fields = TqlRelationValues::enrichProductFields(
            $customFields->injectTqlFields('product', ProductTqlFields::definitions()),
        );

        $query = Product::query()
            ->catalogProducts()
            ->with(['category', 'defaultTaxGroup:id,name', 'ncm:id,code,description']);
        $filterValues = AppliesEntityListFilters::apply(
            $query,
            $request,
            $fields,
            $tql,
            ['name', 'sku'],
        );

        $valueSummary = ListMoneySummary::make(clone $query, [
            'sale_price' => 'Preço',
            'cost_price' => 'Preço de custo',
        ], 'produtos');

        $props = [
            'products' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'sku', 'sale_price', 'cost_price', 'status', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $customFields->mergeTqlLabels('product', ProductTqlFields::labels()),
            'productFormProps' => $this->productFormProps($customFields, $statuses),
            'modalProps' => $this->resolveModalProps($request, $customFields, $statuses, $tql),
            ...ProductLabelPrintBootstrap::props(),
            'valueSummary' => $valueSummary,
            'exportConfig' => CatalogListExportPresenter::config('products'),
        ];

        $props = array_merge($props, $this->resolveAssetPanelPropsForIndex($request, $tql, $stateMachine));

        return Inertia::render('Products/Index', $props);
    }

    public function create(CustomFieldService $customFields, StatusService $statuses): Response
    {
        return Inertia::render('Products/Create', $this->productFormProps($customFields, $statuses));
    }

    public function store(StoreProductRequest $request, ProductService $service): RedirectResponse
    {
        $product = $service->create($request->validated());
        $entityKey = $request->input('_relation_entity', 'product');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $product,
            redirect()->route('products.index', ListQuery::redirectParameters($request))->with('success', 'Produto criado com sucesso.'),
            'Produto criado com sucesso.',
        );
    }

    public function edit(
        Request $request,
        Product $product,
        CustomFieldService $customFields,
        StatusService $statuses,
        SimpleFieldQlService $tql,
        AssetStateMachine $stateMachine,
    ): Response {
        abort_if($product->is_service, 404);

        $this->applyWorkspaceModalFlashToRequest($request);

        $product->load(['category', 'defaultTaxGroup', 'variants', 'suppliers', 'bomItems', 'attachments']);
        $payload = $product->toArray();
        $payload['bom_items'] = $product->bomItems;

        $props = [
            'product' => $payload,
            'attachments' => $product->attachments,
            'initialTab' => $request->input('tab')
                ?? $request->session()->pull('product_initial_tab'),
            ...$this->productFormProps($customFields, $statuses, $product),
        ];

        if (ProductStockRules::hasRentalFleet($product)) {
            $props = array_merge($props, $this->productAssetPanelProps($request, $product, $tql, $stateMachine));
        }

        $props = array_merge(
            $props,
            $this->relatedRecordTabProps($request, $tql, 'product', $product->id),
        );
        $props['relatedModalProps'] = $this->relatedShowModalProps($request);

        return Inertia::render('Products/Edit', $props);
    }

    public function update(UpdateProductRequest $request, Product $product, ProductService $service): RedirectResponse
    {
        abort_if($product->is_service, 404);

        $service->update($product, $request->validated());
        $entityKey = $request->input('_relation_entity', 'product');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $product->fresh(),
            redirect()->route('products.index', ListQuery::redirectParameters($request))->with('success', 'Produto atualizado com sucesso.'),
            'Produto atualizado com sucesso.',
        );
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_if($product->is_service, 404);

        return $this->deleteModel(
            $product,
            'Produto excluído com sucesso.',
            successRedirect: redirect()->route('products.index'),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = Product::query()
            ->catalogProducts()
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection($models, 'Produtos excluídos com sucesso.');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'products');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(
        Request $request,
        CustomFieldService $customFields,
        StatusService $statuses,
        ?SimpleFieldQlService $tql = null,
    ): ?array {
        $modalType = $request->input('_modal');

        if ($modalType !== 'edit') {
            return null;
        }

        $productId = $request->input('_record') ?: null;
        $props = $this->productEditModalProps($productId, $customFields, $statuses);

        if ($props === null) {
            return null;
        }

        $props['initialTab'] = $request->query('tab');

        if ($tql !== null && $productId) {
            $props = array_merge(
                $props,
                $this->relatedRecordTabProps($request, $tql, 'product', (string) $productId),
            );
            $props['relatedModalProps'] = $this->relatedShowModalProps($request);
        }

        return $props;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveAssetPanelPropsForIndex(
        Request $request,
        SimpleFieldQlService $tql,
        AssetStateMachine $stateMachine,
    ): array {
        if ($request->input('_modal') !== 'edit') {
            return [];
        }

        $productId = $request->input('_record');

        if (! $productId) {
            return [];
        }

        $product = Product::query()->catalogProducts()->find($productId);

        if ($product === null || ! ProductStockRules::hasRentalFleet($product)) {
            return [];
        }

        return $this->productAssetPanelProps($request, $product, $tql, $stateMachine);
    }

    /**
     * Aplica flash workspace_modal à request (path limpo no redirect legado).
     */
    protected function applyWorkspaceModalFlashToRequest(Request $request): void
    {
        $flash = $request->session()->get('workspace_modal');

        if (! is_array($flash) || blank($flash['type'] ?? null)) {
            return;
        }

        if ($request->filled('_modal') || $request->filled('_asset_modal')) {
            return;
        }

        $merge = ['_modal' => $flash['type']];

        if (($flash['recordId'] ?? null) !== null) {
            $merge['_record'] = $flash['recordId'];
        }

        foreach ($flash['data'] ?? [] as $key => $value) {
            if (! $request->has($key)) {
                $merge[$key] = $value;
            }
        }

        $request->merge($merge);
    }
}
