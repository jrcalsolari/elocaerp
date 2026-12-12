<?php

namespace App\Reports\Engines;

use App\Models\BankSlip;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class BankSlipReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'bank_slip';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = BankSlip::query()
            ->select('bank_slips.*')
            ->leftJoin('financial_titles', 'financial_titles.id', '=', 'bank_slips.financial_title_id')
            ->with([
                'financialAccount:id,name',
                'financialTitle:id,description,due_date,amount,partner_id',
                'financialTitle.partner:id,name',
            ]);

        if (filled($filters['date_from'] ?? null) || filled($filters['date_to'] ?? null)) {
            $this->applyDateRange($query, $filters, 'financial_titles.due_date');
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('bank_slips.status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'financial_titles.due_date', 'desc');

        $slips = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $slips->map(function (BankSlip $slip) {
            $title = $slip->financialTitle;

            return [
                'our_number' => $slip->our_number,
                'document_number' => $slip->document_number,
                'title' => $title?->description,
                'partner' => $title?->partner?->name,
                'due_date' => $this->formatDate($title?->due_date),
                'amount' => $this->formatMoney($title?->amount ?? 0),
                'status' => $slip->status instanceof \BackedEnum ? $slip->status->value : $slip->status,
                'financial_account' => $slip->financialAccount?->name,
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_amount' => $this->formatMoney($slips->sum(fn (BankSlip $s) => (float) ($s->financialTitle?->amount ?? 0))),
            ],
            $filters,
        );
    }
}
