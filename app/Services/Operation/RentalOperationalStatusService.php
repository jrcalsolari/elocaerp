<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Commercial\RentalStateMachine;
use Illuminate\Support\Collection;

class RentalOperationalStatusService
{
    /**
     * @return array{
     *     contracted: float,
     *     shipped: float,
     *     returned: float,
     *     in_possession: float,
     *     can_ship: bool,
     *     can_return: bool,
     *     shippable_status: bool,
     *     progress: list<array{product_id: string, product_name: string, contracted: float, shipped: float, returned: float, in_possession: float}>
     * }
     */
    public function progress(CommercialDocument $rental): array
    {
        $rental->loadMissing(['items.product:id,name']);

        $contractedByProduct = $this->quantitiesByProduct($rental->items);
        $shippedByProduct = $this->shippedQuantities($rental->id);
        $returnedByProduct = $this->returnedQuantities($rental->id);

        $productIds = collect($contractedByProduct->keys())
            ->merge($shippedByProduct->keys())
            ->merge($returnedByProduct->keys())
            ->unique()
            ->values();

        $lines = $productIds->map(function (string $productId) use ($rental, $contractedByProduct, $shippedByProduct, $returnedByProduct) {
            $contracted = (float) ($contractedByProduct[$productId] ?? 0);
            $shipped = (float) ($shippedByProduct[$productId] ?? 0);
            $returned = (float) ($returnedByProduct[$productId] ?? 0);
            $inPossession = max(0, $shipped - $returned);

            $productName = $rental->items
                ->first(fn ($item) => (string) $item->product_id === $productId)
                ?->product?->name ?? '—';

            return [
                'product_id' => $productId,
                'product_name' => $productName,
                'contracted' => $contracted,
                'shipped' => $shipped,
                'returned' => $returned,
                'in_possession' => $inPossession,
            ];
        })->values()->all();

        $contracted = collect($lines)->sum('contracted');
        $shipped = collect($lines)->sum('shipped');
        $returned = collect($lines)->sum('returned');
        $inPossession = max(0, $shipped - $returned);

        $status = $rental->status instanceof CommercialDocumentStatus
            ? $rental->status->value
            : (string) $rental->status;

        $remainingToShip = max(0, $contracted - $shipped);

        return [
            'contracted' => $contracted,
            'shipped' => $shipped,
            'returned' => $returned,
            'in_possession' => $inPossession,
            'can_ship' => $remainingToShip > 0.0001
                && in_array($status, RentalStateMachine::shippableStatuses(), true),
            'can_return' => $inPossession > 0.0001,
            'shippable_status' => in_array($status, RentalStateMachine::shippableStatuses(), true),
            'progress' => $lines,
        ];
    }

    public function syncFromPhysicalMovements(CommercialDocument $rental): CommercialDocument
    {
        if ($rental->type !== CommercialDocumentType::Rental) {
            return $rental;
        }

        $metrics = $this->progress($rental);
        $current = $rental->status instanceof CommercialDocumentStatus
            ? $rental->status->value
            : (string) $rental->status;

        if (in_array($current, ['cancelled', 'completed', 'reversed', 'draft'], true)) {
            return $rental;
        }

        $target = $this->resolveTargetStatus($current, $metrics);

        if ($target === null || $target === $current) {
            return $rental;
        }

        return app(RentalStateMachine::class)->transition($rental, $target);
    }

