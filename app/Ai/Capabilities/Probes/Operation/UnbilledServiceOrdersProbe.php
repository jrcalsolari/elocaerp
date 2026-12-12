<?php

namespace App\Ai\Capabilities\Probes\Operation;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Ordens de serviço concluídas, com valor, sem nenhum título a receber vinculado: serviço executado e não cobrado.
 */
class UnbilledServiceOrdersProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'operation.unbilled_service_orders';
    }

    public function label(): string
    {
        return 'Ordens de serviço concluídas sem cobrança';
    }

    public function permission(): string
    {
        return 'operation.service_orders.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['service_order', null], true))
            || $scope->titleDirection === 'receivable'
            || ($scope->domain === CapabilityScope::DOMAIN_FIELD && $scope->agentKey !== 'field-expenses')
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('commercial_documents')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', 'service_order')
            ->where('commercial_documents.status', 'completed')
            ->where('commercial_documents.total', '>', 0)
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('financial_titles')
                ->whereColumn('financial_titles.commercial_document_id', 'commercial_documents.id')
                ->where('financial_titles.type', 'receivable')
                ->whereNull('financial_titles.deleted_at'));

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhuma ordem de serviço concluída ficou sem cobrança.');
        }

        $amount = (float) (clone $query)->sum('commercial_documents.total');
        $rows = (clone $query)->orderByDesc('commercial_documents.total')->limit(10)->get(['id', 'number', 'total']);

        return ProbeResult::attention(
            $this,
            "{$count} ordem(ns) de serviço concluída(s) sem título a receber, somando {$this->money($amount)}.",
            $count,
            $rows->map(fn ($row) => ['entity_type' => 'commercial_document', 'id' => $row->id, 'label' => "OS {$row->number}"])->all(),
            [],
            $amount,
            ProbeResult::AMOUNT_RECOVERABLE,
            ['Considera cobrada a OS que tem qualquer título a receber vinculado ao documento.'],
        );
    }
}
