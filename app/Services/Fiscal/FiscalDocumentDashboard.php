<?php

namespace App\Services\Fiscal;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Support\Activation\ActivationOperationalScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FiscalDocumentDashboard
{
    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array<string, string>>}
     */
    public function overview(): array
    {
        $base = ActivationOperationalScope::fiscalDocuments();
        $draft = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $authorized = $this->count((clone $base)->where('status', 'authorized'));
        $rejected = $this->count((clone $base)->where('status', 'rejected'));
        $value = (float) (clone $base)->where('status', '!=', 'cancelled')->sum('total');
        $trend = $this->dailyCounts();

        return [
            'kpis' => [
                $this->kpi('draft', 'Rascunhos', $draft, 'ainda sem emissão', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, 'aguardando retorno', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('authorized', 'Autorizados', $authorized, 'aceitos pela SEFAZ', 'emerald', 'circle-check', filter: 'status = "authorized"'),
                $this->kpi('value', 'Valor', round($value, 2), 'exceto cancelados', 'indigo', 'coins'),
            ],
            'charts' => $this->charts($trend),
            'insights' => $this->insights($draft + $pending, $rejected, $authorized),
        ];
    }

    /**
     * @param  list<int>  $sparkline
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, int|float $value, string $hint, string $tone, string $icon, array $sparkline = [], string|array|null $filter = null): array
    {
        $kpi = compact('key', 'label', 'value', 'hint', 'tone', 'icon', 'sparkline');

        if ($filter !== null) {
            $kpi['filter'] = $filter;
        }

        return $kpi;
    }

    /**
     * @param  list<int>  $trend
     * @return list<array<string, mixed>>
     */
    private function charts(array $trend): array
    {
        $labels = StatusDefinition::query()
            ->where('entity_type', EntityType::FiscalDocument->value)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('label', 'key')
            ->all();
        $counts = ActivationOperationalScope::fiscalDocuments()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $categories = [];
        $data = [];

        foreach ($labels as $status => $label) {
            $total = (int) ($counts[$status] ?? 0);

            if ($total === 0) {
                continue;
            }

            $categories[] = $label;
            $data[] = $total;
        }

        return [
            [
                'title' => 'Por situação',
                'subtitle' => 'Notas atuais',
                'categories' => $categories,
                'series' => $categories === [] ? [] : [[
                    'name' => 'Notas',
                    'data' => $data,
                    'color' => '#6366f1',
                    'type' => 'column',
                ]],
                'empty' => 'Nenhum documento para exibir.',
            ],
            [
                'title' => 'Novas notas',
                'subtitle' => 'Últimos 14 dias',
                'categories' => $this->dayLabels(),
                'series' => [[
                    'name' => 'Novas notas',
                    'data' => $trend,
                    'color' => '#0ea5e9',
                    'type' => 'column',
                ]],
                'empty' => 'Nenhuma nota nos últimos 14 dias.',
            ],
        ];
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function insights(int $attention, int $rejected, int $authorized): array
    {
        $items = [];

        if ($rejected > 0) {
            $items[] = [
                'title' => 'Rejeitadas',
                'body' => $rejected === 1
                    ? '1 nota foi rejeitada pela SEFAZ.'
                    : "{$rejected} notas foram rejeitadas pela SEFAZ.",
                'tone' => 'rose',
            ];
        }

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 nota está em rascunho ou pendente.'
                    : "{$attention} notas estão em rascunho ou pendentes.",
                'tone' => 'amber',
            ];
        }

        if ($authorized > 0) {
            $items[] = [
                'title' => 'Autorizadas',
                'body' => $authorized === 1
                    ? '1 nota está autorizada.'
                    : "{$authorized} notas estão autorizadas.",
                'tone' => 'emerald',
            ];
        }

        if ($items === []) {
            $items[] = [
                'title' => 'Em dia',
                'body' => 'Nenhuma nota em aberto.',
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<int>
     */
    private function dailyCounts(): array
    {
        $start = now()->startOfDay()->subDays(13);
        $rows = ActivationOperationalScope::fiscalDocuments()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $counts = [];

        for ($index = 0; $index < 14; $index++) {
            $day = $start->copy()->addDays($index)->toDateString();
            $counts[] = (int) ($rows[$day] ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function dayLabels(): array
    {
        $start = now()->startOfDay()->subDays(13);
        $labels = [];

        for ($index = 0; $index < 14; $index++) {
            $labels[] = Carbon::parse($start)->addDays($index)->format('d/m');
        }

        return $labels;
    }

    private function count(Builder $query): int
    {
        return (int) $query->count();
    }
}
