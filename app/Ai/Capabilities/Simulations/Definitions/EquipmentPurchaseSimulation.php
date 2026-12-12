<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Comprar mais uma unidade do equipamento aberto: retorno com base na diária realmente praticada
 * nas locações dos últimos 12 meses e no valor de aquisição já registrado.
 */
class EquipmentPurchaseSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'equipment_purchase';
    }

    public function label(): string
    {
        return 'Comprar equipamento';
    }

    public function description(): string
    {
        return 'Estime receita, lucro e prazo de retorno de comprar mais uma unidade para locação.';
    }

    public function permission(): string
    {
        return 'products.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('product');
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $product = DB::table('products')
            ->whereNull('deleted_at')
            ->where('rental_enabled', true)
            ->where('id', $scope->recordId('product'))
            ->first(['id', 'name', 'cost_price']);

        if ($product === null) {
            return null;
        }

        $daily = $this->averageDailyRate($product->id);

        if ($daily === null) {
            return null;
        }

        $purchase = (float) DB::table('assets')
            ->where('product_id', $product->id)
            ->whereNull('deleted_at')
            ->where('purchase_value', '>', 0)
            ->avg('purchase_value');
        $acquisition = $purchase > 0 ? $purchase : (float) $product->cost_price;

        return new SimulationSpec(
            key: $this->key(),
            title: "Comprar mais um — {$product->name}",
            baseline: ['daily_rate' => round($daily, 4), 'reference_acquisition' => round($acquisition, 4)],
            baselineLabels: ['daily_rate' => 'Diária média praticada (12 meses)', 'reference_acquisition' => 'Valor de aquisição de referência'],
            inputs: [
                SimulationSpec::input('acquisition', 'Valor de aquisição (R$)', 'currency', 0, max(1000, round($acquisition * 3, -2)), 100, round($acquisition, 2)),
                SimulationSpec::input('occupancy', 'Ocupação estimada (%)', 'percent', 0, 100, 1, 60),
                SimulationSpec::input('maintenance', 'Manutenção por mês (R$)', 'currency', 0, max(500, round($daily * 30, -1)), 10, 0),
                SimulationSpec::input('life_months', 'Vida útil (meses)', 'integer', 6, 180, 6, 60),
            ],
            outputs: [
                SimulationSpec::output('monthly_revenue', 'Receita mensal estimada', 'currency', null, 'daily_rate * 30 * occupancy / 100'),
                SimulationSpec::output('monthly_profit', 'Lucro mensal estimado', 'currency', null, 'daily_rate * 30 * occupancy / 100 - maintenance'),
                SimulationSpec::output('payback_months', 'Prazo de retorno (meses)', 'number', null, 'if(daily_rate * 30 * occupancy / 100 - maintenance > 0, acquisition / (daily_rate * 30 * occupancy / 100 - maintenance), 0)', 'lower'),
                SimulationSpec::output('life_profit', 'Lucro na vida útil', 'currency', null, '(daily_rate * 30 * occupancy / 100 - maintenance) * life_months - acquisition'),
                SimulationSpec::output('roi_percent', 'Rentabilidade na vida útil (%)', 'percent', null, 'if(acquisition > 0, ((daily_rate * 30 * occupancy / 100 - maintenance) * life_months - acquisition) / acquisition * 100, 0)'),
            ],
            premises: [
                'Diária = média de (valor do item ÷ quantidade ÷ dias) nas locações deste produto nos últimos 12 meses.',
                'Mês de 30 dias; ocupação é a fração do mês em que a unidade fica locada.',
                'Prazo de retorno 0 significa que o lucro mensal não cobre a manutenção (não há retorno).',
                'Não considera impostos, frete, seguro, depreciação contábil nem valor de revenda.',
            ],
            records: [['entity_type' => 'product', 'id' => $product->id]],
        );
    }

    private function averageDailyRate(string $productId): ?float
    {
        $rates = DB::table('commercial_document_items')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', 'rental')
            ->where('commercial_documents.status', '!=', 'cancelled')
            ->where('commercial_document_items.product_id', $productId)
            ->where('commercial_document_items.total', '>', 0)
            ->where('commercial_document_items.quantity', '>', 0)
            ->whereNotNull('commercial_documents.start_date')
            ->whereNotNull('commercial_documents.end_date')
            ->where('commercial_documents.start_date', '>=', now()->subMonths(12)->toDateString())
            ->limit(300)
            ->get(['commercial_document_items.total', 'commercial_document_items.quantity', 'commercial_documents.start_date', 'commercial_documents.end_date'])
            ->map(function ($row) {
                $days = max(1, (int) Carbon::parse($row->start_date)->diffInDays(Carbon::parse($row->end_date)) + 1);

                return (float) $row->total / (float) $row->quantity / $days;
            });

        return $rates->isEmpty() ? null : (float) $rates->avg();
    }
}
