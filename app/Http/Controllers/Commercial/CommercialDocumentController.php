<?php

namespace App\Http\Controllers\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PriceTablePurpose;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commercial\AssignRentalAssetsRequest;
use App\Http\Requests\Commercial\BulkCancelCommercialDocumentsRequest;
use App\Http\Requests\Commercial\CancelCommercialDocumentRequest;
use App\Http\Requests\Commercial\ConvertCommercialDocumentRequest;
use App\Http\Requests\Commercial\DefineRentalBillingScheduleRequest;
use App\Http\Requests\Commercial\RenewRentalRequest;
use App\Http\Requests\Commercial\StoreCommercialDocumentRequest;
use App\Http\Requests\Commercial\TransitionRentalRequest;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\Inspection;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Models\ServiceActivity;
use App\Models\StatusDefinition;
use App\Models\Warehouse;
use App\Services\Commercial\CommercialDocumentConversionService;
use App\Services\Commercial\CommercialDocumentShowResolver;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Commercial\CommercialListDashboard;
use App\Services\Commercial\NegotiationService;
use App\Services\Commercial\PriceTableService;
use App\Services\Commercial\PricingService;
use App\Services\Commercial\ProposalService;
use App\Services\Commercial\QuotationService;
use App\Services\Commercial\RentalCancellationAssessor;
use App\Services\Commercial\RentalDispatchOverdueDetector;
use App\Services\Commercial\RentalService;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Operation\RentalOperationalStatusService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Organization\TenantSettingService;
use App\Services\Status\StatusService;
use App\Services\Stock\StockPositionService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Commercial\CommercialDocumentDuplicatePayload;
use App\Support\Commercial\CommercialDocumentListPresenter;
use App\Support\Commercial\DocumentFormStockContext;
use App\Support\Commercial\QuotationItemClassifier;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Http\CommercialCreateDefaults;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelCancellation;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Partner\DocumentPartnerOptions;
use App\Support\ProductStockRules;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\TqlRelationValues;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header as InertiaHeader;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommercialDocumentController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelCancellation;
    use InteractsWithFormRequiredFields;

    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly StockPositionService $stockPositionService,
    ) {
        $this->authorizeResource(CommercialDocument::class, 'commercialDocument');
    }

    public function index(): RedirectResponse
    {
        return redirect()->route('commercial.rentals.index');
    }

    public function showPanel(CommercialDocument $commercialDocument, CommercialDocumentShowResolver $resolver): JsonResponse
    {
        return response()->json($resolver->resolve($commercialDocument));
    }

    public function indexQuotations(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderTypedIndex(
            $request,
            $tql,
            CommercialDocumentType::Quotation,
            'Commercial/Quotations/Index',
            $this->quotationStatusCatalog(),
            fn (Request $request) => $this->resolveQuotationModalProps($request),
        );
    }

    public function indexRentals(Request $request, SimpleFieldQlService $tql): Response
    {
        $assessor = app(RentalCancellationAssessor::class);
        $dispatchOverdue = app(RentalDispatchOverdueDetector::class);

        return $this->renderTypedIndex(
            $request,
            $tql,
            CommercialDocumentType::Rental,
            'Commercial/Rentals/Index',
            app(StatusService::class)->tqlCatalog(EntityType::Rental) ?: RentalStateMachine::statusCatalog(),
            fn (Request $request) => $this->resolveRentalModalProps($request),
            fn (CommercialDocument $document) => $document
                ->setAttribute('cancel_assessment', $assessor->assess($document))
                ->setAttribute('expired_without_shipment', $dispatchOverdue->isExpiredWithoutShipment($document)),
        );
    }

    public function indexProposals(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderTypedIndex(
            $request,
            $tql,
            CommercialDocumentType::Proposal,
            'Commercial/Rentals/Index',
            $this->pipelineStatusCatalog(CommercialDocumentType::Proposal),
            fn (Request $request) => $this->resolvePipelineModalProps($request),
        );
    }

    public function indexNegotiations(Request $request, SimpleFieldQlService $tql): Response
    {
        return $this->renderTypedIndex(
            $request,
            $tql,
            CommercialDocumentType::Negotiation,
            'Commercial/Rentals/Index',
            $this->pipelineStatusCatalog(CommercialDocumentType::Negotiation),
            fn (Request $request) => $this->resolvePipelineModalProps($request),
        );
    }

    /**
     * @param  array<int, array{id: string, name: string}>  $statusCatalog
     */
    protected function renderTypedIndex(
        Request $request,
        SimpleFieldQlService $tql,
        CommercialDocumentType $documentType,
        string $component,
        array $statusCatalog,
        callable $resolveModalProps,
        ?callable $transformPaginatedItem = null,
    ): Response {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(
            CommercialDocumentTqlFields::forListContext($documentType),
        );
        $fields['status']['values'] = $statusCatalog;

        $partialOnly = $this->inertiaPartialProps($request);
        $needsList = $this->inertiaNeedsProps($partialOnly, ['items', 'kanban', 'filters', 'tqlSchema', 'fieldLabels', 'valueSummary', 'summary']);
        $needsForm = $this->inertiaNeedsProps($partialOnly, ['documentFormProps']);
        $needsModal = $this->inertiaNeedsProps($partialOnly, ['modalProps']);

        $query = CommercialDocument::query()
            ->where('type', $documentType->value)
            ->with(['parties.partner', 'branch:id,name', 'warehouse:id,name', 'salesChannel:id,name']);

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = $needsList
            ? TqlListProps::build(
                $query,
                $request,
                $tql,
                $fields,
                CommercialDocumentTqlFields::labelsForListContext($documentType),
            )
            : [
                'tqlSchema' => null,
                'fieldLabels' => CommercialDocumentTqlFields::labelsForListContext($documentType),
                'filterValues' => [
                    'search' => trim((string) $request->input('search', '')),
                    'tql' => trim((string) $request->input('tql', '')),
                ],
            ];

        $entityType = $documentType === CommercialDocumentType::Quotation
            ? EntityType::Quotation
            : EntityType::Rental;

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $needsList
            ? $summaryService->summarizeAndFilter($query, $request->input('summary_card'), $entityType)
            : null;

        $valueSummary = $needsList
        ? ListMoneySummary::make(clone $query, [
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'total' => 'Total',
        ], match ($documentType) {
            CommercialDocumentType::Quotation => 'orçamentos',
            CommercialDocumentType::Proposal => 'propostas',
            CommercialDocumentType::Negotiation => 'negociações',
            default => 'locações',
        })
        : null;

        $split = $needsList
            ? KanbanListBuilder::split(
                $request,
                $query,
                KanbanListBuilder::statusesFor($entityType),
                ['status', 'number', 'branch_id', 'issue_date', 'total', 'created_at'],
                moneyColumns: ['total' => 'Total'],
                transformItem: function (CommercialDocument $document) use ($transformPaginatedItem) {
                    if ($transformPaginatedItem !== null) {
                        $transformPaginatedItem($document);
                    }

                    return CommercialDocumentListPresenter::forList($document);
                },
            )
            : ['items' => null, 'kanban' => null];

        return Inertia::render($component, [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'documentFormProps' => $needsForm ? $this->formOptions($request, $documentType) : null,
            'modalProps' => $needsModal ? $resolveModalProps($request) : null,
            'summary' => $summary,
            'dashboard' => match ($documentType) {
                CommercialDocumentType::Quotation => app(CommercialListDashboard::class)->quotations(),
                CommercialDocumentType::Rental => app(CommercialListDashboard::class)->rentals(),
                CommercialDocumentType::Proposal => app(CommercialListDashboard::class)->proposals(),
                CommercialDocumentType::Negotiation => app(CommercialListDashboard::class)->negotiations(),
                default => null,
            },
            'pipeline' => match ($documentType) {
                CommercialDocumentType::Proposal => [
                    'kind' => 'proposal',
                    'title' => 'Propostas',
                    'entityLabel' => 'proposta',
                    'showLabel' => 'Ver proposta',
                    'printPrefix' => 'Proposta',
                    'emptyTitle' => 'Nenhuma proposta',
                    'emptyDescription' => 'As propostas comerciais aparecem aqui, com validade e valor.',
                    'storageKey' => 'list-columns-commercial-proposals',
                ],
                CommercialDocumentType::Negotiation => [
                    'kind' => 'negotiation',
                    'title' => 'Negociações',
                    'entityLabel' => 'negociação',
                    'showLabel' => 'Ver negociação',
                    'printPrefix' => 'Negociação',
                    'emptyTitle' => 'Nenhuma negociação',
                    'emptyDescription' => 'As negociações comerciais aparecem aqui.',
                    'storageKey' => 'list-columns-commercial-negotiations',
                ],
                default => null,
            },
            'statusLabels' => collect($statusCatalog)->mapWithKeys(
                fn (array $status) => [$status['id'] => $status['name']],
            )->all(),
            'valueSummary' => $valueSummary,
            'exportConfig' => CatalogListExportPresenter::config(match ($documentType) {
                CommercialDocumentType::Quotation => 'commercial-quotations',
                CommercialDocumentType::Proposal => 'commercial-proposals',
                CommercialDocumentType::Negotiation => 'commercial-negotiations',
                CommercialDocumentType::Rental => 'commercial-rentals',
                default => '',
            }) ?: null,
        ]);
    }

    public function exportQuotations(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'commercial-quotations');
    }

    public function exportProposals(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'commercial-proposals');
    }

    public function exportNegotiations(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'commercial-negotiations');
    }

    public function exportRentals(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'commercial-rentals');
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    protected function quotationStatusCatalog(): array
    {
        $catalog = app(StatusService::class)->tqlCatalog(EntityType::Quotation);

        if ($catalog !== []) {
            return $catalog;
        }

        return collect(CommercialDocumentStatus::cases())
            ->map(fn (CommercialDocumentStatus $status) => [
                'id' => $status->value,
                'name' => $status->label(),
            ])
            ->values()
            ->all();
    }

    /**
     * Proposta e negociação não usam o catálogo de locação (reserva, envio, assinatura).
     *
     * @return array<int, array{id: string, name: string}>
     */
    protected function pipelineStatusCatalog(CommercialDocumentType $documentType): array
    {
        $labels = match ($documentType) {
            CommercialDocumentType::Proposal => [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'completed' => 'Finalizada',
                'cancelled' => 'Cancelada',
            ],
            CommercialDocumentType::Negotiation => [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'completed' => 'Concluída',
                'cancelled' => 'Cancelada',
            ],
            default => [],
        };

        if ($labels === []) {
            return [];
        }

        // QA2-X-016: toda situação gravada nos documentos do tipo entra no catálogo, com o rótulo de status_definitions.
        $storedKeys = CommercialDocument::query()
            ->where('type', $documentType->value)
            ->distinct()
            ->pluck('status')
            ->map(fn ($status) => $status instanceof BackedEnum ? $status->value : (string) $status)
            ->filter()
            ->all();
        $labels += array_fill_keys(array_diff($storedKeys, array_keys($labels)), null);
        $registered = StatusDefinition::query()
            ->where('entity_type', $documentType->statusEntityType()->value)
            ->whereIn('key', array_keys($labels))
            ->pluck('label', 'key');

        return collect($labels)
            ->map(fn (?string $name, string $id) => ['id' => $id, 'name' => (string) ($registered[$id] ?? $name ?? $id)])
            ->values()
            ->all();
    }

    public function createRental(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'commercial.rentals.create')) {
            return $redirect;
        }

        return Inertia::render('Commercial/Rentals/Wizard', $this->formOptions($request, CommercialDocumentType::Rental));
    }

    public function createQuotation(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'commercial.quotations.create')) {
            return $redirect;
        }

        return Inertia::render('Commercial/Quotations/Create', $this->formOptions($request, CommercialDocumentType::Quotation));
    }

    public function storeRental(StoreCommercialDocumentRequest $request, RentalService $service): RedirectResponse
    {
        $doc = $service->create($request->validated());

        return redirect()->route('commercial.rentals.index')->with('success', "Locação {$doc->number} criada.");
    }

    public function updateRental(
        StoreCommercialDocumentRequest $request,
        CommercialDocument $commercialDocument,
        RentalService $service,
    ): RedirectResponse {
        $doc = $service->update($commercialDocument, $request->validated());

        return redirect()->route('commercial.rentals.index')->with('success', "Locação {$doc->number} atualizada.");
    }

    public function defineRentalBillingSchedule(
        DefineRentalBillingScheduleRequest $request,
        CommercialDocument $commercialDocument,
        RentalService $service,
    ): RedirectResponse {
        $doc = $service->defineBillingSchedule($commercialDocument, $request->validated());

        return back()->with('success', "Cobrança da locação {$doc->number} programada ({$doc->billingCycles->count()} ciclo(s)).");
    }

    public function assignRentalAssets(
        AssignRentalAssetsRequest $request,
        CommercialDocument $commercialDocument,
        RentalService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::Rental) {
            abort(404);
        }

        try {
            $service->assignAssets($commercialDocument, $request->validated('items'));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['items' => $e->getMessage()]);
        }

        return back()->with('success', 'Bens vinculados à locação.');
    }

    public function transitionRental(
        CommercialDocument $commercialDocument,
        TransitionRentalRequest $request,
        RentalService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::Rental) {
            abort(404);
        }

        $doc = $service->transition($commercialDocument, $request->validated('status'));
        $label = RentalStateMachine::statusLabel(
            $doc->status instanceof CommercialDocumentStatus
                ? $doc->status->value
                : (string) $doc->status,
        );

        return back()->with('success', "Locação {$doc->number} atualizada para {$label}.");
    }

    public function renewRental(
        CommercialDocument $commercialDocument,
        RenewRentalRequest $request,
        RentalService $service,
    ): RedirectResponse {
        $amount = $request->validated('amount');
        $doc = $service->renew(
            $commercialDocument,
            (string) $request->validated('end_date'),
            $amount !== null && $amount !== '' ? (float) $amount : null,
            $request->validated('notes'),
        );
        $last = collect($doc->metadata['renewals'] ?? [])->last();
        $label = isset($last['addendum_number']) ? "Termo aditivo nº {$last['addendum_number']} registrado" : 'Locação renovada';

        return back()->with('success', "{$label}: {$doc->number} até {$doc->end_date?->format('d/m/Y')}.");
    }

    public function storeQuotation(StoreCommercialDocumentRequest $request, QuotationService $service): RedirectResponse
    {
        $doc = $service->create($request->validated());

        session(['commercial_documents_type' => CommercialDocumentType::Quotation->value]);

        return $this->redirectWithRelationSaved(
            $request,
            'commercialDocument',
            $doc,
            redirect()->route('commercial.quotations.index')->with('success', "Orçamento {$doc->number} criado."),
            "Orçamento {$doc->number} criado.",
        );
    }

    public function updateQuotation(
        StoreCommercialDocumentRequest $request,
        CommercialDocument $commercialDocument,
        QuotationService $service,
    ): RedirectResponse {
        if ($commercialDocument->type !== CommercialDocumentType::Quotation) {
            abort(404);
        }

        try {
            $doc = $service->update($commercialDocument, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return redirect()->route('commercial.quotations.index')->with('success', "Orçamento {$doc->number} atualizado.");
    }

    public function storeNegotiation(Request $request, NegotiationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'partner_id' => ['nullable', 'exists:partners,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $doc = $service->create($validated);
        session(['commercial_documents_type' => CommercialDocumentType::Negotiation->value]);

        // QA2-X-014: volta direto para a lista do tipo, sem o redirect duplo que perdia a mensagem.
        return redirect()->route('commercial.negotiations.index')->with('success', "Negociação {$doc->number} criada.");
    }

    public function storeProposal(StoreCommercialDocumentRequest $request, ProposalService $service): RedirectResponse
    {
        $doc = $service->create($request->validated());
        session(['commercial_documents_type' => CommercialDocumentType::Proposal->value]);

        return redirect()->route('commercial.proposals.index')->with('success', "Proposta {$doc->number} criada.");
    }

    public function convert(CommercialDocument $commercialDocument, ConvertCommercialDocumentRequest $request, CommercialDocumentConversionService $service): RedirectResponse
    {
        if ($commercialDocument->type === CommercialDocumentType::Quotation) {
            $overrides = $request->only([
                'warehouse_id',
                'payment_method',
                'payment_method_id',
                'payment_terms',
                'installments_count',
                'start_date',
                'end_date',
                'billing_next_due_date',
                'invoice_generate_days_before',
                'billing_frequency',
                'billing_repeat_mode',
                'billing_repeat_until',
                'billing_repeat_count',
                'billing_email_mode',
                'generate_first_invoice',
                'cost_center_id',
                'chart_of_account_id',
            ]);

            try {
                $created = $service->convertQuotation($commercialDocument, $overrides);
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(['convert' => $e->getMessage()]);
            }

            $parts = collect($created)->map(function (CommercialDocument $doc) {
                $type = $doc->type instanceof CommercialDocumentType
                    ? $doc->type->label()
                    : (string) $doc->type;

                return "{$type} {$doc->number}";
            })->all();

            $singleFeminine = count($created) === 1
                && $created[0]->type instanceof CommercialDocumentType
                && $created[0]->type->hasFeminineLabel();
            $message = count($parts) === 1
                ? $parts[0].($singleFeminine ? ' gerada' : ' gerado').' a partir do orçamento.'
                : implode(' e ', $parts).' gerados a partir do orçamento.';

            return redirect()->route('commercial.quotations.index')->with('success', $message);
        }

        $validated = $request->validated();

        $target = CommercialDocumentType::from($validated['target_type']);

        try {
            $converted = $service->convert($commercialDocument, $target, array_filter([
                'supplier_id' => $validated['supplier_id'] ?? null,
            ]));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['convert' => $e->getMessage()]);
        }

        $indexRoute = match ($target) {
            CommercialDocumentType::Rental => 'commercial.rentals.index',
            CommercialDocumentType::Quotation => 'commercial.quotations.index',
            CommercialDocumentType::Proposal => 'commercial.proposals.index',
            CommercialDocumentType::Sale => 'operation.sales.index',
            CommercialDocumentType::PurchaseOrder => 'operation.purchases.index',
            default => 'operation.sales.index',
        };

        return redirect()->route($indexRoute)->with('success', "Convertido para {$target->label()} ({$converted->number}).");
    }

    public function cancel(CommercialDocument $commercialDocument, CancelCommercialDocumentRequest $request): RedirectResponse
    {
        return $this->cancelModel($commercialDocument, 'Documento cancelado.', reason: $request->validated('reason'));
    }

    public function bulkCancel(BulkCancelCommercialDocumentsRequest $request): RedirectResponse
    {
        return $this->bulkCancelModels(
            $request,
            CommercialDocument::class,
            'Documentos cancelados.',
            reason: $request->validated('reason'),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveQuotationModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'quotation', 'create' => $this->formOptions($request, CommercialDocumentType::Quotation),
            'duplicate' => $this->resolveDuplicateModalProps($request, CommercialDocumentType::Quotation),
            'edit-quotation', 'edit' => $this->resolveQuotationEditModalProps($request),
            'show-quotation', 'show' => $this->resolveQuotationShowModalProps($request),
            'convert-quotation', 'convert' => $this->resolveQuotationConvertModalProps($request),
            default => null,
        };
    }

    /**
     * Overlay create pré-preenchido (padrão financeiro) — sem id, para POST store.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveDuplicateModalProps(
        Request $request,
        CommercialDocumentType $type,
        bool $draftOnly = false,
    ): ?array {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with([
                'items.product:id,name,is_service,sale_price,rental_enabled,sale_enabled',
                'parties.partner:id,name',
            ])
            ->find($recordId);

        if (! $doc || $doc->type !== $type) {
            return null;
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($draftOnly && $status !== CommercialDocumentStatus::Draft->value) {
            return null;
        }

        return array_merge($this->formOptions($request, $type), [
            'record' => CommercialDocumentDuplicatePayload::from($doc),
            'duplicateSourceId' => $doc->id,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveQuotationShowModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with([
                'items.product:id,name,is_service,rental_enabled,sale_enabled',
                'parties.partner:id,name,email,phone,document',
                'branch:id,name',
                'warehouse:id,name',
                'salesChannel:id,name',
                'children:id,number,type,status,parent_id,total',
            ])
            ->find($recordId);

        if (! $doc || $doc->type !== CommercialDocumentType::Quotation) {
            return null;
        }

        return $this->quotationShowPayload($doc);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveQuotationConvertModalProps(Request $request): ?array
    {
        $show = $this->resolveQuotationShowModalProps($request);

        if (! $show) {
            return null;
        }

        return array_merge($this->quotationConvertFormOptions($show['quotation'] ?? null), $show);
    }

    /**
     * @return array<string, mixed>
     */
    protected function quotationShowPayload(CommercialDocument $doc): array
    {
        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        return array_merge([
            'quotation' => $doc,
            'canEdit' => $status === CommercialDocumentStatus::Draft->value,
            'canCancel' => ! in_array($status, ['cancelled', 'completed'], true),
            'conversion' => QuotationItemClassifier::preview($doc),
        ], $this->commercialRequiredFieldProps(CommercialDocumentType::Quotation));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveQuotationEditModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with(['items.product:id,name,is_service,sale_price,rental_enabled,sale_enabled', 'parties.partner', 'attachments'])
            ->find($recordId);

        if (! $doc || $doc->type !== CommercialDocumentType::Quotation) {
            return null;
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            return null;
        }

        return array_merge($this->formOptions(DocumentFormStockContext::forEdit($request, $doc), CommercialDocumentType::Quotation), $this->documentPriceTableCatalogs($doc), [
            'record' => $doc,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveRentalModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'rental', 'create' => $this->formOptions($request, CommercialDocumentType::Rental),
            'duplicate' => $this->resolveDuplicateModalProps($request, CommercialDocumentType::Rental, draftOnly: true),
            'edit-rental', 'edit' => $this->resolveRentalEditModalProps($request),
            'show-rental', 'show' => $this->resolveRentalShowModalProps($request),
            default => null,
        };
    }

    /**
     * Modal mínimo para listagens de proposta/negociação (show via RentalShowPanel).
     *
     * @return array<string, mixed>|null
     */
    protected function resolvePipelineModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'show-rental', 'show' => $this->resolvePipelineShowModalProps($request),
            default => null,
        };
    }

    /**
     * QA2-COM-038: negociação e proposta abrem um painel próprio, somente leitura, sem as ações de locação
     * (aprovar contrato, andamento físico, cancelar locação). O fluxo do doc 05 está no backlog (QA2-COM-039).
     *
     * @return array<string, mixed>|null
     */
    protected function resolvePipelineShowModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with(['items.product:id,name,sku', 'parties.partner:id,name,status', 'branch:id,name'])
            ->find($recordId);

        if (! $doc || ! in_array($doc->type, [CommercialDocumentType::Proposal, CommercialDocumentType::Negotiation], true)) {
            return null;
        }

        $status = $doc->status instanceof CommercialDocumentStatus ? $doc->status->value : (string) $doc->status;
        $statusLabel = collect($this->pipelineStatusCatalog($doc->type))->firstWhere('id', $status)['name']
            ?? CommercialDocumentStatus::tryFrom($status)?->label()
            ?? $status;

        return [
            'document' => $doc,
            'typeLabel' => $doc->type->label(),
            'statusLabel' => $statusLabel,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return $this->resolveRentalModalProps($request);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveRentalShowModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with(['items.product', 'parties.partner', 'branch:id,name', 'salesChannel:id,name', 'commitments.asset'])
            ->find($recordId);

        // QA2-COM-038: o painel de locação só abre locação; proposta e negociação têm o painel próprio.
        if (! $doc || $doc->type !== CommercialDocumentType::Rental) {
            return null;
        }

        return $this->rentalShowPayload($doc);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rentalShowPayload(CommercialDocument $doc): array
    {
        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        $cancelAssessment = app(RentalCancellationAssessor::class)->assess($doc);
        $operationalProgress = app(RentalOperationalStatusService::class)->progress($doc);
        $transitions = app(RentalStateMachine::class)->availableTransitions($doc);

        if ($operationalProgress['in_possession'] > 0.0001) {
            $transitions = array_values(array_filter(
                $transitions,
                fn (array $transition) => $transition['value'] !== 'completed',
            ));
        }

        return array_merge([
            'rental' => $doc,
            'expiredWithoutShipment' => app(RentalDispatchOverdueDetector::class)->isExpiredWithoutShipment($doc),
            'cancellationReason' => $status === 'cancelled' ? ($doc->metadata['cancellation']['reason'] ?? null) : null,
            'transitions' => $transitions,
            'suggestedTransition' => app(RentalStateMachine::class)->suggestedTransition($doc),
            'canCancel' => ! in_array($status, ['cancelled', 'completed', 'reversed'], true)
                && $cancelAssessment['can_cancel'],
            'cancelAssessment' => $cancelAssessment,
            'rentalAssetSelection' => app(TenantSettingService::class)->rentalAssetSelection(),
            'canAssignAssets' => $this->canAssignRentalAssets($doc),
            'canRenew' => app(RentalService::class)->canRenew($doc)
                && (request()->user()?->can('commercial.rentals.update') ?? false),
            'renewalMode' => app(TenantSettingService::class)->rentalBillingSettings()['renewal_mode'],
            'canDefineBillingSchedule' => ! in_array($status, ['draft', 'cancelled', 'reversed'], true)
                && ! $doc->billingCycles()->exists()
                && (request()->user()?->can('commercial.rentals.invoice') ?? false),
            'operationalProgress' => $operationalProgress,
            'pendingInspectionsCount' => Inspection::query()
                ->whereHas('movement', fn ($query) => $query->where('origin_document_id', $doc->id))
                ->whereIn('status', ['pending', 'in_progress'])
                ->count(),
            'pendingBillingCyclesCount' => BillingCycle::query()
                ->where('commercial_document_id', $doc->id)
                ->whereIn('status', ['pending', 'ready', 'scheduled'])
                ->get()
                ->filter(fn (BillingCycle $cycle) => BillingCycleBillability::isBillable($cycle))
                ->count(),
        ], $this->commercialRequiredFieldProps(CommercialDocumentType::Rental));
    }

    protected function canAssignRentalAssets(CommercialDocument $doc): bool
    {
        $settings = app(TenantSettingService::class)->rentalAssetSelection();

        if (! $settings['enabled'] || $settings['required']) {
            return false;
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if (! in_array($status, ['approved', 'pending_signature', 'signed', 'reserved', 'in_preparation'], true)) {
            return false;
        }

        $doc->loadMissing(['items.product', 'commitments']);

        return $doc->items->contains(function ($item) use ($doc) {
            $product = $item->product;

            if ($product === null || ! ProductStockRules::hasRentalFleet($product)) {
                return false;
            }

            $unassigned = (float) $doc->commitments
                ->where('product_id', $item->product_id)
                ->whereNull('asset_id')
                ->sum('quantity');

            return $unassigned > 0;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveRentalEditModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $doc = CommercialDocument::query()
            ->with(['items', 'parties.partner', 'commitments'])
            ->find($recordId);

        if (! $doc || $doc->type !== CommercialDocumentType::Rental) {
            return null;
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            return null;
        }

        return array_merge($this->formOptions($request, CommercialDocumentType::Rental), $this->documentPriceTableCatalogs($doc), [
            'record' => $doc,
            'sequencePreview' => '',
        ]);
    }

    /**
     * @return list<string>|null null = página completa (não é partial reload)
     */
    protected function inertiaPartialProps(Request $request): ?array
    {
        $only = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $request->header(InertiaHeader::PARTIAL_ONLY)),
        )));

        if ($only === []) {
            return null;
        }

        return $only;
    }

    /**
     * @param  list<string>|null  $partialOnly
     * @param  list<string>  $keys
     */
    protected function inertiaNeedsProps(?array $partialOnly, array $keys): bool
    {
        if ($partialOnly === null || $partialOnly === []) {
            return true;
        }

        return count(array_intersect($partialOnly, $keys)) > 0;
    }

    protected function applyCommercialDocumentSearch(Builder $query, Request $request): void
    {
        CommercialDocumentListSearch::apply($query, $request);
    }

    /**
     * @return array<string, mixed>
     */
    protected function quotationConvertFormOptions(?CommercialDocument $quotation = null): array
    {
        return [
            ...$this->quotationConvertWarehouseOptions($quotation),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'chartOfAccounts' => ChartOfAccount::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }

    /**
     * QA2-COM-050 (RN-DSP-01, como no QA2-COM-014): o Converter lista só os depósitos da filial do orçamento e
     * sugere o depósito gravado ou, sem ele, o padrão da filial. Filial sem depósito cai na lista geral.
     *
     * @return array{warehouses: Collection<int, Warehouse>, defaultWarehouseId: string|null}
     */
    protected function quotationConvertWarehouseOptions(?CommercialDocument $quotation): array
    {
        $warehouses = Warehouse::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'code', 'branch_id']);
        $branchId = $quotation?->branch_id;
        $ofBranch = filled($branchId)
            ? $warehouses->filter(fn (Warehouse $warehouse) => (string) $warehouse->branch_id === (string) $branchId)
            : collect();

        if ($ofBranch->isNotEmpty()) {
            $saved = $warehouses->firstWhere('id', $quotation?->warehouse_id);
            $warehouses = ($saved !== null ? $ofBranch->push($saved)->unique('id') : $ofBranch)->values();
        }

        return [
            'warehouses' => $warehouses,
            'defaultWarehouseId' => $quotation?->warehouse_id ?: Warehouse::defaultIdForBranch($branchId),
        ];
    }

    /**
     * Catálogos de tabela da edição: incluem a tabela gravada no documento mesmo inativa ou excluída (QA2-COM-012).
     *
     * @return array<string, mixed>
     */
    protected function documentPriceTableCatalogs(CommercialDocument $doc): array
    {
        if (! filled($doc->price_table_id)) {
            return [];
        }

        return [
            'priceTables' => PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Sale, (string) $doc->price_table_id),
            'rentalPriceTables' => PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Rental, (string) $doc->price_table_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formOptions(?Request $request = null, ?CommercialDocumentType $documentType = null): array
    {
        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'is_main']);
        $mainBranch = $branches->firstWhere('is_main', true) ?? $branches->first();
        $branchId = $request?->input('branch_id') ?? $mainBranch?->id;

        $warehouses = Warehouse::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'branch_id']);

        $branchWarehouses = $branchId === null
            ? $warehouses
            : $warehouses->where('branch_id', $branchId)->values();

        $warehouseId = $request?->input('warehouse_id')
            ?? $branchWarehouses->first()?->id
            ?? $warehouses->first()?->id;
        $productIds = array_values(array_filter((array) ($request?->input('product_ids') ?? [])));

        $previewType = $documentType ?? CommercialDocumentType::Quotation;
        $pricingService = app(PricingService::class);

        return array_merge([
            // RN-PAR-05 (QA2-COM-031): cliente inativo fora do autocomplete de documento novo.
            'partners' => DocumentPartnerOptions::clients(DocumentPartnerOptions::editedDocumentPartnerId($request)),
            'products' => Product::query()->where('is_service', false)->orderBy('name')->get([
                'id', 'name', 'control_mode', 'sale_price', 'is_service', 'tracks_stock', 'stock_min',
                'rental_enabled', 'sale_enabled',
            ]),
            'serviceProducts' => Product::query()->where('is_service', true)->orderBy('name')->get(['id', 'name', 'sale_price', 'is_service']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'salesChannels' => SalesChannel::activeCatalog(),
            'carriers' => Partner::query()->where('is_carrier', true)->orderBy('name')->get(['id', 'name']),
            'representatives' => Partner::query()->where('is_representative', true)->whereNull('merged_into_id')->orderBy('name')->get(['id', 'name', 'document', 'email', 'phone', 'type']),
            'serviceActivities' => ServiceActivity::query()->where('active', true)->orderBy('description')->get(['id', 'description', 'service_code']),
            'branches' => $branches,
            'warehouses' => $warehouses,
            'priceTables' => PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Sale),
            'priceTableItems' => PriceTableService::itemsPayload(PriceTablePurpose::Sale),
            'rentalPriceTables' => PriceTableService::documentCatalogForPurpose(PriceTablePurpose::Rental),
            'rentalPriceTableItems' => PriceTableService::itemsPayload(PriceTablePurpose::Rental),
            'defaultSalePriceTableId' => $pricingService->defaultTableId(PriceTablePurpose::Sale),
            'defaultRentalPriceTableId' => $pricingService->defaultTableId(PriceTablePurpose::Rental),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'chartOfAccounts' => ChartOfAccount::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'stockPositions' => $this->stockPositionService->positionsForProducts(
                $productIds,
                $warehouseId,
                $this->stockContextFor($documentType),
            ),
            'sequencePreview' => $this->documentSequenceService->preview($previewType->value, $branchId),
            'rentalAssetSelection' => app(TenantSettingService::class)->rentalAssetSelection(),
            'initialPartnerId' => CommercialCreateDefaults::partnerId($request),
            'initialRentalPrefill' => array_filter([
                'product_id' => $request?->input('product_id'),
                'start_date' => $request?->input('start_date'),
                'end_date' => $request?->input('end_date'),
                'warehouse_id' => $request?->input('warehouse_id'),
            ]),
        ], $this->commercialRequiredFieldProps($previewType));
    }

    /**
     * @return array{requiredFields: list<string>, requiredFieldMeta: list<array<string, mixed>>, requiredFieldEntity: string}
     */
    protected function commercialRequiredFieldProps(CommercialDocumentType $type): array
    {
        return $this->formRequiredFieldProps(
            EntityType::CommercialDocument,
            FormRequiredScope::forCommercialDocumentType($type),
        );
    }

    protected function stockContextFor(?CommercialDocumentType $documentType): ?string
    {
        return match ($documentType) {
            CommercialDocumentType::Rental => 'rental',
            CommercialDocumentType::Sale => 'sale',
            default => null,
        };
    }
}
