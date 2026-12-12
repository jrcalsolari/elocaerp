<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Warehouse;
use App\Services\Cockpit\CockpitBroadcastService;
use App\Services\Commercial\DocumentStatusIntervalRecorder;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Fiscal\AutoFiscalEmissionService;
use App\Services\Status\StatusDefinitionService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ServiceOrderStatusService
{
    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        'open' => ['in_progress', 'waiting_parts', 'completed', 'cancelled'],
        'in_progress' => ['waiting_parts', 'completed', 'cancelled'],
        'waiting_parts' => ['in_progress', 'completed', 'cancelled'],
        'completed' => ['cancelled'],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly StatusDefinitionService $statusDefinitions,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly StockLedger $stockLedger,
        private readonly AutoFiscalEmissionService $autoFiscalEmission,
        private readonly DocumentStatusIntervalRecorder $statusIntervals,
    ) {}

    public function transition(CommercialDocument $document, string $toStatus): CommercialDocument
    {
        $this->assertServiceOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        if ($fromStatus === $toStatus) {
            return $document;
        }

        if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
            throw new InvalidArgumentException("Transição não permitida: {$fromStatus} → {$toStatus}");
        }

        if ($this->statusDefinitions->blocksEditing(EntityType::ServiceOrder, $fromStatus)) {
            throw new InvalidArgumentException('Ordem de serviço bloqueada para edição nesta situação.');
        }

        return DB::transaction(function () use ($document, $toStatus, $fromStatus) {
            $document->update(['status' => $toStatus]);
            $this->statusIntervals->recordTransition($document, $toStatus, auth()->id());
            $document = $document->fresh(['items.product', 'parties', 'branch', 'warehouse']);

            if ($this->statusDefinitions->affectsStock(EntityType::ServiceOrder, $toStatus)
                && ! $this->statusDefinitions->affectsStock(EntityType::ServiceOrder, $fromStatus)) {
                $this->deductStock($document);
            }

            $fiscalDocument = $this->statusDefinitions->affectsFinancial(EntityType::ServiceOrder, $toStatus)
                && ! $this->statusDefinitions->affectsFinancial(EntityType::ServiceOrder, $fromStatus)
                ? $this->autoFiscalEmission->tryEmitForServiceOrder($document)
                : null;

            $this->postingService->postFromCommercialDocument(
                $document,
                fiscalDocument: $fiscalDocument,
                statusKey: $toStatus,
            );

            app(CockpitBroadcastService::class)->dispatchTab('os');

            return $document;
        });
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(CommercialDocument $document): array
    {
        $this->assertServiceOrder($document);

        $fromStatus = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;

        $options = collect($this->statusDefinitions->optionsFor(EntityType::ServiceOrder))
            ->keyBy('value');

        return collect(self::TRANSITIONS[$fromStatus] ?? [])
            ->map(fn (string $value) => [
                'value' => $value,
                'label' => $options->get($value)['label'] ?? $value,
            ])
            ->values()
            ->all();
    }

    private function deductStock(CommercialDocument $document): void
    {
        $warehouseId = $document->warehouse_id;

        if ($warehouseId === null) {
            throw new InvalidArgumentException('Selecione o depósito para baixa de peças da O.S.');
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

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
                'Saída por O.S.',
                auth()->id(),
            );
        }
    }

    private function assertServiceOrder(CommercialDocument $document): void
    {
        if ($document->type !== CommercialDocumentType::ServiceOrder) {
            throw new InvalidArgumentException('Documento não é ordem de serviço.');
        }
    }
}
