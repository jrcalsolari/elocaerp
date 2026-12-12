<?php

namespace App\Services\Stock;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleStockReservationService
{
    public function __construct(
        private readonly StockLedger $stockLedger,
    ) {}

    public function appliesToSaleLine(Product $product, CommercialDocument $sale, ?string $assetId): bool
    {
        if ($assetId !== null) {
            return false;
        }

        if (filled($sale->pdv_session_id)) {
            return false;
        }

        if ($product->is_service || $product->control_mode !== ControlMode::QuantityTracked) {
            return false;
        }

        return $product->tracks_stock !== false;
    }

    public function hasShortage(CommercialDocument $sale): bool
    {
        $sale->loadMissing('items');

        foreach ($sale->items as $item) {
            if ((float) $item->shortage_quantity > 0) {
                return true;
            }
        }

        return false;
    }

    public function reserveLine(
        CommercialDocument $sale,
        CommercialDocumentItem $item,
        Warehouse $warehouse,
    ): void {
        $product = $item->product ?? Product::query()->findOrFail($item->product_id);

        if (! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
            return;
        }

        $requested = (float) $item->quantity;

        if ($requested <= 0) {
            return;
        }

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->lockForUpdate()
            ->first();

        if ($balance === null) {
            $balance = $this->stockLedger->getOrCreateBalance($product, $warehouse);
            $balance = StockBalance::query()->whereKey($balance->id)->lockForUpdate()->firstOrFail();
        }

        $available = max(0, (float) $balance->quantity - (float) $balance->reserved_quantity);
        $reserved = min($requested, $available);
        $shortage = $requested - $reserved;

        if ($reserved > 0) {
            $balance->update([
                'reserved_quantity' => (float) $balance->reserved_quantity + $reserved,
            ]);
        }

        $item->update([
            'reserved_quantity' => $reserved,
            'shortage_quantity' => $shortage,
        ]);
    }

    public function reserve(CommercialDocument $sale): void
    {
        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);

