<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialTitle;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Financial\SettlementService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleReturnService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly SettlementService $settlementService,
        private readonly StockLedger $stockLedger,
        private readonly SaleService $saleService,
    ) {}

    public function findSale(string $query): ?CommercialDocument
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where(function ($builder) use ($query) {
                $builder->where('number', 'like', "%{$query}%");

                if (preg_match('/^[0-9a-f-]{36}$/i', $query)) {
                    $builder->orWhere('id', $query);
                }
            })
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->with(['items.product:id,name,sku,sale_price,control_mode,tracks_stock', 'parties.partner:id,name'])
            ->first();
    }

    public function findSaleById(string $id): ?CommercialDocument
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->with(['items.product:id,name,sku,sale_price,control_mode,tracks_stock', 'parties.partner:id,name'])
            ->find($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSaleForLookup(CommercialDocument $sale): array
    {
        $customer = $sale->parties->first(
            fn ($party) => in_array($party->role, ['customer', 'client'], true),
        )?->partner;

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => (float) $sale->total,
            'issue_date' => $sale->issue_date?->toDateString(),
            'status' => $sale->status instanceof \BackedEnum ? $sale->status->value : (string) $sale->status,
            'warehouse_id' => $sale->warehouse_id,
            'branch_id' => $sale->branch_id,
            'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
            'items' => $this->returnableItems($sale)->all(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function returnableItems(CommercialDocument $sale): Collection
    {
        $sale->loadMissing(['items.product:id,name,sku,sale_price,control_mode,tracks_stock']);
        $returnedByItem = $this->returnedQuantitiesBySaleItem($sale);

        return $sale->items->map(function (CommercialDocumentItem $item) use ($returnedByItem) {
            $soldQuantity = (float) $item->quantity;
            $returnedQuantity = (float) ($returnedByItem[$item->id] ?? 0);

            return [
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name ?? $item->description,
                'sku' => $item->product?->sku,
                'sold_quantity' => $soldQuantity,
                'returned_quantity' => $returnedQuantity,
                'available_quantity' => max(0, $soldQuantity - $returnedQuantity),
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount,
                'line_total' => (float) $item->total,
            ];
        })->values();
    }

    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $sourceSale = CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->with(['items.product', 'parties'])
                ->findOrFail($data['source_sale_id']);

            if ($sourceSale->status === CommercialDocumentStatus::Cancelled) {
                throw new InvalidArgumentException('Não é possível devolver uma venda cancelada.');
            }

            $isExchange = (bool) ($data['is_exchange'] ?? false);
            $warehouseId = $data['warehouse_id'] ?? $sourceSale->warehouse_id;
            $returnItems = $data['items'] ?? [];
            $exchangeItems = $isExchange ? ($data['exchange_items'] ?? []) : [];

            if ($isExchange && $exchangeItems === []) {
                throw new InvalidArgumentException('Informe os produtos da troca.');
            }

            $returnable = $this->returnableItems($sourceSale)->keyBy('sale_item_id');
            $itemSources = [];
            $returnDocumentItems = [];
            $returnSubtotal = 0.0;

            foreach ($returnItems as $item) {
                $saleItemId = $item['sale_item_id'];
                $returnableItem = $returnable->get($saleItemId);

                if ($returnableItem === null) {
                    throw new InvalidArgumentException('Item da venda inválido para devolução.');
                }

                $quantity = (float) $item['quantity'];
                $available = (float) $returnableItem['available_quantity'];

                if ($quantity <= 0) {
                    throw new InvalidArgumentException('Quantidade devolvida deve ser maior que zero.');
                }

                if ($quantity > $available + 0.0001) {
                    throw new InvalidArgumentException('Quantidade devolvida excede o saldo disponível.');
                }

                $saleItem = $sourceSale->items->firstWhere('id', $saleItemId);
                $lineDiscount = (float) ($item['discount'] ?? 0);
                $unitPrice = (float) $saleItem->unit_price;
                $lineTotal = round(($quantity * $unitPrice) - $lineDiscount, 2);

                $returnDocumentItems[] = [
                    'product_id' => $saleItem->product_id,
                    'description' => $saleItem->description,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $lineDiscount,
                    'total' => $lineTotal,
                ];

                $itemSources[$saleItemId] = $quantity;
                $returnSubtotal += $lineTotal;
            }

            $exchangeSubtotal = 0.0;
            $normalizedExchangeItems = [];

            foreach ($exchangeItems as $item) {
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discount = (float) ($item['discount'] ?? 0);
                $lineTotal = round(($quantity * $unitPrice) - $discount, 2);

                $normalizedExchangeItems[] = [
                    'product_id' => $item['product_id'],
                    'description' => $item['description'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $discount,
                    'total' => $lineTotal,
                ];

                $exchangeSubtotal += $lineTotal;
            }

            $refundAmount = round((float) ($data['refund_amount'] ?? ($returnSubtotal - $exchangeSubtotal)), 2);

            if ($refundAmount > 0 && ! filled($data['payment_method'] ?? null) && empty($data['installments'])) {
                throw new InvalidArgumentException('Informe a forma de pagamento do estorno.');
            }

            $customerParty = $sourceSale->parties->first(
                fn ($party) => in_array($party->role, ['customer', 'client'], true),
            );
            $salespersonParty = $sourceSale->parties->first(fn ($party) => $party->role === 'salesperson');

            $returnDocument = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::SaleReturn,
                'status' => CommercialDocumentStatus::Approved->value,
                'parent_id' => $sourceSale->id,
                'branch_id' => $sourceSale->branch_id,
                'warehouse_id' => $warehouseId,
                'sales_channel_id' => $sourceSale->sales_channel_id,
                'number' => $this->documentSequenceService->allocate(
                    CommercialDocumentType::SaleReturn->value,
                    $sourceSale->branch_id,
                ),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'subtotal' => $returnSubtotal,
                'total' => $returnSubtotal,
                'notes' => $data['notes'] ?? null,
                'metadata' => [
                    'is_exchange' => $isExchange,
                    'source_sale_id' => $sourceSale->id,
                    'exchange_total' => $exchangeSubtotal,
                    'refund_amount' => $refundAmount,
                    'returned_at' => now()->toIso8601String(),
                    'item_sources' => $itemSources,
                    'payment_terms' => $data['payment_terms'] ?? 'cash',
                    'payment_method' => $data['payment_method'] ?? null,
                    'installments' => $data['installments'] ?? null,
                ],
            ]);

            foreach ($returnDocumentItems as $item) {
                $returnDocument->items()->create($item);
            }

            if ($customerParty) {
                $returnDocument->attachParty($customerParty->partner_id, 'customer');
            }

            if ($salespersonParty) {
                $returnDocument->attachParty($salespersonParty->partner_id, 'salesperson');
            }

            $this->applyStockEntries($returnDocument, $returnDocumentItems, $warehouseId);

            $exchangeSale = null;

            if ($isExchange) {
                $exchangeSale = $this->saleService->create([
                    'branch_id' => $sourceSale->branch_id,
                    'warehouse_id' => $warehouseId,
                    'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                    'parent_id' => $returnDocument->id,
                    'partner_id' => $customerParty?->partner_id,
                    'salesperson_id' => $salespersonParty?->partner_id,
                    'sales_channel_id' => $sourceSale->sales_channel_id,
                    'payment_method' => $data['payment_method'] ?? null,
                    'payment_terms' => $data['payment_terms'] ?? 'cash',
                    'status' => CommercialDocumentStatus::Approved->value,
                    'items' => $normalizedExchangeItems,
                    'notes' => 'Venda gerada pela troca '.$returnDocument->number,
                ]);

                $returnDocument->update([
                    'metadata' => array_merge($returnDocument->metadata ?? [], [
                        'exchange_sale_id' => $exchangeSale->id,
                    ]),
                ]);
            }

            if ($refundAmount > 0) {
                $paymentTerms = $data['payment_terms'] ?? 'cash';

                $this->postingService->postSaleReturnRefund($returnDocument, $refundAmount, [
                    'payment_terms' => $paymentTerms,
                    'payment_method' => $data['payment_method'] ?? null,
                    'installments' => $paymentTerms === 'installments'
                        ? ($data['installments'] ?? null)
                        : null,
                ]);
            }

            return $returnDocument->fresh(['items.product', 'parties.partner', 'parent']);
        });
    }

    public function revertBeforeDelete(CommercialDocument $returnDocument): void
    {
        abort_unless($returnDocument->type === CommercialDocumentType::SaleReturn, 404);

        $this->purgeDocumentFinancialTitles($returnDocument);

        $exchangeSaleId = $returnDocument->metadata['exchange_sale_id'] ?? null;

        if (! filled($exchangeSaleId)) {
            return;
        }

        $exchangeSale = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->find($exchangeSaleId);

        if ($exchangeSale === null) {
            return;
        }

        $this->purgeDocumentFinancialTitles($exchangeSale);
        $exchangeSale->delete();
    }

    protected function purgeDocumentFinancialTitles(CommercialDocument $document): void
    {
        FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->with(['settlements.reversal'])
            ->each(function (FinancialTitle $title) {
                foreach ($title->settlements as $settlement) {
                    if ($settlement->reversal()->exists()) {
                        continue;
                    }

                    $this->settlementService->reverse(
                        $settlement,
                        'Exclusão da devolução de venda',
                        fromDocumentLifecycle: true,
                    );
                }

                if ($title->status !== 'cancelled') {
                    $title->update(['status' => 'cancelled']);
                }

                $title->delete();
            });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function applyStockEntries(
        CommercialDocument $returnDocument,
        array $items,
        ?string $warehouseId,
    ): void {
        if ($warehouseId === null) {
            return;
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            $product = Product::query()->find($item['product_id']);

            if ($product === null || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleEntry(
                $product,
                $warehouse,
                (float) $item['quantity'],
                $returnDocument,
                'Entrada por devolução de venda',
                auth()->id(),
            );
        }
    }

    /**
     * @return array<string, float>
     */
    protected function returnedQuantitiesBySaleItem(CommercialDocument $sale): array
    {
        $returns = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->get(['metadata']);

        $map = [];

        foreach ($returns as $return) {
            foreach (($return->metadata['item_sources'] ?? []) as $sourceItemId => $quantity) {
                $map[$sourceItemId] = ($map[$sourceItemId] ?? 0) + (float) $quantity;
            }
        }

        return $map;
    }
}
