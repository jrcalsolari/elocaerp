<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Prorrogar a locação aberta: receita adicional proporcional ao valor diário atual do contrato.
 */
class RentalExtensionSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'rental_extension';
    }

    public function label(): string
    {
        return 'Prorrogar locação';
    }

    public function description(): string
    {
        return 'Calcule a receita adicional de estender o contrato por mais dias, com ou sem desconto.';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('commercial_document') && in_array($scope->documentType, ['rental', null], true);
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $rental = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('type', 'rental')
            ->where('id', $scope->recordId('commercial_document'))
            ->whereNotIn('status', SimulationCatalog::CLOSED_DOCUMENT_STATUSES)
            ->first(['id', 'number', 'start_date', 'end_date', 'total']);

        if ($rental === null || ! $rental->start_date || ! $rental->end_date || (float) $rental->total <= 0) {
            return null;
        }

        $days = max(1, (int) Carbon::parse($rental->start_date)->diffInDays(Carbon::parse($rental->end_date)) + 1);
        $daily = (float) $rental->total / $days;

        return new SimulationSpec(
            key: $this->key(),
            title: "Prorrogação — Locação {$rental->number}",
            baseline: ['current_total' => (float) $rental->total, 'current_days' => (float) $days, 'daily_value' => round($daily, 4)],
            baselineLabels: ['current_total' => 'Valor atual do contrato', 'current_days' => 'Dias contratados', 'daily_value' => 'Valor diário equivalente'],
            inputs: [
                SimulationSpec::input('extra_days', 'Dias adicionais', 'integer', 0, 180, 1, 30),
                SimulationSpec::input('extension_discount', 'Desconto na prorrogação (%)', 'percent', 0, 50, 0.5, 0),
            ],
            outputs: [
                SimulationSpec::output('extra_revenue', 'Receita adicional', 'currency', null, 'daily_value * extra_days * (1 - extension_discount / 100)'),
                SimulationSpec::output('new_total', 'Novo valor do contrato', 'currency', 'current_total', 'current_total + daily_value * extra_days * (1 - extension_discount / 100)'),
                SimulationSpec::output('new_days', 'Duração total (dias)', 'integer', 'current_days', 'current_days + extra_days'),
                SimulationSpec::output('effective_daily', 'Diária efetiva da prorrogação', 'currency', 'daily_value', 'daily_value * (1 - extension_discount / 100)'),
            ],
            premises: [
                "Valor diário = valor atual do contrato ÷ {$days} dias contratados (proporcional).",
                'A tabela de preços pode cobrar outro valor por período; confirme no contrato antes de propor.',
                'Não considera disponibilidade do equipamento após o fim atual.',
            ],
            records: [['entity_type' => 'commercial_document', 'id' => $rental->id]],
        );
    }
}
