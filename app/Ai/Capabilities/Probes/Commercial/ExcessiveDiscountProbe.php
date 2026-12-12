<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use App\Ai\Support\CommercialDocumentScreens;

/**
 * Vendas e orçamentos recentes com desconto acima do teto de referência (carteira, não um documento só).
 */
class ExcessiveDiscountProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const TYPES = ['sale', 'quotation'];

    public function key(): string
    {
        return 'commercial.excessive_discounts';
    }

    public function label(): string
    {
        return 'Descontos acima do teto de referência';
    }

    public function permission(): string
    {
        return 'commercial.sales.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['sale', 'quotation', null], true) && ! $scope->hasRecord())
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $ceiling = (float) config('ai_capabilities.max_discount_percent', 10);
        $since = now()->subDays((int) config('ai_capabilities.purchase_recent_days', 90))->toDateString();
        $types = array_values(array_filter(self::TYPES, fn (string $type) => auth()->user()?->can(CommercialDocumentScreens::viewPermission($type))));

        if ($types === []) {
            return ProbeResult::clear($this, 'Sem acesso a vendas ou orçamentos para analisar descontos.');
        }

        $query = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->whereIn('type', $types)
            ->where('status', '!=', 'cancelled')
            ->where('subtotal', '>', 0)
            ->where('issue_date', '>=', $since)
            ->whereRaw(sprintf('discount * 100.0 / subtotal > %F', $ceiling));

        $this->scopeBranches($query, 'branch_id');

        if ($scope->documentType && in_array($scope->documentType, $types, true)) {
            $query->where('type', $scope->documentType);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhuma venda ou orçamento recente com desconto acima de {$ceiling}%.", ['ceiling_percent' => $ceiling]);
        }

        $excess = (float) (clone $query)->selectRaw('SUM(discount - subtotal * ? / 100.0) as excess', [$ceiling])->value('excess');
        $rows = (clone $query)->orderByRaw('discount * 1.0 / subtotal desc')->limit(10)->get(['id', 'type', 'number']);

        return ProbeResult::attention(
            $this,
            "{$count} documento(s) com desconto acima de {$ceiling}%; o excedente ao teto soma {$this->money($excess)}.",
            $count,
            $rows->map(fn ($row) => ['entity_type' => 'commercial_document', 'id' => $row->id, 'label' => ($row->type === 'sale' ? 'Venda ' : 'Orçamento ').$row->number])->all(),
            ['ceiling_percent' => $ceiling],
            $excess,
            ProbeResult::AMOUNT_ESTIMATE,
            ["Teto de desconto de referência: {$ceiling}% (configurável).", 'Orçamentos ainda não fechados: o excedente só vira receita se o desconto for renegociado.'],
        );
    }
}
