<?php

namespace App\Ai\Capabilities\Probes\Fiscal;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Documentos fiscais pendentes ou emitidos há mais tempo que o normal sem autorização.
 */
class StuckFiscalDocumentsProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    /** Só documentos transmitidos ao fisco: fatura de locação e nota de compra importada não têm autorização. */
    private const TRANSMITTED_TYPES = ['nfe', 'nfse', 'nfce'];

    public function key(): string
    {
        return 'fiscal.stuck_documents';
    }

    public function label(): string
    {
        return 'Documentos fiscais parados sem autorização';
    }

    public function permission(): string
    {
        return 'fiscal.documents.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FISCAL;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $hours = (int) config('ai_capabilities.stuck_fiscal_document_hours', 24);

        $query = $this->table('fiscal_documents')
            ->whereNull('deleted_at')
            ->whereIn('type', self::TRANSMITTED_TYPES)
            ->whereIn('status', ['pending', 'issued'])
            ->whereNull('authorized_at')
            ->where('updated_at', '<', now()->subHours($hours));

        $this->scopeBranches($query, 'branch_id');

        if ($fiscalDocumentId = $scope->recordId('fiscal_document')) {
            $query->where('id', $fiscalDocumentId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhum documento fiscal parado há mais de {$hours}h aguardando autorização.", ['hours' => $hours]);
        }

        $rows = (clone $query)->orderBy('updated_at')->limit(10)->get(['id', 'type', 'number', 'updated_at']);

        return ProbeResult::attention(
            $this,
            "{$count} documento(s) fiscal(is) pendente(s) há mais de {$hours}h sem autorização.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'fiscal_document',
                'id' => $row->id,
                'label' => strtoupper((string) $row->type).' '.($row->number ?: 'sem número'),
            ])->all(),
            ['hours' => $hours, 'oldest_update' => $rows->first()?->updated_at],
        );
    }
}
