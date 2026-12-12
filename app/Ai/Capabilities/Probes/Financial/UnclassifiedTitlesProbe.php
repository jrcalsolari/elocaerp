<?php

namespace App\Ai\Capabilities\Probes\Financial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Títulos em aberto sem plano de contas ou centro de custo (distorcem DRE e fluxo de caixa).
 */
class UnclassifiedTitlesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'financial.unclassified_titles';
    }

    public function label(): string
    {
        return 'Títulos sem plano de contas ou centro de custo';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FINANCIAL;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('financial_titles')
            ->whereNull('deleted_at')
            ->whereIn('status', ['open', 'partial'])
            ->where(fn ($inner) => $inner->whereNull('chart_of_account_id')->orWhereNull('cost_center_id'));

        if ($scope->titleDirection) {
            $query->where('type', $scope->titleDirection);
        }

        if ($titleId = $scope->recordId('financial_title')) {
            $query->where('id', $titleId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Todos os títulos em aberto têm plano de contas e centro de custo.');
        }

        $rows = (clone $query)->orderBy('due_date')->limit(10)->get(['id', 'description', 'due_date']);

        return ProbeResult::attention(
            $this,
            "{$count} título(s) em aberto sem plano de contas ou centro de custo — DRE e análises por centro ficam incompletas.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => $row->description ?: "Título de {$row->due_date}",
            ])->all(),
            [
                'without_chart_of_account' => (clone $query)->whereNull('chart_of_account_id')->count(),
                'without_cost_center' => (clone $query)->whereNull('cost_center_id')->count(),
            ],
        );
    }
}
