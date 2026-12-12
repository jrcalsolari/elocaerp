<?php

namespace App\Http\Controllers\Financial;

use App\Cnab\BankCapabilityRegistry;
use App\Enums\BankSlipStatus;
use App\Enums\CnabRemittanceMovement;
use App\Enums\EntityType;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Financial\ProcessCnabReturnRequest;
use App\Http\Requests\Financial\StoreCnabRemittanceRequest;
use App\Models\BankSlip;
use App\Models\CnabFile;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Services\Cnab\BankSlipGenerationService;
use App\Services\Cnab\CnabRemittanceService;
use App\Services\Cnab\CnabReturnService;
use App\Services\PrintLayouts\Assemblers\BoletoAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Status\StatusService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\ListQuery;
use App\Support\Storage\UserFileStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BoletoController extends Controller
{
    use ExportsCatalogList;

    public function __construct(
        private readonly BankSlipGenerationService $slipGeneration,
        private readonly CnabRemittanceService $remittanceService,
        private readonly CnabReturnService $returnService,
    ) {}

    public function index(Request $request): Response|View|\Illuminate\Http\Response
    {
        if ($request->boolean('print')) {
            return $this->printTitles($request);
        }

        Gate::authorize('viewAny', BankSlip::class);

        $query = BankSlip::query()
            ->with([
                'financialTitle:id,description,amount,due_date,status,partner_id',
                'financialTitle.partner:id,name',
                'financialAccount:id,name,bank_code',
            ])
            ->when($request->filled('pending_write_off'), fn ($q) => $q->where('status', BankSlipStatus::WriteOffPending))
            ->when($request->filled('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->filled('bank_code'), fn ($q) => $q->whereHas(
                'financialAccount',
                fn ($account) => $account->where('bank_code', $request->input('bank_code')),
            ));

        $ids = collect(explode(',', (string) $request->input('ids', '')))->filter();

        if ($ids->isNotEmpty() && ! $request->has('page')) {
            $query->whereIn('financial_title_id', $ids);
        }

        return Inertia::render('Financial/Boletos/Index', [
            'items' => ListQuery::paginate($query, $request, [
                'our_number',
                'status',
                'created_at',
            ], 'created_at', 'desc'),
            'filters' => ListQuery::filters($request, $request->only(['status', 'pending_write_off', 'bank_code'])),
            'accounts' => FinancialAccount::query()
                ->where('cnab_enabled', true)
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'bank_code']),
            'bankCapabilities' => array_values(BankCapabilityRegistry::all()),
            'selectedIds' => $ids->values()->all(),
            'statusOptions' => app(StatusService::class)->getDefinitions(EntityType::BankSlip)
                ->map(fn ($status) => ['value' => $status->key, 'label' => $status->label])
                ->values(),
            'exportConfig' => CatalogListExportPresenter::config('financial-boletos'),
        ]);
    }

    public function storeRemittance(StoreCnabRemittanceRequest $request): RedirectResponse
    {
        Gate::authorize('remit', BankSlip::class);

        $account = FinancialAccount::query()->findOrFail($request->validated('financial_account_id'));
        $movement = CnabRemittanceMovement::from($request->validated('movement', '01'));

        $slips = BankSlip::query()
            ->whereIn('id', $request->validated('bank_slip_ids'))
            ->get();

        $file = $this->remittanceService->generate($account, $slips, $movement);

        return back()->with('success', "Remessa {$file->original_name} gerada com {$file->items_count} boleto(s).");
    }

    public function processReturn(ProcessCnabReturnRequest $request): RedirectResponse
    {
        Gate::authorize('processReturn', BankSlip::class);

        $account = FinancialAccount::query()->findOrFail($request->validated('financial_account_id'));

        $this->returnService->processUpload($account, $request->file('return_file'));

        return back()->with('success', 'Arquivo de retorno processado.');
    }

    public function downloadRemittance(CnabFile $cnabFile): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('download', $cnabFile);

        return UserFileStorage::download($cnabFile->storage_path, $cnabFile->original_name);
    }

    public function carnes(Request $request): View|\Illuminate\Http\Response
    {
        return $this->legacyPrint($request, PrintDocumentType::Carne);
    }

    private function printTitles(Request $request): View|\Illuminate\Http\Response
    {
        return $this->legacyPrint($request, PrintDocumentType::Boleto);
    }

    private function legacyPrint(Request $request, PrintDocumentType $documentType): View|\Illuminate\Http\Response
    {
        $ids = collect(explode(',', (string) $request->input('ids', '')))
            ->filter()
            ->values()
            ->all();

        $titles = $ids === []
            ? collect()
            : FinancialTitle::query()
                ->with(['partner.addresses', 'paymentMethod.financialAccount'])
                ->whereIn('id', $ids)
                ->orderBy('due_date')
                ->get();

        foreach ($titles as $title) {
            if ($this->slipGeneration->canGenerate($title)) {
                $this->slipGeneration->ensureCurrentSlip($title);
            }
        }

        $titles->each(fn (FinancialTitle $title) => $title->load('bankSlips'));

        $printLayouts = app(PrintLayoutService::class);
        $renderer = app(PrintLayoutHtmlRenderer::class);
        $pdfRenderer = app(PrintLayoutPdfRenderer::class);
        $assembler = app(BoletoAssembler::class);
        $layout = $printLayouts->defaultFor($documentType, $request->query('layout'));

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromTitles($titles),
            $renderer,
            $pdfRenderer,
        );
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'financial-boletos');
    }
}
