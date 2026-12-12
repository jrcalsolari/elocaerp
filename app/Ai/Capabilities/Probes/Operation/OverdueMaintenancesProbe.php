<?php

namespace App\Ai\Capabilities\Probes\Operation;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Manutenções vencidas: ainda abertas depois do prazo (saída prevista) da ordem de serviço que as originou.
 */
class OverdueMaintenancesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public const OPEN_STATUSES = ['open', 'in_progress', 'waiting_parts'];

    public function key(): string
    {
        return 'operation.overdue_maintenances';
    }

    public function label(): string
    {
        return 'Manutenções vencidas (prazo da O.S. estourado)';
    }

    public function permission(): string
    {
        return 'products.equipments.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->agentKey === 'equipments'
            || $scope->domain === CapabilityScope::DOMAIN_PRODUCTS
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && $scope->documentType === 'service_order');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('maintenances')
            ->join('assets', 'assets.id', '=', 'maintenances.asset_id')
            ->join('commercial_documents as os', 'os.id', '=', 'maintenances.commercial_document_id')
            ->whereIn('maintenances.status', self::OPEN_STATUSES)
            ->whereNull('maintenances.completed_at')
            ->whereNull('os.deleted_at')
            ->whereNotNull('os.due_at')
            ->where('os.due_at', '<', now());

        if ($productId = $scope->recordId('product')) {
            $query->where('assets.product_id', $productId);
        }

        if ($assetId = $scope->recordId('asset')) {
            $query->where('assets.id', $assetId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhuma manutenção aberta com o prazo da ordem de serviço vencido.');
        }

        $rows = (clone $query)->orderBy('os.due_at')->limit(10)
            ->get(['assets.id', 'assets.serial_number', 'assets.asset_tag', 'os.id as order_id', 'os.number', 'os.due_at']);

        return ProbeResult::attention(
            $this,
            "{$count} manutenção(ões) aberta(s) depois do prazo da ordem de serviço, com o equipamento parado.",
            $count,
            $rows->flatMap(fn ($row) => [
                ['entity_type' => 'asset', 'id' => $row->id, 'label' => 'Equipamento '.($row->serial_number ?: $row->asset_tag ?: 'sem identificação')],
                ['entity_type' => 'commercial_document', 'id' => $row->order_id, 'label' => 'O.S. '.($row->number ?: 'sem número')],
            ])->unique('id')->values()->all(),
            ['oldest_due_at' => $rows->first()?->due_at],
        );
    }
}
