<?php

namespace App\Http\Controllers\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\StorePurchaseQuoteRequest;
use App\Http\Requests\Operation\UpdateSupplierQuotesRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Operation\PurchaseDashboard;
use App\Services\Operation\PurchaseQuoteService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Tql\PurchaseQuoteTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseQuoteController extends Controller
{
    use ExportsCatalogList, HandlesModelDeletion;
    use InteractsWithFormRequiredFields;

    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly StatusDefinitionService $statusDefinitions,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, PurchaseDashboard $dashboard, PurchaseQuoteService $quotes): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(PurchaseQuoteTqlFields::definitions());
        $fields['status']['values'] = collect($this->statusDefinitions->optionsFor(EntityType::PurchaseQuote))
            ->map(fn (array $status) => ['id' => $status['value'], 'name' => $status['label']])
            ->all();

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseQuote)
            ->with(['parties.partner', 'branch:id,name', 'items:id,commercial_document_id,product_id,quantity']);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PurchaseQuoteTqlFields::labels(),
        );

        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $mainBranch = $branches->firstWhere('is_main', true) ?? $branches->first();

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::PurchaseQuote);

        $quotedTotals = $quotes->summarizeQuotedTotals($query);
        $valueSummary = [
            'count' => (clone $query)->count(),
            'count_label' => 'cotações',
            'columns' => [
                'total' => [
                    'label' => 'Total cotado',
                    'value' => $quotedTotals['total'],
                ],
            ],
        ];

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::PurchaseQuote),
            ['number', 'status', 'total', 'issue_date', 'valid_until', 'created_at'],
            moneyColumns: ['total' => 'Total cotado'],
            transformItem: function (CommercialDocument $document) use ($quotes) {
                $document->setAttribute('quoted_total', $quotes->bestQuotedTotal($document));

                return $document;
            },
        );

        if ($split['kanban'] !== null) {
            foreach ($split['kanban']['columns'] as $index => $column) {
                $amount = $quotedTotals['by_status'][$column['key']] ?? 0.0;
                $split['kanban']['columns'][$index]['sums']['total'] = $amount;
                $split['kanban']['columns'][$index]['sums']['quoted_total'] = $amount;
            }
        }

        return Inertia::render('Operation/PurchaseQuotes/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'summary' => $summary,
            'dashboard' => $dashboard->quotes(),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'createFormProps' => array_merge([
                'suppliers' => Partner::query()->where('is_supplier', true)->orderBy('name')->get(['id', 'name', 'email']),
                'products' => Product::query()->where('is_service', false)->orderBy('name')->get(['id', 'name', 'sku', 'cost_price', 'sale_price', 'is_service']),
                'serviceProducts' => Product::query()->where('is_service', true)->orderBy('name')->get(['id', 'name', 'cost_price', 'sale_price', 'is_service']),
                'branches' => $branches,
                'sequencePreview' => $this->documentSequenceService->preview(
                    CommercialDocumentType::PurchaseQuote->value,
                    $mainBranch?->id,
                ),
            ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::PurchaseQuote)),
            'exportConfig' => CatalogListExportPresenter::config('operation-purchase-quotes'),
            'modalProps' => $this->resolveModalProps($request),
            'valueSummary' => $valueSummary,
        ]);
    }

    public function store(StorePurchaseQuoteRequest $request, PurchaseQuoteService $service): RedirectResponse
    {
        $quote = $service->create($request->validated());

        return redirect()->route('operation.purchase-quotes.index')->with('success', "Cotação {$quote->number} criada.");
    }

    public function updateSupplierQuotes(
        CommercialDocument $commercialDocument,
        UpdateSupplierQuotesRequest $request,
        PurchaseQuoteService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::PurchaseQuote) {
            abort(404);
        }

        $validated = $request->validated();

        $service->updateSupplierQuotes($commercialDocument, $validated['supplier_quotes']);

        return back()->with('success', 'Respostas dos fornecedores atualizadas.');
    }

    public function destroy(CommercialDocument $commercialDocument): RedirectResponse
    {
        $this->assertPurchaseQuote($commercialDocument);

        if ($error = $this->deletionBlockReason($commercialDocument)) {
            return back()->withErrors(['delete' => $error]);
        }

        return $this->deleteModel($commercialDocument, 'Cotação removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        $models = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseQuote)
            ->whereIn('id', $request->validated('ids'))
            ->get()
            ->filter(fn (CommercialDocument $quote) => $this->deletionBlockReason($quote) === null);

        if ($models->isEmpty()) {
            return back()->withErrors(['delete' => 'Nenhuma cotação selecionada pode ser excluída.']);
        }

        return $this->bulkDeleteCollection($models, 'Cotações removidas.');
    }

    private function assertPurchaseQuote(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::PurchaseQuote) {
            abort(404);
        }
    }

    private function deletionBlockReason(CommercialDocument $document): ?string
    {
        $status = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if ($status === 'completed') {
            return 'Cotação já convertida em pedido de compra.';
        }

        if (CommercialDocument::query()->where('parent_id', $document->id)->exists()) {
            return 'Cotação possui pedido de compra vinculado.';
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'create' => null,
            'show-quote', 'show' => $this->resolveShowModalProps($request),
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

        $quote = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name'])
            ->find($recordId);

        if (! $quote || $quote->type !== CommercialDocumentType::PurchaseQuote) {
            return null;
        }

        return array_merge([
            'quote' => $quote,
            'supplierQuotes' => $quote->metadata['supplier_quotes'] ?? [],
        ], $this->formRequiredFieldProps(EntityType::CommercialDocument, FormRequiredScope::PurchaseQuote));
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-purchase-quotes');
    }
}
