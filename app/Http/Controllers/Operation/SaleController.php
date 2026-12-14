<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FiscalDocumentType;
use App\Enums\FormRequiredScope;
use App\Enums\PriceTablePurpose;
use App\Exceptions\CancellationBlockedException;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commercial\TransitionCommercialDocumentRequest;
use App\Http\Requests\Operation\StoreSaleRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentStatusService;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Commercial\CommercialListDashboard;
use App\Services\Commercial\PriceTableService;
use App\Services\Commercial\PricingService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Operation\SaleBillingService;
use App\Services\Operation\SaleNfeDanfeDeliveryService;
use App\Services\Operation\SaleReopeningService;
use App\Services\Operation\SaleService;
use App\Services\Status\StatusService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockPositionService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Commercial\CommercialDocumentDuplicatePayload;
use App\Support\Commercial\CommercialDocumentListPresenter;
use App\Support\Commercial\DocumentFormStockContext;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialCreateDefaults;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Partner\DocumentPartnerOptions;
use App\Support\Tql\SaleTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleController extends Controller
{
    use ExportsCatalogList, InteractsWithFormRequiredFields;

    public function __construct(
        private readonly CommercialDocumentStatusService $statusService,
        private readonly FinancialDocumentPostingService $postingService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, CommercialListDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(SaleTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Sale);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->with(['parties.partner', 'branch:id,name', 'warehouse:id,name', 'salesChannel:id,name']);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            SaleTqlFields::labels(),
        );

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::Sale);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'total' => 'Total',
        ], 'vendas');

        $query->withExists([
            'fiscalDocuments as nfe_authorized' => fn ($fiscal) => $fiscal
                ->where('type', FiscalDocumentType::Nfe)
                ->where('status', 'authorized'),
            'fiscalDocuments as nfe_rejected' => fn ($fiscal) => $fiscal
                ->where('type', FiscalDocumentType::Nfe)
                ->where('status', 'rejected'),
            'fiscalDocuments as nfe_cancelled' => fn ($fiscal) => $fiscal
                ->where('type', FiscalDocumentType::Nfe)
                ->where('status', 'cancelled'),
        ]);

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Sale),
            ['number', 'status', 'branch_id', 'issue_date', 'total', 'created_at'],
            moneyColumns: ['total' => 'Total'],
            transformItem: function (CommercialDocument $document) {
                $row = CommercialDocumentListPresenter::forList($document);

                return array_merge($row, app(SaleBillingService::class)->listRowMeta($document));
            },
        );

        return Inertia::render('Operation/Sales/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'createFormProps' => $this->createFormProps($request),
            'modalProps' => $this->resolveModalProps($request),
            'summary' => $summary,
            'dashboard' => $dashboard->sales(),
            'exportConfig' => CatalogListExportPresenter::config('operation-sales'),
            'valueSummary' => $valueSummary,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.sales.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/Sales/Create', $this->createFormProps($request));
    }

    public function store(StoreSaleRequest $request, SaleService $service): RedirectResponse
    {
        try {
            $sale = $service->create($request->validated());
        } catch (InvalidArgumentException $exception) {
            return $this->redirectSaleFailure($exception);
        }

        $message = "Venda {$sale->number} registrada.";
        if (app(SaleStockReservationService::class)->hasShortage($sale->fresh('items'))) {
            // QA2-FIN-003: o financeiro sai na aprovação; só a NF-e e a baixa do estoque esperam a cobertura da falta.
            $message .= ' Há itens com falta de estoque: a NF-e e a baixa do estoque ficam pendentes até a cobertura (o financeiro é lançado na aprovação).';
        }

        return redirect()->route('operation.sales.index')->with('success', $message);
    }

    public function update(
        StoreSaleRequest $request,
        CommercialDocument $commercialDocument,
        SaleService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::Sale) {
            abort(404);
        }

        try {
            $sale = $service->update($commercialDocument, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return $this->redirectSaleFailure($exception);
        }

        return redirect()->route('operation.sales.index')->with('success', "Venda {$sale->number} atualizada.");
    }

    private function redirectSaleFailure(InvalidArgumentException $exception): RedirectResponse
    {
        $message = $exception->getMessage();

        return back()
            ->with('error', $message)
            ->withErrors(['items' => $message]);
    }

    public function transition(
        CommercialDocument $commercialDocument,
        TransitionCommercialDocumentRequest $request,
        SaleBillingService $billing,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::Sale) {
            abort(404);
        }

        $toStatus = $request->validated('status');

        if ($toStatus === CommercialDocumentStatus::Completed->value && $billing->presentation($commercialDocument)['can_bill']) {
            return back()->with('error', 'Fature a venda para finalizá-la. A NF-e autorizada conclui o pedido.');
        }

        try {
            $doc = $this->statusService->transition($commercialDocument, $toStatus, $request->validated('reason'));
        } catch (InvalidArgumentException $exception) {
            // QA2-COM-045: transição proibida (POST direto, aba com estado velho) volta 422 com a mensagem, não 500.
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }
        $status = $doc->status instanceof CommercialDocumentStatus ? $doc->status->value : (string) $doc->status;
        $label = $this->statusService->labelFor($doc, $status);

        return back()->with('success', "Venda {$doc->number} atualizada para {$label}.");
    }

    public function reopen(CommercialDocument $commercialDocument, SaleReopeningService $reopening): RedirectResponse
    {
        if ($commercialDocument->type !== CommercialDocumentType::Sale) {
            abort(404);
        }

        try {
            $sale = $reopening->reopenForEditing($commercialDocument);
        } catch (CancellationBlockedException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Venda {$sale->number} reaberta em rascunho para edição.");
    }

    public function bill(CommercialDocument $commercialDocument, SaleBillingService $billing): RedirectResponse
    {
        $this->authorize('fiscal.documents.emit');

        if ($commercialDocument->type !== CommercialDocumentType::Sale) {
            abort(404);
        }

        try {
            $result = $billing->bill($commercialDocument);
        } catch (InvalidArgumentException $exception) {
            return $this->redirectSaleFailure($exception);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->unique()->implode(' ');

            return back()->with('error', $message !== '' ? $message : 'Não foi possível faturar a venda.');
        }

        $redirect = back()->with('success', $result['message']);

        if (filled($result['bill_feedback'] ?? null)) {
            $redirect->with('sale_bill_result', $result['bill_feedback']);
        }

        return $redirect;
    }

    public function emitNfe(CommercialDocument $commercialDocument, SaleBillingService $billing): RedirectResponse
    {
        return $this->bill($commercialDocument, $billing);
    }

    public function nfeDanfe(
        CommercialDocument $commercialDocument,
        SaleNfeDanfeDeliveryService $delivery,
    ): SymfonyResponse {
        return $delivery->danfeResponse($commercialDocument);
    }

    public function nfeDownload(
        CommercialDocument $commercialDocument,
        SaleNfeDanfeDeliveryService $delivery,
    ): SymfonyResponse {
        return $delivery->xmlResponse($commercialDocument);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'create' => $this->createFormProps($request),
            'duplicate' => $this->resolveDuplicateModalProps($request),
            'edit-sale', 'edit' => $this->resolveEditModalProps($request),
            'show-sale', 'show' => $this->resolveShowModalProps($request),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveEditModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $sale = CommercialDocument::query()
            ->with(['items.product', 'parties.partner'])
            ->find($recordId);

        if (! $sale || $sale->type !== CommercialDocumentType::Sale) {
            return null;
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            return null;
        }

        return array_merge($this->createFormProps(DocumentFormStockContext::forEdit($request, $sale)), [
            'record' => $sale,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveDuplicateModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $sale = CommercialDocument::query()
            ->with([
                'items.product:id,name,is_service,sale_price,rental_enabled,sale_enabled',
                'parties.partner:id,name',
            ])
            ->find($recordId);

        if (! $sale || $sale->type !== CommercialDocumentType::Sale) {
            return null;
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            return null;
        }

        return array_merge($this->createFormProps(), [
            'record' => CommercialDocumentDuplicatePayload::from($sale),
            'duplicateSourceId' => $sale->id,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveShowModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $sale = CommercialDocument::query()
            ->with([
                'items.product',
                'parties.partner',
                'branch:id,name',
                'salesChannel:id,name',
                'financialTitles',
                'fiscalDocuments.partner:id,name',
            ])
            ->find($recordId);

        if (! $sale || $sale->type !== CommercialDocumentType::Sale) {
            return null;
        }

        $billing = app(SaleBillingService::class);

        return array_merge([
            'sale' => $sale,
            'transitions' => $this->statusService->availableTransitions($sale),
            'hasFinancialPosting' => $this->postingService->alreadyPosted($sale),
            'canCancel' => ! in_array($sale->status instanceof CommercialDocumentStatus ? $sale->status->value : $sale->status, ['cancelled', 'completed'], true),
            'billing' => $billing->presentation($sale),
        ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::Sale));
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(?Request $request = null): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $mainBranch = $branches->firstWhere('is_main', true) ?? $branches->first();
        $pricingService = app(PricingService::class);
        $warehouses = Warehouse::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'branch_id']);
        $branchId = $request?->input('branch_id') ?? $mainBranch?->id;
        $warehouseId = $request?->input('warehouse_id')
            ?? $warehouses->firstWhere('branch_id', $branchId)?->id;
        $productIds = array_values(array_filter((array) ($request?->input('product_ids') ?? [])));

        return array_merge([
            // RN-PAR-05 (QA2-COM-031): cliente inativo fora do autocomplete de venda nova.
            'partners' => DocumentPartnerOptions::clients(DocumentPartnerOptions::editedDocumentPartnerId($request)),
            'products' => Product::query()->where('is_service', false)->orderBy('name')->get(['id', 'name', 'sku', 'sale_price', 'is_service', 'control_mode', 'tracks_stock', 'stock_min']),
            'serviceProducts' => Product::query()->where('is_service', true)->orderBy('name')->get(['id', 'name', 'sale_price', 'is_service']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'salesChannels' => SalesChannel::activeCatalog(),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
            'representatives' => Partner::query()->where('is_representative', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name', 'document', 'email', 'phone', 'type']),
            'branches' => $branches,
            'warehouses' => $warehouses,
            'stockPositions' => app(StockPositionService::class)->positionsForProducts(
                $productIds,
                $warehouseId,
                'sale',
            ),
            'priceTables' => PriceTableService::catalogForPurpose(PriceTablePurpose::Sale),
            'priceTableItems' => PriceTableService::itemsPayload(PriceTablePurpose::Sale),
            'defaultSalePriceTableId' => $pricingService->defaultTableId(PriceTablePurpose::Sale),
            'initialPartnerId' => CommercialCreateDefaults::partnerId($request),
        ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::Sale));
    }

    public function export(Request $request): StreamedResponse|SymfonyResponse
    {
        return $this->exportCatalogList($request, 'operation-sales');
    }
}
