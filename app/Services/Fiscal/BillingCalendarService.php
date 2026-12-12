<?php

namespace App\Services\Fiscal;

use App\Models\BillingCycle;
use App\Support\Fiscal\BillingCyclePresenter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class BillingCalendarService
{
    public function calendar(string $month, ?Builder $filteredBase = null): array
    {
        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = (clone $start)->endOfMonth();

        $query = $filteredBase
            ? (clone $filteredBase)
            : BillingCycle::query()->select('billing_cycles.*');

        $cycles = $query
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('billing_cycles.due_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('billing_cycles.period_start', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('billing_cycles.period_end', [$start->toDateString(), $end->toDateString()]);
            })
            ->orderBy('billing_cycles.due_date')
            ->orderBy('billing_cycles.cycle_number')
            ->get();

        $items = $cycles
            ->map(fn (BillingCycle $cycle) => BillingCyclePresenter::forCalendar($cycle))
            ->values()
            ->all();

        $days = [];
        $cursor = $start->copy();

        while ($cursor <= $end) {
            $date = $cursor->toDateString();
            $dayItems = collect($items)->filter(function (array $item) use ($date) {
                return $item['generate_date'] === $date
                    || $item['due_date'] === $date
                    || ($item['period_start'] <= $date && $item['period_end'] >= $date);
            });

            $days[] = [
                'date' => $date,
                'generate_count' => $dayItems
                    ->where('generate_date', $date)
                    ->where('status', 'pending')
                    ->where('billable', true)
                    ->count(),
                'due_count' => $dayItems
                    ->where('due_date', $date)
                    ->where('status', 'pending')
                    ->where('billable', true)
                    ->count(),
                'cancelled_count' => $dayItems
                    ->filter(fn (array $item) => $this->isCancelledItemOnDate($item, $date))
                    ->count(),
                'blocked_count' => $dayItems
                    ->filter(fn (array $item) => $this->isBlockedItemOnDate($item, $date))
                    ->count(),
                'invoiced_count' => $dayItems
                    ->where('status', 'invoiced')
                    ->filter(
                        fn (array $item) => $item['generate_date'] === $date || $item['due_date'] === $date,
                    )
                    ->count(),
            ];

            $cursor->addDay();
        }

        return [
            'month' => $month,
            'days' => $days,
            'items' => $items,
        ];
    }

    /**
     * @param  array{
     *     status: string,
     *     billable: bool,
     *     document_status: string,
     *     generate_date: ?string,
     *     due_date: ?string
     * }  $item
     */
    private function isCancelledItemOnDate(array $item, string $date): bool
    {
        if ($item['status'] === 'invoiced' || ! $this->isOnDate($item, $date)) {
            return false;
        }

        return $item['status'] === 'cancelled' || $item['document_status'] === 'cancelled';
    }

    /**
     * @param  array{
     *     status: string,
     *     billable: bool,
     *     document_status: string,
     *     generate_date: ?string,
     *     due_date: ?string
     * }  $item
     */
    private function isBlockedItemOnDate(array $item, string $date): bool
    {
        if ($item['status'] !== 'pending' || $item['billable'] !== false || ! $this->isOnDate($item, $date)) {
            return false;
        }

        return $item['document_status'] !== 'cancelled';
    }

    /**
     * @param  array{generate_date: ?string, due_date: ?string}  $item
     */
    private function isOnDate(array $item, string $date): bool
    {
        return $item['generate_date'] === $date || $item['due_date'] === $date;
    }
}
