<?php

namespace App\Ai\Capabilities\Probes\Products;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Compras recentes com preço unitário acima da média histórica do mesmo produto (economia potencial na negociação).
 */
class PurchaseAboveHistoryProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'products.purchase_above_history';
    }

    public function label(): string
    {
        return 'Compras acima do preço histórico';
    }

    public function permission(): string
    {
        return 'operation.purchases.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_PRODUCTS
            || $scope->titleDirection === 'payable'
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $recentDays = (int) config('ai_capabilities.purchase_recent_days', 90);
        $historyMonths = (int) config('ai_capabilities.purchase_history_months', 12);
        $threshold = (float) config('ai_capabilities.purchase_price_increase_percent', 15);
        $recentSince = now()->subDays($recentDays)->toDateString();
        $historySince = now()->subMonths($historyMonths)->toDateString();

        $purchases = fn () => $this->table('commercial_document_items')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', 'purchase_order')
            ->where('commercial_documents.status', '!=', 'cancelled')
            ->whereNotNull('commercial_document_items.product_id')
            ->where('commercial_document_items.unit_price', '>', 0);

        $recent = $purchases()->where('commercial_documents.issue_date', '>=', $recentSince);
        $this->scopeBranches($recent, 'commercial_documents.branch_id');

        if ($productId = $scope->recordId('product')) {
            $recent->where('commercial_document_items.product_id', $productId);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $recent->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $recentItems = $recent->limit(500)->get([
            'commercial_document_items.product_id',
            'commercial_document_items.quantity',
            'commercial_document_items.unit_price',
            'commercial_documents.issue_date',
        ]);

        if ($recentItems->isEmpty()) {
            return ProbeResult::clear($this, "Nenhuma compra registrada nos últimos {$recentDays} dias para comparar.");
        }

        $history = $purchases()
            ->whereIn('commercial_document_items.product_id', $recentItems->pluck('product_id')->unique()->all())
            ->where('commercial_documents.issue_date', '>=', $historySince)
            ->where('commercial_documents.issue_date', '<', $recentSince)
            ->groupBy('commercial_document_items.product_id')
            ->selectRaw('commercial_document_items.product_id, SUM(commercial_document_items.unit_price * commercial_document_items.quantity) / NULLIF(SUM(commercial_document_items.quantity), 0) as avg_price')
            ->pluck('avg_price', 'product_id');

        $above = $recentItems
            ->filter(fn ($item) => isset($history[$item->product_id]) && (float) $history[$item->product_id] > 0
                && (float) $item->unit_price > (float) $history[$item->product_id] * (1 + $threshold / 100))
            ->map(fn ($item) => [
                'product_id' => $item->product_id,
                'excess' => ((float) $item->unit_price - (float) $history[$item->product_id]) * (float) $item->quantity,
            ]);

        if ($above->isEmpty()) {
            return ProbeResult::clear($this, "Nenhuma compra recente ficou mais de {$threshold}% acima da média histórica do produto.", [
                'compared_products' => $history->count(),
            ]);
        }

        $byProduct = $above->groupBy('product_id')->map(fn ($items) => $items->sum('excess'))->sortDesc();
        $names = $this->table('products')->whereIn('id', $byProduct->keys()->all())->pluck('name', 'id');
        $saving = (float) $byProduct->sum();

        return ProbeResult::attention(
            $this,
            "{$byProduct->count()} produto(s) comprados mais de {$threshold}% acima da média histórica; diferença de {$this->money($saving)}.",
            $byProduct->count(),
            $byProduct->keys()->take(10)->map(fn ($id) => ['entity_type' => 'product', 'id' => $id, 'label' => (string) ($names[$id] ?? 'Produto')])->values()->all(),
            ['threshold_percent' => $threshold, 'recent_days' => $recentDays, 'history_months' => $historyMonths],
            $saving,
            ProbeResult::AMOUNT_SAVING,
            ["Média histórica ponderada pela quantidade, de {$historyMonths} meses antes da janela recente.", 'Variações de especificação, frete ou urgência não são consideradas.'],
        );
    }
}
