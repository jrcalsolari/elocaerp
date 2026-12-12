<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use Illuminate\Support\Facades\DB;

/**
 * Reajuste percentual de preços: efeito na receita mensal média de vendas e locações dos últimos 90 dias.
 */
class PriceAdjustmentSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'price_adjustment';
    }

    public function label(): string
    {
        return 'Reajustar preços';
    }

    public function description(): string
    {
        return 'Estime o efeito de um reajuste na receita mensal, com uma perda de volume opcional.';
    }

    public function permission(): string
    {
        return 'commercial.documents.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return in_array($scope->agentKey, ['price-tables', 'products', 'services'], true)
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && ! $scope->hasRecord());
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $query = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->whereIn('type', $scope->documentType && in_array($scope->documentType, ['sale', 'rental'], true) ? [$scope->documentType] : ['sale', 'rental'])
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->whereRaw('COALESCE(issue_date, DATE(created_at)) >= ?', [now()->subDays(90)->toDateString()]);

        if ($productId = $scope->recordId('product')) {
            $revenue = (float) DB::table('commercial_document_items')
                ->whereIn('commercial_document_id', $query->select('id'))
                ->where('product_id', $productId)
                ->sum('total');
        } else {
            $revenue = (float) $query->sum('total');
        }

        if ($revenue <= 0) {
            return null;
        }

        return new SimulationSpec(
            key: $this->key(),
            title: $productId ? 'Reajuste de preço do produto' : 'Reajuste de preços',
            baseline: ['monthly_revenue' => round($revenue / 3, 2)],
            baselineLabels: ['monthly_revenue' => 'Receita média mensal (últimos 90 dias)'],
            inputs: [
                SimulationSpec::input('adjustment_percent', 'Reajuste (%)', 'percent', -30, 30, 0.5, 5),
                SimulationSpec::input('volume_loss_percent', 'Perda de volume esperada (%)', 'percent', 0, 50, 1, 0),
            ],
            outputs: [
                SimulationSpec::output('new_revenue', 'Receita mensal estimada', 'currency', 'monthly_revenue', 'monthly_revenue * (1 + adjustment_percent / 100) * (1 - volume_loss_percent / 100)'),
                SimulationSpec::output('difference', 'Diferença por mês', 'currency', null, 'monthly_revenue * (1 + adjustment_percent / 100) * (1 - volume_loss_percent / 100) - monthly_revenue'),
                SimulationSpec::output('annual_difference', 'Diferença em 12 meses', 'currency', null, '(monthly_revenue * (1 + adjustment_percent / 100) * (1 - volume_loss_percent / 100) - monthly_revenue) * 12'),
                SimulationSpec::output('break_even_loss', 'Perda de volume que zera o ganho (%)', 'percent', null, 'if(adjustment_percent > 0, (1 - 1 / (1 + adjustment_percent / 100)) * 100, 0)'),
            ],
            premises: [
                'Base: vendas e locações não canceladas dos últimos 90 dias ÷ 3.',
                'A perda de volume é uma premissa sua — o sistema não prevê a reação dos clientes.',
            ],
            records: $productId ? [['entity_type' => 'product', 'id' => $productId]] : [],
        );
    }
}
