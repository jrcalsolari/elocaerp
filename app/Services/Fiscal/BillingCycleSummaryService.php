<?php

namespace App\Services\Fiscal;

use App\Models\BillingCycle;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Fiscal\BillingCycleSchedule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BillingCycleSummaryService
{
    /**
     * @return array<string, array{count: int, total: float}>
     */
    public function summarize(Builder $query, ?string $month = null, ?string $from = null, ?string $to = null): array
    {
        if ($from && $to) {
            $start = $from;
            $end = $to;
        } else {
            $month ??= now()->format('Y-m');
            $start = Carbon::parse($month.'-01')->startOfMonth()->toDateString();
            $end = Carbon::parse($month.'-01')->endOfMonth()->toDateString();
        }

        $today = now()->toDateString();
        $periodScoped = $from !== null && $to !== null;

        $rows = (clone $query)->get([
            'billing_cycles.id',
            'billing_cycles.amount',
            'billing_cycles.status',
            'billing_cycles.due_date',
            'billing_cycles.commercial_document_id',
        ]);

        if ($rows->isEmpty()) {
            return $this->emptySummary();
        }

        $cycles = BillingCycle::query()
            ->whereIn('id', $rows->pluck('id'))
            ->with('document:id,metadata,status')
            ->get();

        $inPeriod = fn (BillingCycle $cycle): bool => ! $periodScoped || $this->cycleInPeriod($cycle, $start, $end);

        $generateToday = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle) && $this->matchesGenerateToday($cycle, $today));
        $generateMonth = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle) && $this->matchesGenerateMonth($cycle, $start, $end));
        $dueMonth = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle) && $this->matchesDueMonth($cycle, $start, $end));
        $invoiced = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle) && $cycle->status === 'invoiced');
        $blocked = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle) && $cycle->status === 'pending' && ! BillingCycleBillability::isBillable($cycle));
        $pending = $this->bucket($cycles, fn (BillingCycle $cycle) => $cycle->status === 'pending' && BillingCycleBillability::isBillable($cycle));
        $total = $this->bucket($cycles, fn (BillingCycle $cycle) => $inPeriod($cycle));

        return [
            'pending' => $pending,
            'generate_today' => $generateToday,
            'generate_month' => $generateMonth,
            'due_month' => $dueMonth,
            'invoiced' => $invoiced,
            'blocked' => $blocked,
            'total' => $total,
        ];
    }

    /**
     * @return array<string, array{count: int, total: float}>
     */
    private function emptySummary(): array
    {
        $empty = ['count' => 0, 'total' => 0.0];

        return [
            'pending' => $empty,
            'generate_today' => $empty,
            'generate_month' => $empty,
            'due_month' => $empty,
            'invoiced' => $empty,
            'blocked' => $empty,
            'total' => $empty,
        ];
    }

    /**
     * @param  Collection<int, BillingCycle>  $cycles
     * @return array{count: int, total: float}
     */
    private function bucket(Collection $cycles, callable $matcher): array
    {
        $matched = $cycles->filter($matcher);

        return [
            'count' => $matched->count(),
            'total' => round((float) $matched->sum('amount'), 2),
        ];
    }

    private function matchesGenerateToday(BillingCycle $cycle, string $today): bool
    {
        if ($cycle->status !== 'pending' || ! BillingCycleBillability::isBillable($cycle)) {
            return false;
        }

        return $this->generateDate($cycle) === $today;
    }

    private function matchesGenerateMonth(BillingCycle $cycle, string $start, string $end): bool
    {
        if ($cycle->status !== 'pending' || ! BillingCycleBillability::isBillable($cycle)) {
            return false;
        }

        $generateDate = $this->generateDate($cycle);

        return $generateDate >= $start && $generateDate <= $end;
    }

    private function matchesDueMonth(BillingCycle $cycle, string $start, string $end): bool
    {
        if ($cycle->status !== 'pending' || ! BillingCycleBillability::isBillable($cycle) || ! $cycle->due_date) {
            return false;
        }

        $due = $cycle->due_date->toDateString();

        return $due >= $start && $due <= $end;
    }

    private function generateDate(BillingCycle $cycle): ?string
    {
        if (! $cycle->due_date) {
            return null;
        }

        $metadata = BillingCycleSchedule::resolveMetadata($cycle->document?->metadata ?? []);

        return BillingCycleSchedule::invoiceGenerateDate($cycle, $metadata)->toDateString();
    }

    private function cycleInPeriod(BillingCycle $cycle, string $start, string $end): bool
    {
        if ($cycle->due_date) {
            $due = $cycle->due_date->toDateString();

            if ($due >= $start && $due <= $end) {
                return true;
            }
        }

        if ($cycle->period_start && $cycle->period_end) {
            return $cycle->period_start->toDateString() <= $end
                && $cycle->period_end->toDateString() >= $start;
        }

        return false;
    }
}
