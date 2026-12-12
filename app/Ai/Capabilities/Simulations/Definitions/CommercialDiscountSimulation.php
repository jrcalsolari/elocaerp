<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use App\Ai\Support\CommercialDocumentScreens;
use Illuminate\Support\Facades\DB;

/**
 * Desconto no documento comercial aberto: receita, lucro e margem (quando há custo conhecido).
 */
class CommercialDiscountSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'commercial_discount';
    }

    public function label(): string
    {
        return 'Conceder desconto';
    }

    public function description(): string
    {
        return 'Veja como um desconto muda o valor, o lucro e a margem deste documento.';
    }

    public function permission(): string
    {
        return 'commercial.documents.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('commercial_document');
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $document = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('id', $scope->recordId('commercial_document'))
            ->whereNotIn('status', SimulationCatalog::CLOSED_DOCUMENT_STATUSES)
            ->first(['id', 'type', 'number', 'subtotal', 'discount', 'freight_amount', 'other_amount', 'total']);

        if ($document === null || ! auth()->user()?->can(CommercialDocumentScreens::viewPermission($document->type))) {
            return null;
        }

        $subtotal = (float) $document->subtotal;

        if ($subtotal <= 0) {
            return null;
        }

        $extras = (float) $document->freight_amount + (float) $document->other_amount;
        $currentDiscountPercent = round((float) $document->discount / $subtotal * 100, 2);
        $baseline = ['subtotal' => $subtotal, 'current_discount' => (float) $document->discount, 'extras' => $extras];
        $labels = ['subtotal' => 'Subtotal dos itens', 'current_discount' => 'Desconto atual', 'extras' => 'Frete e outros'];

        $outputs = [
            SimulationSpec::output('discount_value', 'Valor do desconto', 'currency', 'current_discount', 'subtotal * discount_percent / 100', 'lower'),
            SimulationSpec::output('total', 'Total do documento', 'currency', 'subtotal - current_discount + extras', 'subtotal * (1 - discount_percent / 100) + extras'),
        ];
        $premises = ['Desconto aplicado sobre o subtotal dos itens; frete e outros valores não mudam.'];

        $cost = $document->type === 'rental' ? null : $this->knownCost($document->id);

        if ($cost !== null && $cost > 0) {
            $baseline['cost'] = $cost;
            $labels['cost'] = 'Custo conhecido dos itens';
            $outputs[] = SimulationSpec::output('profit', 'Lucro bruto', 'currency', 'subtotal - current_discount - cost', 'subtotal * (1 - discount_percent / 100) - cost');
            $outputs[] = SimulationSpec::output('margin', 'Margem bruta', 'percent', '(subtotal - current_discount - cost) / (subtotal - current_discount) * 100', '(subtotal * (1 - discount_percent / 100) - cost) / (subtotal * (1 - discount_percent / 100)) * 100');
            $premises[] = 'Custo = custo cadastrado dos produtos × quantidade; itens sem custo cadastrado contam como custo zero.';
        } elseif ($document->type === 'rental') {
            $premises[] = 'Em locação a margem por item não é calculada: a diária não se compara ao custo de aquisição do equipamento.';
        }

        return new SimulationSpec(
            key: $this->key(),
            title: "Desconto — {$document->number}",
            baseline: $baseline,
            baselineLabels: $labels,
            inputs: [SimulationSpec::input('discount_percent', 'Desconto (%)', 'percent', 0, 50, 0.5, $currentDiscountPercent)],
            outputs: $outputs,
            premises: $premises,
            records: [['entity_type' => 'commercial_document', 'id' => $document->id]],
        );
    }

    private function knownCost(string $documentId): ?float
    {
        $cost = DB::table('commercial_document_items')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->where('commercial_document_items.commercial_document_id', $documentId)
            ->selectRaw('SUM(commercial_document_items.quantity * products.cost_price) AS cost')
            ->value('cost');

        return $cost === null ? null : (float) $cost;
    }
}
