<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Catalog\Concerns\InteractsWithCatalogPages;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Models\Product;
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
use App\Support\Tql\ServiceTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithCatalogPages;

    public function index(Request $request, SimpleFieldQlService $tql, CustomFieldService $customFields, StatusService $statuses): Response
    {
        $fields = TqlRelationValues::enrichServiceFields(
            $customFields->injectTqlFields('product', ServiceTqlFields::definitions()),
        );

        $query = Product::query()
            ->catalogServices()
            ->with(['category', 'serviceActivity:id,description']);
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
        ], 'serviços');

        return Inertia::render('Services/Index', [
            'services' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'sku', 'sale_price', 'cost_price', 'status', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $customFields->mergeTqlLabels('product', ServiceTqlFields::labels()),
            'serviceFormProps' => $this->serviceFormProps($customFields, $statuses),
            'modalProps' => $this->resolveModalProps($request, $customFields, $statuses),
            'valueSummary' => $valueSummary,
            'exportConfig' => CatalogListExportPresenter::config('services'),
        ]);
    }

    public function create(CustomFieldService $customFields, StatusService $statuses): Response
    {
        return Inertia::render('Services/Create', $this->serviceFormProps($customFields, $statuses));
    }

    public function store(StoreServiceRequest $request, ProductService $service): RedirectResponse
    {
        $serviceProduct = $service->create($request->validated());
        $entityKey = $request->input('_relation_entity', 'serviceProduct');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $serviceProduct,
            redirect()->route('services.index', ListQuery::redirectParameters($request))->with('success', 'Serviço criado com sucesso.'),
            'Serviço criado com sucesso.',
        );
    }

    public function edit(Product $product, CustomFieldService $customFields, StatusService $statuses): Response
    {
        abort_unless($product->is_service, 404);

        $product->load(['category', 'serviceActivity']);

        return Inertia::render('Services/Edit', [
            'service' => $product->toArray(),
            ...$this->serviceFormProps($customFields, $statuses),
        ]);
    }

    public function update(UpdateServiceRequest $request, Product $product, ProductService $productService): RedirectResponse
    {
        abort_unless($product->is_service, 404);

        $productService->update($product, $request->validated());
        $entityKey = $request->input('_relation_entity', 'serviceProduct');

        return $this->redirectWithRelationSaved(
            $request,
            $entityKey,
            $product->fresh(),
            redirect()->route('services.index', ListQuery::redirectParameters($request))->with('success', 'Serviço atualizado com sucesso.'),
            'Serviço atualizado com sucesso.',
        );
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_unless($product->is_service, 404);

        return $this->deleteModel(
            $product,
            'Serviço excluído com sucesso.',
            successRedirect: redirect()->route('services.index'),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = Product::query()
            ->catalogServices()
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection($models, 'Serviços excluídos com sucesso.');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'services');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(
        Request $request,
        CustomFieldService $customFields,
        StatusService $statuses,
    ): ?array {
        return match ($request->input('_modal')) {
            'edit' => $this->serviceEditModalProps($request->input('_record') ?: null, $customFields, $statuses),
            default => null,
        };
    }
}
