<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Services\Organization\DocumentSequenceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PurchaseQuoteService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'] ?? [];
            $supplierIds = $data['supplier_ids'] ?? [];
            $branchId = $data['branch_id'] ?? null;
            unset($data['items'], $data['supplier_ids']);

            $subtotal = 0;

            $supplierQuotes = [];
            foreach ($supplierIds as $supplierId) {
                $itemQuotes = [];
                foreach ($items as $item) {
                    $productId = $item['product_id'] ?? null;
                    if ($productId) {
                        $itemQuotes[$productId] = [
                            'unit_price' => null,
                            'lead_time_days' => null,
                            'rejected' => false,
                            'responded_at' => null,
                        ];
                    }
                }
                $supplierQuotes[$supplierId] = [
                    'items' => $itemQuotes,
                    'rejected' => false,
                    'responded_at' => null,
                ];
            }

            $metadata = array_merge($data['metadata'] ?? [], [
                'supplier_quotes' => $supplierQuotes,
            ]);

            $doc = CommercialDocument::query()->create(array_merge($data, [
                'type' => CommercialDocumentType::PurchaseQuote,
                'status' => $this->defaultStatus(),
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::PurchaseQuote->value, $branchId),
                'subtotal' => $subtotal,
                'total' => $subtotal - (float) ($data['discount'] ?? 0),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'metadata' => $metadata,
            ]));

            foreach ($supplierIds as $supplierId) {
                $doc->parties()->create(['partner_id' => $supplierId, 'role' => 'supplier']);
            }

            foreach ($items as $index => $item) {
                $doc->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'description' => $item['description'] ?? null,
                    'quantity' => $item['quantity'] ?? 1,
                    'unit_price' => 0,
                    'total' => 0,
                    'sort_order' => $index,
                ]);
            }

            return $doc->fresh(['items', 'parties']);
        });
    }

    /**
     * @param  array<string, mixed>  $quotes
     */
    public function updateSupplierQuotes(CommercialDocument $quote, array $quotes): CommercialDocument
    {
        if ($quote->type !== CommercialDocumentType::PurchaseQuote) {
            throw new \InvalidArgumentException('Documento não é cotação de compra.');
        }

        $metadata = $quote->metadata ?? [];
        $metadata['supplier_quotes'] = array_merge($metadata['supplier_quotes'] ?? [], $quotes);
        $quote->update(['metadata' => $metadata]);

        return $quote->fresh(['items.product', 'parties.partner']);
    }

    /**
     * Menor total entre fornecedores que informaram preço. Quem ainda não respondeu não conta como zero.
     */
    public function bestQuotedTotal(CommercialDocument $quote): ?float
    {
        $quotes = $quote->metadata['supplier_quotes'] ?? [];

        if (! is_array($quotes) || $quotes === []) {
            return null;
        }

        $items = $quote->relationLoaded('items')
            ? $quote->items
            : $quote->items()->get(['id', 'commercial_document_id', 'product_id', 'quantity']);
        $best = null;

        foreach ($quotes as $supplierQuote) {
            if (! is_array($supplierQuote) || ($supplierQuote['rejected'] ?? false)) {
                continue;
            }

            $lines = $supplierQuote['items'] ?? [];

            if (! is_array($lines)) {
                continue;
            }

            $responded = false;
            $total = 0.0;

            foreach ($lines as $productId => $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $price = $entry['unit_price'] ?? null;

                if ($price === null || $price === '') {
                    continue;
                }

                $responded = true;
                $item = $items->first(
                    fn ($line) => (string) $line->product_id === (string) $productId,
                );
                $total += (float) $price * (float) ($item->quantity ?? 0);
            }

            if (! $responded) {
                continue;
            }

            $best = $best === null ? $total : min($best, $total);
        }

        return $best === null ? null : round($best, 2);
    }

    /**
     * @param  Builder<CommercialDocument>  $query
     * @return array{total: float, by_status: array<string, float>}
     */
    public function summarizeQuotedTotals(Builder $query): array
    {
        $total = 0.0;
        $byStatus = [];

        (clone $query)
            ->with('items:id,commercial_document_id,product_id,quantity')
            ->reorder()
            ->get(['id', 'status', 'metadata'])
            ->each(function (CommercialDocument $quote) use (&$total, &$byStatus): void {
                $amount = $this->bestQuotedTotal($quote) ?? 0.0;
                $status = $quote->status instanceof \BackedEnum ? $quote->status->value : (string) $quote->status;
                $total += $amount;
                $byStatus[$status] = round(($byStatus[$status] ?? 0) + $amount, 2);
            });

        return [
            'total' => round($total, 2),
            'by_status' => $byStatus,
        ];
    }

    private function defaultStatus(): string
    {
        return StatusDefinition::query()
            ->where('entity_type', EntityType::PurchaseQuote)
            ->where('is_default', true)
            ->value('key') ?? CommercialDocumentStatus::Draft->value;
    }
}
