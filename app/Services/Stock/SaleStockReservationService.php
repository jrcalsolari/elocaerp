<?php

namespace App\Services\Stock;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementTrack;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Commercial\AvailabilityInventory;
use App\Services\Commercial\AvailabilityService;
use App\Services\Commercial\RentalAvailabilityGuard;
use App\Support\ProductStockRules;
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

        return ProductStockRules::hasSaleQuantityStock($product);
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

        $available = $this->saleFreeQuantity($product, $warehouse, $balance);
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

    /**
     * QA2-COM-047: reserva as linhas que ainda não reservaram (venda convertida, reaberta ou aprovada de novo).
     * Idempotente: linha com reserva ou falta registrada fica como está, e a quantidade que já saiu do estoque
     * por esta venda (NF-e transmitida) não é reservada de novo.
     */
    public function ensureReserved(CommercialDocument $sale): void
    {
        if ($sale->warehouse_id === null || filled($sale->pdv_session_id)) {
            return;
        }

        $warehouse = $this->resolveWarehouse($sale);
        $sale->loadMissing(['items.product']);
        $alreadyOut = [];

        foreach ($sale->items as $item) {
            $product = $item->product;

            if ($product === null || ! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
                continue;
            }

            if ((float) $item->reserved_quantity > 0 || (float) $item->shortage_quantity > 0) {
                continue;
            }

            $alreadyOut[$product->id] ??= max(0.0, -$this->netSaleMovementQuantity($sale, $product->id));
            $quantity = (float) $item->quantity;

            if ($alreadyOut[$product->id] >= $quantity - 0.00001) {
                $alreadyOut[$product->id] -= $quantity;

                continue;
            }

            $this->reserveLine($sale, $item, $warehouse);
        }
    }

    /**
     * RN-PRD-05 (QA2-COM-043): a venda só consome o que está na prateleira e não está comprometido com locação.
     * É a mesma conta do AvailabilityInventory, vista pelo lado da venda: o livre para locação no pior dia daqui
     * para a frente (prateleira − reservado para venda + o que está com clientes − compromissos de locação),
     * limitado ao que está fisicamente livre na prateleira. Bem seriado e produto sem locação usam só a prateleira.
     */
    public function saleFreeQuantity(Product $product, Warehouse $warehouse, ?StockBalance $balance = null): float
    {
        $balance ??= StockBalance::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();

        $shelfFree = max(0.0, (float) ($balance?->quantity ?? 0) - (float) ($balance?->reserved_quantity ?? 0));

        if ($shelfFree <= 0) {
            return 0.0;
        }

        $inventory = app(AvailabilityInventory::class);
        $snapshot = $inventory->stockSnapshot($product, $warehouse->id);

        if (($snapshot['kind'] ?? null) !== 'quantity') {
            return $shelfFree;
        }

        $today = now()->toDateString();
        $check = app(AvailabilityService::class)->check(
            $product->id,
            $today,
            now()->addDays(RentalAvailabilityGuard::MAX_CHECK_DAYS - 1)->toDateString(),
            $warehouse->id,
            null,
            RentalAvailabilityGuard::MAX_CHECK_DAYS,
        );

        $rentalFree = (float) ($check['available_qty'] ?? $shelfFree);

        return max(0.0, min($shelfFree, $rentalFree));
    }

    public function release(CommercialDocument $sale): void
    {
        if ($sale->warehouse_id === null) {
            return;
        }

        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);

        foreach ($sale->items as $item) {
            $this->releaseLine($sale, $item, $warehouse);
        }
    }

    public function coverShortages(Product $product, Warehouse $warehouse): void
    {
        if (! ProductStockRules::hasSaleQuantityStock($product)) {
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

            $pool = $this->saleFreeQuantity($product, $warehouse, $balance);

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

    public function reverseFulfillment(CommercialDocument $sale, ?string $notes = null): void
    {
        if ($sale->warehouse_id === null) {
            return;
        }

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
                $notes ?? "Estorno por cancelamento da NF-e — venda {$number}",
                auth()->id(),
            );
        }
    }

    public function fulfill(CommercialDocument $sale): void
    {
        $warehouse = $this->resolveWarehouse($sale);

        $sale->loadMissing(['items.product']);
        /*
         * QA2-COM-048: o que já saiu é controlado por produto e consumido linha a linha. Antes, a existência de
         * qualquer saída do produto pulava as linhas seguintes do mesmo produto (só a primeira era baixada).
         */
        $alreadyOut = [];

        foreach ($sale->items as $item) {
            $product = $item->product;

            if ($product === null || ! $this->appliesToSaleLine($product, $sale, $item->asset_id)) {
                continue;
            }

            $quantity = (float) $item->quantity;
            $reservedOnLine = (float) $item->reserved_quantity;

            if ($quantity <= 0) {
                continue;
            }

            $alreadyOut[$product->id] ??= max(0.0, -$this->netSaleMovementQuantity($sale, $product->id));

            if ($alreadyOut[$product->id] >= $quantity - 0.00001) {
                $alreadyOut[$product->id] -= $quantity;

                continue;
            }

            $quantity -= $alreadyOut[$product->id];
            $alreadyOut[$product->id] = 0.0;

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
