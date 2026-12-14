<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\EntityType;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\RedirectsAfterFiscalEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fiscal\CancelFiscalDocumentRequest;
use App\Http\Requests\Fiscal\CorrectFiscalDocumentRequest;
use App\Http\Requests\Fiscal\InutilizeFiscalDocumentRequest;
use App\Http\Requests\Fiscal\StoreFiscalDocumentRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentEvent;
use App\Models\Partner;
use App\Services\Commercial\CommercialDocumentSummaryService;
use App\Services\Fiscal\FiscalDocumentDashboard;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalEmissionReadinessService;
use App\Services\Fiscal\FiscalEventResponseParser;
use App\Services\Fiscal\FiscalEventService;
use App\Services\Fiscal\FiscalReportingService;
use App\Services\Fiscal\NfeDaeventoService;
use App\Services\Fiscal\NfeDanfeService;
use App\Services\Operation\PurchaseFromXmlImportService;
use App\Services\PrintLayouts\Assemblers\FiscalAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Activation\ActivationOperationalScope;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FiscalDocumentController extends Controller
{
    use ExportsCatalogList;
    use RedirectsAfterFiscalEvent;

    public function __construct(
        private readonly FiscalDocumentService $fiscalDocumentService,
        private readonly FiscalEventService $fiscalEventService,
        private readonly FiscalReportingService $fiscalReportingService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, FiscalDocumentDashboard $dashboard, StatusService $statuses): Response
    {
        $fields = TqlRelationValues::enrichFiscalDocumentFields(FiscalDocumentTqlFields::definitions());
        $fields['type']['values'] = [
            ['id' => 'rental_invoice', 'name' => 'Fatura de locação'],
            ['id' => 'nfse', 'name' => 'NFS-e'],
            ['id' => 'nfe', 'name' => 'NF-e'],
            ['id' => 'nfce', 'name' => 'NFC-e'],
            ['id' => 'nf_purchase', 'name' => 'NF de compra'],
        ];
        $fields['status']['values'] = $statuses->tqlCatalog(EntityType::FiscalDocument);

        $query = FiscalDocument::query()->with([
            'partner:id,name',
            'branch:id,name',
        ]);

        if ($this->fiscalIndexShowsOperationalOnly($request)) {
            ActivationOperationalScope::excludeActivationImport($query);
        }

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            FiscalDocumentTqlFields::labels(),
            ['number', 'access_key'],
        );

        $summaryService = app(CommercialDocumentSummaryService::class);
        $summary = $summaryService->summarizeAndFilter($query, $request->input('summary_card'), EntityType::FiscalDocument);

        $valueSummary = ListMoneySummary::make(clone $query, [
            'subtotal' => 'Subtotal',
            'tax_total' => 'Impostos',
            'total' => 'Total',
        ], 'documentos');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::FiscalDocument),
            ['type', 'status', 'number', 'partner_id', 'branch_id', 'issue_date', 'total', 'created_at'],
            moneyColumns: ['total' => 'Total'],
        );

        return Inertia::render('Fiscal/Documents/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'summary' => $summary,
            'dashboard' => $dashboard->overview(),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'modalProps' => $this->resolveModalProps($request),
            'exportConfig' => CatalogListExportPresenter::config('fiscal-documents'),
            'valueSummary' => $valueSummary,
        ]);
    }

    /**
     * A listagem operacional não mistura o histórico importado pelo ativador.
     * Busca, filtro de importados ou o card correspondente trazem esses documentos.
     */
    private function fiscalIndexShowsOperationalOnly(Request $request): bool
    {
        if (trim((string) $request->input('search', '')) !== '') {
            return false;
        }

        if (trim((string) $request->input('summary_card', '')) === 'imported') {
            return false;
        }

        return ! str_contains(strtolower((string) $request->input('tql', '')), 'imported');
    }

    public function create(Request $request): Response|RedirectResponse
    {
        abort(403, 'Crie o documento fiscal faturando a venda, ordem de serviço ou importando XML na compra.');
    }

    public function store(StoreFiscalDocumentRequest $request): RedirectResponse
    {
        abort(403, 'Crie o documento fiscal faturando a venda, ordem de serviço ou importando XML na compra.');
    }

    public function danfe(FiscalDocument $fiscalDocument, NfeDanfeService $danfeService): \Symfony\Component\HttpFoundation\Response
    {
        return $danfeService->toResponse($fiscalDocument);
    }

    public function xml(FiscalDocument $fiscalDocument, NfeDanfeService $danfeService): \Symfony\Component\HttpFoundation\Response
    {
        try {
            return $danfeService->xmlResponse($fiscalDocument);
        } catch (\InvalidArgumentException $exception) {
            return response($exception->getMessage(), 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    public function print(
        FiscalDocument $fiscalDocument,
        NfeDanfeService $danfeService,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        FiscalAssembler $assembler,
    ): View|\Symfony\Component\HttpFoundation\Response {
        if ($danfeService->supports($fiscalDocument)) {
            return $danfeService->toResponse($fiscalDocument);
        }

        if ($fiscalDocument->status !== 'authorized') {
            abort(404, 'Somente documentos autorizados podem ser impressos.');
        }

        $layout = $printLayouts->defaultFor(
            PrintDocumentType::Fiscal,
            request()->query('layout'),
        );

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromDocument($fiscalDocument),
            $renderer,
            $pdfRenderer,
        );
    }

    public function emit(FiscalDocument $fiscalDocument): RedirectResponse
    {
        $this->authorize('fiscal.documents.emit');

        if ($fiscalDocument->status === 'authorized') {
            return back()->with('error', 'Documento já autorizado.');
        }

        $document = $this->fiscalDocumentService->emit($fiscalDocument);

        if ($document->status === 'rejected') {
            return back()->with('error', $document->status_message ?: 'A SEFAZ rejeitou a nota.');
        }

        if ($document->status === 'pending' && filled($document->status_message)) {
            return back()->with('success', $document->status_message);
        }

        return back()->with('success', 'Transmissão fiscal iniciada.');
    }

    public function consult(FiscalDocument $fiscalDocument): RedirectResponse
    {
        $this->authorize('fiscal.documents.view');

        $this->fiscalDocumentService->consult($fiscalDocument);

        return back()->with('success', 'Consulta SEFAZ/ADN realizada.');
    }

    public function correction(CorrectFiscalDocumentRequest $request, FiscalDocument $fiscalDocument): RedirectResponse
    {
        $this->authorize('fiscal.documents.correct');
        $validated = $request->validated();

        try {
            $event = $this->fiscalEventService->registerCorrection($fiscalDocument, $validated['correction']);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return $this->redirectAfterCce($event);
    }

    public function retryCorrection(
        Request $request,
        FiscalDocument $fiscalDocument,
        FiscalDocumentEvent $event,
    ): RedirectResponse {
        $this->authorize('fiscal.documents.correct');

        if ($event->fiscal_document_id !== $fiscalDocument->id) {
            abort(404);
        }

        $validated = $request->validate([
            'correction' => ['required', 'string', 'min:15', 'max:1000'],
        ]);

        try {
            $event = $this->fiscalEventService->retryCorrection($event, $validated['correction']);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return $this->redirectAfterCce($event);
    }

    public function printEvent(
        FiscalDocument $fiscalDocument,
        FiscalDocumentEvent $event,
        NfeDaeventoService $daeventoService,
    ): \Illuminate\Http\Response {
        $this->authorize('fiscal.documents.view');

        if ($event->fiscal_document_id !== $fiscalDocument->id) {
            abort(404);
        }

        $event->loadMissing('fiscalDocument.branch');

        app(FiscalEventResponseParser::class)->repairFromStoredXml($event);
        $event->refresh()->loadMissing('fiscalDocument.branch');

        return $daeventoService->toResponse($event);
    }

    public function cancel(CancelFiscalDocumentRequest $request, FiscalDocument $fiscalDocument): RedirectResponse
    {
        $this->authorize('fiscal.documents.cancel');
        $validated = $request->validated();

        $event = $this->fiscalEventService->registerCancellation($fiscalDocument, $validated['reason']);

        return $this->redirectAfterCancellation($event);
    }

    public function inutilize(InutilizeFiscalDocumentRequest $request, FiscalDocument $fiscalDocument): RedirectResponse
    {
        $this->authorize('fiscal.documents.inutilize');
        $validated = $request->validated();

        try {
            $this->fiscalEventService->registerInutilization(
                $fiscalDocument,
                $validated['justification'],
                $validated['series'] ?? null,
                isset($validated['n_ini']) ? (int) $validated['n_ini'] : null,
                isset($validated['n_fin']) ? (int) $validated['n_fin'] : null,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['justification' => $exception->getMessage()]);
        }

        return back()->with('success', 'Inutilização registrada.');
    }

    public function importXml(Request $request, PurchaseFromXmlImportService $importService): RedirectResponse
    {
        $this->authorize('fiscal.documents.view');

        $validated = $request->validate([
            'xml' => ['required_without:xml_file', 'string', 'max:5242880'],
            'xml_file' => ['required_without:xml', 'file', 'extensions:xml', 'max:5120'],
        ]);

        $xml = $validated['xml'] ?? $request->file('xml_file')->getContent();

        try {
            $purchase = $importService->import($xml);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['xml' => $exception->getMessage()]);
        }

        return redirect()
            ->route('operation.purchases.index')
            ->with('workspace_modal', [
                'type' => 'show-purchase',
                'recordId' => $purchase->id,
                'data' => [],
            ])
            ->with('success', "Compra {$purchase->number} importada da NF-e.");
    }

    public function withholdingReport(Request $request): Response
    {
        $report = $this->fiscalReportingService->withholdingReport(
            $request->input('from'),
            $request->input('until'),
        );

        return Inertia::render('Fiscal/Reports/Withholdings', [
            'report' => $report,
            'filters' => $request->only(['from', 'until']),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveModalProps(Request $request): ?array
    {
        return match ($request->input('_modal')) {
            'show-fiscal', 'show' => $this->resolveShowModalProps($request),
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

        $document = FiscalDocument::query()
            ->with([
                'items.taxes',
                'partner:id,name',
                'branch:id,name,trade_name,phone,email,address',
                'commercialDocument:id,number,type',
                'events' => fn ($query) => $query->orderByDesc('created_at'),
            ])
            ->find($recordId);

        if (! $document) {
            return null;
        }

        $eventParser = app(FiscalEventResponseParser::class);
        foreach ($document->events as $event) {
            $eventParser->repairFromStoredXml($event);
        }
        $document->load([
            'events' => fn ($query) => $query->orderByDesc('created_at'),
        ]);

        return [
            'fiscalDocument' => $document,
            'canPrintDanfe' => app(NfeDanfeService::class)->supports($document),
            // QA2-COM-056: o aviso de certificado do monitor usa a filial emissora do documento.
            'fiscalReadiness' => app(FiscalEmissionReadinessService::class)->summaryForDocumentBranch($document->branch_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createFormProps(): array
    {
        return [
            'documents' => CommercialDocument::query()
                ->with(['parties' => fn ($query) => $query->whereIn('role', ['customer', 'client', 'supplier'])])
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'number', 'type', 'total', 'branch_id', 'issue_date']),
            'partners' => Partner::query()->where('is_client', true)->orderBy('name')->limit(50)->get(['id', 'name']),
            'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'commercial_document_id' => request('commercial_document_id'),
                'type' => 'nfe',
            ],
        ];
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'fiscal-documents');
    }
}
