<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\EntityType;
use App\Enums\FiscalDocumentType;
use App\Models\BillingCycle;
use App\Models\FiscalDocument;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Activation\ActivationOperationalScope;
use App\Support\Fiscal\BillingCycleBillability;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;

class FiscalCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'fiscal';
    }

    public function label(): string
    {
        return 'Fiscal';
    }

    public function icon(): string
    {
        return 'file-invoice';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $pendingEmission = $this->pendingEmissionQuery()->count();

        $pendingBilling = BillingCycleBillability::scopePendingBillable(BillingCycle::query())->count();

        $dueMonth = BillingCycleBillability::scopePendingBillable(BillingCycle::query())
            ->whereBetween('due_date', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        $widgets = [
            $this->widget('fiscal_pending', 'NF pendente emissão', $pendingEmission, 'number', 'amber', 'fiscal_pending', null, [
                'size' => 'hero',
                'icon' => 'file-invoice-dollar',
            ]),
            $this->widget('billing_pending', 'Ciclos a faturar', $pendingBilling, 'number', 'sky', 'billing_pending', null, [
                'size' => 'md',
                'icon' => 'receipt',
            ]),
            $this->widget('billing_due_month', 'Vencendo no mês', $dueMonth, 'number', 'indigo', 'billing_due_month', null, [
                'size' => 'md',
                'icon' => 'calendar-check',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);

        $pendingByType = $this->pendingEmissionQuery()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $statusCounts = StatusDefinitionJoin::countByLabel(
            ActivationOperationalScope::fiscalDocuments(),
            EntityType::FiscalDocument
        );

        $authorizedMonthly = $charts->countByMonth(
            ActivationOperationalScope::fiscalDocuments()->where('status', 'authorized'),
            'issue_date',
        );
        $pendingMonthly = $charts->countByMonth(
            $this->pendingEmissionQuery(),
            'created_at',
        );

        $billingByMonth = collect(range(5, 0))->map(fn (int $offset) => BillingCycle::query()
            ->whereYear('due_date', now()->subMonths($offset)->year)
            ->whereMonth('due_date', now()->subMonths($offset)->month)
            ->count())->all();

        $billingPendingByMonth = collect(range(5, 0))->map(fn (int $offset) => BillingCycleBillability::scopePendingBillable(BillingCycle::query())
            ->whereYear('due_date', now()->subMonths($offset)->year)
            ->whereMonth('due_date', now()->subMonths($offset)->month)
            ->count())->all();

        $authorizedByType = ActivationOperationalScope::fiscalDocuments()
            ->where('status', 'authorized')
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $billingStatusCounts = StatusDefinitionJoin::countByLabel(
            BillingCycle::query(),
            EntityType::BillingCycle
        );

        $authorizedValueMonthly = $charts->sumByMonth(
            ActivationOperationalScope::fiscalDocuments()->where('status', 'authorized'),
            'total',
            'issue_date',
        );

        return [
            $charts->bar('fiscal_pending_by_type', 'NF pendentes por tipo', $pendingByType->keys()->map(function ($type) {
                $enum = FiscalDocumentType::tryFrom($type);

                return $enum?->label() ?? ucfirst(str_replace('_', ' ', $type));
            })->all(), [[
                'name' => 'Pendentes',
                'data' => $pendingByType->values()->map(fn ($v) => (int) $v)->all(),
            ]], ['emptyMessage' => 'Nenhuma NF pendente de emissão.', 'valuePrefix' => '']),
            $charts->column('fiscal_billing_cycles_month', 'Ciclos de faturamento — 6 meses', $months, [[
                'name' => 'Ciclos',
                'data' => $billingByMonth,
            ]], ['valuePrefix' => '']),
            $charts->column('fiscal_nf_monthly', 'NF emitidas vs pendentes (6 meses)', $months, [
                ['name' => 'Autorizadas', 'data' => $authorizedMonthly],
                ['name' => 'Pendentes', 'data' => $pendingMonthly],
            ], ['valuePrefix' => '']),
            $charts->column('fiscal_billing_pending_month', 'Ciclos pendentes por mês', $months, [[
                'name' => 'Pendentes',
                'data' => $billingPendingByMonth,
            ]], ['valuePrefix' => '']),
            $charts->donut('fiscal_status_donut', 'Documentos fiscais por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->donut('fiscal_authorized_by_type', 'Autorizadas por tipo', $charts->pluckGroupedDonut($authorizedByType, function ($type) {
                $enum = FiscalDocumentType::tryFrom($type);

                return $enum?->label() ?? ucfirst(str_replace('_', ' ', (string) $type));
            })),
            $charts->donut('fiscal_billing_status', 'Ciclos de faturamento por status', $charts->pluckGroupedDonut($billingStatusCounts)),
            $charts->areaspline('fiscal_authorized_value_6m', 'Valor autorizado (6 meses)', $months, [[
                'name' => 'Valor',
                'data' => $authorizedValueMonthly,
            ]]),
            $charts->productBar('fiscal_top_products', 'Top produtos em NF autorizadas (90 dias)', app(CockpitProductChartService::class)->topByAuthorizedFiscalDocuments(90)),
        ];
    }

    /**
     * @return Builder<FiscalDocument>
     */
    private function pendingEmissionQuery(): Builder
    {
        return ActivationOperationalScope::fiscalDocuments()
            ->whereIn('type', [
                FiscalDocumentType::Nfe->value,
                FiscalDocumentType::Nfse->value,
                FiscalDocumentType::Nfce->value,
            ])
            ->whereIn('status', ['draft', 'pending', 'processing']);
    }
}
