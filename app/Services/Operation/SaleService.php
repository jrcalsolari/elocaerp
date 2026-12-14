<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\PriceTablePurpose;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Asset\AssetStateMachine;
use App\Services\Commercial\PricingService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockLedger;
use App\Support\Partner\InactivePartnerGuard;
use App\Support\ProductStockRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Sale, $data['price_table_id'] ?? null);
            }

            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $salespersonId = $data['salesperson_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            $warehouseId = $data['warehouse_id'] ?? null;
            $pdvSessionId = $data['pdv_session_id'] ?? null;
            $salesChannelId = $data['sales_channel_id'] ?? null;
            $status = $data['status'] ?? CommercialDocumentStatus::Draft->value;
            $presencialSale = (bool) ($data['presencial_sale'] ?? false);

            // RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe venda nova (tela, API, PDV, copiloto, duplicar).
            InactivePartnerGuard::assertActive($partnerId);

            $metadata = array_filter(array_merge($this->paymentMetadata($data), [
                'payments' => $data['payments'] ?? null,
                'presencial_sale' => $presencialSale ?: null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ]), fn ($value) => $value !== null && $value !== '');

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
                $data['payment_method_id'],
                $data['payment_terms'],
                $data['installments_count'],
                $data['payments'],
                $data['presencial_sale'],
                $data['metadata'],
                $data['internal_notes'],
            );

            $subtotal = collect($items)->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
            $discount = (float) ($data['discount'] ?? 0);
            // QA2-COM-041: o frete digitado é gravado e entra no total (e nos títulos).
            $freight = (float) ($data['freight_amount'] ?? 0);

            $sale = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::Sale,
                'status' => $status,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Sale->value, $branchId),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'freight_amount' => $freight,
                'total' => $this->documentTotal($subtotal, $discount, $freight),
                'pdv_session_id' => $pdvSessionId,
                'sales_channel_id' => $salesChannelId,
                'presencial_dispensa_licitacao' => $presencialSale,
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            foreach ($items as $index => $item) {
                $quantity = (float) ($item['quantity'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $lineDiscount = (float) ($item['discount'] ?? 0);
                // QA2-COM-044: o item guarda o bem vendido, para aprovar, reabrir e cancelar saberem qual bem saiu.
                $saleItem = $sale->items()->create(array_merge(
                    collect($item)->all(),
                    [
                        'discount' => $lineDiscount,
                        'total' => (float) ($item['total'] ?? max(0, ($quantity * $unitPrice) - $lineDiscount)),
                    ],
                ));
                $this->applyStockForSaleItem($sale, $saleItem, $item, $warehouseId, is_int($index) ? $index : null);
            }

            $sale->attachParty($partnerId, 'customer');
            $sale->attachParty($salespersonId, 'salesperson');

            $sale = $sale->fresh(['items', 'parties', 'branch']);
            if ($status === CommercialDocumentStatus::Approved->value) {
                app(SaleFleetAssetService::class)->sell($sale);
                /*
                 * QA2-FIN-003: venda aprovada lança o financeiro mesmo com falta de estoque (a venda está fechada com o
                 * cliente); só a NF-e e a baixa do estoque esperam a cobertura da falta. Mesma regra da aprovação pelo
                 * seletor de situação (CommercialDocumentStatusService).
                 */
                $fiscalDocument = $this->saleStockReservation->hasShortage($sale)
                    ? null
                    : $this->autoFiscalEmission->tryEmitForSale($sale);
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
        ?int $index = null,
    ): void {
        $product = Product::query()->findOrFail($saleItem->product_id);
        $assetId = $item['asset_id'] ?? null;
        $quantity = (float) ($item['quantity'] ?? 1);

        if ($assetId) {
            // RN-PRD-07 (QA2-COM-044): no rascunho o bem só é validado; vira "Vendido" na aprovação.
            try {
                app(SaleFleetAssetService::class)->assertSellable($product, Asset::query()->findOrFail($assetId));
            } catch (InvalidArgumentException $exception) {
                if ($index === null) {
                    throw $exception;
                }

                // QA2-X-024: a recusa aparece no seletor do bem da linha, não só no topo da lista de itens.
                throw ValidationException::withMessages(["items.{$index}.asset_id" => $exception->getMessage()]);
            }

            return;
        }

        if (! ProductStockRules::hasSaleQuantityStock($product)) {
            return;
        }

        if ($warehouseId === null) {
            // QA2-COM-052: filial sem depósito recebe a orientação de cadastro, não um pedido de campo inexistente.
            throw new InvalidArgumentException(
                filled($sale->branch_id) && Warehouse::defaultIdForBranch((string) $sale->branch_id) === null
                    ? 'A filial da venda não tem depósito: cadastre um depósito para ela (Cadastros > Filiais > Depósitos) ou escolha outra filial.'
                    : 'Selecione o depósito para baixa de estoque de venda.',
            );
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
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Sale, $data['price_table_id'] ?? null);
            }

            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $salespersonId = $data['salesperson_id'] ?? null;
            $currentPartnerId = $sale->parties()->whereIn('role', ['customer', 'client'])->value('partner_id');

            // RN-PAR-05: a venda existente continua editável com o cliente inativo; trocar para um inativo, não.
            InactivePartnerGuard::assertActiveOnChange($partnerId, $currentPartnerId);

            if ($sale->warehouse_id !== null) {
                $this->saleStockReservation->release($sale->fresh('items'));
            }

            $metadata = $this->mergedMetadata((array) ($sale->metadata ?? []), $data);

            unset(
                $data['items'],
                $data['partner_id'],
                $data['salesperson_id'],
                $data['salesperson'],
                $data['sales_channel'],
                $data['payment_method'],
                $data['payment_method_id'],
                $data['payment_terms'],
                $data['installments_count'],
                $data['internal_notes'],
            );

            $subtotal = collect($items)->sum(
                fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)),
            );
            $discount = (float) ($data['discount'] ?? 0);
            $freight = array_key_exists('freight_amount', $data)
                ? (float) ($data['freight_amount'] ?? 0)
                : (float) ($sale->freight_amount ?? 0);

            $sale->update(array_merge($data, [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'freight_amount' => $freight,
                'total' => $this->documentTotal($subtotal, $discount, $freight),
                'metadata' => $metadata !== [] ? $metadata : null,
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
                    'asset_id' => $item['asset_id'] ?? null,
                ]);

                if (filled($saleItem->product_id)) {
                    $this->applyStockForSaleItem($sale, $saleItem, $item, $warehouseId, is_int($index) ? $index : null);
                }
            }

            return $sale->fresh(['items', 'parties']);
        });
    }

    /**
     * Total do documento: subtotal − desconto + frete, nunca negativo (QA2-COM-032/041).
     */
    private function documentTotal(float $subtotal, float $discount, float $freight): float
    {
        return round(max(0, $subtotal - $discount + $freight), 2);
    }

    /**
     * QA2-COM-042: a forma de pagamento vai pelo id. O form manda o id (em `payment_method_id` e, legado, em
     * `payment_method`); a metadata guarda o id e o nome, e o lançamento do título resolve a forma pelo id.
     *
     * @param  array<string, mixed>  $data
     * @return array{payment_method: ?string, payment_method_id: ?string, payment_terms: ?string, installments_count: ?int}
     */
    private function paymentMetadata(array $data): array
    {
        $methodId = filled($data['payment_method_id'] ?? null) ? (string) $data['payment_method_id'] : null;
        $methodName = filled($data['payment_method'] ?? null) ? (string) $data['payment_method'] : null;

        if ($methodId === null && $methodName !== null && PaymentMethod::query()->whereKey($methodName)->exists()) {
            $methodId = $methodName;
        }

        if ($methodId !== null) {
            $methodName = PaymentMethod::query()->whereKey($methodId)->value('name') ?? $methodName;
        }

        $terms = filled($data['payment_terms'] ?? null) ? (string) $data['payment_terms'] : null;

        return [
            'payment_method' => $methodName,
            'payment_method_id' => $methodId,
            'payment_terms' => $terms,
            'installments_count' => $terms === 'installments' && isset($data['installments_count']) ? (int) $data['installments_count'] : null,
        ];
    }

    /**
     * Edição regrava forma/condição de pagamento e observações internas enviadas (QA2-COM-041/042);
     * chave enviada vazia remove o valor anterior.
     *
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergedMetadata(array $existing, array $data): array
    {
        $sent = array_intersect_key($data, array_flip(['payment_method', 'payment_method_id', 'payment_terms', 'installments_count']));

        if ($sent !== []) {
            foreach ($this->paymentMetadata($data) as $key => $value) {
                if ($value === null || $value === '') {
                    unset($existing[$key]);
                } else {
                    $existing[$key] = $value;
                }
            }
        }

        if (array_key_exists('internal_notes', $data)) {
            if (filled($data['internal_notes'])) {
                $existing['internal_notes'] = (string) $data['internal_notes'];
            } else {
                unset($existing['internal_notes']);
            }
        }

        return $existing;
    }
}
