<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Models\Warehouse;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly StockLedger $stockLedger,
        private readonly SaleStockReservationService $saleStockReservation,
        private readonly PurchaseFiscalSyncService $fiscalSync,
    ) {}

    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            $warehouseId = $data['warehouse_id'] ?? null;
            $status = $data['status'] ?? $this->defaultStatus();

            $metadata = $this->buildPurchaseMetadata($data, null);

            unset(
                $data['items'],
                $data['partner_id'],
                $data['payment_method'],
                $data['payment_terms'],
                $data['installments_count'],
                $data['payments'],
                $data['tax_amount'],
                $data['include_taxes_in_total'],
                $data['nfe_number'],
                $data['nfe_series'],
                $data['nfe_access_key'],
                $data['tax_summary'],
                $data['metadata'],
                $data['status'],
            );

            $subtotal = collect($items)->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
            $freight = (float) ($data['freight_amount'] ?? 0);
            $discount = (float) ($data['discount'] ?? 0);
            $data['freight_amount'] = $freight;
            $data['discount'] = $discount;
            $explicitSubtotal = isset($data['subtotal']) ? (float) $data['subtotal'] : null;
            $explicitTotal = isset($data['total']) ? (float) $data['total'] : null;
            $taxAmount = (float) ($metadata['tax_amount'] ?? 0);
            $includeTaxes = (bool) ($metadata['include_taxes_in_total'] ?? false);

            unset($data['subtotal'], $data['total']);

            $purchase = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::PurchaseOrder,
                'status' => $status,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::PurchaseOrder->value, $branchId),
                'subtotal' => $explicitSubtotal ?? $subtotal,
                'total' => $explicitTotal ?? ($subtotal + $freight - $discount + ($includeTaxes ? $taxAmount : 0)),
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            foreach ($items as $index => $item) {
                $purchase->items()->create(array_merge(
                    collect($item)->except('asset_id')->all(),
                    ['sort_order' => $index],
                ));
            }

            $purchase->attachParty($partnerId, 'supplier');

            $purchase = $purchase->fresh(['items.product', 'parties', 'branch', 'warehouse']);

            $this->syncPurchaseFiscal($purchase, array_merge($data, [
                'partner_id' => $partnerId,
                'items' => $items,
            ]));

            $purchase = $purchase->fresh(['items.product', 'parties', 'branch', 'warehouse']);

            if ($this->statusDefinitions->affectsStock(EntityType::Purchase, $status)) {
                $this->postStock($purchase, $warehouseId);
            }

            if ($this->statusDefinitions->affectsFinancial(EntityType::Purchase, $status)) {
                $this->postingService->postFromCommercialDocument($purchase, statusKey: $status);
            }

            return $purchase->fresh('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CommercialDocument $purchase, array $data): CommercialDocument
    {
        if ($purchase->type !== CommercialDocumentType::PurchaseOrder) {
            throw new InvalidArgumentException('Documento não é pedido de compra.');
        }

        $currentStatus = $purchase->status instanceof \BackedEnum
            ? $purchase->status->value
            : (string) $purchase->status;

        if ($this->statusDefinitions->blocksEditing(EntityType::Purchase, $currentStatus)) {
            throw new InvalidArgumentException('Compra bloqueada para edição nesta situação.');
        }

        return DB::transaction(function () use ($purchase, $data) {
            $items = $data['items'] ?? null;
            $partnerId = $data['partner_id'] ?? null;

            $metadata = $this->buildPurchaseMetadata($data, $purchase);

            unset(
                $data['items'],
                $data['partner_id'],
                $data['payment_method'],
                $data['payment_terms'],
                $data['installments_count'],
                $data['payments'],
                $data['tax_amount'],
                $data['include_taxes_in_total'],
                $data['nfe_number'],
                $data['nfe_series'],
                $data['nfe_access_key'],
                $data['tax_summary'],
                $data['status'],
            );

            if (array_key_exists('discount', $data)) {
                $data['discount'] = (float) ($data['discount'] ?? 0);
            }

            if (array_key_exists('freight_amount', $data)) {
                $data['freight_amount'] = (float) ($data['freight_amount'] ?? 0);
            }

            if ($items !== null) {
                $subtotal = collect($items)->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
                $freight = (float) ($data['freight_amount'] ?? $purchase->freight_amount ?? 0);
                $discount = (float) ($data['discount'] ?? $purchase->discount ?? 0);
                $taxAmount = (float) ($metadata['tax_amount'] ?? $purchase->metadata['tax_amount'] ?? 0);
                $includeTaxes = (bool) ($metadata['include_taxes_in_total'] ?? $purchase->metadata['include_taxes_in_total'] ?? false);
                $data['subtotal'] = $subtotal;
                $data['total'] = $subtotal + $freight - $discount + ($includeTaxes ? $taxAmount : 0);
            }

            if ($metadata !== []) {
                $data['metadata'] = array_merge($purchase->metadata ?? [], $metadata);
            }

            $purchase->update($data);

            if ($items !== null) {
                $purchase->items()->delete();

                foreach ($items as $index => $item) {
                    $purchase->items()->create(array_merge(
                        collect($item)->except('asset_id')->all(),
                        ['sort_order' => $index],
                    ));
                }
            }

            if ($partnerId !== null) {
                $purchase->parties()->where('role', 'supplier')->delete();
                $purchase->attachParty($partnerId, 'supplier');
            }

            if ($items !== null) {
                $this->syncPurchaseFiscal($purchase, array_merge($data, [
                    'partner_id' => $partnerId ?? $purchase->parties()->where('role', 'supplier')->value('partner_id'),
                    'items' => $items,
                ]));
            }

            return $purchase->fresh(['items.product', 'parties', 'branch', 'warehouse']);
        });
    }

    private function postStock(CommercialDocument $purchase, ?string $warehouseId): void
    {
        if ($warehouseId === null) {
            throw new InvalidArgumentException('Selecione o depósito para entrada de estoque da compra.');
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $number = $purchase->number ?? $purchase->id;

        foreach ($purchase->items as $item) {
            $product = $item->product ?? Product::query()->find($item->product_id);

            if (! $product || $product->is_service || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleEntry(
                $product,
                $warehouse,
                (float) $item->quantity,
                $purchase,
                "Lançamento da compra de nº {$number}",
                auth()->id(),
            );

            if ($product->control_mode === ControlMode::QuantityTracked) {
                $this->saleStockReservation->coverShortages($product, $warehouse);
            }
        }
    }

    private function defaultStatus(): string
    {
        return StatusDefinition::query()
            ->where('entity_type', EntityType::Purchase)
            ->where('is_default', true)
            ->value('key') ?? 'draft';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildPurchaseMetadata(array $data, ?CommercialDocument $purchase): array
    {
        $metadata = array_filter([
            'payment_method' => $data['payment_method'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'installments_count' => isset($data['installments_count']) ? (int) $data['installments_count'] : null,
            'payments' => $data['payments'] ?? null,
            'tax_amount' => array_key_exists('tax_amount', $data) && $data['tax_amount'] !== '' && $data['tax_amount'] !== null
                ? (float) $data['tax_amount']
                : null,
            'include_taxes_in_total' => array_key_exists('include_taxes_in_total', $data)
                ? (bool) $data['include_taxes_in_total']
                : null,
            'tax_summary' => $data['tax_summary'] ?? null,
            'nfe_number' => $data['nfe_number'] ?? null,
            'nfe_series' => $data['nfe_series'] ?? null,
            'nfe_access_key' => $data['nfe_access_key'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        if (! empty($data['metadata']) && is_array($data['metadata'])) {
            $metadata = array_merge($data['metadata'], $metadata);
        }

        if ($purchase !== null) {
            foreach (['tax_summary', 'nfe_access_key', 'nfe_number', 'nfe_series', 'fiscal_document_id', 'import_source', 'purchase_order_ref', 'carrier_id', 'carrier_name'] as $preservedKey) {
                if (array_key_exists($preservedKey, $purchase->metadata ?? [])) {
                    $metadata[$preservedKey] ??= $purchase->metadata[$preservedKey];
                }
            }
        }

        return $metadata;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncPurchaseFiscal(CommercialDocument $purchase, array $data): void
    {
        $fiscal = $this->fiscalSync->sync($purchase, $data);

        if ($fiscal === null) {
            return;
        }

        $icmsTot = $fiscal->tax_snapshot['icms_tot'] ?? [];
        $metadata = array_merge($purchase->metadata ?? [], array_filter([
            'fiscal_document_id' => $fiscal->id,
            'tax_summary' => $icmsTot,
            'tax_amount' => $fiscal->tax_total,
            'nfe_number' => $data['nfe_number'] ?? $purchase->metadata['nfe_number'] ?? null,
            'nfe_series' => $data['nfe_series'] ?? $purchase->metadata['nfe_series'] ?? null,
            'nfe_access_key' => $data['nfe_access_key'] ?? $purchase->metadata['nfe_access_key'] ?? null,
        ], fn ($value) => $value !== null && $value !== ''));

        $purchase->update(['metadata' => $metadata]);
    }
}
