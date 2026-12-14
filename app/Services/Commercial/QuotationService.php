<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Enums\PriceTablePurpose;
use App\Models\CommercialDocument;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Organization\DocumentSequenceService;
use App\Support\Commercial\QuotationItemClassifier;
use App\Support\Partner\InactivePartnerGuard;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class QuotationService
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
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Sale, $data['price_table_id'] ?? null, null, null, $data['issue_date'] ?? null);
            }

            $items = $data['items'] ?? [];
            $partnerId = $data['partner_id'] ?? null;
            $salespersonId = $data['salesperson_id'] ?? null;
            $branchId = $data['branch_id'] ?? null;
            // RN-PAR-05 (QA2-COM-031): parceiro inativo não recebe orçamento novo (tela, API, copiloto, duplicar).
            InactivePartnerGuard::assertActive($partnerId);
            $metadata = $this->extractMetadata($data);
            $documentData = $this->documentAttributes($data);

            if (! filled($documentData['warehouse_id'] ?? null) && filled($branchId)) {
                $documentData['warehouse_id'] = Warehouse::defaultIdForBranch((string) $branchId);
            }

            $subtotal = $this->calculateSubtotal($items);
            $discount = (float) ($documentData['discount'] ?? 0);
            $freight = (float) ($documentData['freight_amount'] ?? 0);

            $doc = CommercialDocument::query()->create(array_merge($documentData, [
                'type' => CommercialDocumentType::Quotation,
                'status' => CommercialDocumentStatus::Draft->value,
                'number' => $this->documentSequenceService->allocate(CommercialDocumentType::Quotation->value, $branchId),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'freight_amount' => $freight,
                'total' => max(0, round($subtotal - $discount + $freight, 2)),
                'issue_date' => $documentData['issue_date'] ?? now()->toDateString(),
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            $this->syncParties($doc, $partnerId, $salespersonId);
            $this->syncItems($doc, $items);

            return $doc->fresh(['items', 'parties']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CommercialDocument $doc, array $data): CommercialDocument
    {
        if ($doc->type !== CommercialDocumentType::Quotation) {
            throw new InvalidArgumentException('Documento informado não é um orçamento.');
        }

        $status = $doc->status instanceof CommercialDocumentStatus
            ? $doc->status->value
            : (string) $doc->status;

        if ($status !== CommercialDocumentStatus::Draft->value) {
            throw new InvalidArgumentException('Só orçamentos em rascunho podem ser editados.');
        }

        return DB::transaction(function () use ($doc, $data) {
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = app(PricingService::class)->fillMissingUnitPrices($data['items'], PriceTablePurpose::Sale, $data['price_table_id'] ?? null, null, null, $data['issue_date'] ?? null);
            }

            $items = $data['items'] ?? [];
            InactivePartnerGuard::assertActiveOnChange(
                $data['partner_id'] ?? null,
                $doc->parties()->whereIn('role', ['customer', 'client'])->value('partner_id'),
            );
            $metadata = $this->extractMetadata($data);
            $documentData = $this->documentAttributes($data);

            $subtotal = $this->calculateSubtotal($items);
            $discount = (float) ($documentData['discount'] ?? 0);
            $freight = (float) ($documentData['freight_amount'] ?? 0);

            $doc->update(array_merge($documentData, [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'freight_amount' => $freight,
                'total' => max(0, round($subtotal - $discount + $freight, 2)),
                'metadata' => $metadata !== [] ? $metadata : null,
            ]));

            $doc->parties()->whereIn('role', ['customer', 'client', 'salesperson'])->delete();
            $this->syncParties($doc, $data['partner_id'] ?? null, $data['salesperson_id'] ?? null);

            $doc->items()->delete();
            $this->syncItems($doc, $items);

            return $doc->fresh(['items', 'parties']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function calculateSubtotal(array $items): float
    {
        return (float) collect($items)->sum(
            fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(CommercialDocument $doc, array $items): void
    {
        foreach ($items as $index => $item) {
            $product = isset($item['product_id'])
                ? Product::query()->find($item['product_id'])
                : null;
            $intent = CommercialItemIntent::tryFrom((string) ($item['commercial_intent'] ?? ''))
                ?? QuotationItemClassifier::defaultIntent($product);

            if ($product && ! in_array($intent, QuotationItemClassifier::availableIntents($product), true)) {
                $intent = QuotationItemClassifier::defaultIntent($product);
            }

            $doc->items()->create([
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'] ?? null,
                'commercial_intent' => $intent,
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => $item['unit_price'] ?? 0,
                'total' => $item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0),
                'sort_order' => $index,
            ]);
        }
    }

    private function syncParties(CommercialDocument $doc, ?string $partnerId, ?string $salespersonId): void
    {
        if ($partnerId) {
            $doc->attachParty($partnerId, 'customer');
        }

        $doc->attachParty($salespersonId, 'salesperson');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function documentAttributes(array $data): array
    {
        return collect($data)->only([
            'branch_id',
            'warehouse_id',
            'price_table_id',
            'sales_channel_id',
            'cost_center_id',
            'issue_date',
            'valid_until',
            'start_date',
            'end_date',
            'discount',
            'freight_amount',
            'notes',
            'commitment_number',
            'public_process_number',
            'public_contract_number',
            'purchase_order_number',
            'coproperty_cib',
            'labor_assignment',
            'presencial_dispensa_licitacao',
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractMetadata(array $data): array
    {
        $keys = [
            'intro_text',
            'carrier_id',
            'inform_delivery_address',
            'delivery_address',
            'payment_method',
            'payment_terms',
            'installments_count',
            'payments',
            'tax_amount',
            'include_taxes_in_total',
            'internal_notes',
            'payment_method_id',
            'billing_next_due_date',
            'invoice_generate_days_before',
            'billing_frequency',
            'billing_repeat_mode',
            'billing_repeat_until',
            'billing_repeat_count',
            'billing_email_mode',
            'generate_first_invoice',
            'cost_center_id',
            'chart_of_account_id',
        ];

        $metadata = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                continue;
            }

            $metadata[$key] = $data[$key];
        }

        return $metadata;
    }
}
