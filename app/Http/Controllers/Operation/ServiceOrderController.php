<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FiscalDocumentType;
use App\Enums\FormRequiredScope;
use App\Enums\ServiceOrderMaintenanceType;
use App\Enums\ServiceOrderPriority;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Commercial\BulkCancelCommercialDocumentsRequest;
use App\Http\Requests\Commercial\CancelCommercialDocumentRequest;
use App\Http\Requests\Operation\StoreServiceOrderRequest;
use App\Http\Requests\Operation\TransitionServiceOrderRequest;
use App\Http\Requests\Operation\UpdateServiceOrderRequest;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FieldActivityType;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\SlaPolicy;
use App\Models\StatusDefinition;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Fiscal\FiscalSettingService;
use App\Services\Operation\ServiceOrderDashboard;
use App\Services\Operation\ServiceOrderService;
use App\Services\Operation\ServiceOrderStatusService;
use App\Services\Status\StatusDefinitionService;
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
use App\Support\Tql\ServiceOrderTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceOrderController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function __construct(
        private readonly ServiceOrderStatusService $statusService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StatusDefinitionService $statusDefinitions,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, ServiceOrderDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(ServiceOrderTqlFields::definitions());
        $fields['status']['values'] = collect($this->statusDefinitions->optionsFor(EntityType::ServiceOrder))
            ->map(fn (array $status) => ['id' => $status['value'], 'name' => $status['label']])
            ->values()
            ->all();
        $fields['priority']['values'] = ServiceOrderPriority::catalog();

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->with([
                'parties.partner:id,name',
                'branch:id,name',
                'salesChannel:id,name',
                'costCenter:id,name',
                'asset:id,asset_tag,serial_number',
            ]);

        $formLookups = $this->createFormProps();

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            ServiceOrderTqlFields::labels(),
        );

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::ServiceOrder);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'total' => 'Valor',
        ], 'ordens');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::ServiceOrder),
            ['number', 'status', 'priority', 'entry_at', 'due_at', 'total', 'created_at'],
            moneyColumns: ['total' => 'Valor'],
        );

        return Inertia::render('Operation/ServiceOrders/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'createFormProps' => $formLookups,
            'modalProps' => $this->resolveListModalProps(
                $request,
                CommercialDocument::class,
                fn () => $formLookups,
                fn (CommercialDocument $order) => $this->showModalProps($order),
                fn (CommercialDocument $order) => $this->showModalProps($order),
            ),
            'summary' => $summary,
            'dashboard' => $dashboard->overview(),
            'exportConfig' => CatalogListExportPresenter::config('operation-service-orders'),
            'valueSummary' => $valueSummary,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.service-orders.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/ServiceOrders/Create', $this->createFormProps());
    }

    public function store(StoreServiceOrderRequest $request, ServiceOrderService $service): RedirectResponse
    {
        $order = $service->create($request->validated());

        return $this->redirectWithRelationSaved(
            $request,
            'serviceOrder',
            $order,
            redirect()->route('operation.service-orders.index')->with('success', "O.S. {$order->number} aberta."),
            "O.S. {$order->number} aberta.",
        );
    }

    public function update(
        CommercialDocument $commercialDocument,
        UpdateServiceOrderRequest $request,
        ServiceOrderService $service,
    ): RedirectResponse {
        abort_unless($commercialDocument->type === CommercialDocumentType::ServiceOrder, 404);

        $order = $service->update($commercialDocument, $request->validated());

        return back()->with('success', "O.S. {$order->number} atualizada.");
    }

    public function transition(
        CommercialDocument $commercialDocument,
        TransitionServiceOrderRequest $request,
    ): RedirectResponse {
        abort_unless($commercialDocument->type === CommercialDocumentType::ServiceOrder, 404);

        try {
            $order = $this->statusService->transition($commercialDocument, $request->validated('status'), $request->validated('reason'));
        } catch (InvalidArgumentException $exception) {
            // QA2-COM-060: transição proibida (POST direto, aba com estado velho) volta 422 com a mensagem, não 500.
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }
        $label = StatusDefinition::query()
            ->where('entity_type', EntityType::ServiceOrder)
            ->where('key', $order->status instanceof \BackedEnum ? $order->status->value : $order->status)
            ->value('label') ?? $order->status;

        return back()->with('success', "O.S. {$order->number} atualizada para {$label}.");
    }

    public function emitNfse(
        CommercialDocument $commercialDocument,
        FiscalDocumentService $fiscalDocuments,
        FiscalSettingService $fiscalSettings,
    ): RedirectResponse {
        $this->authorize('fiscal.documents.emit');

        abort_unless($commercialDocument->type === CommercialDocumentType::ServiceOrder, 404);

        if ($fiscalSettings->autoEmitServiceOrderNfseMode() === '0') {
            return back()->with('error', 'Emissão de NFS-e desabilitada nas configurações fiscais.');
        }

        $document = $fiscalDocuments->emitFromOrigin($commercialDocument, FiscalDocumentType::Nfse);

        return back()->with('success', "NFS-e {$document->status} — transmissão iniciada.");
    }

    public function cancel(CommercialDocument $commercialDocument, CancelCommercialDocumentRequest $request): RedirectResponse
    {
        abort_unless($commercialDocument->type === CommercialDocumentType::ServiceOrder, 404);

        try {
            $order = $this->statusService->transition($commercialDocument, 'cancelled', $request->validated('reason'));

            return back()->with('success', "O.S. {$order->number} cancelada.");
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['cancel' => $exception->getMessage()]);
        }
    }

    /**
     * QA2-COM-055 (RN-AUD-05): o lote de O.S. pede o motivo (BulkCancelCommercialDocumentsRequest) e o grava em cada O.S.
     */
    public function bulkCancel(BulkCancelCommercialDocumentsRequest $request): RedirectResponse
    {
        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        foreach ($orders as $order) {
            $status = $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status;

            if (in_array($status, ['cancelled', 'completed'], true)) {
                continue;
            }

            try {
                $this->statusService->transition($order, 'cancelled', $request->validated('reason'));
            } catch (InvalidArgumentException) {
                // Ignora transições inválidas no lote; demais registros seguem.
            }
        }

        return back()->with('success', 'Ordens de serviço canceladas.');
    }

    public function destroy(CommercialDocument $commercialDocument): RedirectResponse
    {
        abort_unless($commercialDocument->type === CommercialDocumentType::ServiceOrder, 404);

        return $this->deleteModel($commercialDocument, 'Ordem de serviço removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('id', $request->validated('ids'))
            ->get();

        return $this->bulkDeleteCollection($models, 'Ordens de serviço removidas.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function showModalProps(CommercialDocument $order): array
    {
        $record = $order->load([
            'items.product',
            'parties.partner',
            'branch:id,name',
            'warehouse:id,name',
            'salesChannel:id,name',
            'costCenter:id,name',
            'asset:id,asset_tag,serial_number,product_id',
            'asset.product:id,name',
            'parent:id,number,type',
            'financialTitles',
            'fiscalDocuments.partner:id,name',
            'attachments',
            'fieldVisits.responsibleTechnician.partner:id,name',
            'fieldVisits.activityType:id,name',
            'slaPolicy:id,name',
        ]);

        $linkedRental = null;
        $rentalId = $record->metadata['rental_id'] ?? null;

        if ($rentalId) {
            $linkedRental = CommercialDocument::query()
                ->where('type', CommercialDocumentType::Rental)
                ->find($rentalId, ['id', 'number', 'status']);
        }

        $record->setAttribute('linked_rental', $linkedRental);

        return [
            'record' => $record,
            'transitions' => $this->statusService->availableTransitions($record),
            'hasFinancialPosting' => $this->postingService->alreadyPosted($record),
            // QA2-COM-056: pendências fiscais da filial da O.S., não da filial principal.
            'fiscalReadiness' => app(FiscalEmissionReadinessService::class)->summaryForDocumentBranch($record->branch_id),
            'canCancel' => ! in_array(
                $record->status instanceof \BackedEnum ? $record->status->value : $record->status,
                ['cancelled', 'completed'],
                true,
            ),
            ...$this->createFormProps(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $mainBranch = $branches->firstWhere('is_main', true) ?? $branches->first();

        return array_merge([
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_service', false)->orderBy('name')->get(['id', 'name', 'sku', 'sale_price', 'is_service', 'control_mode', 'tracks_stock', 'stock_min']),
            'serviceProducts' => Product::query()->where('is_service', true)->orderBy('name')->get(['id', 'name', 'sale_price', 'is_service']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'salesChannels' => SalesChannel::activeCatalog(),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
            'representatives' => Partner::query()->where('is_representative', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name', 'document', 'email', 'phone', 'type']),
            'technicians' => Partner::query()->where('is_employee', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name', 'document', 'email', 'phone', 'type']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => $branches,
            'warehouses' => Warehouse::query()
                ->where('active', true)
                ->when($mainBranch, fn ($query) => $query->where('branch_id', $mainBranch->id))
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'branch_id']),
            'assets' => Asset::query()->with('product:id,name')->orderBy('asset_tag')->get([
                'id', 'asset_tag', 'serial_number', 'product_id', 'manufacturer', 'model',
            ]),
            'statusOptions' => $this->statusDefinitions->optionsFor(EntityType::ServiceOrder),
            'priorityOptions' => ServiceOrderPriority::catalog(),
            'maintenanceTypeOptions' => ServiceOrderMaintenanceType::catalog(),
            'fieldActivityTypes' => FieldActivityType::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']),
            'slaPolicyOptions' => SlaPolicy::query()->orderBy('name')->get(['id', 'name']),
        ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::ServiceOrder));
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-service-orders');
    }
}
