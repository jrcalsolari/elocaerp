<?php

namespace App\Services\Financial;

use App\Enums\FinancialTitleType;
use App\Models\Branch;
use App\Models\CashFlowEntry;
use App\Models\CostCenter;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CashFlowDashboardService
{
    private const MONTHS = [
        1 => ['full' => 'Janeiro', 'short' => 'jan'],
        2 => ['full' => 'Fevereiro', 'short' => 'fev'],
        3 => ['full' => 'Março', 'short' => 'mar'],
        4 => ['full' => 'Abril', 'short' => 'abr'],
        5 => ['full' => 'Maio', 'short' => 'mai'],
        6 => ['full' => 'Junho', 'short' => 'jun'],
        7 => ['full' => 'Julho', 'short' => 'jul'],
        8 => ['full' => 'Agosto', 'short' => 'ago'],
        9 => ['full' => 'Setembro', 'short' => 'set'],
        10 => ['full' => 'Outubro', 'short' => 'out'],
        11 => ['full' => 'Novembro', 'short' => 'nov'],
        12 => ['full' => 'Dezembro', 'short' => 'dez'],
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function present(array $input): array
    {
        $filters = $this->filters($input);
        $current = $this->period($filters);
        $previous = $this->period($this->shiftMonth($filters, -1));
        $projection = $this->projection($filters);
        $upcoming = $this->upcoming($filters);
        $liquidity = $this->liquidity($filters, $projection['cash_today']);
        $comparison = 'em relação a '.self::MONTHS[$filters['start']->copy()->subMonth()->month]['short'].'.';

        return [
            'filters' => [
                'month' => $filters['month'],
                'period_label' => $this->periodLabel($filters['start']),
                'scenario' => $filters['scenario'],
                'financial_account_id' => $filters['account_id'],
                'branch_id' => $filters['branch_id'],
                'cost_center_id' => $filters['cost_center_id'],
                'account_note' => $filters['account_id']
                    ? 'A conta bancária filtra o caixa realizado. Títulos em aberto ainda não têm conta e seguem na projeção.'
                    : null,
            ],
            'options' => [
                'accounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
                'branches' => Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
                'cost_centers' => CostCenter::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            ],
            'kpis' => [
                'opening' => [
                    'value' => $current['opening'],
                    'delta' => $this->delta($current['opening'], $previous['opening'], $comparison),
                ],
                'inflow' => [
                    'value' => $current['inflow'],
                    'delta' => $this->delta($current['inflow'], $previous['inflow'], $comparison),
                ],
                'outflow' => [
                    'value' => $current['outflow'],
                    'delta' => $this->delta($current['outflow'], $previous['outflow'], $comparison),
                ],
                'closing' => [
                    'value' => $current['closing'],
                    'delta' => $this->delta($current['closing'], $previous['closing'], $comparison),
                ],
                'projected' => [
                    'value' => $projection['end'],
                    'hint' => 'em 30 dias',
                    'delta' => $this->delta($projection['end'], $projection['cash_today'], 'em 30 dias'),
                ],
                'upcoming_count' => [
                    'value' => $upcoming['count'],
                    'hint' => 'próximos 30 dias',
                ],
                'liquidity' => $liquidity,
            ],
            'daily' => $current['daily'],
            'weekly' => $current['weekly'],
            'projection' => [
                'categories' => $projection['categories'],
                'balance' => $projection['balance'],
                'low' => $projection['low'],
                'high' => $projection['high'],
                'alert' => 0,
            ],
            'upcoming' => $upcoming['items'],
            'insights' => $this->insights($projection, $upcoming['titles'], $current['weekly']),
            'movements' => $this->movements($filters, 80),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    public function exportRows(array $input): array
    {
        return $this->movements($this->filters($input), 5000)['rows'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function filters(array $input): array
    {
        $month = is_string($input['month'] ?? null) ? $input['month'] : '';

        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month)) {
            $month = now()->format('Y-m');
        }

        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $scenario = ($input['scenario'] ?? null) === 'projetado' ? 'projetado' : 'realizado';

        return [
            'month' => $month,
            'scenario' => $scenario,
            'start' => $start,
            'end' => $start->copy()->endOfMonth(),
            'account_id' => $this->uuid($input['financial_account_id'] ?? null),
            'branch_id' => $this->uuid($input['branch_id'] ?? null),
            'cost_center_id' => $this->uuid($input['cost_center_id'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function shiftMonth(array $filters, int $months): array
    {
        $start = $filters['start']->copy()->addMonths($months)->startOfMonth();
        $filters['start'] = $start;
        $filters['end'] = $start->copy()->endOfMonth();
        $filters['month'] = $start->format('Y-m');

        return $filters;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function period(array $filters): array
    {
        $opening = $this->signedSum($this->entries($filters)->where('entry_date', '<', $filters['start']->toDateString()));
        $realized = $this->groupedEntries($filters, $filters['start'], $filters['end']);
        $projected = $filters['scenario'] === 'projetado'
            ? $this->groupedTitles($filters, $filters['start'], $filters['end'])
            : [];

        $days = [];
        $balance = $opening;
        $inflow = 0.0;
        $outflow = 0.0;
        $cursor = $filters['start']->copy();

        while ($cursor->lte($filters['end'])) {
            $key = $cursor->toDateString();
            $in = ($realized[$key]['in'] ?? 0) + ($projected[$key]['in'] ?? 0);
            $out = ($realized[$key]['out'] ?? 0) + ($projected[$key]['out'] ?? 0);
            $balance = round($balance + $in - $out, 2);
            $inflow += $in;
            $outflow += $out;
            $days[] = [
                'label' => $cursor->format('d').' '.self::MONTHS[$cursor->month]['short'],
                'balance' => $balance,
                'inflow' => round($in, 2),
                'outflow' => round($out, 2),
                'net' => round($in - $out, 2),
                'week' => (int) ceil($cursor->day / 7),
            ];
            $cursor->addDay();
        }

        return [
            'opening' => round($opening, 2),
            'inflow' => round($inflow, 2),
            'outflow' => round($outflow, 2),
            'closing' => round($balance, 2),
            'daily' => [
                'categories' => array_column($days, 'label'),
                'balance' => array_column($days, 'balance'),
                'inflow' => array_column($days, 'inflow'),
                'outflow' => array_column($days, 'outflow'),
            ],
            'weekly' => $this->weeks($days, $filters['start']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @return array<string, mixed>
     */
    private function weeks(array $days, Carbon $start): array
    {
        $buckets = [];

        foreach ($days as $day) {
            $week = $day['week'];
            $buckets[$week] ??= ['inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
            $buckets[$week]['inflow'] += $day['inflow'];
            $buckets[$week]['outflow'] += $day['outflow'];
            $buckets[$week]['net'] += $day['net'];
        }

        $categories = [];
        $ranges = [];
        $inflow = [];
        $outflow = [];
        $nets = [];

        foreach ($buckets as $week => $bucket) {
            $fromDay = (($week - 1) * 7) + 1;
            $toDay = min($week * 7, $start->daysInMonth);
            $categories[] = 'S'.$week;
            $ranges[] = sprintf('%02d–%02d %s', $fromDay, $toDay, self::MONTHS[$start->month]['short']);
            $inflow[] = round($bucket['inflow'], 2);
            $outflow[] = round($bucket['outflow'], 2);
            $nets[] = round($bucket['net'], 2);
        }

        return [
            'categories' => $categories,
            'ranges' => $ranges,
            'inflow' => $inflow,
            'outflow' => $outflow,
            'nets' => $nets,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function projection(array $filters): array
    {
        $today = now()->startOfDay();
        $until = $today->copy()->addDays(29);
        $cashToday = $this->signedSum($this->entries($filters)->where('entry_date', '<=', $today->toDateString()));
        $titles = $this->groupedTitles($filters, $today, $until);
        $balance = $cashToday;
        $categories = [];
        $series = [];
        $low = [];
        $high = [];
        $negativeDays = 0;
        $lowest = $cashToday;

        for ($offset = 0; $offset < 30; $offset++) {
            $day = $today->copy()->addDays($offset);
            $key = $day->toDateString();
            $balance = round($balance + ($titles[$key]['in'] ?? 0) - ($titles[$key]['out'] ?? 0), 2);
            $categories[] = $offset === 0
                ? 'Hoje'
                : $day->format('d').' '.self::MONTHS[$day->month]['short'];
            $series[] = $balance;
            $span = round(abs($balance) * 0.1, 2);
            $low[] = round($balance - $span, 2);
            $high[] = round($balance + $span, 2);

            if ($balance < 0) {
                $negativeDays++;
            }

            $lowest = min($lowest, $balance);
        }

        return [
            'cash_today' => round($cashToday, 2),
            'end' => $balance,
            'categories' => $categories,
            'balance' => $series,
            'low' => $low,
            'high' => $high,
            'negative_days' => $negativeDays,
            'lowest' => round($lowest, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{count: int, items: list<array<string, mixed>>, titles: Collection<int, FinancialTitle>}
     */
    private function upcoming(array $filters): array
    {
        $today = now()->startOfDay();
        $titles = $this->titles($filters)
            ->with(['partner:id,name', 'commercialDocument:id,number'])
            ->whereDate('due_date', '>=', $today->toDateString())
            ->whereDate('due_date', '<=', $today->copy()->addDays(30)->toDateString())
            ->orderBy('due_date')
            ->get();

        $items = $titles->take(5)->map(function (FinancialTitle $title) {
            $receivable = $title->type === FinancialTitleType::Receivable;
            $document = $title->commercialDocument?->number;
            $kind = $receivable ? 'Recebimento' : 'Pagamento';

            return [
                'id' => $title->id,
                'day' => $title->due_date?->format('d'),
                'month' => self::MONTHS[(int) $title->due_date?->format('n')]['short'],
                'title' => $document ? $kind.' · '.$document : ($title->description ?: $kind),
                'subtitle' => $title->partner?->name ?: ($title->description ?: 'Sem parceiro'),
                'amount' => $this->remaining($title),
                'direction' => $receivable ? 'in' : 'out',
                'action' => $receivable ? 'A receber' : 'A pagar',
                'route' => $receivable ? 'financial.titles.receivable' : 'financial.titles.payable',
            ];
        })->values()->all();

        return [
            'count' => $titles->count(),
            'items' => $items,
            'titles' => $titles,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function liquidity(array $filters, float $cashToday): array
    {
        $today = now()->startOfDay();
        $titles = $this->titles($filters)
            ->whereDate('due_date', '>=', $today->toDateString())
            ->whereDate('due_date', '<=', $today->copy()->addDays(30)->toDateString())
            ->get(['id', 'type', 'amount', 'paid_amount']);

        $receivables = 0.0;
        $payables = 0.0;

        foreach ($titles as $title) {
            $remaining = $this->remaining($title);

            if ($title->type === FinancialTitleType::Receivable) {
                $receivables += $remaining;
            } else {
                $payables += $remaining;
            }
        }

        if ($payables <= 0) {
            return [
                'value' => null,
                'health' => $cashToday > 0 || $receivables > 0 ? 'Saudável' : null,
            ];
        }

        $ratio = round(($cashToday + $receivables) / $payables, 1);

        return [
            'value' => $ratio,
            'health' => $ratio >= 1.5 ? 'Saudável' : ($ratio >= 1 ? 'Atenção' : 'Crítico'),
        ];
    }

    /**
     * @param  array<string, mixed>  $projection
     * @param  Collection<int, FinancialTitle>  $titles
     * @param  array<string, mixed>  $weekly
     * @return array<string, mixed>
     */
    private function insights(array $projection, $titles, array $weekly): array
    {
        $largest = $titles
            ->filter(fn (FinancialTitle $title) => $title->type === FinancialTitleType::Payable)
            ->sortByDesc(fn (FinancialTitle $title) => $this->remaining($title))
            ->first();

        $bestIndex = null;
        $bestNet = null;

        foreach ($weekly['nets'] as $index => $net) {
            if ($bestNet === null || $net > $bestNet) {
                $bestNet = $net;
                $bestIndex = $index;
            }
        }

        $largestAmount = $largest ? $this->remaining($largest) : 0.0;
        $impact = $projection['cash_today'] > 0 && $largestAmount > 0
            ? round(($largestAmount / $projection['cash_today']) * 100)
            : null;

        $negativeDays = $projection['negative_days'];

        return [
            'risk' => [
                'title' => 'Risco de caixa',
                'detail' => $negativeDays > 0
                    ? $negativeDays.' '.($negativeDays === 1 ? 'dia' : 'dias').' com saldo abaixo de zero.'
                    : 'Nenhum dia com saldo negativo nos próximos 30 dias.',
                'value' => $projection['lowest'],
                'hint' => 'Menor saldo previsto',
                'tone' => $negativeDays > 0 ? 'danger' : 'ok',
            ],
            'largest_outflow' => [
                'title' => 'Maior saída prevista',
                'detail' => $largest
                    ? ($largest->description ?: 'Conta a pagar').' em '.$largest->due_date?->format('d/m')
                    : 'Nenhuma conta a pagar nos próximos 30 dias.',
                'value' => $largest ? $largestAmount : null,
                'hint' => $impact !== null ? 'Impacto de '.$impact.'% no saldo' : 'Próximos 30 dias',
                'tone' => 'neutral',
            ],
            'best_week' => [
                'title' => 'Melhor semana do período',
                'detail' => $bestIndex !== null
                    ? ($weekly['categories'][$bestIndex] ?? '').' · '.($weekly['ranges'][$bestIndex] ?? '')
                    : 'Sem semanas no período.',
                'value' => $bestNet,
                'hint' => $bestNet !== null && $bestNet >= 0 ? 'Saldo da semana positivo' : 'Semana de menor resultado',
                'tone' => 'ok',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: list<array<string, mixed>>, truncated: bool}
     */
    private function movements(array $filters, int $limit): array
    {
        $entries = $this->entries($filters)
            ->with(['chartOfAccount:id,name', 'financialAccount:id,name'])
            ->whereBetween('entry_date', [$filters['start']->toDateString(), $filters['end']->toDateString()])
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $balance = $this->signedSum($this->entries($filters)->where('entry_date', '<', $filters['start']->toDateString()));
        $rows = [];

        foreach ($entries as $entry) {
            $signed = $entry->type === 'in' ? (float) $entry->amount : -1 * (float) $entry->amount;
            $balance = round($balance + $signed, 2);
            $rows[] = [
                'id' => $entry->id,
                'date' => $entry->entry_date?->format('d/m/Y'),
                'description' => $entry->description ?: 'Lançamento',
                'category' => $entry->chartOfAccount?->name ?: 'Sem categoria',
                'account' => $entry->financialAccount?->name ?: '—',
                'type' => $entry->type,
                'type_label' => $entry->type === 'in' ? 'Entrada' : 'Saída',
                'amount' => round((float) $entry->amount, 2),
                'balance' => $balance,
            ];
        }

        $rows = array_reverse($rows);
        $truncated = count($rows) > $limit;

        return [
            'rows' => array_slice($rows, 0, $limit),
            'truncated' => $truncated,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function entries(array $filters): Builder
    {
        $query = CashFlowEntry::query();

        if ($filters['account_id']) {
            $query->where('financial_account_id', $filters['account_id']);
        }

        if ($filters['cost_center_id']) {
            $query->where('cost_center_id', $filters['cost_center_id']);
        }

        if ($filters['branch_id']) {
            $settlements = FinancialSettlement::query()
                ->whereHas('title.commercialDocument', fn (Builder $document) => $document->where('branch_id', $filters['branch_id']))
                ->select('id');

            $query->where('reference_type', FinancialSettlement::class)
                ->whereIn('reference_id', $settlements);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function titles(array $filters): Builder
    {
        $query = FinancialTitle::query()->whereIn('status', ['open', 'partial']);

        if ($filters['cost_center_id']) {
            $query->where('cost_center_id', $filters['cost_center_id']);
        }

        if ($filters['branch_id']) {
            $query->whereHas('commercialDocument', fn (Builder $document) => $document->where('branch_id', $filters['branch_id']));
        }

        return $query;
    }

    private function signedSum(Builder $query): float
    {
        $row = (clone $query)->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN amount ELSE -amount END), 0) as net")
            ->first();

        return round((float) ($row->net ?? 0), 2);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array{in: float, out: float}>
     */
    private function groupedEntries(array $filters, Carbon $start, Carbon $end): array
    {
        $rows = $this->entries($filters)
            ->whereBetween('entry_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('entry_date, type, SUM(amount) as total')
            ->groupBy('entry_date', 'type')
            ->get();

        $grouped = [];

        foreach ($rows as $row) {
            $key = Carbon::parse($row->entry_date)->toDateString();
            $grouped[$key][$row->type === 'in' ? 'in' : 'out'] = round((float) $row->total, 2);
        }

        return $grouped;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, array{in: float, out: float}>
     */
    private function groupedTitles(array $filters, Carbon $start, Carbon $end): array
    {
        $titles = $this->titles($filters)
            ->whereDate('due_date', '>=', $start->toDateString())
            ->whereDate('due_date', '<=', $end->toDateString())
            ->get(['id', 'type', 'amount', 'paid_amount', 'due_date']);

        $grouped = [];

        foreach ($titles as $title) {
            $key = $title->due_date?->toDateString();

            if (! $key) {
                continue;
            }

            $slot = $title->type === FinancialTitleType::Receivable ? 'in' : 'out';
            $grouped[$key][$slot] = round(($grouped[$key][$slot] ?? 0) + $this->remaining($title), 2);
        }

        return $grouped;
    }

    private function remaining(FinancialTitle $title): float
    {
        return round(max(0, (float) $title->amount - (float) $title->paid_amount), 2);
    }

    /**
     * @return array{direction: string, percent: int|null, label: string}|null
     */
    private function delta(float $current, float $previous, string $label): ?array
    {
        if (abs($previous) < 0.005 && abs($current) < 0.005) {
            return null;
        }

        $percent = abs($previous) < 0.005
            ? null
            : (int) round(abs((($current - $previous) / abs($previous)) * 100));

        return [
            'direction' => $current >= $previous ? 'up' : 'down',
            'percent' => $percent,
            'label' => $label,
        ];
    }

    private function periodLabel(Carbon $start): string
    {
        return self::MONTHS[$start->month]['full'].' de '.$start->year;
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }
}
