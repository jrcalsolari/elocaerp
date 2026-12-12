<?php

namespace App\Ai\Capabilities\Probes\Products;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

class PriceBelowCostProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'products.price_below_cost';
    }

    public function label(): string
    {
        return 'Produtos com preço de venda abaixo do custo';
    }

    public function permission(): string
    {
        return 'products.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_PRODUCTS;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('products')
            ->whereNull('deleted_at')
            ->where('sale_enabled', true)
            ->where('sale_price', '>', 0)
            ->whereColumn('cost_price', '>', 'sale_price');

        if ($productId = $scope->recordId('product')) {
            $query->where('id', $productId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum produto à venda com preço abaixo do custo cadastrado.');
        }

        $rows = (clone $query)->limit(10)->get(['id', 'name', 'sale_price', 'cost_price']);

        return ProbeResult::attention(
            $this,
            "{$count} produto(s) à venda com preço menor que o custo cadastrado — cada venda dá prejuízo.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'product',
                'id' => $row->id,
                'label' => "{$row->name} (venda {$this->money($row->sale_price)} × custo {$this->money($row->cost_price)})",
            ])->all(),
        );
    }
}
