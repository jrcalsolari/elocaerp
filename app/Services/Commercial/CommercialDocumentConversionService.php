<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\SaleStockReservationService;
use App\Support\Commercial\QuotationConversionContext;
use App\Support\Commercial\QuotationItemClassifier;
use App\Support\Partner\InactivePartnerGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CommercialDocumentConversionService
{
    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly RentalService $rentalService,
    ) {}

    /** Condições contratuais combinadas no orçamento que valem para a locação gerada. */
    private const CONTRACT_TERM_COLUMNS = [
        'adjustment_index',
        'adjustment_percent',
        'adjustment_frequency_months',
        'adjustment_base_date',
        'early_termination_penalty_percent',
        'late_return_daily_fee',
    ];

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function convert(CommercialDocument $source, CommercialDocumentType $targetType, array $overrides = []): CommercialDocument
    {
        $this->assertAllowed($source->type, $targetType);

        return DB::transaction(function () use ($source, $targetType, $overrides) {
            // QA2-COM-036: a origem é travada e relida dentro da transação; a segunda conversão concorrente vê "convertido".
            $source = $this->lockSourceForConversion($source);
            $this->assertNotConverted($source);
            $this->assertProposalInForce($source);
            $source->load(['items', 'parties']);
            InactivePartnerGuard::assertActive($this->customerId($source), 'convert');

            $branchId = $overrides['branch_id'] ?? $source->branch_id;
            $supplierId = $overrides['supplier_id'] ?? null;

            $itemsData = $source->items->map(function ($item) use ($source, $supplierId) {
                $unitPrice = $item->unit_price;

                if ($source->type === CommercialDocumentType::PurchaseQuote && $supplierId) {
                    $quotes = $source->metadata['supplier_quotes'][$supplierId]['items'] ?? [];
                    $quoted = $quotes[$item->product_id] ?? null;

                    if ($quoted && isset($quoted['unit_price']) && $quoted['unit_price'] !== null) {
                        $unitPrice = $quoted['unit_price'];
                    }
                }

                return [
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $item->discount,
                    'total' => (float) $item->quantity * (float) $unitPrice,
                    'sort_order' => $item->sort_order,
                ];
            });

            $subtotal = $itemsData->sum('total');

            $clone = CommercialDocument::query()->create(array_merge([
                'type' => $targetType,
                'status' => CommercialDocumentStatus::Draft->value,
                'number' => $this->documentSequenceService->allocate($targetType->value, $branchId),
                'parent_id' => $source->id,
                'branch_id' => $source->branch_id,
                'warehouse_id' => $source->warehouse_id,
                'price_table_id' => $source->price_table_id,
                'sales_channel_id' => $source->sales_channel_id,
                'asset_id' => $source->asset_id,
                'issue_date' => $source->issue_date,
                'valid_until' => $source->valid_until,
                'start_date' => $source->start_date,
                'end_date' => $source->end_date,
                'subtotal' => $subtotal,
                'discount' => $source->discount,
                'freight_amount' => $source->freight_amount,
                'mod_frete' => $source->mod_frete,
                'total' => $subtotal - (float) ($source->discount ?? 0) + (float) ($source->freight_amount ?? 0),
                'notes' => $source->notes,
                /** O histórico de reajustes pertence ao contrato de origem, não ao documento novo. */
                'metadata' => $source->metadata !== null ? array_diff_key($source->metadata, ['adjustments' => true]) : null,
            ], $targetType === CommercialDocumentType::Rental ? $source->only(self::CONTRACT_TERM_COLUMNS) : [], collect($overrides)->except(['supplier_id'])->all()));

            foreach ($itemsData as $itemData) {
                $clone->items()->create($itemData);
            }

            if ($source->type === CommercialDocumentType::PurchaseQuote && $supplierId) {
                $clone->parties()->create(['partner_id' => $supplierId, 'role' => 'supplier']);
            } else {
                foreach ($source->parties as $party) {
                    $clone->parties()->create([
                        'partner_id' => $party->partner_id,
                        'role' => $party->role,
                    ]);
                }
            }

            $source->update(['status' => CommercialDocumentStatus::Completed->value]);

            return $clone->fresh(['items', 'parties', 'parent']);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<int, CommercialDocument>
     */
    public function convertQuotation(CommercialDocument $source, array $overrides = []): array
    {
        if ($source->type !== CommercialDocumentType::Quotation) {
            throw new InvalidArgumentException('Documento informado não é um orçamento.');
        }

        return DB::transaction(function () use ($source, $overrides) {
            /*
             * QA2-COM-036: idempotência. O orçamento é travado (lockForUpdate) e relido dentro da transação, e só então
             * a situação é conferida: das conversões simultâneas, a primeira converte e as demais recebem
             * "Este orçamento já foi convertido.".
             */
            $source = $this->lockSourceForConversion($source);
            $preview = QuotationItemClassifier::preview($source);

            if (! $preview['can_convert']) {
                throw new InvalidArgumentException($preview['block_reason'] ?? 'Este orçamento não pode ser convertido.');
            }

            $context = QuotationConversionContext::fromDocument($source, $overrides);
            $missing = QuotationConversionContext::missingFields($source, $context);

            if ($missing !== []) {
                throw ValidationException::withMessages(
                    collect($missing)
                        ->map(fn (string $label) => "Informe {$label} para converter o orçamento.")
                        ->all(),
                );
            }

            $source->load(['items.product', 'parties']);
            InactivePartnerGuard::assertActive($this->customerId($source), 'convert');

            $saleItems = [];
            $rentalItems = [];

            foreach ($source->items as $item) {
                $intent = QuotationItemClassifier::resolve($item);

                if ($intent === CommercialItemIntent::Rental) {
                    $rentalItems[] = $item;

                    continue;
                }

                $saleItems[] = $item;
            }

            $created = [];
            $shares = $this->splitAmounts($source, $saleItems, $rentalItems);

            if ($saleItems !== []) {
                $created[] = $this->cloneQuotationSlice($source, CommercialDocumentType::Sale, $saleItems, $context, $shares['sale']);
            }

            if ($rentalItems !== []) {
                $created[] = $this->createRentalFromQuotationOrExplain($source, $rentalItems, $context, $shares['rental']);
            }

            $source->update(['status' => CommercialDocumentStatus::Completed->value]);

            return $created;
        });
    }

    /**
     * QA2-COM-022: a locação gerada pela conversão passa pelas mesmas regras da tela (RentalService →
     * RentalAvailabilityGuard). O erro por item vira uma mensagem única no modal de conversão, com o produto.
     *
     * @param  list<CommercialDocumentItem>  $items
     * @param  array<string, mixed>  $context
     */
    private function createRentalFromQuotationOrExplain(CommercialDocument $source, array $items, array $context, array $share): CommercialDocument
    {
        try {
            return $this->createRentalFromQuotation($source, $items, $context, $share);
        } catch (ValidationException $exception) {
            $lines = collect($exception->errors())
                ->map(function (array $messages, string $field) use ($items) {
                    $message = (string) ($messages[0] ?? '');

                    if (preg_match('/^items\.(\d+)\./', $field, $match) !== 1) {
                        return $message;
                    }

                    $item = array_values($items)[(int) $match[1]] ?? null;
                    $label = $item?->product?->name ?? $item?->description;

                    return filled($label) ? "{$label}: {$message}" : $message;
                })
                ->values()
                ->all();

            throw ValidationException::withMessages(['convert' => implode(' ', $lines)]);
        }
    }

    /**
     * @param  list<CommercialDocumentItem>  $items
     * @param  array<string, mixed>  $context
     * @param  array{discount: float, freight: float}  $share
     */
    private function createRentalFromQuotation(
        CommercialDocument $source,
        array $items,
        array $context,
        array $share,
    ): CommercialDocument {
        $customerId = $this->customerId($source);
        $salespersonId = $source->parties->firstWhere('role', 'salesperson')?->partner_id;

        $contractTerms = array_merge(
            array_filter($source->only(self::CONTRACT_TERM_COLUMNS), fn ($value) => $value !== null),
            array_filter(array_intersect_key($context, array_flip(self::CONTRACT_TERM_COLUMNS)), fn ($value) => $value !== null && $value !== ''),
        );

        $rental = $this->rentalService->create([
            ...$contractTerms,
            'partner_id' => $customerId,
            'salesperson_id' => $salespersonId,
            'branch_id' => $source->branch_id,
            // QA2-COM-050: o depósito do contexto de conversão (escolhido, gravado ou padrão da filial).
            'warehouse_id' => ($context['warehouse_id'] ?? null) ?: $source->warehouse_id,
            'parent_id' => $source->id,
            'issue_date' => $source->issue_date?->toDateString() ?? now()->toDateString(),
            'start_date' => $context['start_date'],
            'end_date' => $context['end_date'] ?? null,
            'notes' => $source->notes,
            'discount' => $share['discount'],
            'freight_amount' => $share['freight'],
            'sales_channel_id' => $source->sales_channel_id,
            'payment_method_id' => $context['payment_method_id'] ?? null,
            'billing_next_due_date' => $context['billing_next_due_date'],
            'invoice_generate_days_before' => $context['invoice_generate_days_before'] ?? 5,
            'billing_frequency' => $context['billing_frequency'] ?? '1 month',
            'billing_repeat_mode' => $context['billing_repeat_mode'] ?? 'forever',
            'billing_repeat_until' => $context['billing_repeat_until'] ?? null,
            'billing_repeat_count' => $context['billing_repeat_count'] ?? null,
            'billing_email_mode' => $context['billing_email_mode'] ?? 'none',
            'generate_first_invoice' => (bool) ($context['generate_first_invoice'] ?? true),
            'cost_center_id' => $context['cost_center_id'] ?? null,
            'chart_of_account_id' => $context['chart_of_account_id'] ?? null,
            'initial_status' => CommercialDocumentStatus::Draft->value,
            'items' => $this->mapSliceItems($items),
        ]);

        $rental->update([
            'parent_id' => $source->id,
            'metadata' => array_filter(array_merge($rental->metadata ?? [], [
                'converted_from_quotation' => $source->number,
            ])),
        ]);

        return $rental->fresh(['items', 'parties', 'parent']);
    }

    /**
     * @param  list<CommercialDocumentItem>  $items
     */
    private function sliceRatio(CommercialDocument $source, array $items): float
    {
        $slice = QuotationItemClassifier::itemsTotal($items);
        $sourceSubtotal = QuotationItemClassifier::itemsTotal($source->items->all());

        return $sourceSubtotal > 0 ? $slice / $sourceSubtotal : 1;
    }

    /**
     * @param  list<CommercialDocumentItem>  $items
     * @return list<array<string, mixed>>
     */
    private function mapSliceItems(array $items): array
    {
        return collect($items)->values()->map(function (CommercialDocumentItem $item, int $index) {
            $intent = QuotationItemClassifier::resolve($item);

            return [
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'description' => $item->description,
                'commercial_intent' => $intent,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount' => $item->discount,
                'total' => (float) $item->quantity * (float) $item->unit_price,
                'sort_order' => $index,
            ];
        })->all();
    }

    private function cloneQuotationSlice(
        CommercialDocument $source,
        CommercialDocumentType $targetType,
        array $items,
        array $context,
        array $share,
    ): CommercialDocument {
        $itemsData = $this->mapSliceItems($items);
        $subtotal = (float) collect($itemsData)->sum('total');
        $discount = $share['discount'];
        $freight = $share['freight'];

        $clone = CommercialDocument::query()->create([
            'type' => $targetType,
            'status' => CommercialDocumentStatus::Draft->value,
            'number' => $this->documentSequenceService->allocate($targetType->value, $source->branch_id),
            'parent_id' => $source->id,
            'branch_id' => $source->branch_id,
            'warehouse_id' => $context['warehouse_id'] ?? $source->warehouse_id,
            'price_table_id' => $source->price_table_id,
            'sales_channel_id' => $source->sales_channel_id,
            'issue_date' => $source->issue_date,
            'valid_until' => $source->valid_until,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'freight_amount' => $freight,
            'mod_frete' => $source->mod_frete,
            'total' => max(0, $subtotal - $discount + $freight),
            'notes' => $source->notes,
            'metadata' => array_filter([
                'converted_from_quotation' => $source->number,
                'payment_method' => QuotationConversionContext::paymentMethodName($context),
                'payment_method_id' => $context['payment_method_id'] ?? null,
                'payment_terms' => $context['payment_terms'] ?? null,
                'installments_count' => $context['installments_count'] ?? null,
            ]),
        ]);

        foreach ($itemsData as $itemData) {
            $clone->items()->create($itemData);
        }

        foreach ($source->parties as $party) {
            $clone->parties()->create([
                'partner_id' => $party->partner_id,
                'role' => $party->role,
            ]);
        }

        // QA2-COM-047: a venda gerada pela conversão reserva o estoque como a venda criada pela tela (RN-PRD-06).
        if ($targetType === CommercialDocumentType::Sale && filled($clone->warehouse_id)) {
            app(SaleStockReservationService::class)->ensureReserved($clone->fresh('items.product'));
        }

        return $clone->fresh(['items', 'parties', 'parent']);
    }

    /**
     * QA2-COM-035: desconto e frete do orçamento misto são rateados pelo valor dos itens, sem perder centavo:
     * a venda leva a parte proporcional arredondada e a locação leva o resto, então a soma dos documentos gerados
     * é igual ao total do orçamento.
     *
     * @param  list<CommercialDocumentItem>  $saleItems
     * @param  list<CommercialDocumentItem>  $rentalItems
     * @return array{sale: array{discount: float, freight: float}, rental: array{discount: float, freight: float}}
     */
    private function splitAmounts(CommercialDocument $source, array $saleItems, array $rentalItems): array
    {
        $discount = round((float) ($source->discount ?? 0), 2);
        $freight = round((float) ($source->freight_amount ?? 0), 2);

        if ($rentalItems === []) {
            $sale = ['discount' => $discount, 'freight' => $freight];

            return ['sale' => $sale, 'rental' => ['discount' => 0.0, 'freight' => 0.0]];
        }

        if ($saleItems === []) {
            return ['sale' => ['discount' => 0.0, 'freight' => 0.0], 'rental' => ['discount' => $discount, 'freight' => $freight]];
        }

        $ratio = $this->sliceRatio($source, $saleItems);
        $saleDiscount = round($discount * $ratio, 2);
        $saleFreight = round($freight * $ratio, 2);

        return [
            'sale' => ['discount' => $saleDiscount, 'freight' => $saleFreight],
            'rental' => ['discount' => round($discount - $saleDiscount, 2), 'freight' => round($freight - $saleFreight, 2)],
        ];
    }

    /**
     * Relê a origem com trava de linha. Precisa estar dentro de DB::transaction.
     */
    private function lockSourceForConversion(CommercialDocument $source): CommercialDocument
    {
        $locked = CommercialDocument::query()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();

        // QA2-COM-070: a locação gerada relê o saldo livre; os produtos são travados antes de qualquer leitura comum,
        // para a leitura consistente da transação já enxergar as locações que acabaram de ser gravadas.
        app(RentalAvailabilityGuard::class)->lockProducts(
            CommercialDocumentItem::query()
                ->where('commercial_document_id', $locked->getKey())
                ->whereNotNull('product_id')
                ->lockForUpdate()
                ->pluck('product_id'),
        );

        return $locked;
    }

    private function assertNotConverted(CommercialDocument $source): void
    {
        $status = $source->status instanceof CommercialDocumentStatus ? $source->status->value : (string) $source->status;

        if ($status === CommercialDocumentStatus::Completed->value) {
            throw new InvalidArgumentException('Este documento já foi convertido.');
        }

        if ($status === CommercialDocumentStatus::Cancelled->value) {
            throw new InvalidArgumentException('Documento cancelado não pode ser convertido.');
        }
    }

    /**
     * RN-COM-07 (QA2-COM-040, decisão de 2026-12-13): proposta vencida não é aceita nem convertida sem renovar a validade.
     */
    private function assertProposalInForce(CommercialDocument $source): void
    {
        if ($source->type !== CommercialDocumentType::Proposal || $source->valid_until === null) {
            return;
        }

        if ($source->valid_until->toDateString() < now()->toDateString()) {
            throw ValidationException::withMessages([
                'convert' => sprintf(
                    'A proposta %s venceu em %s. Renove a validade antes de converter.',
                    $source->number,
                    $source->valid_until->format('d/m/Y'),
                ),
            ]);
        }
    }

    private function customerId(CommercialDocument $source): ?string
    {
        $source->loadMissing('parties');

        return $source->parties->firstWhere('role', 'customer')?->partner_id
            ?? $source->parties->firstWhere('role', 'client')?->partner_id;
    }

    private function assertAllowed(CommercialDocumentType $from, CommercialDocumentType $to): void
    {
        $allowed = [
            CommercialDocumentType::Negotiation->value => [
                CommercialDocumentType::Proposal->value,
                CommercialDocumentType::Quotation->value,
            ],
            CommercialDocumentType::Proposal->value => [
                CommercialDocumentType::Quotation->value,
                CommercialDocumentType::Rental->value,
            ],
            CommercialDocumentType::Quotation->value => [
                CommercialDocumentType::Sale->value,
                CommercialDocumentType::Rental->value,
            ],
            CommercialDocumentType::PurchaseQuote->value => [
                CommercialDocumentType::PurchaseOrder->value,
            ],
        ];

        if (! in_array($to->value, $allowed[$from->value] ?? [], true)) {
            throw new InvalidArgumentException("Conversão não permitida: {$from->label()} → {$to->label()}");
        }
    }
}
