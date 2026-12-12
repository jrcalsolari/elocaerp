<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\TicketStatus;
use App\Models\CommercialDocument;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class TicketDashboard
{
    private const TREND_DAYS = 14;

    public function __construct(
        private readonly SlaCalculator $sla,
    ) {}

    /**
     * @return array{stats: array{open: int, waiting: int, at_risk: int, breached: int}, dashboard: array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}}
     */
    public function present(): array
    {
        $stats = $this->stats();
        $tickets = $this->tickets();
        $trend = $this->dailyCounts(clone $tickets, 'created_at');
        $statuses = $this->statusRows(clone $tickets, [
            TicketStatus::Open->value => 'Aberto',
            TicketStatus::InProgress->value => 'Em atendimento',
            TicketStatus::Waiting->value => 'Aguardando',
            TicketStatus::Resolved->value => 'Resolvido',
            TicketStatus::Closed->value => 'Encerrado',
            TicketStatus::Cancelled->value => 'Cancelado',
        ]);

        return [
            'stats' => $stats,
            'dashboard' => [
                'kpis' => [
                    $this->kpi('open', 'Abertos', $stats['open'], 'abertos ou em atendimento', 'sky', 'headset', $trend, 'status IN ("open", "in_progress")'),
                    $this->kpi('waiting', 'Aguardando', $stats['waiting'], 'parados por retorno', 'amber', 'clock', filter: 'status = "waiting"'),
                    $this->kpi('at_risk', 'Em risco', $stats['at_risk'], 'SLA perto do limite', 'amber', 'triangle-exclamation', filter: ['sla_card' => 'at_risk']),
                    $this->kpi('breached', 'Violados', $stats['breached'], 'SLA estourado', 'rose', 'ban', filter: ['sla_card' => 'breached']),
                ],
                'charts' => [
                    [
                        'title' => 'Por situação',
                        'subtitle' => 'Chamados atuais',
                        'categories' => array_column($statuses, 'label'),
                        'series' => [[
                            'name' => 'Chamados',
                            'data' => array_column($statuses, 'total'),
                            'color' => '#6366f1',
                            'type' => 'column',
                        ]],
                        'empty' => 'Nenhum chamado para exibir.',
                    ],
                    [
                        'title' => 'Novos chamados',
                        'subtitle' => 'Últimos 14 dias',
                        'categories' => $this->dayLabels(),
                        'series' => [[
                            'name' => 'Novos chamados',
                            'data' => $trend,
                            'color' => '#0ea5e9',
                            'type' => 'column',
                        ]],
                        'empty' => 'Nada no período.',
                    ],
                ],
                'insights' => $this->insights($stats['open'], $stats['waiting'], $stats['at_risk'], $stats['breached']),
            ],
        ];
    }

    /**
     * @return array{open: int, waiting: int, at_risk: int, breached: int}
     */
    public function stats(): array
    {
        $open = $this->count($this->tickets()->whereIn('status', [
            TicketStatus::Open->value,
            TicketStatus::InProgress->value,
        ]));
        $waiting = $this->count($this->tickets()->where('status', TicketStatus::Waiting->value));
        $sla = $this->slaTicketIds();

        return [
            'open' => $open,
            'waiting' => $waiting,
            'at_risk' => count($sla['at_risk']),
            'breached' => count($sla['breached']),
        ];
    }

    /**
     * Chamados ativos separados pelo mesmo cálculo da listagem.
     *
     * @return array{at_risk: list<string>, breached: list<string>}
     */
    public function slaTicketIds(): array
    {
        $ids = ['at_risk' => [], 'breached' => []];

        $activeTickets = $this->tickets()
            ->whereNotIn('status', [
                TicketStatus::Closed->value,
                TicketStatus::Cancelled->value,
            ])
            ->with(['branch.attendanceWindows', 'branch.holidays', 'ticketDetails'])
            ->get(['id', 'status', 'branch_id', 'created_at']);

        foreach ($activeTickets as $ticket) {
            $details = $ticket->ticketDetails;
            $branch = $ticket->branch;

            if (! $details || ! $branch) {
                continue;
            }

            $state = $this->sla->aggregateState($ticket, $details, $branch);

            if ($state === 'breached' || $state === 'at_risk') {
                $ids[$state][] = (string) $ticket->id;
            }
        }

        return $ids;
    }

    /**
     * @return Builder<CommercialDocument>
     */
    private function tickets(): Builder
    {
        return CommercialDocument::query()->where('type', CommercialDocumentType::Ticket);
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
     * @param  array<string, string>  $labels
     * @return list<array{label: string, total: int}>
     */
    private function statusRows(Builder $query, array $labels): array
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
    private function insights(int $open, int $waiting, int $atRisk, int $breached): array
    {
        if ($open === 0 && $waiting === 0 && $atRisk === 0 && $breached === 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhum chamado em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($breached > 0) {
            $items[] = [
                'title' => 'SLA violado',
                'body' => $breached === 1
                    ? '1 chamado estourou o prazo.'
                    : $breached.' chamados estouraram o prazo.',
                'tone' => 'rose',
            ];
        }

        if ($atRisk > 0) {
            $items[] = [
                'title' => 'Em risco',
                'body' => $atRisk === 1
                    ? '1 chamado está perto de violar o SLA.'
                    : $atRisk.' chamados estão perto de violar o SLA.',
                'tone' => 'amber',
            ];
        }

        $attention = $open + $waiting;

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 chamado está aberto ou aguardando.'
                    : $attention.' chamados estão abertos ou aguardando.',
                'tone' => 'sky',
            ];
        }

        return array_slice($items, 0, 3);
    }
}
