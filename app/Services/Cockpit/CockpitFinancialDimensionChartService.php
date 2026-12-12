<?php

namespace App\Services\Cockpit;

use App\Enums\FinancialTitleType;
use App\Models\CashFlowEntry;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Financial\FinancialTitleStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CockpitFinancialDimensionChartService
{
    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topCostCentersByTitles(
        ?FinancialTitleType $type = null,
        bool $openOnly = true,
        int $days = 365,
        int $limit = 8,
    ): array {
        $from = now()->subDays($days)->toDateString();
        $titleStatus = app(FinancialTitleStatusService::class);

        $query = FinancialTitle::query()
            ->select([
                DB::raw("COALESCE(cost_centers.name, 'Sem centro de custo') as name"),
                DB::raw('SUM(financial_titles.amount) as total'),
                DB::raw('COUNT(*) as quantity'),
            ])
            ->leftJoin('cost_centers', 'cost_centers.id', '=', 'financial_titles.cost_center_id')
            ->whereNull('financial_titles.deleted_at')
            ->whereDate('financial_titles.due_date', '>=', $from);

        if ($type !== null) {
            $query->where('financial_titles.type', $type);
        }

        if ($openOnly) {
            $query->whereIn('financial_titles.status', $titleStatus->openForSettlementKeys());
        } else {
            $query->where('financial_titles.status', $titleStatus->settledStatusKey());
        }

        $query->groupBy('cost_centers.id', 'cost_centers.name');

        return $this->finalizeRows($query, $limit);
    }

    /**
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topChartOfAccountsByTitles(
        ?FinancialTitleType $type = null,
        bool $openOnly = true,
        int $days = 365,
        int $limit = 8,
    ): array {
        $from = now()->subDays($days)->toDateString();
        $titleStatus = app(FinancialTitleStatusService::class);

        $query = FinancialTitle::query()
            ->select([
                DB::raw('COALESCE('.$this->chartAccountLabelSql().", 'Sem plano de contas') as name"),
                DB::raw('SUM(financial_titles.amount) as total'),
                DB::raw('COUNT(*) as quantity'),
            ])
            ->leftJoin('chart_of_accounts', 'chart_of_accounts.id', '=', 'financial_titles.chart_of_account_id')
            ->whereNull('financial_titles.deleted_at')
            ->whereDate('financial_titles.due_date', '>=', $from);

        if ($type !== null) {
            $query->where('financial_titles.type', $type);
        }

        if ($openOnly) {
            $query->whereIn('financial_titles.status', $titleStatus->openForSettlementKeys());
        } else {
            $query->where('financial_titles.status', $titleStatus->settledStatusKey());
        }

        $query->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name');

        return $this->finalizeRows($query, $limit);
    }

    /**
     * @return array<int, array{name: string, total: float, in: float, out: float}>
     */
    public function topCostCentersByCashFlow(int $days = 90, int $limit = 8): array
    {
        $from = now()->subDays($days)->toDateString();

        $entries = CashFlowEntry::query()
            ->with('costCenter:id,name')
            ->whereDate('entry_date', '>=', $from)
            ->get()
            ->groupBy('cost_center_id');

        return $entries
            ->map(function ($group, $costCenterId) {
                $in = (float) $group->where('type', 'in')->sum('amount');
                $out = (float) $group->where('type', 'out')->sum('amount');

                return [
                    'name' => $group->first()?->costCenter?->name ?? 'Sem centro de custo',
                    'total' => round($in - $out, 2),
                    'in' => round($in, 2),
                    'out' => round($out, 2),
                    'quantity' => $group->count(),
                ];
            })
            ->sortByDesc(fn ($row) => abs($row['total']))
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, total: float, in: float, out: float}>
     */
    public function topChartOfAccountsByCashFlow(int $days = 90, int $limit = 8): array
    {
        $from = now()->subDays($days)->toDateString();

        $entries = CashFlowEntry::query()
            ->with('chartOfAccount:id,code,name')
            ->whereDate('entry_date', '>=', $from)
            ->get()
            ->groupBy('chart_of_account_id');

        return $entries
            ->map(function ($group) {
                $in = (float) $group->where('type', 'in')->sum('amount');
                $out = (float) $group->where('type', 'out')->sum('amount');
                $account = $group->first()?->chartOfAccount;

                return [
                    'name' => $account ? "{$account->code} — {$account->name}" : 'Sem plano de contas',
                    'total' => round($in - $out, 2),
                    'in' => round($in, 2),
                    'out' => round($out, 2),
                    'quantity' => $group->count(),
                ];
            })
            ->sortByDesc(fn ($row) => abs($row['total']))
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string|\BackedEnum>  $types
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topCostCentersByDocuments(array $types, int $days = 90, int $limit = 8): array
    {
        $typeValues = collect($types)->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : $type)->all();
        $from = now()->subDays($days)->toDateString();

        $query = CommercialDocument::query()
            ->select([
                DB::raw("COALESCE(cost_centers.name, 'Sem centro de custo') as name"),
                DB::raw('SUM(commercial_documents.total) as total'),
                DB::raw('COUNT(*) as quantity'),
            ])
            ->leftJoin('cost_centers', 'cost_centers.id', '=', 'commercial_documents.cost_center_id')
            ->whereIn('commercial_documents.type', $typeValues)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('commercial_documents.deleted_at')
            ->whereRaw('DATE(COALESCE(commercial_documents.issue_date, commercial_documents.created_at)) >= ?', [$from])
            ->groupBy('cost_centers.id', 'cost_centers.name');

        return $this->finalizeRows($query, $limit);
    }

    /**
     * @param  array<int, string|\BackedEnum>  $documentTypes
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    public function topChartOfAccountsByLinkedTitles(
        array $documentTypes,
        ?FinancialTitleType $titleType = null,
        int $days = 90,
        int $limit = 8,
    ): array {
        $typeValues = collect($documentTypes)->map(fn ($type) => $type instanceof \BackedEnum ? $type->value : $type)->all();
        $from = now()->subDays($days)->toDateString();

        $query = FinancialTitle::query()
            ->select([
                DB::raw('COALESCE('.$this->chartAccountLabelSql().", 'Sem plano de contas') as name"),
                DB::raw('SUM(financial_titles.amount) as total'),
                DB::raw('COUNT(*) as quantity'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'financial_titles.commercial_document_id')
            ->leftJoin('chart_of_accounts', 'chart_of_accounts.id', '=', 'financial_titles.chart_of_account_id')
            ->whereIn('commercial_documents.type', $typeValues)
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->whereNull('financial_titles.deleted_at')
            ->whereDate('financial_titles.due_date', '>=', $from);

        if ($titleType !== null) {
            $query->where('financial_titles.type', $titleType);
        }

        $query->groupBy('chart_of_accounts.id', 'chart_of_accounts.code', 'chart_of_accounts.name');

        return $this->finalizeRows($query, $limit);
    }

    private function chartAccountLabelSql(): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "chart_of_accounts.code || ' — ' || chart_of_accounts.name";
        }

        return "CONCAT(chart_of_accounts.code, ' — ', chart_of_accounts.name)";
    }

    /**
     * @param  Builder<Model>  $query
     * @return array<int, array{name: string, total: float, quantity: float}>
     */
    private function finalizeRows($query, int $limit): array
    {
        return $query
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'total' => round((float) $row->total, 2),
                'quantity' => (int) $row->quantity,
            ])
            ->all();
    }
}
