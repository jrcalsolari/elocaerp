<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Cliente do documento aberto (ou parceiro aberto) com títulos a receber vencidos — risco de crédito.
 */
class CustomerOverdueElsewhereProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'commercial.customer_overdue';
    }

    public function label(): string
    {
        return 'Títulos vencidos do cliente';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('commercial_document') || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $documentId = $scope->recordId('commercial_document');
        $partnerIds = $documentId
            ? $this->table('commercial_document_parties')
                ->where('commercial_document_id', $documentId)
                ->whereIn('role', ['customer', 'client'])
                ->pluck('partner_id')
                ->all()
            : [$scope->recordId('partner')];

        if ($partnerIds === []) {
            return ProbeResult::clear($this, 'O documento não tem cliente vinculado.');
        }

        $query = $this->table('financial_titles')
            ->whereNull('deleted_at')
            ->where('type', 'receivable')
            ->whereIn('status', ['open', 'partial'])
            ->where('due_date', '<', $this->today())
            ->whereIn('partner_id', $partnerIds);

        if ($documentId) {
            $query->where(fn ($inner) => $inner->whereNull('commercial_document_id')->orWhere('commercial_document_id', '!=', $documentId));
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'O cliente não tem títulos vencidos'.($documentId ? ' em outros documentos.' : '.'));
        }

        $balance = (float) (clone $query)->sum(DB::raw('amount - paid_amount'));
        $oldest = (clone $query)->min('due_date');
        $rows = (clone $query)->orderBy('due_date')->limit(10)->get(['id', 'description', 'due_date']);

        return ProbeResult::attention(
            $this,
            "O cliente tem {$count} título(s) vencido(s)".($documentId ? ' em outros documentos' : '')." com saldo de {$this->money($balance)} (mais antigo: {$oldest}).",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => $row->description ?: "Título vencido em {$row->due_date}",
            ])->all(),
            ['overdue_balance' => round($balance, 2), 'oldest_due_date' => $oldest],
        );
    }
}
