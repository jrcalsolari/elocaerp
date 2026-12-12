<?php

namespace App\Reports\Support;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\TicketStatus;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

class ReportHubMetrics
{
    /**
     * @return array<string, int|float|string>
     */
    public function forHub(string $hub): array
    {
        return match ($hub) {
            'cadastros' => [
                'partners_count' => Partner::query()->whereNull('merged_into_id')->count(),
                'products_count' => Product::query()->count(),
            ],
            'financeiro' => [
                'titles_count' => FinancialTitle::query()->count(),
                'titles_sum' => (float) FinancialTitle::query()->sum('amount'),
                'paid_sum' => (float) FinancialTitle::query()->sum('paid_amount'),
            ],
            'contratos' => [
                'rentals_count' => CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->count(),
                'proposals_count' => CommercialDocument::query()->where('type', CommercialDocumentType::Proposal)->count(),
                'quotations_count' => CommercialDocument::query()->where('type', CommercialDocumentType::Quotation)->count(),
            ],
            'vendas' => $this->vendas(),
            'os' => $this->os(),
            'estoque' => [
                'stock_balances_count' => StockBalance::query()->count(),
                'assets_count' => Asset::query()->count(),
            ],
            'fiscal' => [
                'fiscal_documents_count' => FiscalDocument::query()->count(),
            ],
            'logs' => $this->logs(),
            'atendimentos' => $this->atendimentos(),
            default => [],
        };
    }

    /**
     * @return array<string, int|float|string>
     */
    private function atendimentos(): array
    {
        $period = $this->defaultPeriod();
        $query = $this->commercialDocumentsInPeriod([CommercialDocumentType::Ticket], $period);

        return [
            'period_label' => $this->periodLabel($period),
            'tickets_count' => (clone $query)->count(),
            'open_tickets' => (clone $query)
                ->whereNotIn('status', [TicketStatus::Closed->value, TicketStatus::Cancelled->value])
                ->count(),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    private function vendas(): array
    {
        $period = $this->defaultPeriod();
        $query = $this->commercialDocumentsInPeriod(
            [CommercialDocumentType::Sale],
            $period,
        );

        return [
            'period_label' => $this->periodLabel($period),
            'sales_count' => (clone $query)->count(),
            'sales_total' => (float) (clone $query)->sum('total'),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    private function os(): array
    {
        $period = $this->defaultPeriod();
        $query = $this->commercialDocumentsInPeriod([CommercialDocumentType::ServiceOrder], $period);

        return [
            'period_label' => $this->periodLabel($period),
            'commitments_count' => (clone $query)->count(),
            'active_commitments' => (clone $query)
                ->where('status', CommercialDocumentStatus::Active)
                ->count(),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    private function logs(): array
    {
        $period = $this->defaultPeriod();
        $query = Activity::query();

        $this->applyCreatedAtPeriod($query, $period);

        return [
            'period_label' => $this->periodLabel($period),
            'activity_count' => $query->count(),
        ];
    }

    /**
     * @return array{date_from: string, date_to: string}
     */
    private function defaultPeriod(): array
    {
        $filters = [];
        ReportFilters::defaultPeriod($filters);

        return [
            'date_from' => (string) $filters['date_from'],
            'date_to' => (string) $filters['date_to'],
        ];
    }

    /**
     * @param  array<int, CommercialDocumentType>  $types
     * @param  array{date_from: string, date_to: string}  $period
     */
    private function commercialDocumentsInPeriod(array $types, array $period): Builder
    {
        $query = CommercialDocument::query()->whereIn('type', $types);
        $this->applyIssueDatePeriod($query, $period);

        return $query;
    }

    /**
     * @param  array{date_from: string, date_to: string}  $period
     */
    private function applyIssueDatePeriod(Builder $query, array $period): void
    {
        $query->whereDate('issue_date', '>=', $period['date_from'])
            ->whereDate('issue_date', '<=', $period['date_to']);
    }

    /**
     * @param  array{date_from: string, date_to: string}  $period
     */
    private function applyCreatedAtPeriod(Builder $query, array $period): void
    {
        $query->whereDate('created_at', '>=', $period['date_from'])
            ->whereDate('created_at', '<=', $period['date_to']);
    }

    /**
     * @param  array{date_from: string, date_to: string}  $period
     */
    private function periodLabel(array $period): string
    {
        return sprintf(
            'Mês atual (%s a %s)',
            Carbon::parse($period['date_from'])->format('d/m/Y'),
            Carbon::parse($period['date_to'])->format('d/m/Y'),
        );
    }
}
