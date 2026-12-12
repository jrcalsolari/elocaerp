<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Documentos fiscais rejeitados ou denegados que continuam sem um documento autorizado no lugar.
 */
class RejectedFiscalDocumentsCheck implements AuditCheck
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'audit.rejected_fiscal_documents';
    }

    public function label(): string
    {
        return 'Documentos fiscais rejeitados ou denegados';
    }

    public function permission(): string
    {
        return 'fiscal.documents.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return in_array($scope->domain, [CapabilityScope::DOMAIN_FISCAL, CapabilityScope::DOMAIN_COMMERCIAL], true)
            || $scope->titleDirection === 'receivable'
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $query = $this->table('fiscal_documents')
            ->whereNull('deleted_at')
            ->whereIn('status', ['rejected', 'denied']);

        $this->scopeBranches($query, 'branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_document_id', $documentId);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $query->where('partner_id', $partnerId);
        }

        if ($fiscalDocumentId = $scope->recordId('fiscal_document')) {
            $query->where('id', $fiscalDocumentId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return AuditResult::passed($this, 'Nenhum documento fiscal rejeitado ou denegado pendente.');
        }

        $rows = (clone $query)->orderByDesc('updated_at')->limit(10)->get(['id', 'type', 'number', 'series']);
        $hasNfe = $rows->contains(fn ($row) => $row->type === 'nfe');

        return AuditResult::failed(
            $this,
            "{$count} documento(s) fiscal(is) rejeitado(s) ou denegado(s) sem regularização.",
            'high',
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'fiscal_document',
                'id' => $row->id,
                'label' => strtoupper((string) $row->type).' '.($row->number ?: 'sem número'),
            ])->all(),
            $hasNfe ? ['tool' => 'ProposeRetransmitFiscalDocumentTool', 'label' => 'Retransmitir NF-e corrigida à SEFAZ'] : null,
        );
    }
}
