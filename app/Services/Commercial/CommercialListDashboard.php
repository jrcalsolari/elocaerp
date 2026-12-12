<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CommercialListDashboard
{
    private const TREND_DAYS = 14;

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function quotations(): array
    {
        $base = $this->documents(CommercialDocumentType::Quotation);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $expiredDrafts = $this->count((clone $base)
            ->where('status', 'draft')
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString()));
        $expiredPending = $this->count((clone $base)
            ->where('status', 'pending')
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString()));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $trend = $this->dailyCounts(clone $base, 'created_at');
        $openHint = $expiredDrafts === 1
            ? '1 com validade vencida'
            : ($expiredDrafts > 1 ? $expiredDrafts.' com validade vencida' : 'ainda sem envio');
        $pendingHint = $expiredPending === 1
            ? '1 com validade vencida'
            : ($expiredPending > 1 ? $expiredPending.' com validade vencida' : 'aguardando retorno');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, $openHint, 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, $pendingHint, 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovados', $approved, 'prontos para converter', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('finished', 'Finalizados', $finished, 'encerrados', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
            ],
            'charts' => $this->charts(clone $base, [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovado',
                'completed' => 'Finalizado',
                'cancelled' => 'Cancelado',
            ], 'Orçamentos atuais', 'Orçamentos', 'Novos orçamentos', 'Nenhum orçamento para exibir.', $trend),
            'insights' => $this->quotationInsights($open + $pending, $approved, $expiredDrafts + $expiredPending),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function proposals(): array
    {
        $base = $this->documents(CommercialDocumentType::Proposal);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $expiredDrafts = $this->count((clone $base)
            ->where('status', 'draft')
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString()));
        $expiredPending = $this->count((clone $base)
            ->where('status', 'pending')
            ->whereNotNull('valid_until')
            ->whereDate('valid_until', '<', now()->toDateString()));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $trend = $this->dailyCounts(clone $base, 'created_at');
        $openHint = $expiredDrafts === 1
            ? '1 com validade vencida'
            : ($expiredDrafts > 1 ? $expiredDrafts.' com validade vencida' : 'ainda sem envio');
        $pendingHint = $expiredPending === 1
            ? '1 com validade vencida'
            : ($expiredPending > 1 ? $expiredPending.' com validade vencida' : 'aguardando retorno');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, $openHint, 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, $pendingHint, 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'já aprovadas', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('finished', 'Finalizadas', $finished, 'encerradas', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
            ],
            'charts' => $this->charts(clone $base, [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'completed' => 'Finalizada',
                'cancelled' => 'Cancelada',
            ], 'Propostas atuais', 'Propostas', 'Novas propostas', 'Nenhuma proposta para exibir.', $trend),
            'insights' => $this->proposalInsights($open + $pending, $approved, $expiredDrafts + $expiredPending),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function negotiations(): array
    {
        $base = $this->documents(CommercialDocumentType::Negotiation);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $trend = $this->dailyCounts(clone $base, 'created_at');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem proposta', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, 'em análise', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'já aprovadas', 'emerald', 'circle-check', filter: 'status = "approved"'),
            ],
            'charts' => $this->charts(clone $base, [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'cancelled' => 'Cancelada',
            ], 'Negociações atuais', 'Negociações', 'Novas negociações', 'Nenhuma negociação para exibir.', $trend),
            'insights' => $this->negotiationInsights($open + $pending, $approved),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function rentals(): array
    {
        $base = $this->documents(CommercialDocumentType::Rental);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $active = $this->count((clone $base)->where('status', 'active'));
        $overdue = $this->count((clone $base)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', now()->toDateString()));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $value = (float) (clone $base)->where('status', '!=', 'cancelled')->sum('total');
        $trend = $this->dailyCounts(clone $base, 'created_at');
        $activeHint = $overdue === 1
            ? '1 com fim vencido'
            : ($overdue > 1 ? $overdue.' com fim vencido' : 'em andamento');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem início', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('active', 'Ativas', $active, $activeHint, 'emerald', 'file-signature', filter: 'status = "active"'),
                $this->kpi('finished', 'Finalizadas', $finished, 'encerradas', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
                $this->kpi('value', 'Valor', round($value, 2), 'exceto canceladas', 'sky', 'coins'),
            ],
            'charts' => $this->charts(clone $base, $this->rentalStatusLabels(), 'Locações atuais', 'Locações', 'Novas locações', 'Nenhuma locação para exibir.', $trend),
            'insights' => $this->rentalInsights($open, $active, $value, $overdue),
        ];
    }

    /**
     * Contratos fiscais são as locações, com os rótulos do catálogo de contrato.
     *
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function contracts(): array
    {
        $base = $this->documents(CommercialDocumentType::Rental);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $active = $this->count((clone $base)->where('status', 'active'));
        $overdue = $this->count((clone $base)
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', now()->toDateString()));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $value = (float) (clone $base)->where('status', '!=', 'cancelled')->sum('total');
        $trend = $this->dailyCounts(clone $base, 'created_at');
        $activeHint = $overdue === 1
            ? '1 com fim vencido'
            : ($overdue > 1 ? $overdue.' com fim vencido' : 'em vigência');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem início', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('active', 'Ativos', $active, $activeHint, 'emerald', 'file-contract', filter: 'status = "active"'),
                $this->kpi('finished', 'Finalizados', $finished, 'encerrados', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
                $this->kpi('value', 'Valor', round($value, 2), 'exceto cancelados', 'sky', 'coins'),
            ],
            'charts' => $this->charts(clone $base, $this->rentalStatusLabels(), 'Contratos atuais', 'Contratos', 'Novos contratos', 'Nenhum contrato para exibir.', $trend),
            'insights' => $this->contractInsights($open, $active, $value, $overdue),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function sales(): array
    {
        $base = $this->documents(CommercialDocumentType::Sale);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $value = (float) (clone $base)->where('status', '!=', 'cancelled')->sum('total');
        $trend = $this->dailyCounts(clone $base, 'created_at');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem aprovação', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, 'aguardando aprovação', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'com estoque e financeiro', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('finished', 'Finalizadas', $finished, 'encerradas', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
            ],
            'charts' => $this->charts(clone $base, [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'completed' => 'Finalizada',
                'cancelled' => 'Cancelada',
            ], 'Vendas atuais', 'Vendas', 'Novas vendas', 'Nenhuma venda para exibir.', $trend),
            'insights' => $this->moneyInsights(
                $open + $pending,
                $approved,
                $value,
                'venda',
                'vendas',
                'Nenhuma venda em aberto.',
                'está em aberto ou pendente',
                'estão em aberto ou pendentes',
                'Aprovada',
                'Aprovadas',
                'já foi aprovada',
                'já foram aprovadas',
            ),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function returns(): array
    {
        $base = $this->documents(CommercialDocumentType::SaleReturn);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $cancelled = $this->count((clone $base)->where('status', 'cancelled'));
        $trend = $this->dailyCounts(clone $base, 'created_at');

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem conclusão', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, 'aguardando conclusão', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'registradas', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('cancelled', 'Canceladas', $cancelled, 'estornadas', 'rose', 'ban', filter: 'status = "cancelled"'),
            ],
            'charts' => $this->charts(clone $base, [
                'draft' => 'Em aberto',
                'pending' => 'Pendente',
                'approved' => 'Aprovada',
                'completed' => 'Finalizada',
                'cancelled' => 'Cancelada',
            ], 'Devoluções atuais', 'Devoluções', 'Novas devoluções', 'Nenhuma devolução para exibir.', $trend),
            'insights' => $this->returnInsights($open + $pending, $approved, $cancelled),
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @param  list<int>  $trend
     * @return list<array<string, mixed>>
     */
    private function charts(Builder $base, array $labels, string $statusSubtitle, string $seriesName, string $trendTitle, string $empty, array $trend): array
    {
        $statuses = $this->statusRows($base, $labels);

        return [
            [
                'title' => 'Por situação',
                'subtitle' => $statusSubtitle,
                'categories' => array_column($statuses, 'label'),
                'series' => [[
                    'name' => $seriesName,
                    'data' => array_column($statuses, 'total'),
                    'color' => '#6366f1',
                    'type' => 'column',
                ]],
                'empty' => $empty,
            ],
            [
                'title' => $trendTitle,
                'subtitle' => 'Últimos 14 dias',
                'categories' => $this->dayLabels(),
                'series' => [[
                    'name' => $trendTitle,
                    'data' => $trend,
                    'color' => '#0ea5e9',
                    'type' => 'column',
                ]],
                'empty' => 'Nada no período.',
            ],
        ];
    }

    /**
     * @return Builder<CommercialDocument>
     */
    private function documents(CommercialDocumentType $type): Builder
    {
        return CommercialDocument::query()->where('type', $type->value);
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
    private function proposalInsights(int $attention, int $ready, int $expired): array
    {
        $items = [];

        if ($expired > 0) {
            $items[] = [
                'title' => 'Validade vencida',
                'body' => $expired === 1
                    ? '1 proposta em aberto ou pendente já passou da validade.'
                    : $expired.' propostas em aberto ou pendentes já passaram da validade.',
                'tone' => 'rose',
            ];
        }

        return array_slice([
            ...$items,
            ...$this->pipelineInsights(
                $attention,
                $ready,
                'proposta',
                'propostas',
                'Nenhuma proposta em aberto.',
                'está em aberto ou pendente',
                'estão em aberto ou pendentes',
                'Pronta para avançar',
                'Prontas para avançar',
                'já foi aprovada',
                'já foram aprovadas',
            ),
        ], 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function negotiationInsights(int $attention, int $ready): array
    {
        return $this->pipelineInsights(
            $attention,
            $ready,
            'negociação',
            'negociações',
            'Nenhuma negociação em aberto.',
            'está em aberto ou pendente',
            'estão em aberto ou pendentes',
            'Pronta para avançar',
            'Prontas para avançar',
            'já foi aprovada',
            'já foram aprovadas',
        );
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function quotationInsights(int $attention, int $ready, int $expired): array
    {
        $items = [];

        if ($expired > 0) {
            $items[] = [
                'title' => 'Validade vencida',
                'body' => $expired === 1
                    ? '1 orçamento em aberto ou pendente já passou da validade.'
                    : $expired.' orçamentos em aberto ou pendentes já passaram da validade.',
                'tone' => 'rose',
            ];
        }

        return array_slice([
            ...$items,
            ...$this->pipelineInsights(
                $attention,
                $ready,
                'orçamento',
                'orçamentos',
                'Nenhum orçamento em aberto.',
                'está em aberto ou pendente',
                'estão em aberto ou pendentes',
                'Pronto para converter',
                'Prontos para converter',
                'já foi aprovado',
                'já foram aprovados',
            ),
        ], 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function pipelineInsights(
        int $attention,
        int $ready,
        string $one,
        string $many,
        string $empty,
        string $attentionOne,
        string $attentionMany,
        string $readyTitleOne,
        string $readyTitleMany,
        string $readyOne,
        string $readyMany,
    ): array {
        if ($attention === 0 && $ready === 0) {
            return [[
                'title' => 'Em dia',
                'body' => $empty,
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? "1 {$one} {$attentionOne}."
                    : "{$attention} {$many} {$attentionMany}.",
                'tone' => 'amber',
            ];
        }

        if ($ready > 0) {
            $items[] = [
                'title' => $ready === 1 ? $readyTitleOne : $readyTitleMany,
                'body' => $ready === 1
                    ? "1 {$one} {$readyOne}."
                    : "{$ready} {$many} {$readyMany}.",
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return array<string, string>
     */
    private function rentalStatusLabels(): array
    {
        return [
            'draft' => 'Em aberto',
            'active' => 'Ativo',
            'completed' => 'Finalizado',
            'cancelled' => 'Cancelado',
            'negotiation' => 'Em negociação',
            'pending' => 'Aguardando aprovação',
            'approved' => 'Aprovada',
            'pending_signature' => 'Aguardando assinatura',
            'signed' => 'Assinada',
            'reserved' => 'Reservada',
            'in_preparation' => 'Em preparação',
            'partially_shipped' => 'Parcialmente enviada',
            'partially_returned' => 'Parcialmente retornada',
            'renewing' => 'Em renovação',
            'reversed' => 'Estornada',
        ];
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function rentalInsights(int $open, int $active, float $value, int $overdue = 0): array
    {
        if ($open === 0 && $active === 0 && $value <= 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhuma locação em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($overdue > 0) {
            $items[] = [
                'title' => 'Fim vencido',
                'body' => $overdue === 1
                    ? '1 locação ativa já passou da data de fim.'
                    : $overdue.' locações ativas já passaram da data de fim.',
                'tone' => 'rose',
            ];
        }

        if ($open > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $open === 1
                    ? '1 locação ainda está em aberto.'
                    : $open.' locações ainda estão em aberto.',
                'tone' => 'amber',
            ];
        }

        $onTime = $active - $overdue;

        if ($onTime > 0) {
            $items[] = [
                'title' => 'Ativas',
                'body' => $onTime === 1
                    ? '1 locação está em andamento.'
                    : $onTime.' locações estão em andamento.',
                'tone' => 'emerald',
            ];
        }

        if ($value > 0) {
            $items[] = [
                'title' => 'Em carteira',
                'body' => 'O valor das locações, exceto as canceladas, soma '.$this->money($value).'.',
                'tone' => 'sky',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function contractInsights(int $open, int $active, float $value, int $overdue = 0): array
    {
        if ($open === 0 && $active === 0 && $value <= 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhum contrato em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($overdue > 0) {
            $items[] = [
                'title' => 'Fim vencido',
                'body' => $overdue === 1
                    ? '1 contrato ativo já passou da data de fim.'
                    : $overdue.' contratos ativos já passaram da data de fim.',
                'tone' => 'rose',
            ];
        }

        if ($open > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $open === 1
                    ? '1 contrato ainda está em aberto.'
                    : $open.' contratos ainda estão em aberto.',
                'tone' => 'amber',
            ];
        }

        $onTime = $active - $overdue;

        if ($onTime > 0) {
            $items[] = [
                'title' => 'Em vigência',
                'body' => $onTime === 1
                    ? '1 contrato está em vigência.'
                    : $onTime.' contratos estão em vigência.',
                'tone' => 'emerald',
            ];
        }

        if ($value > 0) {
            $items[] = [
                'title' => 'Em carteira',
                'body' => 'O valor dos contratos, exceto os cancelados, soma '.$this->money($value).'.',
                'tone' => 'sky',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function moneyInsights(
        int $attention,
        int $ready,
        float $value,
        string $one,
        string $many,
        string $empty,
        string $attentionOne,
        string $attentionMany,
        string $readyTitleOne,
        string $readyTitleMany,
        string $readyOne,
        string $readyMany,
    ): array {
        $items = $this->pipelineInsights(
            $attention,
            $ready,
            $one,
            $many,
            $empty,
            $attentionOne,
            $attentionMany,
            $readyTitleOne,
            $readyTitleMany,
            $readyOne,
            $readyMany,
        );

        if ($value <= 0 || ($attention === 0 && $ready === 0)) {
            return $items;
        }

        $items[] = [
            'title' => 'Em carteira',
            'body' => 'O valor das vendas, exceto as canceladas, soma '.$this->money($value).'.',
            'tone' => 'sky',
        ];

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function returnInsights(int $attention, int $approved, int $cancelled): array
    {
        if ($attention === 0 && $approved === 0 && $cancelled === 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhuma devolução registrada.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 devolução está em aberto ou pendente.'
                    : $attention.' devoluções estão em aberto ou pendentes.',
                'tone' => 'amber',
            ];
        }

        if ($approved > 0) {
            $items[] = [
                'title' => 'Registradas',
                'body' => $approved === 1
                    ? '1 devolução já foi aprovada.'
                    : $approved.' devoluções já foram aprovadas.',
                'tone' => 'emerald',
            ];
        }

        if ($cancelled > 0) {
            $items[] = [
                'title' => 'Canceladas',
                'body' => $cancelled === 1
                    ? '1 devolução foi cancelada.'
                    : $cancelled.' devoluções foram canceladas.',
                'tone' => 'rose',
            ];
        }

        return array_slice($items, 0, 3);
    }

    private function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}
