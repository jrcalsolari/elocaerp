<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Enums\StockMovementTrack;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\PdvCashSession;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Cnab\BankSlipReversalService;
use App\Services\Commercial\CommercialDocumentStatusService;
use App\Services\Financial\FinancialDocumentPostingService;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\SettlementService;
use App\Services\Organization\DocumentSequenceService;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaleReturnService
{
    /**
     * QA2-COM-061: só se devolve venda cuja mercadoria saiu (aprovada com saída de estoque ou finalizada).
     *
     * @var list<string>
     */
    public const RETURNABLE_SALE_STATUSES = [
        CommercialDocumentStatus::Approved->value,
        CommercialDocumentStatus::Active->value,
        CommercialDocumentStatus::Completed->value,
    ];

    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly FinancialDocumentPostingService $postingService,
        private readonly SettlementService $settlementService,
        private readonly StockLedger $stockLedger,
        private readonly SaleService $saleService,
        private readonly SaleFleetAssetService $saleFleetAssetService,
    ) {}

    public function findSale(string $query): ?CommercialDocument
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where(function ($builder) use ($query) {
                $builder->where('number', 'like', "%{$query}%");

                if (preg_match('/^[0-9a-f-]{36}$/i', $query)) {
                    $builder->orWhere('id', $query);
                }
            })
            ->tap(fn (Builder $builder) => $this->constrainReturnableSales($builder))
            ->with(['items.product:id,name,sku,sale_price,control_mode,tracks_stock,is_service,sale_enabled', 'parties.partner:id,name'])
            ->first();
    }

    public function findSaleById(string $id): ?CommercialDocument
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->tap(fn (Builder $builder) => $this->constrainReturnableSales($builder))
            ->with(['items.product:id,name,sku,sale_price,control_mode,tracks_stock,is_service,sale_enabled', 'parties.partner:id,name'])
            ->find($id);
    }

    /**
     * QA2-COM-061: a busca de venda da devolução só oferece venda aprovada/finalizada com saída de estoque (ou com
     * produto sem controle de estoque). Rascunho e pendente nunca baixaram estoque e não podem ser devolvidos.
     *
     * @param  Builder<CommercialDocument>  $query
     */
    public function constrainReturnableSales(Builder $query): void
    {
        $query
            ->whereIn('status', self::RETURNABLE_SALE_STATUSES)
            ->where(function (Builder $shipped) {
                $shipped->whereExists(function ($movements) {
                    $movements->selectRaw('1')
                        ->from('stock_movements')
                        ->whereColumn('stock_movements.reference_id', 'commercial_documents.id')
                        ->where('stock_movements.reference_type', (new CommercialDocument)->getMorphClass())
                        ->where('stock_movements.quantity', '<', 0);
                })->orWhereHas('items', function (Builder $items) {
                    $items->whereNull('asset_id')
                        ->whereHas('product', fn (Builder $product) => $product
                            ->where('is_service', false)
                            ->where('tracks_stock', false));
                });
            });
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSaleForLookup(CommercialDocument $sale): array
    {
        $customer = $sale->parties->first(
            fn ($party) => in_array($party->role, ['customer', 'client'], true),
        )?->partner;

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => (float) $sale->total,
            'issue_date' => $sale->issue_date?->toDateString(),
            'status' => $sale->status instanceof \BackedEnum ? $sale->status->value : (string) $sale->status,
            'warehouse_id' => $sale->warehouse_id,
            'branch_id' => $sale->branch_id,
            'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
            'items' => $this->returnableItems($sale)->all(),
            // QA2-FIN-008: a devolução abate primeiro o saldo em aberto dos títulos a receber da venda.
            'open_receivable' => $this->openReceivableBalance($sale),
            // QA2-COM-062: a venda faturada com NF-e precisa da NF-e de devolução.
            'authorized_nfe' => $this->authorizedSaleNfe($sale),
        ];
    }

    /**
     * Quanto de cada item da venda saiu de fato (QA2-COM-061): para produto com estoque de venda, a saída líquida
     * da trilha de venda referenciada à venda (distribuída pelas linhas do mesmo produto); para bem da frota, a
     * saída do bem pela venda; para item sem controle de estoque, a quantidade vendida quando a venda está aprovada
     * ou finalizada. Rascunho e pendente nunca saem.
     *
     * @return array<string, float>
     */
    public function shippedQuantitiesBySaleItem(CommercialDocument $sale): array
    {
        $sale->loadMissing(['items.product']);
        $status = $sale->status instanceof CommercialDocumentStatus ? $sale->status->value : (string) $sale->status;
        $statusAllows = in_array($status, self::RETURNABLE_SALE_STATUSES, true);

        $netByProduct = StockMovement::query()
            ->where('reference_type', $sale->getMorphClass())
            ->where('reference_id', $sale->id)
            ->where('track', StockMovementTrack::Sale)
            ->selectRaw('product_id, SUM(quantity) as net')
            ->groupBy('product_id')
            ->pluck('net', 'product_id');

        $pool = [];
        $shipped = [];

        foreach ($sale->items as $item) {
            $quantity = (float) $item->quantity;

            if (! $statusAllows) {
                $shipped[$item->id] = 0.0;

                continue;
            }

            if (filled($item->asset_id)) {
                $assetNet = (float) StockMovement::query()
                    ->where('asset_id', $item->asset_id)
                    ->where('track', StockMovementTrack::Rental)
                    ->where('reference_type', $sale->getMorphClass())
                    ->where('reference_id', $sale->id)
                    ->sum('quantity');

                $shipped[$item->id] = $assetNet < -0.00001 ? $quantity : 0.0;

                continue;
            }

            $product = $item->product;

            if ($product !== null && ProductStockRules::hasSaleQuantityStock($product)) {
                $pool[$product->id] ??= max(0.0, -(float) ($netByProduct[$product->id] ?? 0));
                $take = min($quantity, $pool[$product->id]);
                $pool[$product->id] -= $take;
                $shipped[$item->id] = $take;

                continue;
            }

            $shipped[$item->id] = $quantity;
        }

        return $shipped;
    }

    /**
     * Saldo em aberto dos títulos a receber da venda (QA2-FIN-008).
     */
    public function openReceivableBalance(CommercialDocument $sale): float
    {
        return round((float) $this->openSaleReceivables($sale)->sum(fn (FinancialTitle $title) => $title->remainingAmount()), 2);
    }

    /**
     * @return array{id: string, number: ?string, series: ?string, access_key: ?string}|null
     */
    public function authorizedSaleNfe(CommercialDocument $sale): ?array
    {
        $nfe = FiscalDocument::query()
            ->where('commercial_document_id', $sale->id)
            ->where('type', FiscalDocumentType::Nfe)
            ->where('status', 'authorized')
            ->latest()
            ->first(['id', 'number', 'series', 'access_key']);

        return $nfe === null ? null : [
            'id' => (string) $nfe->id,
            'number' => $nfe->number !== null ? (string) $nfe->number : null,
            'series' => $nfe->series !== null ? (string) $nfe->series : null,
            'access_key' => $nfe->access_key,
        ];
    }

    /**
     * Títulos a receber da venda com saldo em aberto, das parcelas mais distantes para as mais próximas.
     *
     * @return Collection<int, FinancialTitle>
     */
    protected function openSaleReceivables(CommercialDocument $sale): Collection
    {
        return FinancialTitle::query()
            ->where('commercial_document_id', $sale->id)
            ->where('type', FinancialTitleType::Receivable)
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('due_date')
            ->orderByDesc('installment')
            ->get()
            ->filter(fn (FinancialTitle $title) => $title->remainingAmount() > 0.00001)
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function returnableItems(CommercialDocument $sale): Collection
    {
        $sale->loadMissing(['items.product']);
        $returnedByItem = $this->returnedQuantitiesBySaleItem($sale);
        $shippedByItem = $this->shippedQuantitiesBySaleItem($sale);

        return $sale->items->map(function (CommercialDocumentItem $item) use ($returnedByItem, $shippedByItem) {
            $soldQuantity = (float) $item->quantity;
            $shippedQuantity = (float) ($shippedByItem[$item->id] ?? 0);
            $returnedQuantity = (float) ($returnedByItem[$item->id] ?? 0);

            return [
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name ?? $item->description,
                'sku' => $item->product?->sku,
                'sold_quantity' => $soldQuantity,
                'shipped_quantity' => $shippedQuantity,
                'returned_quantity' => $returnedQuantity,
                'available_quantity' => max(0, $shippedQuantity - $returnedQuantity),
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount,
                'line_total' => (float) $item->total,
            ];
        })->values();
    }

    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $sourceSale = CommercialDocument::query()
                ->where('type', CommercialDocumentType::Sale)
                ->with(['items.product', 'parties'])
                ->findOrFail($data['source_sale_id']);

            if ($sourceSale->status === CommercialDocumentStatus::Cancelled) {
                throw new InvalidArgumentException('Não é possível devolver uma venda cancelada.');
            }

            $this->assertSaleShipped($sourceSale);
            $pdvSession = $this->resolveOpenPdvSession($data['pdv_session_id'] ?? null);

            $isExchange = (bool) ($data['is_exchange'] ?? false);
            $warehouseId = $data['warehouse_id'] ?? $sourceSale->warehouse_id;
            $returnItems = $data['items'] ?? [];
            $exchangeItems = $isExchange ? ($data['exchange_items'] ?? []) : [];

            if ($isExchange && $exchangeItems === []) {
                throw new InvalidArgumentException('Informe os produtos da troca.');
            }

            $returnable = $this->returnableItems($sourceSale)->keyBy('sale_item_id');
            $itemSources = [];
            $returnDocumentItems = [];
            $returnSubtotal = 0.0;

            foreach ($returnItems as $item) {
                $saleItemId = $item['sale_item_id'];
                $returnableItem = $returnable->get($saleItemId);

                if ($returnableItem === null) {
                    throw new InvalidArgumentException('Item da venda inválido para devolução.');
                }

                $quantity = (float) $item['quantity'];
                $available = (float) $returnableItem['available_quantity'];

                if ($quantity <= 0) {
                    throw new InvalidArgumentException('Quantidade devolvida deve ser maior que zero.');
                }

                if ($quantity > $available + 0.0001) {
                    throw new InvalidArgumentException('Quantidade devolvida excede o saldo disponível.');
                }

                $saleItem = $sourceSale->items->firstWhere('id', $saleItemId);
                $lineDiscount = (float) ($item['discount'] ?? 0);
                $unitPrice = (float) $saleItem->unit_price;
                $lineTotal = round(($quantity * $unitPrice) - $lineDiscount, 2);

                $returnDocumentItems[] = [
                    'product_id' => $saleItem->product_id,
                    'asset_id' => $saleItem->asset_id,
                    'description' => $saleItem->description,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $lineDiscount,
                    'total' => $lineTotal,
                ];

                $itemSources[$saleItemId] = $quantity;
                $returnSubtotal += $lineTotal;
            }

            $exchangeSubtotal = 0.0;
            $normalizedExchangeItems = [];

            foreach ($exchangeItems as $item) {
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discount = (float) ($item['discount'] ?? 0);
                $lineTotal = round(($quantity * $unitPrice) - $discount, 2);

                $normalizedExchangeItems[] = [
                    'product_id' => $item['product_id'],
                    'description' => $item['description'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $discount,
                    'total' => $lineTotal,
                ];

                $exchangeSubtotal += $lineTotal;
            }

            /*
             * QA2-FIN-008: o crédito do cliente (devolvido − troca) primeiro abate o saldo em aberto dos títulos a
             * receber da venda; só o que excede o saldo em aberto (o que ele já pagou) vira valor a devolver.
             */
            $customerCredit = round(max(0.0, $returnSubtotal - $exchangeSubtotal), 2);
            $openReceivable = $this->openReceivableBalance($sourceSale);
            $abatementTotal = round(min($customerCredit, $openReceivable), 2);
            $refundable = round($customerCredit - $abatementTotal, 2);
            $refundAmount = round((float) ($data['refund_amount'] ?? $refundable), 2);

            if ($refundAmount > $refundable + 0.009) {
                throw new InvalidArgumentException($abatementTotal > 0
                    ? sprintf(
                        'O valor a devolver não pode passar de %s: %s da devolução abatem o saldo em aberto dos títulos a receber da venda.',
                        $this->money($refundable),
                        $this->money($abatementTotal),
                    )
                    : sprintf('O valor a devolver não pode passar de %s.', $this->money($refundable)));
            }

            if ($refundAmount > 0 && ! filled($data['payment_method'] ?? null) && empty($data['installments'])) {
                throw new InvalidArgumentException('Informe a forma de pagamento do estorno.');
            }

            $customerParty = $sourceSale->parties->first(
                fn ($party) => in_array($party->role, ['customer', 'client'], true),
            );
            $salespersonParty = $sourceSale->parties->first(fn ($party) => $party->role === 'salesperson');

            $returnDocument = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::SaleReturn,
                'status' => CommercialDocumentStatus::Approved->value,
                'parent_id' => $sourceSale->id,
                'branch_id' => $sourceSale->branch_id,
                'warehouse_id' => $warehouseId,
                'sales_channel_id' => $sourceSale->sales_channel_id,
                // QA2-FIN-012: devolução feita no PDV fica no caixa aberto; o reembolso em dinheiro sai do esperado.
                'pdv_session_id' => $pdvSession?->id,
                'number' => $this->documentSequenceService->allocate(
                    CommercialDocumentType::SaleReturn->value,
                    $sourceSale->branch_id,
                ),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'subtotal' => $returnSubtotal,
                'total' => $returnSubtotal,
                'notes' => $data['notes'] ?? null,
                'metadata' => [
                    'is_exchange' => $isExchange,
                    'source_sale_id' => $sourceSale->id,
                    'exchange_total' => $exchangeSubtotal,
                    'refund_amount' => $refundAmount,
                    'customer_credit' => $customerCredit,
                    'receivable_abatement_total' => $abatementTotal,
                    'returned_at' => now()->toIso8601String(),
                    'item_sources' => $itemSources,
                    'payment_terms' => $data['payment_terms'] ?? 'cash',
                    'payment_method' => $data['payment_method'] ?? null,
                    'installments' => $data['installments'] ?? null,
                ],
            ]);

            foreach ($returnDocumentItems as $item) {
                $returnDocument->items()->create($item);
            }

            if ($customerParty) {
                $returnDocument->attachParty($customerParty->partner_id, 'customer');
            }

            if ($salespersonParty) {
                $returnDocument->attachParty($salespersonParty->partner_id, 'salesperson');
            }

            $this->applyStockEntries($returnDocument, $returnDocumentItems, $warehouseId);

            if ($abatementTotal > 0) {
                $this->abateSaleReceivables($returnDocument, $sourceSale, $abatementTotal);
            }

            $exchangeSale = null;

            if ($isExchange) {
                $exchangeSale = $this->saleService->create([
                    'branch_id' => $sourceSale->branch_id,
                    'warehouse_id' => $warehouseId,
                    'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                    'parent_id' => $returnDocument->id,
                    'partner_id' => $customerParty?->partner_id,
                    'salesperson_id' => $salespersonParty?->partner_id,
                    'sales_channel_id' => $sourceSale->sales_channel_id,
                    'payment_method' => $data['payment_method'] ?? null,
                    'payment_terms' => $data['payment_terms'] ?? 'cash',
                    'status' => CommercialDocumentStatus::Approved->value,
                    'items' => $normalizedExchangeItems,
                    'notes' => 'Venda gerada pela troca '.$returnDocument->number,
                ]);

                $returnDocument->update([
                    'metadata' => array_merge($returnDocument->metadata ?? [], [
                        'exchange_sale_id' => $exchangeSale->id,
                    ]),
                ]);
            }

            if ($refundAmount > 0) {
                $paymentTerms = $data['payment_terms'] ?? 'cash';

                $this->postingService->postSaleReturnRefund($returnDocument, $refundAmount, [
                    'payment_terms' => $paymentTerms,
                    'payment_method' => $data['payment_method'] ?? null,
                    'installments' => $paymentTerms === 'installments'
                        ? ($data['installments'] ?? null)
                        : null,
                ]);
            }

            return $returnDocument->fresh(['items.product', 'parties.partner', 'parent']);
        });
    }

    /**
     * QA2-COM-063: devolução em rascunho (sem efeito) pode ser excluída; a com efeito é cancelada com motivo
     * ({@see reverseForCancellation()}), e o guarda de exclusão recusa o "Excluir" antes de chegar aqui.
     */
    public function revertBeforeDelete(CommercialDocument $returnDocument): void
    {
        abort_unless($returnDocument->type === CommercialDocumentType::SaleReturn, 404);
    }

    public function hasEffect(CommercialDocument $returnDocument): bool
    {
        $status = $returnDocument->status instanceof CommercialDocumentStatus
            ? $returnDocument->status->value
            : (string) $returnDocument->status;

        return $status !== CommercialDocumentStatus::Draft->value;
    }

    /**
     * Motivos que impedem cancelar a devolução (QA2-COM-063): o estoque devolvido já foi consumido ou a venda de
     * troca tem NF-e autorizada.
     *
     * @return list<string>
     */
    public function cancellationViolations(CommercialDocument $returnDocument): array
    {
        $violations = [];

        foreach ($this->netStockEntries($returnDocument) as $entry) {
            $balance = (float) StockBalance::query()
                ->where('product_id', $entry['product']->id)
                ->where('warehouse_id', $entry['warehouse']->id)
                ->value('quantity');

            if ($balance + 0.00001 < $entry['quantity']) {
                $violations[] = sprintf(
                    'estoque devolvido já consumido (%s no depósito %s: saldo %s, a estornar %s)',
                    $entry['product']->sku ?: $entry['product']->name,
                    $entry['warehouse']->name,
                    $this->quantity($balance),
                    $this->quantity($entry['quantity']),
                );
            }
        }

        array_push($violations, ...$this->saleFleetAssetService->returnReversalViolations($returnDocument));

        $exchangeSale = $this->exchangeSale($returnDocument);

        if ($exchangeSale !== null
            && FiscalDocument::query()
                ->where('commercial_document_id', $exchangeSale->id)
                ->whereIn('status', ['authorized', 'pending'])
                ->exists()) {
            $violations[] = "venda de troca {$exchangeSale->number} com NF-e autorizada ou aguardando a SEFAZ";
        }

        return $violations;
    }

    /**
     * Cancelamento da devolução (RN-AUD-02, QA2-COM-063): estorna a entrada de estoque, desfaz o abatimento dos
     * títulos a receber da venda (QA2-FIN-008), estorna as baixas dos títulos de reembolso (os títulos são
     * cancelados pelo {@see EntityCancellationService}) e cancela a venda de troca, tudo com o motivo.
     */
    public function reverseForCancellation(CommercialDocument $returnDocument, ?string $reason): void
    {
        abort_unless($returnDocument->type === CommercialDocumentType::SaleReturn, 404);

        $number = $returnDocument->number ?? $returnDocument->id;
        $reasonText = filled($reason) ? trim((string) $reason) : 'Cancelamento da devolução';

        foreach ($this->netStockEntries($returnDocument) as $entry) {
            $this->stockLedger->recordSaleExit(
                $entry['product'],
                $entry['warehouse'],
                $entry['quantity'],
                $returnDocument,
                "Estorno da devolução {$number} (cancelamento): {$reasonText}",
                auth()->id(),
            );
        }

        // QA2-COM-066: o bem da frota devolvido volta a vendido (a venda dele é refeita).
        $this->saleFleetAssetService->reverseReturnToFleet($returnDocument, $reasonText);

        $this->restoreSaleReceivables($returnDocument);
        $this->reverseRefundSettlements($returnDocument, "Cancelamento da devolução {$number}: {$reasonText}");

        $exchangeSale = $this->exchangeSale($returnDocument);

        if ($exchangeSale !== null) {
            $this->reverseRefundSettlements($exchangeSale, "Cancelamento da troca {$number}: {$reasonText}");
            app(EntityCancellationService::class)->cancel(
                $exchangeSale,
                reason: "Troca {$number} cancelada: {$reasonText}",
            );
        }
    }

    public function exchangeSale(CommercialDocument $returnDocument): ?CommercialDocument
    {
        $exchangeSaleId = $returnDocument->metadata['exchange_sale_id'] ?? null;

        if (! filled($exchangeSaleId)) {
            return null;
        }

        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->find($exchangeSaleId);
    }

    /**
     * QA2-COM-061: recusa a devolução de venda que nunca teve saída (rascunho, pendente ou aprovada sem baixa).
     */
    /**
     * QA2-FIN-012: a devolução aberta pelo PDV vem com o caixa do operador; só um caixa aberto recebe o reembolso.
     * Sem caixa (devolução fora do PDV) não há vínculo e o reembolso não mexe em caixa nenhum.
     */
    public function resolveOpenPdvSession(?string $sessionId): ?PdvCashSession
    {
        if (blank($sessionId)) {
            return null;
        }

        $session = PdvCashSession::query()->find($sessionId);

        if ($session === null || $session->status !== 'open') {
            throw new InvalidArgumentException('O caixa do PDV desta devolução não está mais aberto. Abra o caixa e refaça a devolução pelo PDV.');
        }

        return $session;
    }

    /**
     * @return array{id: string, label: string}|null
     */
    public function presentOpenPdvSession(?string $sessionId): ?array
    {
        $session = filled($sessionId)
            ? PdvCashSession::query()->with('register:id,name')->where('status', 'open')->find($sessionId)
            : null;

        return $session === null ? null : [
            'id' => $session->id,
            'label' => $session->register?->name ?? 'Caixa do PDV',
        ];
    }

    protected function assertSaleShipped(CommercialDocument $sale): void
    {
        $shipped = array_sum($this->shippedQuantitiesBySaleItem($sale));

        if ($shipped > 0.00001) {
            return;
        }

        $status = $sale->status instanceof CommercialDocumentStatus ? $sale->status->value : (string) $sale->status;
        $label = app(CommercialDocumentStatusService::class)->labelFor($sale, $status);

        throw new InvalidArgumentException(sprintf(
            'A venda %s (%s) não teve saída de estoque: só é possível devolver o que saiu (venda aprovada com baixa do estoque ou finalizada).',
            $sale->number ?? $sale->id,
            $label,
        ));
    }

    /**
     * QA2-FIN-008: abate o crédito da devolução nos títulos a receber em aberto da venda, das parcelas mais
     * distantes para as mais próximas. O título zerado sem baixa é cancelado; o com baixa parcial fica quitado.
     */
    protected function abateSaleReceivables(CommercialDocument $returnDocument, CommercialDocument $sale, float $total): void
    {
        $titleStatus = app(FinancialTitleStatusService::class);
        $left = $total;
        $abatements = [];

        foreach ($this->openSaleReceivables($sale) as $title) {
            if ($left <= 0.00001) {
                break;
            }

            $cut = round(min($left, $title->remainingAmount()), 2);

            if ($cut <= 0) {
                continue;
            }

            $previousStatus = (string) $title->status;
            $newAmount = round((float) $title->amount - $cut, 2);
            $fullyAbated = $newAmount - (float) $title->paid_amount <= 0.00001;

            $title->update([
                'amount' => $newAmount,
                'gross_amount' => max(0, round((float) ($title->gross_amount ?? $title->amount) - $cut, 2)),
                'status' => $fullyAbated
                    ? ((float) $title->paid_amount > 0 ? $titleStatus->settledStatusKey() : $titleStatus->cancelledStatusKey())
                    : $previousStatus,
            ]);

            if ($fullyAbated && (float) $title->paid_amount <= 0) {
                app(BankSlipReversalService::class)->handleTitleCancellation($title, 'sale_return_abatement');
            }

            activity()
                ->performedOn($title)
                ->withProperties([
                    'action' => 'sale_return_abatement',
                    'commercial_document_id' => $returnDocument->id,
                    'amount' => $cut,
                ])
                ->log(sprintf('Abatido %s pela devolução %s', $this->money($cut), $returnDocument->number));

            $abatements[] = [
                'title_id' => (string) $title->id,
                'description' => $title->description,
                'due_date' => $title->due_date?->toDateString(),
                'amount' => $cut,
                'previous_status' => $previousStatus,
            ];

            $left = round($left - $cut, 2);
        }

        $returnDocument->update([
            'metadata' => array_merge($returnDocument->metadata ?? [], [
                'receivable_abatements' => $abatements,
            ]),
        ]);
    }

    /**
     * Desfaz o abatimento da devolução nos títulos a receber da venda (cancelamento da devolução).
     */
    protected function restoreSaleReceivables(CommercialDocument $returnDocument): void
    {
        $titleStatus = app(FinancialTitleStatusService::class);

        foreach (($returnDocument->metadata['receivable_abatements'] ?? []) as $abatement) {
            $title = FinancialTitle::query()->find($abatement['title_id'] ?? null);
            $cut = round((float) ($abatement['amount'] ?? 0), 2);

            if ($title === null || $cut <= 0) {
                continue;
            }

            $title->amount = round((float) $title->amount + $cut, 2);
            $title->gross_amount = round((float) ($title->gross_amount ?? 0) + $cut, 2);
            $title->status = $titleStatus->resolveAfterReversal($title);
            $title->save();

            activity()
                ->performedOn($title)
                ->withProperties([
                    'action' => 'sale_return_abatement_reversed',
                    'commercial_document_id' => $returnDocument->id,
                    'amount' => $cut,
                ])
                ->log(sprintf('Abatimento de %s desfeito: devolução %s cancelada', $this->money($cut), $returnDocument->number));
        }
    }

    protected function reverseRefundSettlements(CommercialDocument $document, string $reason): void
    {
        FinancialTitle::query()
            ->where('commercial_document_id', $document->id)
            ->where('status', '!=', 'cancelled')
            ->with(['settlements.reversal'])
            ->each(function (FinancialTitle $title) use ($reason) {
                foreach ($title->settlements as $settlement) {
                    if ($settlement->reversal !== null) {
                        continue;
                    }

                    $this->settlementService->reverse($settlement, $reason, fromDocumentLifecycle: true);
                }
            });
    }

    /**
     * Entradas líquidas de estoque da devolução por produto e depósito (o que o cancelamento precisa estornar).
     *
     * @return list<array{product: Product, warehouse: Warehouse, quantity: float}>
     */
    protected function netStockEntries(CommercialDocument $returnDocument): array
    {
        $rows = StockMovement::query()
            ->where('reference_type', $returnDocument->getMorphClass())
            ->where('reference_id', $returnDocument->id)
            ->where('track', StockMovementTrack::Sale)
            ->selectRaw('product_id, warehouse_id, SUM(quantity) as net')
            ->groupBy('product_id', 'warehouse_id')
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $net = round((float) $row->net, 4);

            if ($net <= 0.00001) {
                continue;
            }

            $product = Product::query()->find($row->product_id);
            $warehouse = Warehouse::query()->find($row->warehouse_id);

            if ($product === null || $warehouse === null) {
                continue;
            }

            $entries[] = ['product' => $product, 'warehouse' => $warehouse, 'quantity' => $net];
        }

        return $entries;
    }

    private function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    private function quantity(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function applyStockEntries(
        CommercialDocument $returnDocument,
        array $items,
        ?string $warehouseId,
    ): void {
        if ($warehouseId === null) {
            return;
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);

        foreach ($items as $item) {
            if (empty($item['product_id'])) {
                continue;
            }

            // QA2-COM-066: bem da frota volta ao pool de locação como o próprio bem, não ao pool de venda.
            if (filled($item['asset_id'] ?? null)) {
                $asset = Asset::query()->find($item['asset_id']);

                if ($asset !== null) {
                    $this->saleFleetAssetService->returnToFleet($returnDocument, $asset);

                    continue;
                }
            }

            $product = Product::query()->find($item['product_id']);

            if ($product === null || ! ProductStockRules::hasSaleQuantityStock($product)) {
                continue;
            }

            $this->stockLedger->recordSaleEntry(
                $product,
                $warehouse,
                (float) $item['quantity'],
                $returnDocument,
                'Entrada por devolução de venda',
                auth()->id(),
            );
        }
    }

    /**
     * @return array<string, float>
     */
    protected function returnedQuantitiesBySaleItem(CommercialDocument $sale): array
    {
        $returns = CommercialDocument::query()
            ->where('type', CommercialDocumentType::SaleReturn)
            ->where('parent_id', $sale->id)
            ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
            ->get(['metadata']);

        $map = [];

        foreach ($returns as $return) {
            foreach (($return->metadata['item_sources'] ?? []) as $sourceItemId => $quantity) {
                $map[$sourceItemId] = ($map[$sourceItemId] ?? 0) + (float) $quantity;
            }
        }

        return $map;
    }
}
