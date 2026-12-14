<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Commercial\TransitionCommercialDocumentRequest;
use App\Http\Requests\Operation\StorePurchaseRequest;
use App\Http\Requests\Operation\UpdatePurchaseRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalCfop;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Services\Operation\PurchaseDashboard;
use App\Services\Operation\PurchaseDeletionService;
use App\Services\Operation\PurchaseService;
use App\Services\Operation\PurchaseStatusService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\PurchaseOrderTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseController extends Controller
{
    use ExportsCatalogList, HandlesModelDeletion;
    use InteractsWithFormRequiredFields;

    public function __construct(
        private readonly PurchaseStatusService $statusService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly PurchaseDeletionService $deletionService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, PurchaseDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(PurchaseOrderTqlFields::definitions());
        $fields['status']['values'] = collect($this->statusDefinitions->optionsFor(EntityType::Purchase))
            ->map(fn (array $status) => ['id' => $status['value'], 'name' => $status['label']])
            ->all();

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->with(['parties.partner', 'branch:id,name', 'warehouse:id,name']);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PurchaseOrderTqlFields::labels(),
        );

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::Purchase);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'total' => 'Total',
        ], 'compras');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Purchase),
            ['number', 'status', 'branch_id', 'issue_date', 'total', 'created_at'],
            moneyColumns: ['total' => 'Total'],
        );

        return Inertia::render('Operation/Purchases/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'createFormProps' => $this->createFormProps(),
            'modalProps' => $this->resolveModalProps($request),
            'summary' => $summary,
            'dashboard' => $dashboard->overview(),
            'exportConfig' => CatalogListExportPresenter::config('operation-purchases'),
            'valueSummary' => $valueSummary,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.purchases.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/Purchases/Create', $this->createFormProps());
    }

    public function store(StorePurchaseRequest $request, PurchaseService $service): RedirectResponse
    {
        $purchase = $service->create($request->validated());

        return redirect()->route('operation.purchases.index')->with('success', "Compra {$purchase->number} registrada.");
    }

    public function update(
        CommercialDocument $commercialDocument,
        UpdatePurchaseRequest $request,
        PurchaseService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::PurchaseOrder) {
            abort(404);
        }

        $purchase = $service->update($commercialDocument, $request->validated());

        return back()->with('success', "Compra {$purchase->number} atualizada.");
    }

    public function transition(
        CommercialDocument $commercialDocument,
        TransitionCommercialDocumentRequest $request,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::PurchaseOrder) {
            abort(404);
        }

        try {
            $doc = $this->statusService->transition($commercialDocument, $request->validated('status'), $request->validated('reason'));
        } catch (InvalidArgumentException $exception) {
            // QA2-COM-060: transição proibida (POST direto, aba com estado velho) volta 422 com a mensagem, não 500.
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }
        $label = collect($this->statusDefinitions->optionsFor(EntityType::Purchase))
            ->firstWhere('value', $doc->status instanceof \BackedEnum ? $doc->status->value : (string) $doc->status)['label']
            ?? (string) $doc->status;

        return back()->with('success', "Compra {$doc->number} atualizada para {$label}.");
    }

    public function destroy(CommercialDocument $commercialDocument): RedirectResponse
    {
        $this->assertPurchaseOrder($commercialDocument);

        if ($error = $this->deletionService->deletionBlockReason($commercialDocument)) {
            return back()->withErrors(['delete' => $error]);
        }

        return $this->deleteModel(
            $commercialDocument,
            'Compra removida.',
            fn (CommercialDocument $purchase) => $this->deletionService->delete($purchase),
        );
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->whereIn('id', $request->validated('ids'))
            ->get()
            ->filter(fn (CommercialDocument $purchase) => $this->deletionService->canDelete($purchase));

        if ($models->isEmpty()) {
            return back()->withErrors(['delete' => 'Nenhuma compra selecionada pode ser excluída.']);
        }

        return $this->bulkDeleteCollection(
            $models,
            'Compras removidas.',
            fn (CommercialDocument $purchase) => $this->deletionService->delete($purchase),
        );
    }

    private function assertPurchaseOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::PurchaseOrder) {
            abort(404);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'create' => $this->createFormProps(),
            'show-purchase', 'show' => $this->resolveShowModalProps($request),
            'edit-purchase', 'edit' => $this->resolveEditModalProps($request),
            default => null,
        };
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

        $purchase = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name', 'warehouse:id,name', 'financialTitles'])
            ->find($recordId);

        if (! $purchase || $purchase->type !== CommercialDocumentType::PurchaseOrder) {
            return null;
        }

        $status = $purchase->status instanceof \BackedEnum ? $purchase->status->value : (string) $purchase->status;

        return [
            'purchase' => $purchase,
            'fiscalDocument' => $this->resolvePurchaseFiscalDocument($purchase),
            'transitions' => $this->statusService->availableTransitions($purchase),
            'hasFinancialPosting' => $this->postingService->alreadyPosted($purchase),
            'canCancel' => $status === 'approved',
            'canDelete' => $this->deletionService->canDelete($purchase),
        ];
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

        $purchase = CommercialDocument::query()
            ->with(['items.product', 'parties.partner'])
            ->find($recordId);

        if (! $purchase || $purchase->type !== CommercialDocumentType::PurchaseOrder) {
            return null;
        }

        $status = $purchase->status instanceof \BackedEnum ? $purchase->status->value : (string) $purchase->status;

        if ($this->statusDefinitions->blocksEditing(EntityType::Purchase, $status)) {
            return null;
        }

        return array_merge($this->createFormProps(), [
            'purchase' => $purchase,
            'fiscalDocument' => $this->resolvePurchaseFiscalDocument($purchase),
        ]);
    }

    protected function resolvePurchaseFiscalDocument(CommercialDocument $purchase): ?FiscalDocument
    {
        $fiscalId = $purchase->metadata['fiscal_document_id'] ?? null;

        $query = FiscalDocument::query()
            ->with(['items.taxes', 'partner:id,name', 'commercialDocument:id,number,type']);

        if ($fiscalId) {
            return $query->find($fiscalId);
        }

        return $query->where('commercial_document_id', $purchase->id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $mainBranch = $branches->firstWhere('is_main', true) ?? $branches->first();
        $taxCodes = app(TaxSituationCodeCache::class);

        return array_merge([
            'suppliers' => Partner::query()->where('is_supplier', true)->orderBy('name')->get(['id', 'name', 'email']),
            'products' => Product::query()
                ->where('is_service', false)
                ->with(['suppliers:product_id,partner_id,cost_price', 'ncm:id,code'])
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'sale_price', 'cost_price', 'is_service', 'control_mode', 'tracks_stock', 'stock_min', 'origin', 'ncm_id']),
            'serviceProducts' => Product::query()->where('is_service', true)->orderBy('name')->get(['id', 'name', 'sale_price', 'cost_price', 'is_service']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
            'branches' => $branches,
            'warehouses' => Warehouse::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'branch_id']),
            'statusOptions' => $this->statusDefinitions->optionsFor(EntityType::Purchase),
            'cfopCodes' => FiscalCfop::query()->where('active', true)->orderBy('code')->get(['code', 'description']),
            'taxSituationCodes' => $taxCodes->all(),
            'sequencePreview' => $this->documentSequenceService->preview(
                CommercialDocumentType::PurchaseOrder->value,
                $mainBranch?->id,
            ),
        ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::PurchaseOrder));
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-purchases');
    }
}
