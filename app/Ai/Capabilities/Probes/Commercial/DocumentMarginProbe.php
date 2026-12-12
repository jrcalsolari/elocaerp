<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use App\Ai\Support\CommercialDocumentScreens;

/**
 * Margem do documento aberto (venda, orçamento, OS): itens vendidos abaixo do custo e desconto acima do teto.
 * Locação fica de fora: diária não se compara ao custo de aquisição do equipamento.
 */
class DocumentMarginProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const SUPPORTED_TYPES = ['sale', 'quotation', 'service_order', 'proposal'];

    public function key(): string
    {
        return 'commercial.document_margin';
    }

    public function label(): string
    {
        return 'Margem, custo e desconto do documento';
    }

    public function permission(): string
    {
        return 'commercial.documents.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('commercial_document');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $document = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('id', $scope->recordId('commercial_document'))
            ->first(['id', 'type', 'number', 'subtotal', 'discount', 'total']);

        if ($document === null || ! auth()->user()?->can(CommercialDocumentScreens::viewPermission($document->type))) {
            return ProbeResult::clear($this, 'Documento indisponível para análise.');
        }

        if (! in_array($document->type, self::SUPPORTED_TYPES, true)) {
            return ProbeResult::clear($this, 'Margem por custo não se aplica a este tipo de documento (ex.: locação usa diária, não custo unitário).');
        }

        $items = $this->table('commercial_document_items')
            ->leftJoin('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->where('commercial_document_items.commercial_document_id', $document->id)
            ->get([
                'commercial_document_items.id',
                'commercial_document_items.description',
                'commercial_document_items.quantity',
                'commercial_document_items.unit_price',
                'commercial_document_items.discount',
                'commercial_document_items.total',
                'products.id as product_id',
                'products.name as product_name',
                'products.cost_price',
            ]);

        $revenue = (float) $items->sum('total');
        $costedItems = $items->filter(fn ($item) => (float) $item->cost_price > 0);
        $cost = (float) $costedItems->sum(fn ($item) => (float) $item->quantity * (float) $item->cost_price);
        $belowCost = $costedItems->filter(fn ($item) => (float) $item->total < (float) $item->quantity * (float) $item->cost_price);
        $loss = (float) $belowCost->sum(fn ($item) => (float) $item->quantity * (float) $item->cost_price - (float) $item->total);
        $subtotal = (float) $document->subtotal;
        $discountPercent = $subtotal > 0 ? round((float) $document->discount / $subtotal * 100, 2) : 0.0;
        $maxDiscount = (float) config('ai_capabilities.max_discount_percent', 10);
        $costedRevenue = (float) $costedItems->sum('total');
        $margin = $costedRevenue > 0 ? round(($costedRevenue - $cost) / $costedRevenue * 100, 2) : null;

        $facts = [
            'revenue' => round($revenue, 2),
            'known_cost' => round($cost, 2),
            'margin_percent_on_costed_items' => $margin,
            'items_without_cost' => $items->count() - $costedItems->count(),
            'discount_percent' => $discountPercent,
            'discount_ceiling_percent' => $maxDiscount,
        ];

        $issues = [];

        if ($belowCost->isNotEmpty()) {
            $issues[] = "{$belowCost->count()} item(ns) abaixo do custo (perda de {$this->money($loss)})";
        }

        if ($discountPercent > $maxDiscount) {
            $issues[] = "desconto de {$discountPercent}% acima do teto de referência de {$maxDiscount}%";
        }

        if ($issues === []) {
            return ProbeResult::clear($this, 'Nenhum item abaixo do custo e desconto dentro do teto de referência.', $facts);
        }

        return ProbeResult::attention(
            $this,
            ucfirst(implode('; ', $issues)).'.',
            max(1, $belowCost->count()),
            $belowCost->filter(fn ($item) => $item->product_id)->map(fn ($item) => [
                'entity_type' => 'product',
                'id' => $item->product_id,
                'label' => $item->product_name ?? $item->description,
            ])->values()->all(),
            $facts,
            $loss > 0 ? $loss : null,
            ProbeResult::AMOUNT_ESTIMATE,
            ['Custo = custo cadastrado do produto (products.cost_price); itens sem custo ficam fora da margem.', "Teto de desconto de referência: {$maxDiscount}% (configurável)."],
        );
    }
}