    /**
     * Alinha a situação gravada ao envio e ao retorno que realmente existem.
     * Situação de pátio sem movimento volta para reservada (se há reserva) ou aprovada.
     * Contrato encerrado com equipamento ainda fora reabre como ativo para permitir o retorno.
     */
    public function reconcileStoredStatus(CommercialDocument $rental): CommercialDocument
    {
        if ($rental->type !== CommercialDocumentType::Rental) {
            return $rental;
        }

        $current = $this->statusValue($rental);

        if (in_array($current, ['cancelled', 'reversed', 'draft'], true)) {
            return $rental;
        }

        $metrics = $this->progress($rental);
        $shipped = (float) $metrics['shipped'];
        $returned = (float) $metrics['returned'];
        $possession = (float) $metrics['in_possession'];
        $contracted = (float) $metrics['contracted'];

        if ($contracted <= 0.0001 && $shipped <= 0.0001) {
            return $this->storeOperationalStatus($rental, 'draft');
        }

        if ($shipped <= 0.0001) {
            if (! in_array($current, ['partially_shipped', 'partially_returned', 'active', 'completed', 'in_preparation'], true)) {
                return $rental;
            }

            $target = $rental->commitments()->exists() ? 'reserved' : 'approved';

            return $this->storeOperationalStatus($rental, $target);
        }

        if ($possession > 0.0001 && $current === 'completed') {
            $rental = $this->storeOperationalStatus(
                $rental,
                $shipped + 0.0001 >= $contracted ? 'active' : 'partially_shipped',
            );
        } elseif ($returned <= 0.0001 && $current === 'partially_returned') {
            $rental = $this->storeOperationalStatus(
                $rental,
                $shipped + 0.0001 >= $contracted ? 'active' : 'partially_shipped',
            );
        }

        return $this->syncFromPhysicalMovements($rental->fresh());
    }

    private function statusValue(CommercialDocument $rental): string
    {
        return $rental->status instanceof CommercialDocumentStatus
            ? $rental->status->value
            : (string) $rental->status;
    }

    private function storeOperationalStatus(CommercialDocument $rental, string $status): CommercialDocument
    {
        if ($this->statusValue($rental) === $status) {
            return $rental;
        }

        $rental->update(['status' => $status]);
        app(OperationalCommitmentService::class)->syncWithOrigin($rental);

        return $rental->fresh();
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    protected function resolveTargetStatus(string $current, array $metrics): ?string
    {
        $shipped = (float) $metrics['shipped'];
        $returned = (float) $metrics['returned'];
        $contracted = (float) $metrics['contracted'];
        $inPossession = (float) $metrics['in_possession'];

        if ($shipped <= 0.0001) {
            return null;
        }

        if ($returned > 0.0001 && $inPossession <= 0.0001 && $returned + 0.0001 >= $shipped) {
            return $shipped + 0.0001 >= $contracted ? 'completed' : 'partially_returned';
        }

        if ($returned > 0.0001) {
            return in_array($current, ['active', 'partially_shipped', 'renewing'], true)
                ? 'partially_returned'
                : 'partially_returned';
        }

        if ($shipped + 0.0001 >= $contracted) {
            return in_array($current, ['partially_shipped', 'in_preparation', 'signed', 'reserved', 'approved', 'pending_signature'], true)
                ? 'active'
                : (in_array($current, ['active', 'partially_returned', 'renewing'], true) ? null : 'active');
        }

        if ($shipped > 0.0001) {
            if (in_array($current, ['active', 'partially_returned', 'renewing'], true)) {
                return null;
            }

            return 'partially_shipped';
        }

        return null;
    }

    /**
     * @return Collection<string, float>
     */
    protected function quantitiesByProduct(Collection $items): Collection
    {
        return $items
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn (Collection $group) => (float) $group->sum('quantity'));
    }

