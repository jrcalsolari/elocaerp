<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Asset\AssetStateMachine;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Fiscal\BillingCycleGeneratorService;
use App\Services\Notifications\DomainNotificationDispatcher;
use App\Services\PrintLayouts\Assemblers\ShipmentAssembler;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ShipmentService
{
    public function __construct(
        private readonly ShipmentAvailabilityService $availability,
        private readonly StockLedger $stockLedger,
        private readonly AssetStateMachine $assetStateMachine,
    ) {}

    public function create(array $data): Shipment
    {
        return DB::transaction(function () use ($data) {
            if (isset($data['shipped_at'])) {
                $data['occurred_at'] = $data['shipped_at'];
                unset($data['shipped_at']);
            }

            $items = $data['items'] ?? [];
            unset($data['items']);

            $document = isset($data['commercial_document_id'])
                ? CommercialDocument::query()->with('items')->find($data['commercial_document_id'])
                : null;

            $this->assertRentalDocument($document, $data['commercial_document_id'] ?? null);
            $this->assertItemsBelongToRental($items, $document);

            $warehouse = isset($data['warehouse_id'])
                ? Warehouse::query()->find($data['warehouse_id'])
                : null;

            $products = Product::query()
                ->whereIn('id', collect($items)->pluck('product_id')->filter()->unique()->values())
                ->get()
                ->keyBy('id');

            foreach ($items as $index => $item) {
                $this->validateItem($item, $products->get($item['product_id'] ?? null), $warehouse, $document, $index);
            }

            $data['status'] = 'shipped';
            $data['occurred_at'] = $data['occurred_at'] ?? now();

            $carrierId = $data['carrier_id'] ?? null;
            unset($data['carrier_id']);

            if (isset($data['commercial_document_id'])) {
                $data['origin_document_id'] = $data['commercial_document_id'];
                unset($data['commercial_document_id']);
            }

            $shipment = Shipment::query()->create($data);
            $shipment->syncCarrier(is_string($carrierId) ? $carrierId : null);

            foreach ($items as $item) {
                $product = $products->get($item['product_id']);
                $shipment->items()->create([
                    'product_id' => $item['product_id'],
                    'asset_id' => $item['asset_id'] ?? null,
                    'quantity' => $item['quantity'],
                ]);

                $this->applyShipmentEffects($shipment, $product, $item, $warehouse, $document);
            }

            $shipment = $shipment->fresh(['items', 'items.product', 'items.asset', 'originDocument']);

            app(LogisticsServiceOrderGenerator::class)->maybeAutoGenerateForShipment($shipment);

            if ($document !== null) {
                app(RentalOperationalStatusService::class)->syncFromPhysicalMovements($document->fresh());
                // RN-REC-08: o envio recalcula os ciclos ainda não faturados (início da cobrança no modelo saída → volta).
                app(BillingCycleGeneratorService::class)->rebuildRentalCycles($document->fresh(), 'Ciclos de cobrança recalculados pelo envio');
            }

            $shipment = $shipment->fresh('items');

            app(DomainNotificationDispatcher::class)->shipmentCreated($shipment);

            return $shipment;
        });
    }

    /**
     * Dados do romaneio para o layout de impressão do tenant.
     *
     * @return array<string, mixed>
     */
    public function printData(Shipment $shipment): array
    {
        return app(ShipmentAssembler::class)->fromShipment($shipment);
    }

    /**
     * Locações enviáveis para o overlay de novo envio (sem chamado e sem status terminal).
     *
     * @return list<array<string, mixed>>
     */
    public function shippableRentalDocuments(int $limit = 50): array
    {
        $rentals = CommercialDocument::query()
            ->shippableForShipment()
            ->with('items:id,commercial_document_id,product_id,quantity')
            ->latest()
            ->limit($limit)
            ->get(['id', 'number', 'type', 'status', 'branch_id', 'warehouse_id']);

        $shippedByDocument = Shipment::query()
            ->whereIn('origin_document_id', $rentals->pluck('id'))
            ->physicallyDispatched()
            ->with('items')
            ->get()
            ->groupBy(fn (Shipment $shipment) => (string) $shipment->origin_document_id);

        return $rentals
            ->map(function (CommercialDocument $rental) use ($shippedByDocument) {
                $allowedQty = [];
                foreach ($rental->items as $line) {
                    $productId = (string) $line->product_id;
                    $allowedQty[$productId] = ($allowedQty[$productId] ?? 0) + (float) $line->quantity;
                }

                $alreadyShipped = ($shippedByDocument[(string) $rental->id] ?? collect())
                    ->flatMap->items
                    ->groupBy(fn ($item) => (string) $item->product_id)
                    ->map(fn (Collection $group) => (float) $group->sum('quantity'));

                $items = collect($allowedQty)
                    ->map(function (float $qty, string $productId) use ($alreadyShipped) {
                        $remaining = $qty - (float) ($alreadyShipped[$productId] ?? 0);

                        return [
                            'product_id' => $productId,
                            'quantity' => $remaining,
                        ];
                    })
                    ->filter(fn (array $item) => $item['quantity'] > 0.0001)
                    ->values()
                    ->all();

                if ($items === []) {
                    return null;
                }

                $type = $rental->type instanceof CommercialDocumentType
                    ? $rental->type->value
                    : (string) $rental->type;

                $status = $rental->status instanceof CommercialDocumentStatus
                    ? $rental->status->value
                    : (string) $rental->status;

                return [
                    'id' => $rental->id,
                    'number' => $rental->number,
                    'type' => $type,
                    'status' => $status,
                    'branch_id' => $rental->branch_id,
                    'warehouse_id' => $rental->warehouse_id,
                    'items' => $items,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Locações com saldo a enviar, para o picker da tela de envio.
     */
    public function searchShippableRentals(string $search, int $perPage): LengthAwarePaginator
    {
        $query = CommercialDocument::query()
            ->shippableForShipment()
            ->with([
                'customer.partner:id,name',
                'items:id,commercial_document_id,product_id,quantity',
            ])
            ->orderByDesc('created_at');

        $term = trim($search);

        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('number', 'like', $like)
                    ->orWhereHas('customer.partner', fn (Builder $partner) => $partner->where('name', 'like', $like));
            });
        }

        $paginator = $query->paginate(max(1, min($perPage, 50)));

        $paginator->setCollection(
            $paginator->getCollection()
                ->map(function (CommercialDocument $rental) {
                    $items = $this->remainingItemsFor($rental);

                    if ($items === []) {
                        return null;
                    }

                    return [
                        'id' => $rental->id,
                        'number' => $rental->number,
                        'status' => $rental->status instanceof CommercialDocumentStatus
                            ? $rental->status->value
                            : (string) $rental->status,
                        'start_date' => $rental->start_date?->toDateString(),
                        'end_date' => $rental->end_date?->toDateString(),
                        'customer_name' => $rental->customer?->partner?->name,
                        'pending_quantity' => collect($items)->sum('quantity'),
                        'pending_lines' => count($items),
                    ];
                })
                ->filter()
                ->values(),
        );

        return $paginator;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lookupShippableRental(string $id): ?array
    {
        $rental = CommercialDocument::query()
            ->shippableForShipment()
            ->with([
                'customer.partner:id,name',
                'items:id,commercial_document_id,product_id,quantity',
            ])
            ->find($id);

        if (! $rental) {
            return null;
        }

        $remaining = $this->remainingItemsFor($rental);

        if ($remaining === []) {
            return null;
        }

        $products = Product::query()
            ->whereIn('id', collect($remaining)->pluck('product_id'))
            ->get(['id', 'name', 'sku', 'control_mode', 'tracks_stock', 'rental_enabled'])
            ->keyBy('id');

        return [
            'id' => $rental->id,
            'number' => $rental->number,
            'status' => $rental->status instanceof CommercialDocumentStatus
                ? $rental->status->value
                : (string) $rental->status,
            'start_date' => $rental->start_date?->toDateString(),
            'end_date' => $rental->end_date?->toDateString(),
            'branch_id' => $rental->branch_id,
            'warehouse_id' => $rental->warehouse_id,
            'customer_name' => $rental->customer?->partner?->name,
            'items' => array_map(function (array $row) use ($products) {
                $product = $products->get($row['product_id']);
                $controlMode = $product?->control_mode;

                return [
                    'product_id' => $row['product_id'],
                    'quantity' => $row['quantity'],
                    'name' => $product?->name,
                    'sku' => $product?->sku,
                    'control_mode' => $controlMode instanceof \BackedEnum ? $controlMode->value : $controlMode,
                    'tracks_stock' => (bool) ($product?->tracks_stock),
                    'rental_enabled' => (bool) ($product?->rental_enabled),
                ];
            }, $remaining),
        ];
    }

    public function applyListSearch(Builder $query, string $search): void
    {
        $term = trim($search);

        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function (Builder $inner) use ($like) {
            $inner->where('notes', 'like', $like)
                ->orWhereHas('document', fn (Builder $document) => $document->where('number', 'like', $like))
                ->orWhereHas('document.customer.partner', fn (Builder $partner) => $partner->where('name', 'like', $like))
                ->orWhereHas('warehouse', fn (Builder $warehouse) => $warehouse->where('name', 'like', $like));
        });
    }

    /**
     * @return list<array{product_id: string, quantity: float}>
     */
    private function remainingItemsFor(CommercialDocument $rental): array
    {
        $rental->loadMissing('items');

        $shipped = Shipment::query()
            ->where('origin_document_id', $rental->id)
            ->physicallyDispatched()
            ->with('items:id,commercial_document_id,product_id,quantity')
            ->get()
            ->flatMap->items
            ->groupBy('product_id')
            ->map(fn (Collection $items) => (float) $items->sum('quantity'));

        $remaining = [];

        foreach ($rental->items as $item) {
            $quantity = (float) $item->quantity - (float) ($shipped[$item->product_id] ?? 0);

            if ($quantity > 0) {
                $remaining[] = [
                    'product_id' => (string) $item->product_id,
                    'quantity' => $quantity,
                ];
            }
        }

        return $remaining;
    }

    protected function assertRentalDocument(?CommercialDocument $document, mixed $documentId): void
    {
        if ($documentId === null || $documentId === '') {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'Selecione a locação do envio.',
            ]);
        }

        if ($document === null || $document->type !== CommercialDocumentType::Rental) {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'O envio deve estar vinculado a uma locação. O documento informado não é uma locação.',
            ]);
        }

        $status = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        if (! in_array($status, RentalStateMachine::shippableStatuses(), true)) {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'Esta locação não está em uma situação que permite envio.',
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function assertItemsBelongToRental(array $items, ?CommercialDocument $document): void
    {
        if ($document === null) {
            return;
        }

        $allowedQty = [];
        foreach ($document->items as $line) {
            $productId = (string) $line->product_id;
            $allowedQty[$productId] = ($allowedQty[$productId] ?? 0) + (float) $line->quantity;
        }

        $alreadyShipped = Shipment::query()
            ->where('origin_document_id', $document->id)
            ->physicallyDispatched()
            ->with('items')
            ->get()
            ->flatMap->items
            ->groupBy(fn ($item) => (string) $item->product_id)
            ->map(fn ($group) => (float) $group->sum('quantity'));

        $requested = [];

        foreach ($items as $index => $item) {
            $productId = (string) ($item['product_id'] ?? '');
            $qty = (float) ($item['quantity'] ?? 0);

            if ($productId === '' || ! array_key_exists($productId, $allowedQty)) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'Este produto não faz parte da locação.',
                ]);
            }

            $requested[$productId] = ($requested[$productId] ?? 0) + $qty;
            $available = $allowedQty[$productId] - (float) ($alreadyShipped[$productId] ?? 0);

            if ($requested[$productId] > $available + 0.0001) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => 'Quantidade maior que o saldo disponível na locação (disponível para envio: '.rtrim(rtrim(number_format(max($available, 0), 4, ',', ''), '0'), ',').').',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function validateItem(
        array $item,
        ?Product $product,
        ?Warehouse $warehouse,
        ?CommercialDocument $document,
        int $index,
    ): void {
        if ($product === null) {
            throw new InvalidArgumentException("Item {$index}: produto inválido.");
        }

        if (ProductStockRules::hasRentalFleet($product)) {
            $assetId = $item['asset_id'] ?? null;

            if ($assetId === null || $assetId === '') {
                throw new InvalidArgumentException("Item {$index}: selecione o bem seriado para envio.");
            }

            $asset = Asset::query()->find($assetId);

            if ($asset === null || $asset->product_id !== $product->id) {
                throw new InvalidArgumentException("Item {$index}: bem inválido para o produto informado.");
            }

            $this->availability->assertAssetShippable($asset, $document);

            return;
        }

        if (ProductStockRules::preventsNegativeShipmentStock($product)) {
            if ($warehouse === null) {
                throw new InvalidArgumentException('Selecione o depósito de origem para baixa de estoque.');
            }

            $this->availability->assertQuantityShippable(
                $product,
                $warehouse,
                (float) ($item['quantity'] ?? 0),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function applyShipmentEffects(
        Shipment $shipment,
        Product $product,
        array $item,
        ?Warehouse $warehouse,
        ?CommercialDocument $document,
    ): void {
        if (ProductStockRules::hasRentalFleet($product)) {
            $asset = Asset::query()->findOrFail($item['asset_id']);

            $this->stockLedger->recordAssetExit(
                $asset,
                StockMovementType::Exit,
                $shipment,
                'Saída por envio',
                auth()->id(),
            );

            $this->assetStateMachine->shipToClient($asset);

            return;
        }

        if (ProductStockRules::preventsNegativeShipmentStock($product) && $warehouse !== null) {
            $this->stockLedger->recordShipmentExit(
                $product,
                $warehouse,
                (float) ($item['quantity'] ?? 0),
                $shipment,
                'Saída por envio',
                auth()->id(),
            );
        }
    }
}
