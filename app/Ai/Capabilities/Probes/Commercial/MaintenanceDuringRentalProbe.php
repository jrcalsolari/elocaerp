<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Equipamentos alocados em locação ativa que têm manutenção aberta (não concluída): risco de indisponibilidade
 * ou de o cliente estar com um equipamento que deveria estar na oficina.
 */
class MaintenanceDuringRentalProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const CLOSED_MAINTENANCE_STATUSES = ['completed', 'cancelled'];

    public function key(): string
    {
        return 'commercial.maintenance_during_rental';
    }

    public function label(): string
    {
        return 'Equipamentos locados com manutenção em aberto';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true))
            || $scope->domain === CapabilityScope::DOMAIN_PRODUCTS
            || $scope->agentKey === 'equipments';
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('maintenances')
            ->join('commercial_document_items', 'commercial_document_items.asset_id', '=', 'maintenances.asset_id')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('assets', 'assets.id', '=', 'maintenances.asset_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereNull('assets.deleted_at')
            ->where('commercial_documents.type', 'rental')
            ->where('commercial_documents.status', 'active')
            ->whereNotIn('maintenances.status', self::CLOSED_MAINTENANCE_STATUSES)
            ->whereNull('maintenances.completed_at');

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        if ($productId = $scope->recordId('product')) {
            $query->where('assets.product_id', $productId);
        }

        $count = (clone $query)->distinct()->count('maintenances.asset_id');

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum equipamento em locação ativa tem manutenção em aberto.');
        }

        $rows = (clone $query)
            ->orderBy('maintenances.started_at')
            ->limit(10)
            ->get([
                'commercial_documents.id as document_id',
                'commercial_documents.number',
                'assets.id as asset_id',
                'assets.asset_tag',
                'assets.serial_number',
                'maintenances.type',
                'maintenances.status',
            ]);

        return ProbeResult::attention(
            $this,
            "{$count} equipamento(s) em locação ativa com manutenção ainda aberta.",
            $count,
            $rows->flatMap(fn ($row) => [
                ['entity_type' => 'commercial_document', 'id' => $row->document_id, 'label' => "Locação {$row->number}"],
                ['entity_type' => 'asset', 'id' => $row->asset_id, 'label' => (string) ($row->asset_tag ?: $row->serial_number ?: 'Equipamento')],
            ])->unique('id')->values()->all(),
            ['maintenance_statuses' => $rows->pluck('status')->unique()->values()->all()],
        );
    }
}
