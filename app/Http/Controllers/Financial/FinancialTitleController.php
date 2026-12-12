<?php

namespace App\Http\Controllers\Financial;

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\FormRequiredScope;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Financial\StoreFinancialTitleRequest;
use App\Http\Requests\Financial\UpdateFinancialTitleRequest;
use App\Models\ChartOfAccount;
use App\Models\CommercialDocument;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Services\CustomField\CustomFieldService;
use App\Services\Financial\FinancialTitleCalendarService;
use App\Services\Financial\FinancialTitleFiscalService;
use App\Services\Financial\FinancialTitleService;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Financial\SettlementService;
use App\Services\Form\FormRequiredFieldService;
use App\Services\PrintLayouts\Assemblers\InvoiceAssembler;
use App\Services\PrintLayouts\Assemblers\ReceiptAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Authorization\FinancialTitlePermissions;
use App\Support\Financial\FinancialTitleRelatedDocuments;
use App\Support\Financial\SettlementFormDefaults;
use App\Support\Http\AppliesFinancialTitleListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelCancellation;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Import\ImportConfigPresenter;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialTitleController extends Controller
{
    use FlashesRelationSaved;
    use HandlesModelCancellation;

    public function __construct(
        private readonly FinancialTitleService $financialTitleService,
        private readonly FinancialTitleSummaryService $summaryService,
        private readonly FinancialTitleStatusService $titleStatus,
        private readonly FinancialTitleFiscalService $titleFiscalService,
        private readonly FinancialTitleCalendarService $calendarService,
        private readonly CustomFieldService $customFields,
    ) {
        $this->authorizeResource(FinancialTitle::class, 'financialTitle');
    }

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $direction = $this->authorizedDirection(
            $request,
            $request->input('direction') ?? session('financial_titles_direction'),
        );

        if ($direction) {
            session(['financial_titles_direction' => $direction]);
        }

        $titleScope = $this->titleTypeForDirection($direction);
        $fields = TqlRelationValues::enrichFinancialTitleFields(
            $this->customFields->injectTqlFields(
                EntityType::FinancialTitle,
                FinancialTitleTqlFields::definitions(),
                $titleScope !== null ? FormRequiredScope::forFinancialTitleType($titleScope) : null,
            ),
        );
        $fields['status']['values'] = $this->titleStatus->tqlStatusValues();
        $query = $this->baseQuery($direction);
        $this->titleStatus->applyListingFilter($query);

        $this->summaryService->applyPeriodFilter(
            $query,
            $request->input('period'),
            $request->input('period_start'),
            $request->input('period_end'),
        );

        if ($request->filled('commercial_document_id')) {
            $query->where('commercial_document_id', $request->input('commercial_document_id'));
        }

        $filterValues = AppliesFinancialTitleListFilters::apply(
            $query,
            $request,
            $fields,
            $tql,
            ['description'],
        );

        $summary = $this->summaryService->summarize(clone $query);
        $summary['trends'] = $this->summaryService->trends(clone $query);

        $calendarQuery = clone $query;

        $this->summaryService->applyCardFilter($query, $request->input('summary_card'));

        $valueSummary = ListMoneySummary::make(clone $query, [
            'amount' => 'Valor',
        ], 'títulos');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::FinancialTitle),
            ['type', 'status', 'description', 'partner_id', 'amount', 'due_date', 'created_at'],
            moneyColumns: ['amount' => 'Valor'],
            transformItem: function (FinancialTitle $title) {
                $title->setAttribute(
                    'authorized_fiscal_documents',
                    $this->titleFiscalService->authorizedDocumentsForTitle($title),
                );
                $title->setAttribute(
                    'related_commercial_documents',
                    FinancialTitleRelatedDocuments::forTitle($title),
                );
                SettlementFormDefaults::apply($title);

                return $title;
            },
        );

        $calendarMonth = $request->input('calendar_month') ?? now()->format('Y-m');
        $calendar = $direction === 'receivable'
            ? $this->calendarService->calendar($calendarMonth, $calendarQuery)
            : null;

        return Inertia::render('Financial/Titles/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($filterValues, [
                'direction' => $direction,
                'period' => $request->input('period'),
                'period_start' => $request->input('period_start'),
                'period_end' => $request->input('period_end'),
                'summary_card' => $request->input('summary_card'),
                'view' => $request->input('view'),
                'calendar_month' => $calendarMonth,
            ])),
            'direction' => $direction,
            'importConfig' => in_array($direction, ['receivable', 'payable'], true)
                ? ImportConfigPresenter::config('financial-titles.'.$direction)
                : null,
            'summary' => $summary,
            'partnerAging' => in_array($direction, ['receivable', 'payable'], true)
                ? $this->summaryService->agingByPartner(
                    collect($split['items']->items())->pluck('partner_id')->filter()->unique()->values()->all(),
                    $direction === 'payable' ? FinancialTitleType::Payable : FinancialTitleType::Receivable,
                )
                : (object) [],
            'valueSummary' => $valueSummary,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => $this->customFields->mergeTqlLabels(
                EntityType::FinancialTitle,
                FinancialTitleTqlFields::labels(),
                $titleScope !== null ? FormRequiredScope::forFinancialTitleType($titleScope) : null,
            ),
            'createFormProps' => $this->createFormProps(type: $this->titleTypeForDirection($direction)),
            'modalProps' => $this->resolveModalProps($request),
            'settlementFormProps' => $this->settlementFormProps(),
            'transferFormProps' => FinancialTransferController::formProps(),
            'statusCatalog' => $this->titleStatus->catalogForFrontend(),
            'calendar' => $calendar,
            'calendarMonth' => $calendarMonth,
        ]);
    }

    public function receivable(Request $request, SimpleFieldQlService $tql): Response
    {
        $request->merge(['direction' => 'receivable']);

        return $this->index($request, $tql);
    }

    public function payable(Request $request, SimpleFieldQlService $tql): Response
    {
        $request->merge(['direction' => 'payable']);

        return $this->index($request, $tql);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'financial.titles.create')) {
            return $redirect;
        }

        return Inertia::render('Financial/Titles/Create', $this->createFormProps());
    }

    public function store(StoreFinancialTitleRequest $request): RedirectResponse
    {
        $payload = $request->validated();
        $settleNow = (bool) ($payload['settle_now'] ?? false);
        unset($payload['settle_now'], $payload['financial_account_id'], $payload['settled_at']);

        $title = $this->financialTitleService->create($payload);

        if ($settleNow && $request->filled('payment_method_id')) {
            app(SettlementService::class)->settle($title, [
                'amount' => (float) $title->amount,
                'payment_method_id' => $request->input('payment_method_id'),
                'financial_account_id' => $request->input('financial_account_id'),
                'settled_at' => $request->input('settled_at', now()->toDateString()),
                'notes' => 'Despesa paga na criação',
            ]);
        }

        return $this->redirectWithRelationSaved(
            $request,
            'financialTitle',
            $title,
            redirect()->route($this->indexRoute())->with('success', 'Título financeiro criado.'),
            'Título financeiro criado.',
        );
    }

    public function update(UpdateFinancialTitleRequest $request, FinancialTitle $financialTitle): RedirectResponse
    {
        $this->financialTitleService->update($financialTitle, $request->validated());

        return back()->with('success', 'Título financeiro atualizado.');
    }

    public function cancel(FinancialTitle $financialTitle): RedirectResponse
    {
        $this->authorize('delete', $financialTitle);

        return $this->cancelModel($financialTitle, 'Título cancelado.');
    }

    public function bulkCancel(BulkDestroyRequest $request): RedirectResponse
    {
        FinancialTitle::query()
            ->whereIn('id', $request->validated('ids'))
            ->get()
            ->each(fn (FinancialTitle $title) => $this->authorize('delete', $title));

        return $this->bulkCancelModels(
            $request,
            FinancialTitle::class,
            'Títulos cancelados.',
        );
    }

    public function invoice(
        FinancialTitle $financialTitle,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        InvoiceAssembler $assembler,
    ): View|\Illuminate\Http\Response {
        $this->authorize('view', $financialTitle);

        $layout = $printLayouts->defaultFor(
            PrintDocumentType::Invoice,
            request()->query('layout'),
        );

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromTitle($financialTitle),
            $renderer,
            $pdfRenderer,
        );
    }

    public function receiptPrint(
        FinancialTitle $financialTitle,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        ReceiptAssembler $assembler,
    ): View|\Illuminate\Http\Response {
        $this->authorize('view', $financialTitle);

        $settlements = $financialTitle->settlements()
            ->whereDoesntHave('reversal')
            ->with([
                'paymentMethod:id,name',
                'financialAccount:id,name',
            ])
            ->orderBy('settled_at')
            ->orderBy('created_at')
            ->get();

        if ($settlements->isEmpty()) {
            abort(404, 'Não há baixas registradas para emitir recibo.');
        }

        $layout = $printLayouts->defaultFor(
            PrintDocumentType::Receipt,
            request()->query('layout'),
        );

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromTitle($financialTitle, $settlements, (float) $settlements->sum('amount')),
            $renderer,
            $pdfRenderer,
        );
    }

    public function export(Request $request, SimpleFieldQlService $tql): StreamedResponse
    {
        $direction = session('financial_titles_direction');
        $titleScope = $this->titleTypeForDirection($direction);
        $fields = TqlRelationValues::enrichFinancialTitleFields(
            $this->customFields->injectTqlFields(
                EntityType::FinancialTitle,
                FinancialTitleTqlFields::definitions(),
                $titleScope !== null ? FormRequiredScope::forFinancialTitleType($titleScope) : null,
            ),
        );
        $query = $this->baseQuery($direction);

        $this->summaryService->applyPeriodFilter(
            $query,
            $request->input('period'),
            $request->input('period_start'),
            $request->input('period_end'),
        );

        $this->summaryService->applyCardFilter($query, $request->input('summary_card'));

        AppliesFinancialTitleListFilters::apply($query, $request, $fields, $tql, ['description']);

        $filename = 'financial-titles-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['description', 'type', 'partner', 'amount', 'paid_amount', 'due_date', 'status']);

            $query->orderByDesc('created_at')->chunk(100, function ($titles) use ($handle) {
                foreach ($titles as $title) {
                    fputcsv($handle, [
                        $title->description,
                        $title->type->value ?? $title->type,
                        $title->partner?->name,
                        $title->amount,
                        $title->paid_amount,
                        $title->due_date?->toDateString(),
                        $title->displayStatus(),
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'create', 'duplicate' => $this->createFormProps($this->duplicateFrom($request)),
            'edit-title', 'edit' => $this->resolveEditModalProps($request),
            'show-title', 'show' => $this->resolveShowModalProps($request),
            'settle-title', 'settle' => $this->resolveSettleModalProps($request),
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

        $title = FinancialTitle::query()->with('attachments')->find($recordId);

        if (! $title || $this->titleStatus->blocksEditing($title->status)) {
            return null;
        }

        return array_merge($this->createFormProps(type: $title->type), [
            'title' => $title,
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

        $title = FinancialTitle::query()
            ->with([
                'attachments',
                'partner:id,name,email,phone,whatsapp,document',
                'commercialDocument:id,number,type,status,parent_id',
                'commercialDocument.parent:id,number,type',
                'billingCycle:id,cycle_number',
                'costCenter:id,name',
                'chartOfAccount:id,code,name',
                'paymentMethod:id,name',
                'fiscalDocument:id,number,type,status',
                'settlements.paymentMethod:id,name',
                'settlements.financialAccount:id,name',
                'settlements.reversal',
                'bankSlips.financialAccount:id,name,bank_code',
                'cnabOccurrences.cnabFile:id,original_name,type',
            ])
            ->find($recordId);

        if (! $title) {
            return null;
        }

        $title->setAttribute(
            'related_commercial_documents',
            FinancialTitleRelatedDocuments::forTitle($title),
        );
        $title->setAttribute(
            'authorized_fiscal_documents',
            $this->titleFiscalService->authorizedDocumentsForTitle($title),
        );

        $scope = FormRequiredScope::forFinancialTitleType($title->type);

        return [
            'title' => $title,
            'customFieldDefinitions' => $this->customFields->getDefinitions(
                EntityType::FinancialTitle,
                $scope,
            ),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveSettleModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $title = FinancialTitle::query()
            ->with(SettlementFormDefaults::eagerLoads())
            ->find($recordId);

        if (! $title || ! $this->titleStatus->isOpenForSettlement($title->status)) {
            return null;
        }

        SettlementFormDefaults::apply($title);

        return array_merge($this->settlementFormProps($title), [
            'title' => $title,
            'defaultAmount' => $title->remainingAmount(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function settlementFormProps(?FinancialTitle $title = null): array
    {
        $openTitles = FinancialTitle::query()
            ->whereIn('status', $this->titleStatus->openForSettlementKeys())
            ->with(SettlementFormDefaults::eagerLoads())
            ->orderBy('due_date')
            ->limit(50)
            ->get(['id', 'description', 'type', 'amount', 'paid_amount', 'due_date', 'payment_method_id']);

        $openTitles->each(fn (FinancialTitle $row) => SettlementFormDefaults::apply($row));

        $accounts = FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $methods = PaymentMethod::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'financial_account_id']);

        if ($title) {
            $accounts = SettlementFormDefaults::mergeAccounts($accounts, [$title]);
            $methods = SettlementFormDefaults::mergePaymentMethods($methods, [$title]);
        }

        return [
            'openTitles' => $openTitles,
            'financialAccounts' => $accounts,
            'paymentMethods' => $methods,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(?FinancialTitle $duplicateFrom = null, ?FinancialTitleType $type = null): array
    {
        $resolvedType = $duplicateFrom?->type ?? $type ?? $this->defaultTitleType();
        $customFields = $this->customFields;

        $defaults = [];

        if ($duplicateFrom) {
            $defaults = [
                'type' => $duplicateFrom->type->value ?? $duplicateFrom->type,
                'partner_id' => $duplicateFrom->partner_id,
                'commercial_document_id' => $duplicateFrom->commercial_document_id,
                'cost_center_id' => $duplicateFrom->cost_center_id,
                'chart_of_account_id' => $duplicateFrom->chart_of_account_id,
                'payment_method_id' => $duplicateFrom->payment_method_id,
                'description' => $duplicateFrom->description,
                'notes' => $duplicateFrom->notes,
                'amount' => $duplicateFrom->amount,
                'gross_amount' => $duplicateFrom->gross_amount,
                'withholding_amount' => $duplicateFrom->withholding_amount,
                'interest_amount' => $duplicateFrom->interest_amount,
                'discount_amount' => $duplicateFrom->discount_amount,
                'due_date' => $duplicateFrom->due_date?->toDateString(),
                'issue_date' => $duplicateFrom->issue_date?->toDateString(),
                'competence_date' => $duplicateFrom->competence_date?->toDateString(),
                'custom_fields' => $duplicateFrom->custom_fields ?? [],
            ];
        } else {
            $defaults['type'] = $resolvedType->value;
        }

        $duplicatePartnerOptional = $duplicateFrom !== null && ! $duplicateFrom->partner_id;

        $partners = Partner::query()->orderBy('name')->limit(50)->get(['id', 'name']);

        if ($duplicateFrom?->partner_id) {
            $duplicateFrom->loadMissing('partner:id,name');

            if ($duplicateFrom->partner && ! $partners->contains('id', $duplicateFrom->partner_id)) {
                $partners = $partners->prepend($duplicateFrom->partner)->values();
            }
        }

        $requiredFieldService = app(FormRequiredFieldService::class);
        $requiredScope = FormRequiredScope::forFinancialTitleType($resolvedType);
        $requiredFields = $requiredFieldService->resolvedKeys(EntityType::FinancialTitle, $requiredScope);

        if ($duplicatePartnerOptional) {
            $requiredFields = array_values(array_filter(
                $requiredFields,
                fn (string $key) => $key !== 'partner_id',
            ));
        }

        $requiredFieldsByType = [
            FinancialTitleType::Receivable->value => $requiredFieldService->resolvedKeys(
                EntityType::FinancialTitle,
                FormRequiredScope::Receivable,
            ),
            FinancialTitleType::Payable->value => $requiredFieldService->resolvedKeys(
                EntityType::FinancialTitle,
                FormRequiredScope::Payable,
            ),
        ];

        if ($duplicatePartnerOptional) {
            foreach ($requiredFieldsByType as $scope => $keys) {
                $requiredFieldsByType[$scope] = array_values(array_filter(
                    $keys,
                    fn (string $key) => $key !== 'partner_id',
                ));
            }
        }

        return [
            'partners' => $partners,
            'documents' => CommercialDocument::query()->orderByDesc('id')->limit(50)->get(['id', 'number', 'type']),
            'costCenters' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'chartOfAccounts' => ChartOfAccount::query()->where('active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'defaults' => $defaults,
            'duplicateSourceId' => $duplicateFrom?->id,
            'duplicatePartnerOptional' => $duplicatePartnerOptional,
            'requiredFields' => $requiredFields,
            'requiredFieldMeta' => $requiredFieldService->resolvedMeta(
                EntityType::FinancialTitle,
                $requiredScope,
            ),
            'requiredFieldEntity' => 'financial_title',
            'requiredFieldsByType' => $requiredFieldsByType,
            'customFieldDefinitions' => $customFields->getDefinitions(
                EntityType::FinancialTitle,
                FormRequiredScope::forFinancialTitleType($resolvedType),
            ),
            'customFieldDefinitionsByType' => [
                FinancialTitleType::Receivable->value => $customFields->getDefinitions(
                    EntityType::FinancialTitle,
                    FormRequiredScope::Receivable,
                ),
                FinancialTitleType::Payable->value => $customFields->getDefinitions(
                    EntityType::FinancialTitle,
                    FormRequiredScope::Payable,
                ),
            ],
        ];
    }

    private function defaultTitleType(): FinancialTitleType
    {
        return match (session('financial_titles_direction')) {
            'payable' => FinancialTitleType::Payable,
            default => FinancialTitleType::Receivable,
        };
    }

    private function titleTypeForDirection(?string $direction): ?FinancialTitleType
    {
        return match ($direction) {
            'payable' => FinancialTitleType::Payable,
            'receivable' => FinancialTitleType::Receivable,
            default => null,
        };
    }

    protected function duplicateFrom(Request $request): ?FinancialTitle
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        return FinancialTitle::query()->with('partner:id,name')->find($recordId);
    }

    private function baseQuery(?string $direction)
    {
        $query = FinancialTitle::query()->withCount('settlements')->with([
            'partner:id,name,document',
            'currentSlip',
            'commercialDocument:id,number,type,parent_id',
            'commercialDocument.parent:id,number,type',
            'billingCycle:id,cycle_number',
            'chartOfAccount:id,code,name',
            ...SettlementFormDefaults::eagerLoads(),
        ]);

        if ($direction === 'receivable') {
            $query->where('type', FinancialTitleType::Receivable);
        } elseif ($direction === 'payable') {
            $query->where('type', FinancialTitleType::Payable);
        }

        $this->restrictToAllowedDirections($query);

        return $query;
    }

    /**
     * Perfil com só uma direção (ex.: contas a pagar) não enxerga a outra nem na listagem geral.
     */
    private function restrictToAllowedDirections($query): void
    {
        $user = request()->user();

        if ($user === null) {
            return;
        }

        $allowed = FinancialTitlePermissions::allowedTypes($user);

        if (count($allowed) < count(FinancialTitleType::cases())) {
            $query->whereIn('type', array_map(fn (FinancialTitleType $type) => $type->value, $allowed));
        }
    }

    /**
     * Direção pedida (ou lembrada na sessão) que o usuário pode ver; com uma só direção liberada, força ela.
     */
    private function authorizedDirection(Request $request, ?string $direction): ?string
    {
        $user = $request->user();

        if ($user === null) {
            return $direction;
        }

        $allowed = FinancialTitlePermissions::allowedTypes($user);
        $requestedType = $this->titleTypeForDirection($direction);

        if ($requestedType !== null && ! in_array($requestedType, $allowed, true)) {
            if ($request->input('direction') !== null) {
                abort(403);
            }

            $direction = null;
        }

        if ($direction === null && count($allowed) === 1) {
            return $allowed[0] === FinancialTitleType::Payable ? 'payable' : 'receivable';
        }

        return $direction;
    }

    private function indexRoute(): string
    {
        $direction = session('financial_titles_direction');

        return match ($direction) {
            'receivable' => 'financial.titles.receivable',
            'payable' => 'financial.titles.payable',
            default => 'financial.titles.index',
        };
    }
}
