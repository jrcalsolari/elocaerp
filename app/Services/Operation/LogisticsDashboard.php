<?php

namespace App\Services\Operation;

use App\Enums\CommitmentType;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class LogisticsDashboard
{
    private const TREND_DAYS = 14;

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function commitments(): array
    {
        $active = $this->count(OperationalCommitment::query()->where('status', 'active'));
        $awaiting = $this->count(
            OperationalCommitment::query()->where('status', 'active')->whereNull('asset_id'),
        );
        $returnDependent = $this->count(
            OperationalCommitment::query()
                ->where('status', 'active')
                ->where('commitment_type', CommitmentType::Rental->value),
        );
        $completed = $this->count(OperationalCommitment::query()->where('status', 'completed'));
        $trend = $this->commitmentCoverageTrend();

        return $this->payload(
            kpis: [
                $this->kpi('active', 'Ativas', $active, 'reservas em aberto', 'emerald', 'bookmark', $trend, 'status = "active"'),
                $this->kpi('awaiting', 'Sem alocação', $awaiting, 'ativas sem bem', 'amber', 'box-open', filter: 'status = "active" AND asset IS EMPTY'),
                $this->kpi('return', 'Aguardam retorno', $returnDependent, 'reservas de locação', 'sky', 'rotate-left', filter: 'status = "active" AND commitment_type = "rental"'),
                $this->kpi('completed', 'Concluídas', $completed, 'encerradas', 'indigo', 'circle-check', filter: 'status = "completed"'),
            ],
            statusChartTitle: 'Por situação',
            statusChartSubtitle: 'Reservas atuais',
            statuses: $this->statusCounts(OperationalCommitment::query(), [
                'active' => 'Ativo',
                'completed' => 'Concluído',
                'cancelled' => 'Cancelado',
            ]),
            trendTitle: 'Reservas vigentes',
            trend: $trend,
            insights: $this->commitmentInsights($active, $awaiting, $returnDependent),
        );
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function shipments(): array
    {
        $open = $this->count(Shipment::query()->whereNotIn('status', ['completed', 'cancelled', 'delivered']));
        $scheduled = $this->count(Shipment::query()->where('status', 'scheduled'));
        $moving = $this->count(Shipment::query()->whereIn('status', ['shipped', 'in_transit']));
        $done = $this->count(Shipment::query()->whereIn('status', ['delivered', 'completed']));
        $trend = $this->dailyCounts(Shipment::query(), 'created_at');

        return $this->payload(
            kpis: [
                $this->kpi('open', 'Em aberto', $open, 'ainda não concluídos', 'amber', 'truck', $trend, 'status NOT IN ("completed", "cancelled", "delivered")'),
                $this->kpi('scheduled', 'Agendados', $scheduled, 'com situação agendada', 'sky', 'calendar', filter: 'status = "scheduled"'),
                $this->kpi('moving', 'A caminho', $moving, 'enviados ou em transporte', 'indigo', 'truck-fast', filter: 'status IN ("shipped", "in_transit")'),
                $this->kpi('done', 'Concluídos', $done, 'entregues ou encerrados', 'emerald', 'circle-check', filter: 'status IN ("delivered", "completed")'),
            ],
            statusChartTitle: 'Por situação',
            statusChartSubtitle: 'Envios atuais',
            statuses: $this->statusCounts(Shipment::query(), [
                'draft' => 'Rascunho',
                'pending' => 'Pendente',
                'scheduled' => 'Agendado',
                'shipped' => 'Enviado',
                'in_transit' => 'Em transporte',
                'delivered' => 'Entregue',
                'completed' => 'Concluído',
                'cancelled' => 'Cancelado',
            ]),
            trendTitle: 'Novos envios',
            trend: $trend,
            insights: $this->flowInsights('Envios em aberto', $open, 'Agendados', $scheduled, 'Nenhum envio em aberto.'),
        );
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function returns(): array
    {
        $pending = $this->count(ReturnEntry::query()->whereIn('status', ['scheduled', 'pending']));
        $inspection = $this->count(ReturnEntry::query()->where('status', 'in_inspection'));
        $received = $this->count(ReturnEntry::query()->where('status', 'received'));
        $completed = $this->count(ReturnEntry::query()->where('status', 'completed'));
        $trend = $this->dailyCounts(ReturnEntry::query(), 'created_at');

        return $this->payload(
            kpis: [
                $this->kpi('pending', 'Pendentes', $pending, 'agendados ou a receber', 'amber', 'clock', $trend, 'status IN ("scheduled", "pending")'),
                $this->kpi('inspection', 'Em vistoria', $inspection, 'aguardando laudo', 'sky', 'clipboard-check', filter: 'status = "in_inspection"'),
                $this->kpi('received', 'Recebidos', $received, 'já no depósito', 'indigo', 'warehouse', filter: 'status = "received"'),
                $this->kpi('completed', 'Concluídos', $completed, 'encerrados', 'emerald', 'circle-check', filter: 'status = "completed"'),
            ],
            statusChartTitle: 'Por situação',
            statusChartSubtitle: 'Retornos atuais',
            statuses: $this->statusCounts(ReturnEntry::query(), [
                'scheduled' => 'Agendado',
                'pending' => 'Pendente',
                'received' => 'Recebido',
                'in_inspection' => 'Em vistoria',
                'completed' => 'Concluído',
                'cancelled' => 'Cancelado',
            ]),
            trendTitle: 'Novos retornos',
            trend: $trend,
            insights: $this->flowInsights('Retornos pendentes', $pending, 'Em vistoria', $inspection, 'Nenhum retorno pendente.'),
        );
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function inspections(): array
    {
        $pending = $this->count(Inspection::query()->where('status', 'pending'));
        $progress = $this->count(Inspection::query()->where('status', 'in_progress'));
        $approved = $this->count(Inspection::query()->where('status', 'approved'));
        $rejected = $this->count(Inspection::query()->where('status', 'rejected'));
        $trend = $this->dailyCounts(Inspection::query(), 'created_at');

        return $this->payload(
            kpis: [
                $this->kpi('pending', 'Pendentes', $pending, 'sem conclusão', 'amber', 'clock', $trend, 'status = "pending"'),
                $this->kpi('progress', 'Em andamento', $progress, 'laudo aberto', 'sky', 'clipboard-check', filter: 'status = "in_progress"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'liberadas', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('rejected', 'Reprovadas', $rejected, 'com ressalva', 'rose', 'circle-xmark', filter: 'status = "rejected"'),
            ],
            statusChartTitle: 'Por situação',
            statusChartSubtitle: 'Vistorias atuais',
            statuses: $this->statusCounts(Inspection::query(), [
                'pending' => 'Pendente',
                'in_progress' => 'Em andamento',
                'approved' => 'Aprovada',
                'rejected' => 'Reprovada',
            ]),
            trendTitle: 'Novas vistorias',
            trend: $trend,
            insights: $this->flowInsights('Vistorias pendentes', $pending, 'Reprovadas', $rejected, 'Nenhuma vistoria pendente.'),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $kpis
     * @param  list<array{label: string, total: int}>  $statuses
     * @param  list<int>  $trend
     * @param  list<array{title: string, body: string, tone: string}>  $insights
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    private function payload(
        array $kpis,
        string $statusChartTitle,
        string $statusChartSubtitle,
        array $statuses,
        string $trendTitle,
        array $trend,
        array $insights,
    ): array {
        $days = $this->dayLabels();

        return [
            'kpis' => $kpis,
            'charts' => [
                [
                    'title' => $statusChartTitle,
                    'subtitle' => $statusChartSubtitle,
                    'categories' => array_column($statuses, 'label'),
                    'series' => [[
                        'name' => 'Registros',
                        'data' => array_column($statuses, 'total'),
                        'color' => '#6366f1',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nenhum registro para exibir.',
                ],
                [
                    'title' => $trendTitle,
                    'subtitle' => 'Últimos 14 dias',
                    'categories' => $days,
                    'series' => [[
                        'name' => $trendTitle,
                        'data' => $trend,
                        'color' => '#0ea5e9',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nada no período.',
                ],
            ],
            'insights' => $insights,
        ];
    }

    /**
     * @param  list<int>  $sparkline
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, int $value, string $hint, string $tone, string $icon, array $sparkline = [], string|array|null $filter = null): array
    {
        $kpi = compact('key', 'label', 'value', 'hint', 'tone', 'icon', 'sparkline');

        if ($filter !== null) {
            $kpi['filter'] = $filter;
        }

        return $kpi;
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{label: string, total: int}>
     */
    private function statusCounts(Builder $query, array $labels): array
    {
        $counts = (clone $query)
            ->selectRaw('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $labels = StatusDefinitionJoin::catalogLabelsForCommercialDocuments($query, $labels);
        $rows = [];

        foreach ($labels as $status => $label) {
            $total = (int) ($counts[$status] ?? 0);

            if ($total === 0) {
                continue;
            }

            $rows[] = ['label' => $label, 'total' => $total];
        }

        return $rows;
    }

    /**
     * Reservas cujo período cobre cada um dos últimos 14 dias.
     *
     * @return list<int>
     */
    private function commitmentCoverageTrend(): array
    {
        $rows = OperationalCommitment::query()
            ->where('status', '!=', 'cancelled')
            ->get(['start_date', 'end_date']);

        $counts = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $day = now()->startOfDay()->subDays($offset);
            $counts[] = $rows->filter(function ($row) use ($day) {
                if ($row->start_date === null || $row->start_date->copy()->startOfDay()->gt($day)) {
                    return false;
                }

                return $row->end_date === null || $row->end_date->copy()->endOfDay()->gte($day);
            })->count();
        }

        return $counts;
    }

    /**
     * @return list<int>
     */
    private function dailyCounts(Builder $query, string $column): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);
        $buckets = (clone $query)
            ->where($column, '>=', $start)
            ->selectRaw('DATE('.$column.') as day')
            ->selectRaw('COUNT(*) as total')
            ->groupByRaw('DATE('.$column.')')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->day)->toDateString());

        $counts = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $date = now()->startOfDay()->subDays($offset)->toDateString();
            $counts[] = (int) ($buckets->get($date)->total ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function dayLabels(): array
    {
        $labels = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $labels[] = now()->startOfDay()->subDays($offset)->format('d/m');
        }

        return $labels;
    }

    private function count(Builder $query): int
    {
        return (int) $query->count();
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function commitmentInsights(int $active, int $awaiting, int $returnDependent): array
    {
        if ($active === 0 && $awaiting === 0) {
            return [[
                'title' => 'Sem reservas ativas',
                'body' => 'Nenhum compromisso em aberto.',
                'tone' => 'sky',
            ]];
        }

        $items = [];

        if ($awaiting > 0) {
            $items[] = [
                'title' => 'Sem alocação',
                'body' => $this->countLabel($awaiting, 'reserva ativa está sem bem.', 'reservas ativas estão sem bem.'),
                'tone' => 'amber',
            ];
        }

        if ($returnDependent > 0) {
            $items[] = [
                'title' => 'Dependem de retorno',
                'body' => $this->countLabel($returnDependent, 'reserva de locação segue ativa.', 'reservas de locação seguem ativas.'),
                'tone' => 'sky',
            ];
        }

        if ($items === []) {
            $items[] = [
                'title' => 'Operação estável',
                'body' => $this->countLabel($active, 'reserva ativa, todas com bem.', 'reservas ativas, todas com bem.'),
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function flowInsights(string $openTitle, int $open, string $secondTitle, int $second, string $emptyBody): array
    {
        if ($open === 0 && $second === 0) {
            return [[
                'title' => 'Em dia',
                'body' => $emptyBody,
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($open > 0) {
            $items[] = [
                'title' => $openTitle,
                'body' => $this->countLabel($open, 'registro pede atenção.', 'registros pedem atenção.'),
                'tone' => 'amber',
            ];
        }

        if ($second > 0) {
            $items[] = [
                'title' => $secondTitle,
                'body' => $this->countLabel($second, 'registro nesta situação.', 'registros nesta situação.'),
                'tone' => $secondTitle === 'Reprovadas' ? 'rose' : 'sky',
            ];
        }

        return $items;
    }

    private function countLabel(int $count, string $singular, string $plural): string
    {
        return $count === 1 ? '1 '.$singular : $count.' '.$plural;
    }
}
