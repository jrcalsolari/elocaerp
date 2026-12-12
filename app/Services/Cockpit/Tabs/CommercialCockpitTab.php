<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Status\StatusDefinitionJoin;

class CommercialCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'comercial';
    }

    public function label(): string
    {
        return 'Comercial';
    }

    public function icon(): string
    {
        return 'handshake';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $openStatuses = ['draft', 'open', 'pending', 'sent', 'negotiating'];

        $quotations = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Quotation)
            ->whereIn('status', $openStatuses)
            ->count();
        $proposals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Proposal)
            ->whereIn('status', $openStatuses)
            ->count();
        $negotiations = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Negotiation)
            ->whereIn('status', $openStatuses)
            ->count();

        $widgets = [
            $this->widget('open_quotations', 'Orçamentos abertos', $quotations, 'number', 'sky', 'open_quotations', null, [
                'size' => 'lg',
                'icon' => 'file-invoice',
            ]),
            $this->widget('open_proposals', 'Propostas', $proposals, 'number', 'indigo', 'open_proposals', null, [
                'size' => 'md',
                'icon' => 'file-signature',
            ]),
            $this->widget('open_negotiations', 'Negociações em aberto', $negotiations, 'number', 'amber', 'open_negotiations', null, [
                'size' => 'md',
                'icon' => 'handshake',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts($quotations, $proposals, $negotiations));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(int $quotations, int $proposals, int $negotiations): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->whereIn('type', [
                    CommercialDocumentType::Quotation,
                    CommercialDocumentType::Proposal,
                    CommercialDocumentType::Negotiation,
                ])
        );

        $quotationsMonth = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Quotation)->whereNotIn('status', ['cancelled']),
        );
        $proposalsMonth = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Proposal)->whereNotIn('status', ['cancelled']),
        );
        $negotiationsMonth = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Negotiation)->whereNotIn('status', ['cancelled']),
        );

        $pipelineValue = [
            (float) CommercialDocument::query()->where('type', CommercialDocumentType::Quotation)->whereIn('status', ['draft', 'open', 'pending', 'sent'])->sum('total'),
            (float) CommercialDocument::query()->where('type', CommercialDocumentType::Proposal)->whereIn('status', ['draft', 'open', 'pending', 'sent'])->sum('total'),
            (float) CommercialDocument::query()->where('type', CommercialDocumentType::Negotiation)->whereIn('status', ['draft', 'open', 'pending', 'sent', 'negotiating'])->sum('total'),
        ];

        $typeCounts = CommercialDocument::query()
            ->whereIn('type', [
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ])
            ->whereNotIn('status', ['cancelled'])
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $days14 = $charts->dayLabels(14);
        $dailyNew = $charts->countByDay(
            CommercialDocument::query()->whereIn('type', [
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ])->whereNotIn('status', ['cancelled']),
        );

        $pipelineValueMonthly = $charts->sumByMonth(
            CommercialDocument::query()->whereIn('type', [
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ])->whereIn('status', ['draft', 'open', 'pending', 'sent', 'negotiating']),
            'total',
        );

        $convertedMonthly = $charts->countByMonth(
            CommercialDocument::query()->whereIn('type', [
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
            ])->whereIn('status', ['completed', 'converted', 'approved']),
        );

        return [
            $charts->bar('commercial_funnel', 'Funil comercial', ['Orçamentos', 'Propostas', 'Negociações'], [
                ['name' => 'Abertos', 'data' => [$quotations, $proposals, $negotiations]],
            ], ['subtitle' => 'Documentos em andamento', 'valuePrefix' => '']),
            $charts->column('commercial_monthly', 'Novos documentos (6 meses)', $months, [
                ['name' => 'Orçamentos', 'data' => $quotationsMonth],
                ['name' => 'Propostas', 'data' => $proposalsMonth],
                ['name' => 'Negociações', 'data' => $negotiationsMonth],
            ], ['colSpan' => 2, 'valuePrefix' => '']),
            $charts->bar('commercial_pipeline_value', 'Valor em pipeline', ['Orçamentos', 'Propostas', 'Negociações'], [
                ['name' => 'Valor', 'data' => $pipelineValue],
            ]),
            $charts->donut('commercial_status_donut', 'Por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->donut('commercial_type_donut', 'Por tipo de documento', $charts->pluckGroupedDonut($typeCounts, function ($type) {
                return match ($type) {
                    CommercialDocumentType::Quotation->value => 'Orçamentos',
                    CommercialDocumentType::Proposal->value => 'Propostas',
                    CommercialDocumentType::Negotiation->value => 'Negociações',
                    default => ucfirst(str_replace('_', ' ', (string) $type)),
                };
            })),
            $charts->areaspline('commercial_daily_14d', 'Novos documentos — 14 dias', $days14, [[
                'name' => 'Documentos',
                'data' => $dailyNew,
            ]], ['valuePrefix' => '']),
            $charts->areaspline('commercial_pipeline_value_6m', 'Valor em pipeline (6 meses)', $months, [[
                'name' => 'Valor',
                'data' => $pipelineValueMonthly,
            ]]),
            $charts->column('commercial_converted_6m', 'Conversões mensais (6 meses)', $months, [[
                'name' => 'Convertidos',
                'data' => $convertedMonthly,
            ]], ['valuePrefix' => '']),
            $charts->productBar('commercial_top_products', 'Top produtos no pipeline (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ], 90)),
            $charts->dimensionBar('commercial_cost_center', 'Pipeline por centro de custo (90 dias)', app(CockpitFinancialDimensionChartService::class)->topCostCentersByDocuments([
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ], 90)),
            $charts->dimensionBar('commercial_chart_account', 'Plano de contas — títulos do pipeline (90 dias)', app(CockpitFinancialDimensionChartService::class)->topChartOfAccountsByLinkedTitles([
                CommercialDocumentType::Quotation,
                CommercialDocumentType::Proposal,
                CommercialDocumentType::Negotiation,
            ], null, 90)),
        ];
    }
}
