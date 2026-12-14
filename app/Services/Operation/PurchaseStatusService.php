<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Stock\SaleStockReservationService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use App\Support\Status\BaseState;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseStatusService
{
    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StockLedger $stockLedger,
        private readonly SaleStockReservationService $saleStockReservation,
    ) {}

    /**
     * @param  string|null  $reason  motivo do cancelamento: obrigatório ao ir para `cancelled` (RN-AUD-05, QA2-COM-055)
     */
    public function transition(CommercialDocument $document, string $toStatus, ?string $reason = null): CommercialDocument
    {
        $this->assertPurchaseOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if ($fromStatus === $toStatus) {
            return $document;
        }

        if (! $this->module()->allowsBaseTransition($fromStatus, $toStatus)) {
            // QA2-COM-060: mensagem com os nomes das situações (o controller devolve 422 em `status`).
            // QA2-X-027: nunca a chave crua; situação que a compra não tem recebe mensagem própria.
            $toLabel = $this->statusLabel($toStatus);

            throw new InvalidArgumentException($toLabel === null
                ? 'Situação inexistente para compra.'
                : sprintf('Transição não permitida: %s → %s.', $this->statusLabel($fromStatus) ?? $fromStatus, $toLabel));
        }

        if ($this->statusDefinitions->blocksEditing(EntityType::Purchase, $fromStatus)) {
            throw new InvalidArgumentException('Compra bloqueada para edição nesta situação.');
        }

        $cancellation = app(EntityCancellationService::class);

        if ($toStatus === 'cancelled') {
            $cancellation->assertReasonGiven($document, $reason);
        }

        return DB::transaction(function () use ($document, $toStatus, $fromStatus, $reason, $cancellation) {
            $document->update(['status' => $toStatus]);

            if ($toStatus === 'cancelled' && filled($reason)) {
                $cancellation->recordReason($document, (string) $reason);
            }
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

        return collect($this->moduleTargets($fromStatus))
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

    /**
     * Transições: fonte única no módulo de situação (App\Support\Status\Modules).
     */
    /**
     * Nome da situação: o cadastrado em status_definitions, senão o da situação-base do módulo; null quando a
     * compra não tem a situação.
     */
    private function statusLabel(string $status): ?string
    {
        $registered = $this->statusDefinitions->find(EntityType::Purchase, $status)?->label;

        if (filled($registered)) {
            return (string) $registered;
        }

        return $this->module()->baseState($status)?->label;
    }

    private function module(): StatusModuleDefinition
    {
        return app(StatusModuleRegistry::class)->for(EntityType::Purchase);
    }

    /**
     * Estados base de destino que o usuário pode escolher a partir do estado atual.
     *
     * @return list<string>
     */
    private function moduleTargets(string $fromStatus): array
    {
        $from = $this->module()->baseState($fromStatus);

        return collect($this->module()->baseStates())
            ->filter(fn (BaseState $base) => $from !== null && $base->key !== $fromStatus
                && $from->allowsTransitionTo($base->key) && ! $base->isSystemOnly())
            ->map(fn (BaseState $base) => $base->key)
            ->values()
            ->all();
    }
}