        foreach ($sale->items as $item) {
            $this->reserveLine($sale, $item, $warehouse);
        }
    }

    public function release(CommercialDocument $sale): void
    {
        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);

        foreach ($sale->items as $item) {
            $this->releaseLine($sale, $item, $warehouse);
        }
    }

    public function coverShortages(Product $product, Warehouse $warehouse): void
    {
        if ($product->is_service || $product->control_mode !== ControlMode::QuantityTracked) {
            return;
        }

        if ($product->tracks_stock === false) {
            return;
        }

        DB::transaction(function () use ($product, $warehouse) {
            $items = CommercialDocumentItem::query()
                ->where('product_id', $product->id)
                ->where('shortage_quantity', '>', 0)
                ->whereHas('document', function ($query) use ($warehouse) {
                    $query->where('type', CommercialDocumentType::Sale)
                        ->where('warehouse_id', $warehouse->id)
                        ->where('status', '!=', CommercialDocumentStatus::Cancelled->value);
                })
                ->with('document:id,issue_date,created_at')
                ->get()
                ->sortBy(fn (CommercialDocumentItem $item) => $item->document?->issue_date ?? $item->document?->created_at)
                ->values();

            if ($items->isEmpty()) {
                return;
            }

            $balance = StockBalance::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $warehouse->id)
                ->lockForUpdate()
                ->first();

            if ($balance === null) {
                return;
            }

            $pool = max(0, (float) $balance->quantity - (float) $balance->reserved_quantity);

            foreach ($items as $item) {
                if ($pool <= 0) {
                    break;
                }

                $need = (float) $item->shortage_quantity;
                $cover = min($need, $pool);

                if ($cover <= 0) {
                    continue;
                }

                $balance->update([
                    'reserved_quantity' => (float) $balance->reserved_quantity + $cover,
                ]);

                $item->update([
                    'reserved_quantity' => (float) $item->reserved_quantity + $cover,
                    'shortage_quantity' => $need - $cover,
                ]);

                $pool -= $cover;
            }
        });
    }

    public function assertCanInvoice(CommercialDocument $sale): void
    {
        if ($this->hasShortage($sale->loadMissing('items'))) {
            throw new InvalidArgumentException(
                'Não é possível emitir a NF-e: há itens com falta de estoque no pedido.',
            );
        }
    }

    public function reverseFulfillment(CommercialDocument $sale): void
    {
        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);

        $number = $sale->number ?? $sale->id;

        foreach ($sale->items as $item) {
            $product = $item->product;

            if ($product === null || ! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
                continue;
            }

            $netQuantity = $this->netSaleMovementQuantity($sale, $product->id);

            if ($netQuantity >= -0.00001) {
                continue;
            }

            $quantity = min((float) $item->quantity, abs($netQuantity));

            if ($quantity <= 0) {
                continue;
            }

            $this->stockLedger->recordSaleEntry(
                $product,
                $warehouse,
                $quantity,
                $sale,
                "Estorno por cancelamento da NF-e — venda {$number}",
                auth()->id(),
            );
        }
    }

    public function fulfill(CommercialDocument $sale): void
    {
        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);

        foreach ($sale->items as $item) {
            $product = $item->product;

            if ($product === null || ! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
                continue;
            }

            if ($this->saleExitAlreadyRecorded($sale, $product->id)) {
                continue;
            }

            $quantity = (float) $item->quantity;
            $reservedOnLine = (float) $item->reserved_quantity;

            if ($quantity <= 0) {
                continue;
            }

            if ($reservedOnLine > 0) {
                $balance = StockBalance::query()
                    ->where('product_id', $product->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->lockForUpdate()
                    ->first();

                if ($balance !== null) {
                    $balance->update([
                        'reserved_quantity' => max(0, (float) $balance->reserved_quantity - $reservedOnLine),
                    ]);
                }
            }

            $this->stockLedger->recordSaleExit(
                $product,
                $warehouse,
                $quantity,
                $sale,
                'Saída por venda (NF-e)',
                auth()->id(),
            );

            $item->update([
                'reserved_quantity' => 0,
                'shortage_quantity' => 0,
            ]);
        }
    }

    /**
     * @return array<string, float>
     */
    public function openShortageTotalsByProductWarehouse(): array
    {
        $rows = CommercialDocumentItem::query()
            ->selectRaw('commercial_documents.warehouse_id as warehouse_id, commercial_document_items.product_id as product_id, SUM(commercial_document_items.shortage_quantity) as total')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->where('commercial_documents.type', CommercialDocumentType::Sale)
            ->where('commercial_documents.status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->where('commercial_document_items.shortage_quantity', '>', 0)
            ->groupBy('commercial_documents.warehouse_id', 'commercial_document_items.product_id')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $key = $row->product_id.'|'.$row->warehouse_id;
            $map[$key] = (float) $row->total;
        }

        return $map;
    }

    private function releaseLine(
        CommercialDocument $sale,
        CommercialDocumentItem $item,
        Warehouse $warehouse,
    ): void {
        $product = $item->product;

        if ($product === null || ! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
            return;
        }

        $reservedOnLine = (float) $item->reserved_quantity;

        if ($reservedOnLine <= 0) {
            $item->update(['shortage_quantity' => 0]);

            return;
        }

        $balance = StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->lockForUpdate()
            ->first();

        if ($balance !== null) {
            $balance->update([
                'reserved_quantity' => max(0, (float) $balance->reserved_quantity - $reservedOnLine),
            ]);
        }

        $item->update([
            'reserved_quantity' => 0,
            'shortage_quantity' => 0,
        ]);
    }

    private function resolveWarehouse(CommercialDocument $sale): Warehouse
    {
        if ($sale->warehouse_id === null) {
            throw new InvalidArgumentException('Selecione o depósito para reserva de estoque da venda.');
        }

        return Warehouse::query()->findOrFail($sale->warehouse_id);
    }

    private function saleExitAlreadyRecorded(CommercialDocument $sale, string $productId): bool
    {
        return $this->netSaleMovementQuantity($sale, $productId) < -0.00001;
    }

    private function netSaleMovementQuantity(CommercialDocument $sale, string $productId): float
    {
        return (float) StockMovement::query()
            ->where('reference_type', $sale->getMorphClass())
            ->where('reference_id', $sale->id)
            ->where('product_id', $productId)
            ->where('track', StockMovementTrack::Sale)
            ->sum('quantity');
    }
}
