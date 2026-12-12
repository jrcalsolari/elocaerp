<?php

namespace App\Services\Financial;

use App\Models\CashFlowEntry;
use App\Models\ChartOfAccount;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DreService
{
    /**
     * @return array<string, mixed>
     */
    public function dashboard(string $month, string $compare = 'previous_month'): array
    {
        $selected = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $compareStart = $compare === 'previous_year'
            ? $selected->copy()->subYear()
            : $selected->copy()->subMonth();
        $windowStart = $selected->copy()->subMonths(11)->startOfMonth();
        $queryFrom = $windowStart->lessThan($compareStart) ? $windowStart->copy() : $compareStart->copy();

        $entries = CashFlowEntry::query()
            ->with('chartOfAccount:id,name,dre_group,type')
            ->whereBetween('entry_date', [$queryFrom->toDateString(), $selected->copy()->endOfMonth()->toDateString()])
            ->get();

        $byMonth = $this->accumulate($entries);
        $months = $this->monthRange($windowStart, $selected);
        $figures = [];

        foreach ($months as $point) {
            $figures[$point->format('Y-m')] = $this->figures($byMonth[$point->format('Y-m')] ?? []);
        }

        $currentKey = $selected->format('Y-m');
        $previousKey = $compareStart->format('Y-m');
        $current = $figures[$currentKey] ?? $this->figures([]);
        $previousBuckets = $byMonth[$previousKey] ?? [];
        $previous = $this->figures($previousBuckets);
        $compareLabel = $this->shortLabel($compareStart);

        return [
            'month' => $currentKey,
            'month_label' => $this->monthLabel($selected),
            'compare' => $compare,
            'compare_label' => $compareLabel,
            'column_current' => $this->shortLabel($selected),
            'column_previous' => $compareLabel,
            'months' => $this->monthOptions($selected),
            'kpis' => $this->kpis($figures, $months, $current, $previous),
            'statement' => $this->statement($current, $previous, $byMonth[$currentKey] ?? [], $previousBuckets),
            'trend' => $this->trend($figures, $months),
            'waterfall' => $this->waterfall($current),
            'insights' => $this->insights($current, $previous, $compareLabel),
        ];
    }

    /**
     * @param  Collection<int, CashFlowEntry>  $entries
     * @return array<string, array<string, array<string, float>>>
     */
    private function accumulate(Collection $entries): array
    {
        $byMonth = [];

        foreach ($entries as $entry) {
            $line = $this->classify($entry->chartOfAccount, (string) $entry->type);

            if ($line === null) {
                continue;
            }

            $key = $entry->entry_date?->format('Y-m');

            if ($key === null) {
                continue;
            }

            $group = $this->groupName($entry->chartOfAccount);
            $amount = (float) $entry->amount;
            $signed = $this->signedAmount($line, (string) $entry->type, $amount);
            $byMonth[$key][$line][$group] = ($byMonth[$key][$line][$group] ?? 0) + $signed;
        }

        return $byMonth;
    }

    private function classify(?ChartOfAccount $account, string $entryType): ?string
    {
        if ($account !== null && in_array($account->type, ['asset', 'liability', 'equity'], true)) {
            return null;
        }

        $text = mb_strtolower(trim(($account?->dre_group ?? '').' '.($account?->name ?? '')));

        foreach ($this->needles() as $line => $needles) {
            foreach ($needles as $needle) {
                if ($text !== '' && str_contains($text, $needle)) {
                    return $line;
                }
            }
        }

        if ($account?->type === 'revenue' || $entryType === 'in') {
            return 'revenue';
        }

        return 'operating_expense';
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function needles(): array
    {
        return [
            'tax' => ['irpj', 'csll', 'imposto de renda', 'contribuição social', 'contribuicao social'],
            'depreciation' => ['deprecia', 'amortiza'],
            'financial' => ['juros', 'tarifa banc', 'rendimento financeiro', 'resultado financeiro', 'despesa financeira', 'receita financeira'],
            'deduction' => ['devolu', 'cancelamento', 'imposto', 'deduç', 'deduc', 'abatimento'],
            'cost' => ['custo', 'cmv', 'cpv', 'csp'],
        ];
    }

    private function signedAmount(string $line, string $entryType, float $amount): float
    {
        $in = $entryType === 'in' ? $amount : 0.0;
        $out = $entryType === 'out' ? $amount : 0.0;

        if (in_array($line, ['revenue', 'financial'], true)) {
            return $in - $out;
        }

        return $out - $in;
    }

    private function groupName(?ChartOfAccount $account): string
    {
        $group = trim((string) ($account?->dre_group ?: $account?->name));

        return $group !== '' ? $group : 'Sem classificação';
    }

    /**
     * @param  array<string, array<string, float>>  $lines
     * @return array<string, float>
     */
    private function figures(array $lines): array
    {
        $sum = fn (string $line): float => round(array_sum($lines[$line] ?? []), 2);

        $revenue = $sum('revenue');
        $deduction = $sum('deduction');
        $netRevenue = round($revenue - $deduction, 2);
        $cost = $sum('cost');
        $grossProfit = round($netRevenue - $cost, 2);
        $operatingExpense = $sum('operating_expense');
        $ebitda = round($grossProfit - $operatingExpense, 2);
        $depreciation = $sum('depreciation');
        $ebit = round($ebitda - $depreciation, 2);
        $financial = $sum('financial');
        $tax = $sum('tax');
        $netIncome = round($ebit + $financial - $tax, 2);

        return [
            'revenue' => $revenue,
            'deduction' => $deduction,
            'net_revenue' => $netRevenue,
            'cost' => $cost,
            'gross_profit' => $grossProfit,
            'operating_expense' => $operatingExpense,
            'ebitda' => $ebitda,
            'depreciation' => $depreciation,
            'ebit' => $ebit,
            'financial' => $financial,
            'tax' => $tax,
            'net_income' => $netIncome,
            'gross_margin' => $this->margin($grossProfit, $netRevenue),
            'ebitda_margin' => $this->margin($ebitda, $netRevenue),
            'operating_margin' => $this->margin($ebit, $netRevenue),
            'net_margin' => $this->margin($netIncome, $netRevenue),
        ];
    }

    private function margin(float $part, float $base): ?float
    {
        if (abs($base) < 0.005) {
            return null;
        }

        return round(($part / $base) * 100, 1);
    }

    /**
     * @param  array<string, array<string, float>>  $figures
     * @param  array<int, Carbon>  $months
     * @param  array<string, float|null>  $current
     * @param  array<string, float|null>  $previous
     * @return array<int, array<string, mixed>>
     */
    private function kpis(array $figures, array $months, array $current, array $previous): array
    {
        $cards = [
            ['key' => 'revenue', 'label' => 'Receita bruta', 'icon' => 'sack-dollar', 'tone' => 'emerald', 'up_is_good' => true],
            ['key' => 'deduction', 'label' => 'Deduções', 'icon' => 'percent', 'tone' => 'rose', 'up_is_good' => false],
            ['key' => 'net_revenue', 'label' => 'Receita líquida', 'icon' => 'file-invoice-dollar', 'tone' => 'sky', 'up_is_good' => true],
            ['key' => 'cost', 'label' => 'Custos', 'icon' => 'boxes-stacked', 'tone' => 'amber', 'up_is_good' => false],
            ['key' => 'operating_expense', 'label' => 'Despesas operacionais', 'icon' => 'gear', 'tone' => 'rose', 'up_is_good' => false],
            ['key' => 'ebitda', 'label' => 'EBITDA', 'icon' => 'chart-line', 'tone' => 'indigo', 'up_is_good' => true],
            ['key' => 'net_income', 'label' => 'Lucro líquido', 'icon' => 'trophy', 'tone' => 'emerald', 'up_is_good' => true],
        ];

        return array_map(function (array $card) use ($figures, $months, $current, $previous) {
            $key = $card['key'];

            return [
                ...$card,
                'value' => $current[$key],
                'delta' => $this->delta((float) $current[$key], (float) $previous[$key]),
                'sparkline' => array_map(
                    fn (Carbon $point) => $figures[$point->format('Y-m')][$key] ?? 0,
                    $months,
                ),
            ];
        }, $cards);
    }

    /**
     * @param  array<string, float|null>  $current
     * @param  array<string, float|null>  $previous
     * @param  array<string, array<string, float>>  $currentGroups
     * @param  array<string, array<string, float>>  $previousGroups
     * @return array<int, array<string, mixed>>
     */
    private function statement(array $current, array $previous, array $currentGroups, array $previousGroups): array
    {
        return [
            $this->moneyRow('revenue', 'Receita bruta', $current, $previous, 'group', true, 'in', $this->children('revenue', $currentGroups, $previousGroups, true)),
            $this->moneyRow('deduction', '(-) Deduções da receita', $current, $previous, 'group', false, 'out', $this->children('deduction', $currentGroups, $previousGroups, false)),
            $this->moneyRow('net_revenue', 'Receita líquida', $current, $previous, 'subtotal', true, 'in'),
            $this->moneyRow('cost', '(-) Custos dos serviços e produtos', $current, $previous, 'group', false, 'out', $this->children('cost', $currentGroups, $previousGroups, false)),
            $this->moneyRow('gross_profit', 'Lucro bruto', $current, $previous, 'subtotal', true, 'signed'),
            $this->marginRow('gross_margin', 'Margem bruta', $current, $previous),
            $this->moneyRow('operating_expense', '(-) Despesas operacionais', $current, $previous, 'group', false, 'out', $this->children('operating_expense', $currentGroups, $previousGroups, false)),
            $this->moneyRow('ebitda', 'EBITDA', $current, $previous, 'subtotal', true, 'signed'),
            $this->marginRow('ebitda_margin', 'Margem EBITDA', $current, $previous),
            $this->moneyRow('depreciation', '(-) Depreciação e amortização', $current, $previous, 'group', false, 'out', $this->children('depreciation', $currentGroups, $previousGroups, false)),
            $this->moneyRow('ebit', 'Resultado operacional (EBIT)', $current, $previous, 'subtotal', true, 'signed'),
            $this->marginRow('operating_margin', 'Margem operacional', $current, $previous),
            $this->moneyRow('financial', '(+/-) Resultado financeiro', $current, $previous, 'group', true, 'signed', $this->children('financial', $currentGroups, $previousGroups, true)),
            $this->moneyRow('tax', '(-) IR e CSLL', $current, $previous, 'group', false, 'out', $this->children('tax', $currentGroups, $previousGroups, false)),
            $this->moneyRow('net_income', 'Lucro líquido', $current, $previous, 'result', true, 'signed'),
            $this->marginRow('net_margin', 'Margem líquida', $current, $previous),
        ];
    }

    /**
     * @param  array<string, array<string, float>>  $currentGroups
     * @param  array<string, array<string, float>>  $previousGroups
     * @return array<int, array<string, mixed>>
     */
    private function children(string $line, array $currentGroups, array $previousGroups, bool $upIsGood): array
    {
        $current = $currentGroups[$line] ?? [];
        $previous = $previousGroups[$line] ?? [];
        $labels = array_values(array_unique([...array_keys($current), ...array_keys($previous)]));

        $rows = array_map(function (string $label) use ($current, $previous, $upIsGood) {
            $now = round($current[$label] ?? 0, 2);
            $then = round($previous[$label] ?? 0, 2);

            return [
                'label' => $label,
                'current' => $now,
                'previous' => $then,
                'delta' => $this->delta($now, $then),
                'up_is_good' => $upIsGood,
            ];
        }, $labels);

        $rows = array_values(array_filter(
            $rows,
            fn (array $row) => abs($row['current']) >= 0.005 || abs($row['previous']) >= 0.005,
        ));

        usort($rows, fn (array $a, array $b) => abs($b['current']) <=> abs($a['current']));

        return $rows;
    }

    /**
     * @param  array<string, float|null>  $current
     * @param  array<string, float|null>  $previous
     * @param  array<int, array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function moneyRow(
        string $id,
        string $label,
        array $current,
        array $previous,
        string $kind,
        bool $upIsGood,
        string $polarity,
        array $children = [],
    ): array {
        return [
            'id' => $id,
            'label' => $label,
            'kind' => $kind,
            'polarity' => $polarity,
            'up_is_good' => $upIsGood,
            'current' => $current[$id],
            'previous' => $previous[$id],
            'delta' => $this->delta((float) $current[$id], (float) $previous[$id]),
            'delta_unit' => 'percent',
            'children' => $children,
        ];
    }

    /**
     * @param  array<string, float|null>  $current
     * @param  array<string, float|null>  $previous
     * @return array<string, mixed>
     */
    private function marginRow(string $id, string $label, array $current, array $previous): array
    {
        $now = $current[$id];
        $then = $previous[$id];

        return [
            'id' => $id,
            'label' => $label,
            'kind' => 'margin',
            'polarity' => 'in',
            'up_is_good' => true,
            'current' => $now,
            'previous' => $then,
            'delta' => $now === null || $then === null ? null : round($now - $then, 1),
            'delta_unit' => 'points',
            'children' => [],
        ];
    }

    /**
     * @param  array<string, array<string, float|null>>  $figures
     * @param  array<int, Carbon>  $months
     * @return array<string, mixed>
     */
    private function trend(array $figures, array $months): array
    {
        return [
            'categories' => array_map(fn (Carbon $point) => $this->shortLabel($point), $months),
            'net_revenue' => array_map(fn (Carbon $point) => $figures[$point->format('Y-m')]['net_revenue'] ?? 0, $months),
            'ebitda' => array_map(fn (Carbon $point) => $figures[$point->format('Y-m')]['ebitda'] ?? 0, $months),
            'net_income' => array_map(fn (Carbon $point) => $figures[$point->format('Y-m')]['net_income'] ?? 0, $months),
        ];
    }

    /**
     * @param  array<string, float|null>  $current
     * @return array<int, array<string, mixed>>
     */
    private function waterfall(array $current): array
    {
        $changes = [
            ['label' => 'Receita bruta', 'amount' => (float) $current['revenue']],
            ['label' => 'Deduções', 'amount' => -1 * (float) $current['deduction']],
            ['label' => 'Custos', 'amount' => -1 * (float) $current['cost']],
            ['label' => 'Despesas operacionais', 'amount' => -1 * (float) $current['operating_expense']],
            ['label' => 'Depreciação', 'amount' => -1 * (float) $current['depreciation']],
            ['label' => 'Resultado financeiro', 'amount' => (float) $current['financial']],
            ['label' => 'IR / CSLL', 'amount' => -1 * (float) $current['tax']],
        ];

        $cursor = 0.0;
        $steps = [];

        foreach ($changes as $index => $change) {
            if ($index > 0 && abs($change['amount']) < 0.005) {
                continue;
            }

            $next = round($cursor + $change['amount'], 2);
            $steps[] = [
                'label' => $change['label'],
                'low' => min($cursor, $next),
                'high' => max($cursor, $next),
                'amount' => round($change['amount'], 2),
                'total' => false,
            ];
            $cursor = $next;
        }

        $netIncome = (float) $current['net_income'];
        $steps[] = [
            'label' => 'Lucro líquido',
            'low' => min(0, $netIncome),
            'high' => max(0, $netIncome),
            'amount' => $netIncome,
            'total' => true,
        ];

        return $steps;
    }

    /**
     * @param  array<string, float|null>  $current
     * @param  array<string, float|null>  $previous
     * @return array<int, array<string, string>>
     */
    private function insights(array $current, array $previous, string $compareLabel): array
    {
        $insights = [];
        $netMargin = $current['net_margin'];

        if ($netMargin !== null) {
            $insights[] = [
                'tone' => $netMargin >= 0 ? 'emerald' : 'rose',
                'title' => 'Margem líquida '.number_format($netMargin, 1, ',', '.').'%',
                'body' => 'Lucro líquido sobre a receita líquida do período.',
            ];
        }

        $moves = [
            ['label' => 'Receita bruta', 'key' => 'revenue', 'up_is_good' => true],
            ['label' => 'Deduções', 'key' => 'deduction', 'up_is_good' => false],
            ['label' => 'Custos', 'key' => 'cost', 'up_is_good' => false],
            ['label' => 'Despesas operacionais', 'key' => 'operating_expense', 'up_is_good' => false],
            ['label' => 'Lucro líquido', 'key' => 'net_income', 'up_is_good' => true],
        ];

        $scored = [];

        foreach ($moves as $move) {
            $diff = round((float) $current[$move['key']] - (float) $previous[$move['key']], 2);

            if (abs($diff) < 0.005) {
                continue;
            }

            $favorable = $move['up_is_good'] ? $diff : -$diff;
            $scored[] = [...$move, 'diff' => $diff, 'favorable' => $favorable];
        }

        if ($scored !== []) {
            usort($scored, fn (array $a, array $b) => $b['favorable'] <=> $a['favorable']);
            $best = $scored[0];
            $worst = $scored[array_key_last($scored)];

            $insights[] = [
                'tone' => 'emerald',
                'title' => $best['label'],
                'body' => $this->movementSentence($best['label'], $best['diff'], $compareLabel),
            ];

            if ($worst['key'] !== $best['key']) {
                $insights[] = [
                    'tone' => 'rose',
                    'title' => $worst['label'],
                    'body' => $this->movementSentence($worst['label'], $worst['diff'], $compareLabel),
                ];
            }
        }

        if ($insights === []) {
            $insights[] = [
                'tone' => 'sky',
                'title' => 'Sem movimento no período',
                'body' => 'Não há lançamentos de resultado neste mês. Caixa, bancos e patrimônio ficam fora do DRE.',
            ];
        }

        return array_slice($insights, 0, 3);
    }

    private function movementSentence(string $label, float $diff, string $compareLabel): string
    {
        $direction = $diff > 0 ? 'alta' : 'queda';
        $amount = 'R$ '.number_format(abs($diff), 2, ',', '.');

        return "{$label}: {$direction} de {$amount} em relação a {$compareLabel}.";
    }

    private function delta(float $current, float $previous): ?float
    {
        if (abs($previous) < 0.005) {
            return abs($current) < 0.005 ? 0.0 : null;
        }

        return round((($current - $previous) / abs($previous)) * 100, 1);
    }

    /**
     * @return array<int, Carbon>
     */
    private function monthRange(Carbon $start, Carbon $end): array
    {
        $months = [];
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor->copy();
            $cursor->addMonth();
        }

        return $months;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function monthOptions(Carbon $selected): array
    {
        $options = [];
        $cursor = now()->startOfMonth();

        for ($index = 0; $index < 24; $index++) {
            $options[$cursor->format('Y-m')] = [
                'value' => $cursor->format('Y-m'),
                'label' => $this->monthLabel($cursor),
            ];
            $cursor->subMonth();
        }

        $selectedKey = $selected->format('Y-m');

        if (! isset($options[$selectedKey])) {
            $options = [
                $selectedKey => [
                    'value' => $selectedKey,
                    'label' => $this->monthLabel($selected),
                ],
            ] + $options;
        }

        return array_values($options);
    }

    private function monthLabel(Carbon $date): string
    {
        return ucfirst($date->copy()->locale('pt_BR')->translatedFormat('F \d\e Y'));
    }

    private function shortLabel(Carbon $date): string
    {
        return mb_strtolower($date->copy()->locale('pt_BR')->isoFormat('MMM/YY'));
    }
}
