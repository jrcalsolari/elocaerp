<?php

namespace App\Http\Controllers\Fiscal;

use App\Enums\EntityType;
use App\Enums\FiscalDocumentType;
use App\Exceptions\BillingBlockedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fiscal\BulkGenerateBillingRequest;
use App\Models\BillingCycle;
use App\Services\Fiscal\BillingCalendarService;
use App\Services\Fiscal\BillingCycleSummaryService;
use App\Services\Fiscal\BillingDashboard;
use App\Services\Fiscal\BillingRecurringService;
use App\Services\Fiscal\BillingReversalService;
use App\Services\Fiscal\BillingService;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Status\StatusService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Fiscal\BillingCycleListQuery;
use App\Support\Fiscal\BillingCyclePresenter;
use App\Support\Http\AppliesBillingCycleListFilters;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billingService,
        private readonly BillingCalendarService $calendarService,
        private readonly BillingRecurringService $recurringService,
        private readonly BillingCycleSummaryService $summaryService,
        private readonly BillingReversalService $billingReversalService,
        private readonly StatusService $statuses,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql, BillingDashboard $dashboard): Response
    {
        $month = $request->input('month', now()->format('Y-m'));
        $fields = $this->fields();
        $query = BillingCycleListQuery::base();

        if ($request->filled('sort') && ! str_contains((string) $request->input('sort'), '.')) {
            $request->merge(['sort' => 'billing_cycles.'.$request->input('sort')]);
        }

        $filterValues = AppliesBillingCycleListFilters::apply($query, $request, $fields, $tql);
        $filterValues['month'] = $month;

        $summary = $this->summaryService->summarize(clone $query, $month);
        $valueSummary = ListMoneySummary::make(clone $query, [
            'amount' => 'Valor',
        ], 'ciclos');
        $calendar = $this->calendarService->calendar($month, clone $query);

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::BillingCycle),
            [
                'billing_cycles.cycle_number',
                'billing_cycles.commercial_document_id',
                'billing_cycles.period_start',
                'billing_cycles.period_end',
                'billing_cycles.due_date',
                'billing_cycles.amount',
                'billing_cycles.status',
                'billing_cycles.created_at',
                'billing_cycles.updated_at',
            ],
            'billing_cycles.due_date',
            'asc',
            transformItem: fn (BillingCycle $cycle) => BillingCyclePresenter::forList($cycle),
            moneyColumns: ['amount' => 'Valor'],
        );

        return Inertia::render('Fiscal/Billing/Index', [
            'cycles' => $split['items'],
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'summary' => $summary,
            'dashboard' => $dashboard->overview(is_string($month) ? $month : null),
            'valueSummary' => $valueSummary,
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => BillingCycleTqlFields::labels(),
            'calendar' => $calendar,
            'calendarMonth' => $month,
        ]);
    }

    public function calendar(Request $request, SimpleFieldQlService $tql): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson() && ! $request->header('X-Inertia')) {
            return redirect()->route('fiscal.billing.index', array_filter([
                'view' => 'calendar',
                'month' => $request->input('month'),
            ]));
        }

        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $fields = $this->fields();
        $query = BillingCycleListQuery::base();
        AppliesBillingCycleListFilters::apply($query, $request, $fields, $tql);

        return response()->json($this->calendarService->calendar($validated['month'], $query));
    }

    public function export(Request $request, SimpleFieldQlService $tql): StreamedResponse
    {
        $fields = $this->fields();
        $query = BillingCycleListQuery::base();
        AppliesBillingCycleListFilters::apply($query, $request, $fields, $tql);

        $filename = 'faturamento-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'ciclo', 'locacao', 'cliente', 'filial', 'periodo_inicio', 'periodo_fim',
                'gerar_em', 'vencimento', 'valor', 'situacao', 'faturavel', 'titulo',
            ]);

            $query->orderBy('billing_cycles.due_date')->chunk(100, function ($cycles) use ($handle) {
                foreach ($cycles as $cycle) {
                    $row = BillingCyclePresenter::forList($cycle);
                    fputcsv($handle, [
                        $row['cycle_number'],
                        $row['document']['number'] ?? '',
                        $row['customer']['name'] ?? '',
                        $row['document']['branch']['name'] ?? '',
                        $row['period_start'],
                        $row['period_end'],
                        $row['generate_date'],
                        $row['due_date'],
                        $row['amount'],
                        $row['status'],
                        $row['billable'] ? 'sim' : 'nao',
                        $row['financial_title']['description'] ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function processRecurring(): RedirectResponse
    {
        $stats = $this->recurringService->process();

        $message = "Processamento concluído: {$stats['cycles_created']} ciclo(s) criado(s), {$stats['invoices_generated']} fatura(s) gerada(s).";

        if ($stats['errors'] !== []) {
            return back()->with('warning', $message.' Alguns itens falharam — verifique o log.');
        }

        return back()->with('success', $message);
    }

    public function generate(BillingCycle $billingCycle): RedirectResponse
    {
        try {
            $this->billingService->generateFromCycle($billingCycle);

            return back()->with('success', 'Título financeiro gerado a partir do ciclo.');
        } catch (BillingBlockedException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function reverse(BillingCycle $billingCycle): RedirectResponse
    {
        try {
            $this->billingReversalService->reverse($billingCycle);

            return back()->with('success', 'Faturamento estornado. Ciclo disponível para faturar novamente.');
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['billing' => $exception->getMessage()]);
        }
    }

    public function emitNfse(BillingCycle $billingCycle, FiscalDocumentService $fiscalDocuments): RedirectResponse
    {
        $this->authorize('fiscal.documents.emit');

        $document = $fiscalDocuments->emitFromOrigin($billingCycle, FiscalDocumentType::Nfse);

        return back()->with('success', "NFS-e {$document->status} — transmissão iniciada.");
    }

    public function bulkGenerate(BulkGenerateBillingRequest $request): RedirectResponse
    {
        $ids = $request->validated('ids');
        $success = 0;
        $errors = [];

        foreach ($ids as $id) {
            $cycle = BillingCycle::query()->find($id);

            if (! $cycle) {
                $errors[] = "Ciclo {$id} não encontrado.";

                continue;
            }

            try {
                $this->billingService->generateFromCycle($cycle);
                $success++;
            } catch (BillingBlockedException $exception) {
                $errors[] = "Ciclo {$cycle->cycle_number}: {$exception->getMessage()}";
            }
        }

        if ($success === 0 && $errors !== []) {
            return back()->withErrors(['billing' => implode(' ', $errors)]);
        }

        $message = "{$success} ciclo(s) faturado(s).";

        if ($errors !== []) {
            return back()->with('warning', $message.' Falhas: '.implode(' ', $errors));
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, array{column: string, kind: string, values?: array, relation?: string, lookupEntity?: string}>
     */
    private function fields(): array
    {
        $fields = TqlRelationValues::enrichBillingCycleFields(BillingCycleTqlFields::definitions());
        $fields['status']['values'] = $this->statuses->tqlCatalog(EntityType::BillingCycle);

        return $fields;
    }
}