    /**
     * @return Collection<string, float>
     */
    protected function shippedQuantities(string $rentalId): Collection
    {
        return Shipment::query()
            ->where('origin_document_id', $rentalId)
            ->physicallyDispatched()
            ->with('items')
            ->get()
            ->flatMap->items
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn (Collection $group) => (float) $group->sum('quantity'));
    }

    /**
     * @return Collection<string, float>
     */
    protected function returnedQuantities(string $rentalId): Collection
    {
        return ReturnEntry::query()
            ->where('origin_document_id', $rentalId)
            ->physicallyReceived()
            ->with('items')
            ->get()
            ->flatMap->items
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn (Collection $group) => (float) $group->sum('quantity'));
    }

    /**
     * Itens ainda em posse do cliente (enviado − retornado), incluindo bens seriados.
     *
     * @return list<array<string, mixed>>
     */
    public function returnableItems(CommercialDocument $rental): array
    {
        $rental->loadMissing(['items.product:id,name,sku,control_mode,tracks_stock,rental_enabled']);

        $shipmentLines = Shipment::query()
            ->where('origin_document_id', $rental->id)
            ->physicallyDispatched()
            ->with(['items.asset:id,serial_number,asset_tag,product_id', 'items.product:id,name,sku,control_mode'])
            ->get();

        $returnedLines = ReturnEntry::query()
            ->where('origin_document_id', $rental->id)
            ->physicallyReceived()
            ->with('items')
            ->get()
            ->flatMap->items;

        $returnedAssetIds = $returnedLines
            ->pluck('asset_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->flip();

        $shippedQtyByProduct = $shipmentLines
            ->flatMap->items
            ->filter(fn ($line) => ! $line->asset_id)
            ->groupBy(fn ($line) => (string) $line->product_id)
            ->map(fn (Collection $group) => (float) $group->sum('quantity'));

        $returnedQtyByProduct = $returnedLines
            ->filter(fn ($line) => ! $line->asset_id)
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn (Collection $group) => (float) $group->sum('quantity'));

        $items = [];

        foreach ($shipmentLines as $shipment) {
            foreach ($shipment->items as $line) {
                if ($line->asset_id) {
                    $assetId = (string) $line->asset_id;

                    if ($returnedAssetIds->has($assetId)) {
                        continue;
                    }

                    $items[] = [
                        'product_id' => (string) $line->product_id,
                        'product_name' => $line->product?->name,
                        'sku' => $line->product?->sku,
                        'asset_id' => $assetId,
                        'asset_label' => $line->asset?->serial_number ?: $line->asset?->asset_tag,
                        'shipment_id' => $shipment->id,
                        'warehouse_id' => $shipment->warehouse_id,
                        'available_quantity' => 1,
                        'quantity' => 1,
                        'is_serialized' => true,
                    ];
                }
            }
        }

        foreach ($shippedQtyByProduct as $productId => $shippedQty) {
            $returnedQty = (float) ($returnedQtyByProduct[$productId] ?? 0);
            $available = max(0, $shippedQty - $returnedQty);

            if ($available <= 0.0001) {
                continue;
            }

            $lastShipment = $shipmentLines
                ->filter(fn (Shipment $shipment) => $shipment->items->contains(
                    fn ($line) => ! $line->asset_id && (string) $line->product_id === $productId,
                ))
                ->sortByDesc('occurred_at')
                ->first();

            $product = $rental->items->first(
                fn ($item) => (string) $item->product_id === $productId,
            )?->product ?? $shipmentLines->flatMap->items->first(
                fn ($line) => (string) $line->product_id === $productId,
            )?->product;

            $items[] = [
                'product_id' => $productId,
                'product_name' => $product?->name,
                'sku' => $product?->sku,
                'asset_id' => null,
                'asset_label' => null,
                'shipment_id' => $lastShipment?->id,
                'warehouse_id' => $lastShipment?->warehouse_id ?? $rental->warehouse_id,
                'available_quantity' => $available,
                'quantity' => $available,
                'is_serialized' => false,
            ];
        }

        return array_values($items);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function returnableRentalDocuments(int $limit = 50): array
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereNotIn('status', ['cancelled', 'draft', 'completed', 'reversed'])
            ->latest()
            ->limit($limit)
            ->get()
            ->filter(fn (CommercialDocument $rental) => $this->progress($rental)['can_return'])
            ->map(fn (CommercialDocument $rental) => [
                'id' => $rental->id,
                'number' => $rental->number,
                'status' => $rental->status instanceof CommercialDocumentStatus
                    ? $rental->status->value
                    : (string) $rental->status,
                'items' => $this->returnableItems($rental),
            ])
            ->filter(fn (array $entry) => ($entry['items'] ?? []) !== [])
            ->values()
            ->all();
    }
}
