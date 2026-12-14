<?php

namespace App\Http\Controllers\Financial;

use App\Enums\FinancialTitleType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Financial\BulkReverseSettlementsRequest;
use App\Http\Requests\Financial\BulkSettleFinancialTitlesRequest;
use App\Http\Requests\Financial\ReverseSettlementRequest;
use App\Http\Requests\Financial\StoreSettlementRequest;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\PaymentMethod;
use App\Services\Financial\SettlementService;
use App\Services\Financial\SettlementSummaryService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Authorization\FinancialTitlePermissions;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Financial\SettlementFormDefaults;
use App\Support\Http\FinancialSettlementListSearch;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Tql\FinancialSettlementTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettlementController extends Controller
{
    use ExportsCatalogList;

    public function __construct(
        private readonly SettlementService $settlementService,
        private readonly SettlementSummaryService $summaryService,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = TqlRelationValues::enrichFinancialSettlementFields(FinancialSettlementTqlFields::definitions());
        $query = FinancialSettlement::query()->with([
            'title:id,description,type,partner_id,amount,paid_amount,due_date,status',
            'title.partner:id,name,document',
            'financialAccount:id,name',
            'paymentMethod:id,name',
            'reversal:id,financial_settlement_id,reason,reversed_at',
        ]);

        $allowedTypes = FinancialTitlePermissions::allowedTypes($request->user());

        if (count($allowedTypes) < count(FinancialTitleType::cases())) {
            $query->whereHas('title', fn ($titleQuery) => $titleQuery->whereIn(
                'type',
                array_map(fn (FinancialTitleType $type) => $type->value, $allowedTypes),
            ));
        }

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            FinancialSettlementTqlFields::labels(),
        );
        FinancialSettlementListSearch::apply($query, $request);

        $summary = $this->summaryService->summarize(clone $query);
        $summary['trends'] = $this->summaryService->trends(clone $query);
        $this->summaryService->applyCardFilter($query, $request->input('summary_card'));

        $valueSummary = ListMoneySummary::make(clone $query, [
            'amount' => 'Valor',
        ], 'baixas');

        return Inertia::render('Financial/Settlements/Index', [
            'items' => ListQuery::paginate(
                $query,
                $request,
                ['financial_title_id', 'financial_account_id', 'payment_method_id', 'amount', 'settled_at', 'created_at'],
                'created_at',
                'desc',
            ),
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('financial-settlements'),
            'openTitles' => FinancialTitle::query()
                ->whereIn('status', ['open', 'partial'])
                ->with(SettlementFormDefaults::eagerLoads())
                ->orderBy('due_date')
                ->limit(50)
                ->get(['id', 'description', 'type', 'amount', 'paid_amount', 'due_date', 'payment_method_id'])
                ->each(fn (FinancialTitle $title) => SettlementFormDefaults::apply($title)),
            'financialAccounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'financial_account_id']),
            'valueSummary' => $valueSummary,
            'summary' => $summary,
        ]);
    }

    public function store(StoreSettlementRequest $request): RedirectResponse
    {
        $title = FinancialTitle::query()->findOrFail($request->validated('financial_title_id'));
        $this->authorize('settle', $title);

        $this->settlementService->settle($title, $request->safe()->except('financial_title_id'));

        return back()->with('success', 'Baixa registrada.');
    }

    public function bulkStore(BulkSettleFinancialTitlesRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $titleIds = $data['ids'];
        unset($data['ids']);

        $titles = FinancialTitle::query()
            ->whereIn('id', $titleIds)
            ->whereIn('status', ['open', 'partial'])
            ->get();

        $titles->each(fn (FinancialTitle $title) => $this->authorize('settle', $title));

        foreach ($titles as $title) {
            $this->settlementService->settle($title, array_merge($data, [
                'amount' => $title->remainingAmount(),
            ]));
        }

        return back()->with('success', 'Baixas registradas.');
    }

    public function reverse(FinancialSettlement $financialSettlement, ReverseSettlementRequest $request): RedirectResponse
    {
        $this->authorize('settle', $financialSettlement->title()->firstOrFail());

        try {
            $this->settlementService->reverse($financialSettlement, $request->validated('reason'));
        } catch (\InvalidArgumentException $e) {
            // QA2-FIN-006: a recusa aparece como aviso na tela, além do erro no campo.
            return back()->with('error', $e->getMessage())->withErrors(['reverse' => $e->getMessage()]);
        }

        return back()->with('success', 'Baixa estornada.');
    }

    public function bulkReverse(BulkReverseSettlementsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $reason = $data['reason'] ?? 'Estorno em lote';

        $titles = FinancialTitle::query()
            ->whereIn('id', $data['ids'])
            ->whereIn('status', ['paid', 'partial'])
            ->with(['settlements' => fn ($query) => $query->whereDoesntHave('reversal')])
            ->get();

        $titles->each(fn (FinancialTitle $title) => $this->authorize('settle', $title));

        try {
            $result = $this->settlementService->reverseTitlesSettlements($titles, $reason);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage())->withErrors(['reverse' => $e->getMessage()]);
        }

        // QA2-X-022: a mensagem diz quantas baixas foram estornadas e quantos títulos ficaram de fora.
        $selected = count(array_unique($data['ids']));
        $skipped = max(0, $selected - $result['titles_reversed']);

        if ($result['reversed'] === 0) {
            $message = $selected === 1
                ? 'Nenhuma baixa para estornar: o título selecionado não tem baixa ativa.'
                : 'Nenhuma baixa para estornar: os títulos selecionados não têm baixa ativa.';

            return back()->with('error', $message)->withErrors(['reverse' => $message]);
        }

        $types = $titles->filter(fn (FinancialTitle $title) => $title->settlements->isNotEmpty())->pluck('type')->unique();
        $noun = match (true) {
            $types->count() === 1 && $types->first() === FinancialTitleType::Payable => ['pagamento estornado', 'pagamentos estornados'],
            $types->count() === 1 && $types->first() === FinancialTitleType::Receivable => ['recebimento estornado', 'recebimentos estornados'],
            default => ['baixa estornada', 'baixas estornadas'],
        };

        $message = $result['reversed'].' '.($result['reversed'] === 1 ? $noun[0] : $noun[1]).'.';

        if ($skipped > 0) {
            $message .= $skipped === 1
                ? ' 1 título sem baixa ativa foi ignorado.'
                : " {$skipped} títulos sem baixa ativa foram ignorados.";
        }

        return back()->with('success', ucfirst($message));
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'financial-settlements');
    }
}
