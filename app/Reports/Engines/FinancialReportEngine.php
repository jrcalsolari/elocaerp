<?php

namespace App\Reports\Engines;

use App\Enums\FinancialTitleType;
use App\Models\CashFlowEntry;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportEntityContext;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Export\FinancialTitleListExportColumns;
use App\Support\Tql\FinancialTitleTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinancialReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'financial';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $preset = (string) $definition->option('preset', 'extrato');

        return match ($preset) {
            'extrato' => $this->extrato($definition, $filters, $visibleColumns),
            'contas_pagar' => $this->titles($definition, $filters, $visibleColumns, FinancialTitleType::Payable),
            'contas_receber' => $this->titles($definition, $filters, $visibleColumns, FinancialTitleType::Receivable),
            'centro_custos' => $this->costCenters($definition, $filters, $visibleColumns),
            'plano_contas' => $this->chartOfAccounts($definition, $filters, $visibleColumns),
            'contas_bancarias' => $this->bankAccounts($definition, $filters, $visibleColumns),
            'baixas' => $this->settlements($definition, $filters, $visibleColumns),
            default => $this->titles($definition, $filters, $visibleColumns),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function settlements(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FinancialSettlement::query()
            ->with([
                'title:id,description,type,partner_id',
                'title.partner:id,name',
                'financialAccount:id,name',
                'paymentMethod:id,name',
            ]);

        $this->applyDateRange($query, $filters, 'settled_at');

        if (filled($filters['partner_id'] ?? null)) {
            $query->whereHas('title', fn (Builder $q) => $q->where('partner_id', $filters['partner_id']));
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'settled_at', 'desc');

        $settlements = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $settlements->map(function (FinancialSettlement $settlement) {
            $title = $settlement->title;

            return [
                'settled_at' => $this->formatDate($settlement->settled_at),
                'title' => $title?->description,
                'partner' => $title?->partner?->name,
                'type' => $title?->type instanceof FinancialTitleType ? $title->type->label() : $title?->type,
                'financial_account' => $settlement->financialAccount?->name,
                'payment_method' => $settlement->paymentMethod?->name,
                'amount' => $this->formatMoney($settlement->amount),
                'notes' => $settlement->notes,
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_amount' => $this->formatMoney($settlements->sum('amount')),
            ],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function extrato(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $titleQuery = FinancialTitle::query()
            ->with([
                'partner:id,name,document',
                'chartOfAccount:id,name',
                'paymentMethod:id,name',
                'costCenter:id,name',
            ]);

        $this->applyDateRange($titleQuery, $filters, 'issue_date');

        if (($filters['status'] ?? []) !== []) {
            $titleQuery->whereIn('status', $filters['status']);
        }

        if (filled($filters['partner_id'] ?? null)) {
            $titleQuery->where('partner_id', $filters['partner_id']);
        }

        if (($filters['chart_of_account_id'] ?? []) !== []) {
            $titleQuery->whereIn('chart_of_account_id', $filters['chart_of_account_id']);
        }

        if (($filters['cost_center_id'] ?? []) !== []) {
            $titleQuery->whereIn('cost_center_id', $filters['cost_center_id']);
        }

        $titles = $titleQuery->orderBy('issue_date')->limit((int) ($filters['per_page'] ?? 200))->get();

        $settlementQuery = FinancialSettlement::query()
            ->with(['title.partner:id,name,document', 'title.chartOfAccount:id,name', 'financialAccount:id,name']);

        $this->applyDateRange($settlementQuery, $filters, 'settled_at');
        $settlements = $settlementQuery->orderBy('settled_at')->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = [];

        foreach ($titles as $title) {
            $isIn = $title->type === FinancialTitleType::Receivable;
            $rows[] = [
                'code' => $title->uuid,
                'partner' => $title->partner?->name,
                'document' => $title->partner?->document,
                'description' => $title->description,
                'chart_of_account' => $title->chartOfAccount?->name,
                'payment_method' => $title->paymentMethod?->name,
                'financial_account' => null,
                'entry_date' => $this->formatDate($title->issue_date),
                'due_date' => $this->formatDate($title->due_date),
                'competence_date' => $this->formatDate($title->competence_date),
                'cost_center' => $title->costCenter?->name,
                'status' => $title->status,
                'amount_in' => $isIn ? $this->formatMoney($title->amount) : null,
                'amount_out' => ! $isIn ? $this->formatMoney($title->amount) : null,
                'amount' => $this->formatMoney($title->amount),
                'branch' => null,
            ];
        }

        if ($filters['include_transfers'] ?? false) {
            $cashQuery = CashFlowEntry::query()->with(['chartOfAccount:id,name', 'financialAccount:id,name']);
            $this->applyDateRange($cashQuery, $filters, 'entry_date');
            foreach ($cashQuery->get() as $entry) {
                $isIn = $entry->type === 'in';
                $rows[] = [
                    'code' => (string) $entry->id,
                    'partner' => null,
                    'document' => null,
                    'description' => $entry->description,
                    'chart_of_account' => $entry->chartOfAccount?->name,
                    'payment_method' => null,
                    'financial_account' => $entry->financialAccount?->name,
                    'entry_date' => $this->formatDate($entry->entry_date),
                    'due_date' => null,
                    'competence_date' => null,
                    'cost_center' => null,
                    'status' => 'Realizado',
                    'amount_in' => $isIn ? $this->formatMoney($entry->amount) : null,
                    'amount_out' => ! $isIn ? $this->formatMoney($entry->amount) : null,
                    'amount' => $this->formatMoney($entry->amount),
                    'branch' => null,
                ];
            }
        }

        foreach ($settlements as $settlement) {
            $title = $settlement->title;
            if (! $title) {
                continue;
            }
            $isIn = $title->type === FinancialTitleType::Receivable;
            $rows[] = [
                'code' => 'S-'.$settlement->id,
                'partner' => $title->partner?->name,
                'document' => $title->partner?->document,
                'description' => 'Baixa: '.($title->description ?? ''),
                'chart_of_account' => $title->chartOfAccount?->name,
                'payment_method' => null,
                'financial_account' => $settlement->financialAccount?->name,
                'entry_date' => $this->formatDate($settlement->settled_at),
                'due_date' => $this->formatDate($title->due_date),
                'competence_date' => $this->formatDate($title->competence_date),
                'cost_center' => null,
                'status' => 'Baixado',
                'amount_in' => $isIn ? $this->formatMoney($settlement->amount) : null,
                'amount_out' => ! $isIn ? $this->formatMoney($settlement->amount) : null,
                'amount' => $this->formatMoney($settlement->amount),
                'branch' => null,
            ];
        }

        $inTotal = collect($rows)->sum(fn (array $r) => (float) str_replace(['.', ','], ['', '.'], (string) ($r['amount_in'] ?? 0)));
        $outTotal = collect($rows)->sum(fn (array $r) => (float) str_replace(['.', ','], ['', '.'], (string) ($r['amount_out'] ?? 0)));

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'entries' => $this->formatMoney($inTotal),
                'exits' => $this->formatMoney($outTotal),
                'balance' => $this->formatMoney($inTotal - $outTotal),
            ],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function titles(
        ReportDefinition $definition,
        array $filters,
        array $visibleColumns,
        ?FinancialTitleType $type = null,
    ): ReportResult {
        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = FinancialTitleListExportColumns::definitions();
        }

        $context = ReportEntityContext::forDefinition($definition);
        $customFieldColumns = app(EntityCustomFieldColumns::class);
        $tqlFields = TqlRelationValues::enrichFinancialTitleFields(
            $customFieldColumns->tqlFields(
                $context['entity'],
                FinancialTitleTqlFields::definitions(),
                $context['scope'],
            ),
        );

        $query = FinancialTitle::query()
            ->with([
                'partner' => fn ($q) => $q->with(Partner::listEagerLoads()),
                'chartOfAccount:id,name',
                'paymentMethod:id,name',
                'costCenter:id,name',
                'commercialDocument:id,number,total,status,issue_date',
                'fiscalDocument:id,number',
            ]);

        if ($type !== null) {
            $query->where('type', $type);
        }

        $this->applyDateRange($query, $filters, 'due_date');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (filled($filters['amount_min'] ?? null)) {
            $query->where('amount', '>=', $filters['amount_min']);
        }

        if (filled($filters['amount_max'] ?? null)) {
            $query->where('amount', '<=', $filters['amount_max']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', $tqlFields);

        $totalRows = (clone $query)->count();
        $totalAmount = (float) (clone $query)->sum('amount');
        $totalPaid = (float) (clone $query)->sum('paid_amount');

        $this->applyReportQuerySort($query, $definition, $filters, 'due_date', 'asc');

        $titles = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $catalogKeys = $this->catalogColumnKeys($columns);
        $cfHelper = app(EntityCustomFieldColumns::class);

        $rows = $titles->map(function (FinancialTitle $title) use ($catalogKeys, $cfHelper) {
            $row = FinancialTitleListExportColumns::mapRow($title, $catalogKeys);
            foreach ($catalogKeys as $key) {
                if (str_starts_with($key, 'cf_')) {
                    $row[$key] = $cfHelper->mapCell($title->custom_fields, $key);
                }
            }

            return $row;
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => $totalRows,
                'total_amount' => $this->formatMoney($totalAmount),
                'total_paid' => $this->formatMoney($totalPaid),
            ],
            $filters,
            ['totalRows' => $totalRows],
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function costCenters(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CashFlowEntry::query()->with('costCenter:id,name');
        $this->applyDateRange($query, $filters, 'entry_date');

        $grouped = $query->get()->groupBy('cost_center_id');

        $rows = $grouped->map(function (Collection $entries, $costCenterId) {
            $in = (float) $entries->where('type', 'in')->sum('amount');
            $out = (float) $entries->where('type', 'out')->sum('amount');

            return [
                'cost_center' => $entries->first()?->costCenter?->name ?? 'Sem centro',
                'entries' => $this->formatMoney($in),
                'exits' => $this->formatMoney($out),
                'balance' => $this->formatMoney($in - $out),
            ];
        })->values()->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function chartOfAccounts(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CashFlowEntry::query()->with('chartOfAccount:id,name,code');
        $this->applyDateRange($query, $filters, 'entry_date');

        $grouped = $query->get()->groupBy('chart_of_account_id');

        $rows = $grouped->map(function (Collection $entries) {
            $in = (float) $entries->where('type', 'in')->sum('amount');
            $out = (float) $entries->where('type', 'out')->sum('amount');
            $account = $entries->first()?->chartOfAccount;

            return [
                'chart_of_account' => $account ? "{$account->code} — {$account->name}" : 'Sem plano',
                'entries' => $this->formatMoney($in),
                'exits' => $this->formatMoney($out),
                'balance' => $this->formatMoney($in - $out),
            ];
        })->values()->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function bankAccounts(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CashFlowEntry::query()->with('financialAccount:id,name');
        $this->applyDateRange($query, $filters, 'entry_date');

        if (($filters['financial_account_id'] ?? []) !== []) {
            $query->whereIn('financial_account_id', $filters['financial_account_id']);
        }

        $grouped = $query->get()->groupBy('financial_account_id');

        $rows = $grouped->map(function (Collection $entries) {
            $in = (float) $entries->where('type', 'in')->sum('amount');
            $out = (float) $entries->where('type', 'out')->sum('amount');

            return [
                'account' => $entries->first()?->financialAccount?->name ?? 'Sem conta',
                'entries' => $this->formatMoney($in),
                'exits' => $this->formatMoney($out),
                'balance' => $this->formatMoney($in - $out),
            ];
        })->values()->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }
}
