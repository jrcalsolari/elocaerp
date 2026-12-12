<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Requests\Stock\AdjustStockRequest;
use App\Http\Requests\Stock\TransferStockRequest;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Stock\StockLedgerDashboard;
use App\Services\Stock\StockPositionDashboard;
use App\Services\Stock\StockService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\ProductStockRules;
use App\Support\Stock\StockMovementReferencePresenter;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockController extends Controller
{
    use ExportsCatalogList;

    public function index(Request $request, SimpleFieldQlService $tql, StockService $stockService, StockPositionDashboard $dashboard): Response
    {
        abort_unless($request->user()?->can('stock.view'), 403);
        $fields = TqlRelationValues::enrichStockBalanceFields(StockBalanceTqlFields::definitions());
        $query = $stockService->balancesQuery();
        $stockService->applyProductSearch($query, $request->input('search'));

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            StockBalanceTqlFields::labels(),
            [],
        );

        return Inertia::render('Stock/Index', [
            'balances' => ListQuery::paginate(
                $query,
                $request,
                ['product_id', 'warehouse_id', 'quantity', 'reserved_quantity', 'updated_at'],
                'product_id',
                'asc',
                20,
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'products' => ProductStockRules::constrainSaleQuantityStock(Product::query())
                ->orderBy('name')
                ->get(['id', 'name', 'sku']),
            'warehouses' => Warehouse::query()->with('branch')->where('active', true)->orderBy('name')->get(),
            'warehouseSummaries' => $stockService->warehousePositionSummaries(),
            'dashboard' => $dashboard->build(),
            'exportConfig' => CatalogListExportPresenter::config('stock-balances'),
            'positionMovements' => $this->positionMovements($request),
        ]);
    }

    public function adjust(AdjustStockRequest $request, StockService $stockService): RedirectResponse
    {
        abort_unless($request->user()?->can('stock.adjust'), 403);
        $product = Product::query()->findOrFail($request->input('product_id'));
        $warehouse = Warehouse::query()->findOrFail($request->input('warehouse_id'));

        $stockService->adjust(
            $product,
            $warehouse,
            (float) $request->input('quantity'),
            $request->input('notes'),
            $request->user()?->id,
            $request->input('direction'),
        );

        return redirect()->route('stock.index')->with('success', 'Ajuste de estoque registrado.');
    }

    public function transfer(TransferStockRequest $request, StockService $stockService): RedirectResponse
    {
        abort_unless($request->user()?->can('stock.transfer'), 403);
        $product = Product::query()->findOrFail($request->input('product_id'));
        $from = Warehouse::query()->findOrFail($request->input('from_warehouse_id'));
        $to = Warehouse::query()->findOrFail($request->input('to_warehouse_id'));

        try {
            $stockService->transfer(
                $product,
                $from,
                $to,
                (float) $request->input('quantity'),
                $request->input('notes'),
                $request->user()?->id
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'Transferência registrada.');
    }

    public function transfers(Request $request, SimpleFieldQlService $tql, StockService $stockService, StockLedgerDashboard $dashboard): Response
    {
        abort_unless($request->user()?->can('stock.view'), 403);
        $fields = TqlRelationValues::enrichStockMovementFields(StockMovementTqlFields::definitions());
        $fields['type']['values'] = [
            ['id' => StockMovementType::TransferOut->value, 'name' => StockMovementType::TransferOut->label()],
            ['id' => StockMovementType::TransferIn->value, 'name' => StockMovementType::TransferIn->label()],
        ];

        $query = $stockService->transfersQuery()->with([
            'reference' => function ($morphTo) {
                $morphTo->morphWith([
                    CommercialDocument::class => [],
                    Shipment::class => ['originDocument'],
                    ReturnEntry::class => ['originDocument'],
                ]);
            },
        ]);
        $stockService->applyProductSearch($query, $request->input('search'));

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            StockMovementTqlFields::labels(),
            [],
        );

        return Inertia::render('Stock/Transfers/Index', [
            'transfers' => ListQuery::paginate(
                $query,
                $request,
                ['track', 'type', 'product_id', 'asset_id', 'warehouse_id', 'destination_warehouse_id', 'quantity', 'balance_after', 'created_at'],
                'created_at',
                'desc',
                25,
            )->through(fn (StockMovement $movement) => $this->presentMovement($movement)),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('stock-transfers'),
            'products' => ProductStockRules::constrainSaleQuantityStock(Product::query())
                ->orderBy('name')
                ->get(['id', 'name', 'sku']),
            'warehouses' => Warehouse::query()->with('branch')->where('active', true)->orderBy('name')->get(),
            'dashboard' => $dashboard->transfers(),
        ]);
    }

    public function movements(Request $request, SimpleFieldQlService $tql, StockService $stockService, StockLedgerDashboard $dashboard): Response
    {
        abort_unless($request->user()?->can('stock.view'), 403);
        $fields = TqlRelationValues::enrichStockMovementFields(StockMovementTqlFields::definitions());
        $fields['type']['values'] = collect(StockMovementType::cases())
            ->map(fn (StockMovementType $type) => ['id' => $type->value, 'name' => $type->label()])
            ->all();

        $query = $this->movementListingQuery();
        $stockService->applyProductSearch($query, $request->input('search'));

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            StockMovementTqlFields::labels(),
            [],
        );

        return Inertia::render('Stock/Movements/Index', [
            'movements' => ListQuery::paginate(
                $query,
                $request,
                ['track', 'type', 'product_id', 'asset_id', 'warehouse_id', 'destination_warehouse_id', 'quantity', 'balance_after', 'created_at'],
                'created_at',
                'desc',
                25,
            )->through(fn (StockMovement $movement) => $this->presentMovement($movement)),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('stock-movements'),
            'dashboard' => $dashboard->movements(),
        ]);
    }

    /**
     * Movimentações de um saldo (produto + depósito) para a modal da posição.
     * Paginação própria (`movement_*`) para não alterar a página da listagem de saldos.
     *
     * @return array{product_id: string, warehouse_id: string, sort: string, direction: string, movements: LengthAwarePaginator}|null
     */
    private function positionMovements(Request $request): ?array
    {
        $productId = $request->string('movement_product')->toString();
        $warehouseId = $request->string('movement_warehouse')->toString();

        if ($productId === '' || $warehouseId === '') {
            return null;
        }

        $scoped = Request::create($request->getPathInfo(), 'GET', [
            'page' => $request->input('movement_page', 1),
            'per_page' => $request->input('movement_per_page', 20),
            'sort' => $request->input('movement_sort', 'created_at'),
            'direction' => $request->input('movement_direction', 'desc'),
        ]);

        if (! Str::isUuid($productId) || ! Str::isUuid($warehouseId)) {
            return [
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'sort' => 'created_at',
                'direction' => 'desc',
                'movements' => new LengthAwarePaginator([], 0, 20, 1),
            ];
        }

        $sortable = ['track', 'type', 'quantity', 'balance_after', 'created_at'];
        $query = $this->movementListingQuery()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId);

        ListQuery::applySort($query, $scoped, $sortable, 'created_at', 'desc');

        $page = max(1, (int) $scoped->input('page', 1));
        $perPage = ListQuery::resolvePerPage($scoped, 20);

        return [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'sort' => $scoped->input('sort') ?: 'created_at',
            'direction' => $scoped->string('direction')->lower()->toString() === 'asc' ? 'asc' : 'desc',
            'movements' => $query
                ->paginate($perPage, ['*'], 'page', $page)
                ->through(fn (StockMovement $movement) => $this->presentMovement($movement)),
        ];
    }

    private function movementListingQuery(): Builder
    {
        return StockMovement::query()->with([
            'product',
            'asset',
            'warehouse',
            'destinationWarehouse',
            'reference' => function ($morphTo) {
                $morphTo->morphWith([
                    CommercialDocument::class => [],
                    Shipment::class => ['originDocument'],
                    ReturnEntry::class => ['originDocument'],
                ]);
            },
        ]);
    }

    private function presentMovement(StockMovement $movement): StockMovement
    {
        $movement->setAttribute(
            'reference_link',
            StockMovementReferencePresenter::present($movement),
        );

        return $movement;
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'stock-balances');
    }

    public function exportMovements(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'stock-movements');
    }

    public function exportTransfers(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'stock-transfers');
    }
}
