<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Services\Commercial\CommercialListDashboard;
use App\Services\Fiscal\ContractService;
use App\Services\PrintLayouts\Assemblers\CommercialAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\CommercialDocumentListSearch;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\RentalTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    use ExportsCatalogList, ResolvesListModalProps;

    public function __construct(
        private readonly ContractService $contractService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, CommercialListDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommercialDocumentFields(RentalTqlFields::definitions());
        $fields['status']['values'] = app(StatusService::class)->tqlCatalog(EntityType::Rental);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->with('branch:id,name');

        CommercialDocumentListSearch::apply($query, $request);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            RentalTqlFields::labels(),
        );

        $valueSummary = ListMoneySummary::make(clone $query, [
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'total' => 'Valor',
        ], 'contratos');

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Rental),
            ['number', 'status', 'branch_id', 'start_date', 'end_date', 'created_at'],
            moneyColumns: ['total' => 'Valor'],
        );

        return Inertia::render('Fiscal/Contracts/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'modalProps' => $this->resolveListModalProps(
                $request,
                CommercialDocument::class,
                fn () => ['contract' => null],
                fn (CommercialDocument $contract) => $this->showPayload($contract),
            ),
            'exportConfig' => CatalogListExportPresenter::config('fiscal-contracts'),
            'valueSummary' => $valueSummary,
            'dashboard' => $dashboard->contracts(),
        ]);
    }

    public function show(CommercialDocument $contract): Response
    {
        return Inertia::render('Fiscal/Contracts/Show', $this->showPayload($contract));
    }

    public function print(
        CommercialDocument $contract,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        CommercialAssembler $assembler,
    ): View|\Illuminate\Http\Response {
        $template = ContractTemplate::query()
            ->where('active', true)
            ->orderBy('name')
            ->first();

        $layout = $printLayouts->defaultFor(
            PrintDocumentType::Contract,
            request()->query('layout'),
        );

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromContract($contract, $template),
            $renderer,
            $pdfRenderer,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function showPayload(CommercialDocument $contract): array
    {
        $contract->load(['parties.partner']);

        $template = ContractTemplate::query()
            ->where('active', true)
            ->orderBy('name')
            ->first();

        return [
            'contract' => $contract,
            'template' => $template,
            'generatedStub' => $template
                ? $this->contractService->generateStub($template, $contract)
                : null,
            'templates' => ContractTemplate::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'fiscal-contracts');
    }
}
