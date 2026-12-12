<?php

namespace App\Services\Financial;

use App\Models\FinancialTitle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FinancialTitleCalendarService
{
    /**
     * @return array{month: string, days: list<array<string, mixed>>, items: list<array<string, mixed>>}
     */
    public function calendar(string $month, Builder $filteredBase): array
    {
        $start = Carbon::parse($month.'-01')->startOfMonth();
        $end = (clone $start)->endOfMonth();
        $today = now()->toDateString();

        $titles = (clone $filteredBase)
            ->whereBetween('financial_titles.due_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('financial_titles.due_date')
            ->orderBy('financial_titles.description')
            ->get([
                'id',
                'description',
                'type',
                'status',
                'amount',
                'paid_amount',
                'due_date',
                'partner_id',
            ])
            ->load('partner:id,name');

        $items = $titles
            ->map(fn (FinancialTitle $title) => $this->present($title, $today))
            ->values()
            ->all();

        $days = [];
        $cursor = $start->copy();

        while ($cursor <= $end) {
            $date = $cursor->toDateString();
            $dayItems = collect($items)->where('due_date', $date);

            $days[] = [
                'date' => $date,
                'open_count' => $dayItems->whereIn('tone', ['open', 'partial'])->count(),
                'overdue_count' => $dayItems->where('tone', 'overdue')->count(),
                'settled_count' => $dayItems->where('tone', 'settled')->count(),
                'total_amount' => round($dayItems->sum('remaining'), 2),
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
     * @return array<string, mixed>
     */
    protected function present(FinancialTitle $title, string $today): array
    {
        $remaining = max(0, (float) $title->amount - (float) $title->paid_amount);
        $dueDate = $title->due_date?->toDateString();

        $tone = match (true) {
            in_array($title->status, ['paid'], true) => 'settled',
            in_array($title->status, ['cancelled'], true) => 'cancelled',
            $dueDate && $dueDate < $today => 'overdue',
            default => in_array($title->status, ['partial'], true) ? 'partial' : 'open',
        };

        return [
            'id' => $title->id,
            'description' => $title->description,
            'type' => $title->type?->value ?? $title->type,
            'status' => $title->status,
            'tone' => $tone,
            'amount' => (float) $title->amount,
            'paid_amount' => (float) $title->paid_amount,
            'remaining' => $remaining,
            'due_date' => $dueDate,
            'partner_name' => $title->partner?->name,
        ];
    }
}
