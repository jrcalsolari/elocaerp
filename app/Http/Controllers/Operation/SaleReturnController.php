<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\StoreSaleReturnRequest;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialListDashboard;
use App\Services\Operation\SaleReturnService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\SaleReturnTqlFields;
use App\Support\Tql\SaleTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleReturnController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql, CommercialListDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(SaleReturnTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Sale);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->with([
                'parties.partner:id,name',
                'parent:id,number,type',
            ]);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            SaleReturnTqlFields::labels(),
        );

        $formLookups = $this->createFormProps($request);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'total' => 'Valor',
        ], 'devoluções');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Sale),
            ['number', 'status', 'parent_id', 'issue_date', 'total', 'created_at'],
            moneyColumns: ['total' => 'Valor'],
            transformItem: function (CommercialDocument $document) {
                $exchangeSaleId = $document->metadata['exchange_sale_id'] ?? null;

                if ($exchangeSaleId) {
                    $number = CommercialDocument::query()->whereKey($exchangeSaleId)->value('number');
                    if ($number) {
                        $metadata = $document->metadata ?? [];
                        $metadata['exchange_sale_number'] = $number;
                        $document->metadata = $metadata;
                    }
                }

                return $document;
            },
        );

        return Inertia::render('Operation/Returns/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('operation-returns'),
            'createFormProps' => $formLookups,
            'modalProps' => $this->resolveListModalProps(
                $request,
                CommercialDocument::class,
                fn () => $formLookups,
                fn (CommercialDocument $return) => $this->showModalProps($return),
            ),
            'valueSummary' => $valueSummary,
            'dashboard' => $dashboard->returns(),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.returns.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/Returns/Create', $this->createFormProps($request));
    }

    public function store(StoreSaleReturnRequest $request, SaleReturnService $service): RedirectResponse
    {
        try {
            $return = $service->create($request->validated());
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'items' => $exception->getMessage(),
            ]);
        }

        return $this->redirectWithRelationSaved(
            $request,
            'saleReturn',
            $return,
            redirect()->route('operation.returns.index')->with('success', 'Devolução registrada.'),
            'Devolução registrada.',
        );
    }

    public function lookupSale(Request $request, SaleReturnService $service): JsonResponse
    {
        $sale = $request->filled('id')
            ? $service->findSaleById((string) $request->query('id'))
            : $service->findSale(trim((string) $request->query('q', '')));

        if ($sale === null) {
            return response()->json(['found' => false], 404);
        }

        return response()->json([
            'found' => true,
            'sale' => $service->serializeSaleForLookup($sale),
        ]);
    }

    public function searchSales(Request $request, SimpleFieldQlService $tql): JsonResponse
    {
        $query = $this->saleSearchQuery($request, $tql);

        $paginator = ListQuery::paginate(
            $query,
            $request,
            ['number', 'status', 'branch_id', 'issue_date', 'total', 'created_at'],
            'created_at',
            'desc',
            10,
        );

        $paginator->through(function (CommercialDocument $sale) {
            $customer = $sale->parties->first(
                fn ($party) => in_array($party->role, ['customer', 'client'], true),
            )?->partner;

            return [
                'id' => $sale->id,
                'number' => $sale->number,
                'total' => (float) $sale->total,
                'issue_date' => $sale->issue_date?->toDateString(),
                'status' => $sale->status instanceof \BackedEnum ? $sale->status->value : (string) $sale->status,
                'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
                'branch' => $sale->branch ? ['id' => $sale->branch->id, 'name' => $sale->branch->name] : null,
                'sales_channel' => $sale->salesChannel ? ['id' => $sale->salesChannel->id, 'name' => $sale->salesChannel->name] : null,
            ];
        });

        return response()->json($paginator);
    }

    public function destroy(CommercialDocument $commercialDocument, SaleReturnService $service): RedirectResponse
    {
        abort_unless($commercialDocument->type === CommercialDocumentType::SaleReturn, 404);

        return $this->deleteModel(
            $commercialDocument,
            'Devolução removida.',
            fn (CommercialDocument $return) => $service->revertBeforeDelete($return),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request, SaleReturnService $service): RedirectResponse
    {
        $models = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection(
            $models,
            'Devoluções removidas.',
            fn (CommercialDocument $return) => $service->revertBeforeDelete($return),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(Request $request): array
    {
        $saleSearchTql = $this->saleSearchTqlProps($request);

        $props = [
            'products' => Product::query()
                ->where('is_service', false)
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'sale_price', 'control_mode']),
            'warehouses' => Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'branch_id']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->limit(50)->get(['id', 'name']),
            'prefillSaleId' => $request->input('source_sale_id'),
            'pdvSession' => app(SaleReturnService::class)->presentOpenPdvSession($request->input('pdv_session_id')),
            'saleSearchTqlSchema' => $saleSearchTql['tqlSchema'],
            'saleSearchFieldLabels' => $saleSearchTql['fieldLabels'],
            'saleSearchFilters' => $saleSearchTql['filters'],
        ];

        if ($props['prefillSaleId']) {
            $sale = CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->with(['items.product:id,name,sku,sale_price', 'parties.partner:id,name'])
                ->find($props['prefillSaleId']);

            if ($sale) {
                $props['prefillSale'] = [
                    'id' => $sale->id,
                    'number' => $sale->number,
                    'total' => (float) $sale->total,
                    'warehouse_id' => $sale->warehouse_id,
                    'customer' => $sale->parties->first(
                        fn ($party) => in_array($party->role, ['customer', 'client'], true),
                    )?->partner?->only(['id', 'name']),
                ];
            }
        }

        return array_merge($props, $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::SaleReturn));
    }

    /**
     * @return array<string, mixed>
     */
    protected function showModalProps(CommercialDocument $return): array
    {
        $metadata = $return->metadata ?? [];
        $exchangeSale = null;

        if (! empty($metadata['exchange_sale_id'])) {
            $exchangeSale = CommercialDocument::query()
                ->whereKey($metadata['exchange_sale_id'])
                ->first(['id', 'number', 'total', 'type']);
        }

        return [
            'record' => $return->load([
                'items.product:id,name,sku',
                'parties.partner:id,name',
                'parent:id,number,total,type',
                'warehouse:id,name',
                'financialTitles' => fn ($query) => $query
                    ->orderBy('installment')
                    ->get(['id', 'description', 'status', 'amount', 'due_date', 'type', 'installment']),
            ]),
            'exchangeSale' => $exchangeSale?->load([
                'items.product:id,name,sku',
            ]),
            // QA2-COM-062: a venda faturada com NF-e autorizada pede a NF-e de devolução (aviso no painel).
            'saleNfe' => $return->parent ? app(SaleReturnService::class)->authorizedSaleNfe($return->parent) : null,
            ...$this->createFormProps(request()),
        ];
    }

    /**
     * @return array{tqlSchema: array, fieldLabels: array<string, string>, filters: array<string, mixed>}
     */
    protected function saleSearchTqlProps(Request $request): array
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(SaleReturnTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Sale);

        return [
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => SaleReturnTqlFields::labels(),
            'filters' => ListQuery::filters($request, [
                'search' => $request->string('search')->toString(),
                'tql' => $request->string('tql')->toString(),
            ]),
        ];
    }

    protected function saleSearchQuery(Request $request, SimpleFieldQlService $tql): Builder
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(SaleTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Sale);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->with(['parties.partner:id,name', 'branch:id,name', 'salesChannel:id,name']);

        // QA2-COM-061: só vendas aprovadas/finalizadas com saída de estoque podem ser devolvidas.
        app(SaleReturnService::class)->constrainReturnableSales($query);

        CommercialDocumentListSearch::apply($query, $request);

        TqlListProps::build($query, $request, $tql, $fields, SaleTqlFields::labels());

        return $query;
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-returns');
    }
}
