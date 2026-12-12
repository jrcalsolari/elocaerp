<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Fiscal\FiscalDocumentImportMapper;
use App\Services\Fiscal\PurchaseXmlImportService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseFromXmlImportService
{
    public function __construct(
        private readonly PurchaseXmlImportService $xmlImportService,
        private readonly PurchaseXmlMatchingService $matchingService,
        private readonly PurchaseService $purchaseService,
        private readonly FiscalDocumentImportMapper $fiscalMapper,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function import(string $xmlContent, array $options = []): CommercialDocument
    {
        $parsed = $this->xmlImportService->parse($xmlContent);

        $this->assertAccessKeyAvailable($parsed['access_key']);

        return DB::transaction(function () use ($parsed, $options) {
            $supplier = $this->matchingService->resolveSupplier($parsed['issuer']);
            $carrier = $parsed['carrier']
                ? $this->matchingService->resolveCarrier($parsed['carrier'])
                : null;

            $branchId = $options['branch_id'] ?? Branch::query()->where('active', true)->where('is_main', true)->value('id')
                ?? Branch::query()->where('active', true)->value('id');

            $warehouseId = $options['warehouse_id'] ?? null;
            if ($warehouseId === null && $branchId) {
                $warehouseId = Warehouse::query()
                    ->where('active', true)
                    ->where('branch_id', $branchId)
                    ->value('id');
            }

            $commercialItems = [];
            $fiscalRows = [];

            foreach ($parsed['items'] as $item) {
                $product = $this->matchingService->resolveProduct($item);
                $commercialItems[] = [
                    'product_id' => $product->id,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'total' => $item['total'],
                ];
                $fiscalRows[] = [
                    'product_id' => $product->id,
                    'fiscal_item' => $item,
                ];
            }

            $payments = collect($parsed['installments'])->map(fn (array $dup) => [
                'due_date' => $dup['due_date'],
                'amount' => $dup['amount'],
                'installment_number' => $dup['number'],
            ])->all();

            $purchase = $this->purchaseService->create([
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'partner_id' => $supplier->id,
                'issue_date' => $parsed['issue_date']?->toDateString(),
                'freight_amount' => $parsed['freight_amount'],
                'discount' => $parsed['discount'],
                'subtotal' => $parsed['subtotal'],
                'total' => $parsed['total'],
                'payment_terms' => count($payments) > 1 ? 'installments' : 'cash',
                'installments_count' => count($payments) ?: 1,
                'payments' => $payments,
                'notes' => $parsed['nature'] ?? null,
                'metadata' => array_filter([
                    'nfe_access_key' => $parsed['access_key'],
                    'nfe_number' => $parsed['nfe_number'],
                    'nfe_series' => $parsed['series'],
                    'purchase_order_ref' => $parsed['purchase_order_ref'],
                    'tax_summary' => $parsed['icms_tot'] ?? [],
                    'tax_amount' => round(
                        $parsed['total'] - $parsed['subtotal'] + (float) ($parsed['discount'] ?? 0) - (float) ($parsed['freight_amount'] ?? 0),
                        2,
                    ),
                    'include_taxes_in_total' => true,
                    'import_source' => 'xml',
                    'carrier_id' => $carrier?->id,
                    'carrier_name' => $parsed['carrier']['name'] ?? null,
                ]),
                'items' => $commercialItems,
            ]);

            $fiscal = $this->fiscalMapper->createFromParsed($parsed, $purchase, $supplier, $fiscalRows);

            $purchase->update([
                'metadata' => array_merge($purchase->metadata ?? [], [
                    'fiscal_document_id' => $fiscal->id,
                ]),
            ]);

            return $purchase->fresh(['items.product', 'parties.partner', 'branch', 'warehouse']);
        });
    }

    private function assertAccessKeyAvailable(string $accessKey): void
    {
        $activePurchaseExists = CommercialDocument::query()
            ->where('type', CommercialDocumentType::PurchaseOrder)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->where(function ($query) use ($accessKey) {
                $query->where('metadata->nfe_access_key', $accessKey)
                    ->orWhereHas('fiscalDocuments', fn ($fiscalQuery) => $fiscalQuery->where('access_key', $accessKey));
            })
            ->exists();

        if ($activePurchaseExists) {
            throw new InvalidArgumentException('Esta NF-e já foi importada (chave duplicada).');
        }
    }
}
