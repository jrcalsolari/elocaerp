<?php

namespace App\Reports\Engines;

use App\Models\CommercialDocumentParty;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Support\Facades\DB;

class RankingReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'ranking';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocumentParty::query()
            ->select([
                'partner_id',
                DB::raw('COUNT(DISTINCT commercial_document_id) as orders_count'),
                DB::raw('SUM(commercial_documents.total) as total_value'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_parties.commercial_document_id')
            ->join('partners', 'partners.id', '=', 'commercial_document_parties.partner_id')
            ->where('commercial_document_parties.role', 'customer')
            ->where('commercial_documents.type', 'sale')
            ->whereNull('commercial_documents.deleted_at')
            ->groupBy('partner_id', 'partners.name', 'partners.document');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '<=', $filters['date_to']);
        }

        if (($filters['branch_ids'] ?? []) !== []) {
            $query->whereIn('commercial_documents.branch_id', $filters['branch_ids']);
        }

        $ranked = $query
            ->addSelect('partners.name as customer', 'partners.document as document')
            ->orderByDesc('total_value')
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $rows = [];
        $rank = 1;
        foreach ($ranked as $row) {
            $rows[] = [
                'rank' => $rank++,
                'customer' => $row->customer,
                'document' => $row->document,
                'orders_count' => (int) $row->orders_count,
                'total_value' => $this->formatMoney($row->total_value),
                'quantity' => null,
            ];
        }

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_value' => $this->formatMoney($ranked->sum('total_value')),
            ],
            $filters,
        );
    }
}
