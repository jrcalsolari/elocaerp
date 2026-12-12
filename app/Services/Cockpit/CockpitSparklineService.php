<?php

namespace App\Services\Cockpit;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\TicketStatus;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\StockMovement;
use App\Services\Financial\FinancialTitleStatusService;
use Illuminate\Support\Facades\DB;

class CockpitSparklineService
{
    /**
     * @return array<int, float>
     */
    public function receivableDailyTotals(int $days = 7): array
    {
        return $this->financialDailyTotals(FinancialTitleType::Receivable, $days);
    }

    /**
     * @return array<int, float>
     */
    public function payableDailyTotals(int $days = 7): array
    {
        return $this->financialDailyTotals(FinancialTitleType::Payable, $days);
    }

    /**
     * @return array<int, float>
     */
    public function overdueReceivableDailyTotals(int $days = 7): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) {
            $date = now()->subDays($offset)->toDateString();

            return (float) FinancialTitle::query()
                ->where('type', FinancialTitleType::Receivable)
                ->whereIn('status', app(FinancialTitleStatusService::class)->openForSettlementKeys())
                ->whereDate('due_date', '<', $date)
                ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));
        })->all();
    }

    /**
     * @return array<int, float>
     */
    public function salesDailyTotals(int $days = 7): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) {
            $date = now()->subDays($offset)->toDateString();

            return (float) CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->whereDate('issue_date', $date)
                ->whereNotIn('status', ['cancelled'])
                ->sum('total');
        })->all();
    }

    /**
     * @return array<int, int>
     */
    public function openTicketsDailyCounts(int $days = 14): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) {
            $endOfDay = now()->subDays($offset)->endOfDay();

            return CommercialDocument::query()
                ->where('type', CommercialDocumentType::Ticket)
                ->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value])
                ->where('created_at', '<=', $endOfDay)
                ->count();
        })->all();
    }

    /**
     * @return array<int, int>
     */
    public function stockMovementsDailyCounts(int $days = 7): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) {
            $date = now()->subDays($offset)->toDateString();

            return StockMovement::query()
                ->whereDate('created_at', $date)
                ->count();
        })->all();
    }

    /**
     * @return array<int, float>
     */
    private function financialDailyTotals(FinancialTitleType $type, int $days): array
    {
        $openStatuses = app(FinancialTitleStatusService::class)->openForSettlementKeys();

        return collect(range($days - 1, 0))->map(function (int $offset) use ($type, $openStatuses) {
            $date = now()->subDays($offset)->toDateString();

            return (float) FinancialTitle::query()
                ->where('type', $type)
                ->whereIn('status', $openStatuses)
                ->whereDate('due_date', $date)
                ->sum(DB::raw(FinancialTitle::outstandingBalanceSql()));
        })->all();
    }
}
