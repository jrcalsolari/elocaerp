<?php

namespace App\Services\Operation;

use App\Enums\AssetStatus;
use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Asset\AssetStateMachine;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StockLedger $stockLedger,
        private readonly AssetStateMachine $assetStateMachine,
        private readonly AutoFiscalEmissionService $autoFiscalEmission,
        private readonly SaleStockReservationService $saleStockReservation,
    ) {}

    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $salespersonId = $data['salesperson_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            $warehouseId = $data['warehouse_id'] ?? null;
            $pdvSessionId = $data['pdv_session_id'] ?? null;
            $salesChannelId = $data['sales_channel_id'] ?? null;
            $status = $data['status'] ?? CommercialDocumentStatus::Draft->value;
            $presencialSale = (bool) ($data['presencial_sale'] ?? false);

            $metadata = array_filter([
                'payment_method' => $data['payment_method'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'installments_count' => isset($data['installments_count']) ? (int) $data['installments_count'] : null,
                'payments' => $data['payments'] ?? null,
                'presencial_sale' => $presencialSale ?: null,
            ], fn ($value) => $value !== null && $value !== '');

            if (! empty($data['metadata']) && is_array($data['metadata'])) {
                $metadata = array_merge($data['metadata'], $metadata);
            }

            unset(
                $data['items'],
                $data['partner_id'],
                $data['salesperson_id'],
                $data['salesperson'],
                $data['sales_channel'],
                $data['sales_channel_id'],
                $data['pdv_session_id'],
                $data['payment_method'],
                $data['payment_terms'],
                $data['installments_count'],
                $data['payments'],
                $data['presencial_sale'],
                $data['metadata'],
            );

            $subtotal = collect($items)->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
            $discount = (float) ($data['discount'] ?? 0);

            $sale = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::Sale,
                'status' => $status,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Sale->value, $branchId),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => max(0, $subtotal - $discount),
                'pdv_session_id' => $pdvSessionId,
                'sales_channel_id' => $salesChannelId,
                'presencial_dispensa_licitacao' => $presencialSale,
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            foreach ($items as $item) {
                $quantity = (float) ($item['quantity'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $lineDiscount = (float) ($item['discount'] ?? 0);
                $saleItem = $sale->items()->create(array_merge(
                    collect($item)->except('asset_id')->all(),
                    [
                        'discount' => $lineDiscount,
                        'total' => (float) ($item['total'] ?? max(0, ($quantity * $unitPrice) - $lineDiscount)),
                    ],
                ));
                $this->applyStockForSaleItem($sale, $saleItem, $item, $warehouseId);
            }

            $sale->attachParty($partnerId, 'customer');
            $sale->attachParty($salespersonId, 'salesperson');

            $sale = $sale->fresh(['items', 'parties', 'branch']);
            if ($status === CommercialDocumentStatus::Approved->value && ! $this->saleStockReservation->hasShortage($sale)) {
                $fiscalDocument = $this->autoFiscalEmission->tryEmitForSale($sale);
                $this->postingService->postFromCommercialDocument($sale, fiscalDocument: $fiscalDocument);
            }

            return $sale->fresh('items');
        });
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function applyStockForSaleItem(
        CommercialDocument $sale,
        CommercialDocumentItem $saleItem,
        array $item,
        ?string $warehouseId,
    ): void {
        $product = Product::query()->findOrFail($saleItem->product_id);
        $assetId = $item['asset_id'] ?? null;
        $quantity = (float) ($item['quantity'] ?? 1);

        if ($assetId) {
            $this->sellFleetAsset($product, Asset::query()->findOrFail($assetId), $sale);

            return;
        }

        if (! ProductStockRules::hasSaleQuantityStock($product)) {
            return;
        }

        if ($warehouseId === null) {
            throw new InvalidArgumentException('Selecione o depósito para baixa de estoque de venda.');
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        if ($this->saleStockReservation->appliesToSaleLine($product, $sale, null)) {
            $this->saleStockReservation->reserveLine($sale, $saleItem->fresh(), $warehouse);

            return;
        }

        $this->stockLedger->recordSaleExit(
            $product,
            $warehouse,
            $quantity,
            $sale,
            'Saída por venda',
            auth()->id(),
        );
    }

    public function sellFleetAsset(Product $product, Asset $asset, CommercialDocument $sale): void
    {
        if ($asset->product_id !== $product->id) {
            throw new InvalidArgumentException('O bem não pertence a este produto.');
        }

        if (! ProductStockRules::hasRentalFleet($product)) {
            throw new InvalidArgumentException('Este produto não possui frota de locação.');
        }

        $status = AssetStatus::tryFrom($asset->status) ?? AssetStatus::Available;

        if ($status !== AssetStatus::Available) {
            throw new InvalidArgumentException('Somente bens disponíveis podem ser vendidos da frota.');
        }

        $this->stockLedger->recordAssetExit(
            $asset,
            StockMovementType::Exit,
            $sale,
            'Venda do bem da frota',
            auth()->id(),
        );

        $this->assetStateMachine->transition($asset, AssetStatus::Sold);
        $asset->update(['sold_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CommercialDocument $sale, array $data): CommercialDocument
    {
        if ($sale->type !== CommercialDocumentType::Sale) {
            throw new InvalidArgumentException('Documento informado não é uma venda.');
        }

        $status = $sale->status instanceof CommercialDocumentStatus
            ? $sale->status->value
            : (string) $sale->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            throw new InvalidArgumentException('Só vendas em rascunho podem ser editadas.');
        }

        return DB::transaction(function () use ($sale, $data) {
            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $salespersonId = $data['salesperson_id'] ?? null;

            if ($sale->warehouse_id !== null) {
                $this->saleStockReservation->release($sale->fresh('items'));
            }

            unset(
                $data['items'],
                $data['partner_id'],
                $data['salesperson_id'],
                $data['salesperson'],
                $data['sales_channel'],
            );

            $subtotal = collect($items)->sum(
                fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)),
            );
            $discount = (float) ($data['discount'] ?? 0);

            $sale->update(array_merge($data, [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => max(0, $subtotal - $discount),
            ]));

            $sale->parties()->whereIn('role', ['customer', 'client', 'salesperson'])->delete();
            $sale->attachParty($partnerId, 'customer');
            $sale->attachParty($salespersonId, 'salesperson');

            $sale->items()->delete();

            $warehouseId = $sale->warehouse_id;

            foreach ($items as $index => $item) {
                $saleItem = $sale->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'commercial_intent' => $item['commercial_intent'] ?? 'sale',
                    'quantity' => $item['quantity'] ?? 1,
                    'unit_price' => $item['unit_price'] ?? 0,
                    'discount' => $item['discount'] ?? 0,
                    'total' => $item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0),
                    'sort_order' => $index,
                ]);

                if (filled($saleItem->product_id)) {
                    $this->applyStockForSaleItem($sale, $saleItem, $item, $warehouseId);
                }
            }

            return $sale->fresh(['items', 'parties']);
        });
    }
}
