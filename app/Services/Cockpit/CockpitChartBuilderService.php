<?php

namespace App\Services\Cockpit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CockpitChartBuilderService
{
    /**
     * @param  array<int, array{name: string, data: array<int, float|int>}>  $series
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function column(string $id, string $title, array $categories, array $series, array $options = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'column',
            'title' => $title,
            'categories' => $categories,
            'series' => $series,
            'height' => 300,
        ], $options);
    }

    /**
     * @param  array<int, array{name: string, data: array<int, float|int>}>  $series
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function bar(string $id, string $title, array $categories, array $series, array $options = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'bar',
            'title' => $title,
            'categories' => $categories,
            'series' => $series,
            'height' => max(280, count($categories) * 36),
        ], $options);
    }

    /**
     * @param  array<int, array{name: string, y: float|int}>  $data
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function donut(string $id, string $title, array $data, array $options = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'donut',
            'title' => $title,
            'height' => 280,
            'valuePrefix' => '',
            'series' => [[
                'name' => 'Quantidade',
                'colorByPoint' => true,
                'data' => $data,
            ]],
            'emptyMessage' => 'Sem dados para exibir.',
        ], $options);
    }

    /**
     * @param  array<int, array{name: string, data: array<int, float|int>}>  $series
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function areaspline(string $id, string $title, array $categories, array $series, array $options = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'areaspline',
            'title' => $title,
            'categories' => $categories,
            'series' => $series,
            'height' => 300,
        ], $options);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function gauge(string $id, string $title, float $value, array $options = []): array
    {
        return array_merge([
            'id' => $id,
            'type' => 'gauge',
            'title' => $title,
            'height' => 260,
            'value' => $value,
            'valuePrefix' => '',
        ], $options);
    }

    /**
     * @return array<int, string>
     */
    public function monthLabels(int $months = 6, bool $short = true): array
    {
        return collect(range($months - 1, 0))
            ->map(fn (int $offset) => now()->subMonths($offset)->translatedFormat($short ? 'M/y' : 'M Y'))
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function dayLabels(int $days = 14): array
    {
        return collect(range($days - 1, 0))
            ->map(fn (int $offset) => now()->subDays($offset)->format('d/m'))
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function countByMonth(Builder $query, string $dateColumn = 'created_at', int $months = 6): array
    {
        return collect(range($months - 1, 0))->map(function (int $offset) use ($query, $dateColumn) {
            $month = now()->subMonths($offset);

            return (clone $query)
                ->whereYear($dateColumn, $month->year)
                ->whereMonth($dateColumn, $month->month)
                ->count();
        })->all();
    }

    /**
     * @return array<int, float>
     */
    public function sumByMonth(Builder $query, string $sumColumn, string $dateColumn = 'created_at', int $months = 6): array
    {
        return collect(range($months - 1, 0))->map(function (int $offset) use ($query, $sumColumn, $dateColumn) {
            $month = now()->subMonths($offset);

            return (float) (clone $query)
                ->whereYear($dateColumn, $month->year)
                ->whereMonth($dateColumn, $month->month)
                ->sum($sumColumn);
        })->all();
    }

    /**
     * @return array<int, int>
     */
    public function countByDay(Builder $query, int $days = 14, string $dateColumn = 'created_at'): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) use ($query, $dateColumn) {
            return (clone $query)
                ->whereDate($dateColumn, now()->subDays($offset)->toDateString())
                ->count();
        })->all();
    }

    /**
     * @return array<int, float>
     */
    public function sumByDay(Builder $query, string $sumColumn, int $days = 14, string $dateColumn = 'created_at'): array
    {
        return collect(range($days - 1, 0))->map(function (int $offset) use ($query, $sumColumn, $dateColumn) {
            return (float) (clone $query)
                ->whereDate($dateColumn, now()->subDays($offset)->toDateString())
                ->sum($sumColumn);
        })->all();
    }

    /**
     * @param  array<int, array{name: string, total?: float|int, quantity?: float|int, y?: float|int}>  $rows
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function productBar(string $id, string $title, array $rows, string $valueKey = 'total', array $options = []): array
    {
        $seriesName = $options['seriesName'] ?? match ($valueKey) {
            'quantity' => 'Quantidade',
            default => 'Valor',
        };

        unset($options['seriesName']);

        $defaults = ['emptyMessage' => 'Sem produtos no período.'];
        if ($valueKey === 'quantity') {
            $defaults['valuePrefix'] = '';
        }

        return $this->bar($id, $title, collect($rows)->pluck('name')->all(), [[
            'name' => $seriesName,
            'data' => collect($rows)->pluck($valueKey)->map(fn ($value) => (float) $value)->all(),
        ]], array_merge($defaults, $options));
    }

    /**
     * @param  array<int, array{name: string, in?: float, out?: float, total?: float}>  $rows
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function dimensionInOutColumn(string $id, string $title, array $rows, array $options = []): array
    {
        return $this->column($id, $title, collect($rows)->pluck('name')->all(), [
            ['name' => 'Entradas', 'data' => collect($rows)->pluck('in')->map(fn ($v) => (float) $v)->all()],
            ['name' => 'Saídas', 'data' => collect($rows)->pluck('out')->map(fn ($v) => (float) $v)->all()],
        ], array_merge([
            'emptyMessage' => 'Sem movimentação no período.',
        ], $options));
    }

    /**
     * @param  array<int, array{name: string, total?: float|int, quantity?: float|int}>  $rows
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function dimensionBar(string $id, string $title, array $rows, string $valueKey = 'total', array $options = []): array
    {
        return $this->productBar($id, $title, $rows, $valueKey, array_merge([
            'emptyMessage' => 'Sem dados no período.',
        ], $options));
    }

    /**
     * @return array<int, array{name: string, y: int|float}>
     */
    public function pluckGroupedDonut(Collection $counts, ?callable $labelFormatter = null): array
    {
        return $counts->map(function ($count, $key) use ($labelFormatter) {
            $label = $labelFormatter ? $labelFormatter($key) : ucfirst(str_replace('_', ' ', (string) $key));

            return ['name' => $label, 'y' => (int) $count];
        })->values()->all();
    }
}
