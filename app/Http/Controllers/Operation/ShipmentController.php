<?php

namespace App\Http\Controllers\Operation;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\StoreShipmentRequest;
use App\Models\Branch;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Operation\LogisticsDashboard;
use App\Services\Operation\LogisticsServiceOrderGenerator;
use App\Services\Operation\ShipmentService;
use App\Services\Organization\TenantSettingService;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShipmentController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        ShipmentService $service,
        LogisticsDashboard $dashboard,
        TenantSettingService $tenantSettings,
        StatusService $statuses,
    ): Response {
        $fields = TqlRelationValues::enrichShipmentFields(ShipmentTqlFields::definitions());
        $fields['status']['values'] = $statuses->tqlCatalog(EntityType::Shipment);

        $query = Shipment::query()->with([
            'document:id,number,type',
            'document.customer.partner:id,name',
            'warehouse:id,name',
            'branch:id,name',
            'carrier',
            'items.product:id,name,sku',
        ]);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            ShipmentTqlFields::labels(),
        );

        $service->applyListSearch($query, (string) $request->input('search', ''));

        $formLookups = $this->createFormProps($service);

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::Shipment, sumColumn: null);

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Shipment),
            ['status', 'origin_document_id', 'warehouse_id', 'branch_id', 'scheduled_date', 'occurred_at', 'created_at'],
        );

        $serviceOrderLogistics = $tenantSettings->logisticsServiceOrderSettings();

        return Inertia::render('Operation/Shipments/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'exportConfig' => CatalogListExportPresenter::config('operation-shipments'),
            'summary' => $summary,
            'dashboard' => $dashboard->shipments(),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'createFormProps' => $formLookups,
            'serviceOrderLogistics' => $serviceOrderLogistics,
            'modalProps' => $this->resolveListModalProps(
                $request,
                Shipment::class,
                fn () => $formLookups,
                fn (Shipment $shipment) => $this->shipmentModalProps($shipment, $formLookups),
            ),
        ]);
    }

    public function create(Request $request, ShipmentService $service): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.shipments.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/Shipments/Create', $this->createFormProps($service));
    }

    public function searchRentals(Request $request, ShipmentService $service): JsonResponse
    {
        return response()->json(
            $service->searchShippableRentals(
                (string) $request->input('search', ''),
                (int) $request->input('per_page', 10),
            ),
        );
    }

    public function lookupRental(Request $request, ShipmentService $service): JsonResponse
    {
        $rentalId = (string) ($request->input('id') ?? $request->input('commercial_document_id') ?? '');

        if ($rentalId === '') {
            return response()->json(['found' => false]);
        }

        $rental = $service->lookupShippableRental($rentalId);

        if ($rental === null) {
            return response()->json([
                'found' => false,
                'rental' => null,
                'message' => 'Esta locação não tem saldo para envio.',
            ]);
        }

        return response()->json([
            'found' => true,
            'rental' => $rental,
        ]);
    }

    public function generateServiceOrder(
        Shipment $shipment,
        LogisticsServiceOrderGenerator $generator,
    ): RedirectResponse {
        $generator->generateForShipmentManual($shipment);

        return back()->with('success', 'Ordem de serviço gerada.');
    }

    public function store(StoreShipmentRequest $request, ShipmentService $service): RedirectResponse
    {
        try {
            $shipment = $service->create($request->validated());
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['items' => $e->getMessage()]);
        }

        return $this->redirectWithRelationSaved(
            $request,
            'shipment',
            $shipment,
            redirect()->route('operation.shipments.index')->with('success', 'Envio registrado.'),
            'Envio registrado.',
        );
    }

    public function print(
        Shipment $shipment,
        ShipmentService $service,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
    ): View|HttpResponse {
        $layout = $printLayouts->defaultFor(PrintDocumentType::Shipment, request()->query('layout'));

        return PrintLayoutOutput::respond(
            $layout,
            $service->printData($shipment),
            $renderer,
            $pdfRenderer,
        );
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        return $this->deleteModel($shipment, 'Envio removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, Shipment::class, 'Envios removidos.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function shipmentModalProps(Shipment $shipment, array $formLookups): array
    {
        $generator = app(LogisticsServiceOrderGenerator::class);

        return [
            'record' => $shipment->load([
                'document:id,number,type',
                'document.customer.partner:id,name',
                'warehouse:id,name',
                'branch:id,name',
                'carrier',
                'items.product:id,name,sku',
            ]),
            'serviceOrders' => $generator->listGeneratedOrders($shipment),
            'canGenerateServiceOrder' => $generator->hasPendingManualGeneration($shipment, 'shipment'),
            ...$formLookups,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(ShipmentService $service): array
    {
        $products = Product::query()
            ->where('is_service', false)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'control_mode', 'tracks_stock', 'rental_enabled']);

        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name']);

        $stockByProductWarehouse = StockBalance::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->get(['product_id', 'warehouse_id', 'quantity'])
            ->mapWithKeys(fn (StockBalance $balance) => [
                "{$balance->product_id}:{$balance->warehouse_id}" => (float) $balance->quantity,
            ])
            ->all();

        return array_merge([
            'documents' => $service->shippableRentalDocuments(),
            'initialDocumentId' => request('document_id'),
            'products' => $products,
            'warehouses' => $warehouses,
            'stockByProductWarehouse' => $stockByProductWarehouse,
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
        ], $this->formRequiredFieldProps(EntityType::Shipment, FormRequiredScope::Shipment));
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-shipments');
    }
}
