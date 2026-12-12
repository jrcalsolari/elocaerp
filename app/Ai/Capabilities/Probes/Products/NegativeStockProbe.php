<?php

namespace App\Ai\Capabilities\Probes\Products;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

class NegativeStockProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'stock.negative_balances';
    }

    public function label(): string
    {
        return 'Saldos de estoque negativos';
    }

    public function permission(): string
    {
        return 'stock.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return in_array($scope->domain, [CapabilityScope::DOMAIN_PRODUCTS, CapabilityScope::DOMAIN_STOCK], true);
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->whereNull('products.deleted_at')
            ->where('stock_balances.quantity', '<', 0);

        $this->scopeWarehouses($query, 'stock_balances.warehouse_id');

        if ($productId = $scope->recordId('product')) {
            $query->where('products.id', $productId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum saldo de estoque negativo.');
        }

        $rows = (clone $query)->orderBy('stock_balances.quantity')->limit(10)->get(['products.id', 'products.name', 'stock_balances.quantity']);

        return ProbeResult::attention(
            $this,
            "{$count} saldo(s) de estoque negativo(s) — indica saída sem entrada registrada ou movimentação fora de ordem.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'product',
                'id' => $row->id,
                'label' => "{$row->name} (saldo {$row->quantity})",
            ])->all(),
        );
    }
}
