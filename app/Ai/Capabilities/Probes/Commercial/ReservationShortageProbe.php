<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Itens de documentos em andamento com falta de quantidade reservada (conflito de disponibilidade).
 */
class ReservationShortageProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'commercial.reservation_shortage';
    }

    public function label(): string
    {
        return 'Itens com falta de disponibilidade/reserva';
    }

    public function permission(): string
    {
        return 'commercial.documents.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_COMMERCIAL || $scope->hasRecord('product');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('commercial_document_items')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereNotIn('commercial_documents.status', ['cancelled', 'completed', 'closed'])
            ->where('commercial_document_items.shortage_quantity', '>', 0);

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        if ($productId = $scope->recordId('product')) {
            $query->where('commercial_document_items.product_id', $productId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum item em andamento com falta de disponibilidade.');
        }

        $rows = (clone $query)->limit(10)->get(['commercial_documents.id', 'commercial_documents.number', 'commercial_documents.type']);

        return ProbeResult::attention(
            $this,
            "{$count} item(ns) de documentos em andamento com quantidade em falta na reserva.",
            $count,
            $rows->unique('id')->map(fn ($row) => [
                'entity_type' => 'commercial_document',
                'id' => $row->id,
                'label' => "Documento {$row->number}",
            ])->values()->all(),
            ['shortage_quantity' => (float) (clone $query)->sum('commercial_document_items.shortage_quantity')],
        );
    }
}
