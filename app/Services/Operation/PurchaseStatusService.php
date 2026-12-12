<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseStatusService
{
    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        'draft' => ['pending', 'approved'],
        'pending' => ['approved'],
        'approved' => ['cancelled'],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StockLedger $stockLedger,
        private readonly SaleStockReservationService $saleStockReservation,
    ) {}

    public function transition(CommercialDocument $document, string $toStatus): CommercialDocument
    {
        $this->assertPurchaseOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if ($fromStatus === $toStatus) {
            return $document;
        }

        if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
            throw new InvalidArgumentException("Transição não permitida: {$fromStatus} → {$toStatus}");
        }

        if ($this->statusDefinitions->blocksEditing(EntityType::Purchase, $fromStatus)) {
            throw new InvalidArgumentException('Compra bloqueada para edição nesta situação.');
        }

        return DB::transaction(function () use ($document, $toStatus, $fromStatus) {
            $document->update(['status' => $toStatus]);
            $document = $document->fresh(['items.product', 'parties', 'branch', 'warehouse']);

            if ($this->statusDefinitions->affectsStock(EntityType::Purchase, $toStatus)
                && ! $this->statusDefinitions->affectsStock(EntityType::Purchase, $fromStatus)) {
                $this->postStock($document);
            }

            if ($this->statusDefinitions->affectsStock(EntityType::Purchase, $fromStatus)
                && $toStatus === 'cancelled') {
                $this->reverseStock($document);
            }

            $this->postingService->postFromCommercialDocument(
                $document,
                statusKey: $toStatus,
            );

            return $document;
        });
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(CommercialDocument $document): array
    {
        $this->assertPurchaseOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        $options = collect($this->statusDefinitions->optionsFor(EntityType::Purchase))
            ->keyBy('value');

        return collect(self::TRANSITIONS[$fromStatus] ?? [])
            ->map(fn (string $value) => [
                'value' => $value,
                'label' => $options->get($value)['label'] ?? $value,
            ])
            ->values()
            ->all();
    }

    public function reverseStockForCancellation(CommercialDocument $document): void
    {
        $this->assertPurchaseOrder($document);

        $status = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if (! $this->statusDefinitions->affectsStock(EntityType::Purchase, $status)) {
            return;
        }

        $this->reverseStock($document);
    }

    private function postStock(CommercialDocument $document): void
    {
        $warehouseId = $document->warehouse_id;

        if ($warehouseId === null) {
            throw new InvalidArgumentException('Selecione o depósito para entrada de estoque da compra.');
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $number = $document->number ?? $document->id;

        foreach ($document->items as $item) {
            $product = $item->product;

            if (! $product || $product->is_service || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleEntry(
                $product,
                $warehouse,
                (float) $item->quantity,
                $document,
                "Lançamento da compra de nº {$number}",
                auth()->id(),
            );

            if ($product->control_mode === ControlMode::QuantityTracked) {
                $this->saleStockReservation->coverShortages($product, $warehouse);
            }
        }
    }

    private function reverseStock(CommercialDocument $document): void
    {
        $warehouseId = $document->warehouse_id;

        if ($warehouseId === null) {
            return;
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $number = $document->number ?? $document->id;

        foreach ($document->items as $item) {
            $product = $item->product;

            if (! $product || $product->is_service || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleExit(
                $product,
                $warehouse,
                (float) $item->quantity,
                $document,
                "Estorno da compra de nº {$number}",
                auth()->id(),
            );
        }
    }

    private function assertPurchaseOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::PurchaseOrder) {
            throw new InvalidArgumentException('Documento não é pedido de compra.');
        }
    }
}
