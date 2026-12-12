<?php

namespace App\Ai\Capabilities\Probes\Products;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Patrimônios disponíveis que não aparecem em nenhuma locação nos últimos N dias (capital parado).
 */
class IdleRentalAssetsProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'products.idle_rental_assets';
    }

    public function label(): string
    {
        return 'Equipamentos de locação ociosos';
    }

    public function permission(): string
    {
        return 'products.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_PRODUCTS
            || $scope->agentKey === 'equipments'
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && $scope->documentType === 'rental' && ! $scope->hasRecord());
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $days = (int) config('ai_capabilities.idle_asset_days', 60);
        $since = now()->subDays($days)->toDateString();

        $query = $this->table('assets')
            ->join('products', 'products.id', '=', 'assets.product_id')
            ->whereNull('assets.deleted_at')
            ->whereNull('products.deleted_at')
            ->where('products.rental_enabled', true)
            ->where('assets.status', 'available')
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_items')
                ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
                ->whereColumn('commercial_document_items.asset_id', 'assets.id')
                ->where('commercial_documents.type', 'rental')
                ->whereNull('commercial_documents.deleted_at')
                ->where(fn ($inner) => $inner->whereNull('commercial_documents.end_date')->orWhere('commercial_documents.end_date', '>=', $since)));

        $this->scopeBranches($query, 'assets.branch_id');

        if ($productId = $scope->recordId('product')) {
            $query->where('products.id', $productId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhum equipamento de locação parado há mais de {$days} dias.");
        }

        $capital = (float) (clone $query)->sum('assets.purchase_value');
        $byProduct = (clone $query)
            ->select('products.id', 'products.name')
            ->selectRaw('COUNT(*) AS idle')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('idle')
            ->limit(10)
            ->get();

        return ProbeResult::attention(
            $this,
            "{$count} equipamento(s) disponível(is) sem locação nos últimos {$days} dias".($capital > 0 ? " ({$this->money($capital)} em valor de aquisição parado)." : '.'),
            $count,
            $byProduct->map(fn ($row) => [
                'entity_type' => 'product',
                'id' => $row->id,
                'label' => "{$row->name} ({$row->idle} ocioso(s))",
            ])->all(),
            ['threshold_days' => $days, 'idle_capital' => round($capital, 2)],
        );
    }
}
