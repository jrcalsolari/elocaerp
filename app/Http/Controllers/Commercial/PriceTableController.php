<?php

namespace App\Http\Controllers\Commercial;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Commercial\StorePriceTableRequest;
use App\Models\PriceTable;
use App\Services\Commercial\PriceTableService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\PriceTableTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PriceTableController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function __construct(
        private readonly PriceTableService $priceTableService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = PriceTableTqlFields::definitions();
        $query = PriceTable::query();

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PriceTableTqlFields::labels(),
            ['name', 'currency'],
        );

        return Inertia::render('Commercial/PriceTables/Index', [
            'items' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'purpose', 'currency', 'active', 'is_default', 'valid_from', 'valid_until', 'created_at'],
                'name',
                'asc',
            )->through(fn (PriceTable $priceTable) => [
                ...$priceTable->toArray(),
                'validity_status' => $priceTable->validityStatus(),
            ]),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('price-tables'),
            'createFormProps' => [],
            'modalProps' => $this->resolveListModalProps(
                $request,
                PriceTable::class,
                fn () => ['record' => null],
                fn (PriceTable $priceTable) => [
                    'record' => $priceTable->load(['items.product:id,name,sku,sale_price', 'items.periods']),
                ],
            ),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'commercial.price-tables.create')) {
            return $redirect;
        }

        return Inertia::render('Commercial/PriceTables/Create');
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'price-tables');
    }

    public function store(StorePriceTableRequest $request): RedirectResponse
    {
        $record = $this->priceTableService->create($request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'priceTable',
            $record,
            redirect()->route('commercial.price-tables.index')->with('success', 'Tabela de preço criada.'),
            'Tabela de preço criada.',
        );
    }

    public function update(StorePriceTableRequest $request, PriceTable $priceTable): RedirectResponse
    {
        $record = $this->priceTableService->update($priceTable, $request->validated());

        return $this->backWithRelationSaved($request, 'priceTable', $record, 'Tabela de preço atualizada.');
    }

    public function destroy(PriceTable $priceTable): RedirectResponse
    {
        return $this->deleteModel($priceTable, 'Tabela de preço removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, PriceTable::class, 'Tabelas de preço removidas.');
    }
}
