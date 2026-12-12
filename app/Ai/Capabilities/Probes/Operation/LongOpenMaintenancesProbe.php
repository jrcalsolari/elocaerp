<?php

namespace App\Ai\Capabilities\Probes\Operation;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Manutenções sem prazo definido abertas há muitos dias: o equipamento fica indisponível para locação enquanto isso.
 */
class LongOpenMaintenancesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const OPEN_STATUSES = ['open', 'in_progress', 'waiting_parts'];

    public function key(): string
    {
        return 'operation.long_open_maintenances';
    }

    public function label(): string
    {
        return 'Manutenções abertas há muito tempo';
    }

    public function permission(): string
    {
        return 'products.equipments.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->agentKey === 'equipments' || $scope->domain === CapabilityScope::DOMAIN_PRODUCTS;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $days = (int) config('ai_capabilities.long_open_maintenance_days', 15);

        $query = $this->table('maintenances')
            ->join('assets', 'assets.id', '=', 'maintenances.asset_id')
            ->whereIn('maintenances.status', self::OPEN_STATUSES)
            ->whereNull('maintenances.completed_at')
            // As que têm prazo de O.S. ficam com OverdueMaintenancesProbe (vencidas de fato), sem contar em dobro.
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')->from('commercial_documents as os')
                ->whereColumn('os.id', 'maintenances.commercial_document_id')
                ->whereNotNull('os.due_at'))
            ->whereRaw('COALESCE(maintenances.started_at, maintenances.created_at) < ?', [now()->subDays($days)]);

        if ($productId = $scope->recordId('product')) {
            $query->where('assets.product_id', $productId);
        }

        if ($assetId = $scope->recordId('asset')) {
            $query->where('assets.id', $assetId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhuma manutenção aberta há mais de {$days} dias.", ['days' => $days]);
        }

        $rows = (clone $query)->orderByRaw('COALESCE(maintenances.started_at, maintenances.created_at)')->limit(10)
            ->get(['assets.id', 'assets.serial_number', 'assets.asset_tag', 'maintenances.started_at', 'maintenances.created_at']);

        return ProbeResult::attention(
            $this,
            "{$count} manutenção(ões) aberta(s) há mais de {$days} dias, com o equipamento parado.",
            $count,
            $rows->unique('id')->map(fn ($row) => [
                'entity_type' => 'asset',
                'id' => $row->id,
                'label' => 'Equipamento '.($row->serial_number ?: $row->asset_tag ?: 'sem identificação'),
            ])->values()->all(),
            ['days' => $days, 'oldest_since' => $rows->first()?->started_at ?? $rows->first()?->created_at],
        );
    }
}
