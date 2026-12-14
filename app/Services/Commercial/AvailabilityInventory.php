<?php

namespace App\Services\Commercial;

use App\Enums\AssetStatus;
use App\Enums\AvailabilityType;
use App\Enums\CommercialDocumentType;
use App\Enums\CommitmentType;
use App\Enums\ControlMode;
use App\Enums\StockMovementTrack;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Support\ProductStockRules;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AvailabilityInventory
{
    public const MAX_RANGE_DAYS = 31;

    /**
     * Situações da locação que só existem depois de algo sair do pátio.
     *
     * @var list<string>
     */
    private const DISPATCHED_STATUSES = ['partially_shipped', 'active', 'partially_returned', 'renewing'];

    /**
     * Documento de origem encerrado: o compromisso não ocupa mais nada (RN-OPE-03 — reserva→envio→retorno é o mesmo
     * compromisso; contrato concluído, cancelado ou estornado o libera).
     *
     * @var list<string>
     */
    private const RELEASED_ORIGIN_STATUSES = ['completed', 'cancelled', 'reversed'];

    /**
     * Vistoria ainda não concluída (aprovada/reprovada).
     *
     * @var list<string>
     */
    private const OPEN_INSPECTION_STATUSES = ['pending', 'in_progress'];

    /**
     * Data do primeiro envio físico por documento de origem (QA2-COM-026).
     *
     * @var array<string, string|null>
     */
    private array $dispatchStartDates = [];

    /**
     * @var array<string, bool>
     */
    private array $dispatchedDocuments = [];

    /**
     * @var array<string, string|null>
     */
    private array $branchDefaultWarehouses = [];

    /**
     * @return array{tracks_stock: bool, kind: string, stock: float|null}
     */
    public function stockSnapshot(Product $product, ?string $warehouseId = null): array
    {
        if (! ProductStockRules::tracksPhysicalStock($product) && ! $this->isRentalQuantityProduct($product)) {
            return [
                'tracks_stock' => false,
                'kind' => 'untracked',
                'stock' => null,
            ];
        }

        if (ProductStockRules::isHybrid($product)) {
            $saleStock = 0.0;
            $rentalStock = 0.0;

            if (ProductStockRules::hasSaleQuantityStock($product)) {
                $balanceQuery = StockBalance::query()->where('product_id', $product->id);
                if ($warehouseId) {
                    $balanceQuery->where('warehouse_id', $warehouseId);
                }
                $saleStock = (float) $balanceQuery->sum('quantity');
            }

            $awaitingInspection = 0.0;

            if (ProductStockRules::hasRentalFleet($product)) {
                [$rentalStock, $awaitingInspection] = $this->fleetStock($product, $warehouseId);
            }

            return [
                'tracks_stock' => true,
                'kind' => 'hybrid',
                'stock' => $rentalStock,
                'sale_stock' => $saleStock,
                'rental_stock' => $rentalStock,
                'awaiting_inspection' => $awaitingInspection,
            ];
        }

        if (ProductStockRules::hasRentalFleet($product)) {
            [$stock, $awaitingInspection] = $this->fleetStock($product, $warehouseId);

            return [
                'tracks_stock' => true,
                'kind' => 'serialized',
                'stock' => $stock,
                'awaiting_inspection' => $awaitingInspection,
            ];
        }

        return $this->quantityRentalSnapshot($product, $warehouseId);
    }

    /**
     * Frota de locação do produto: bens que não estão vendidos nem em manutenção e que não aguardam a vistoria
     * de um retorno (RN-DSP-08, QA2-COM-024). Bem com vistoria pendente/em andamento aberta para um retorno só
     * volta a contar quando a vistoria é aprovada (a reprovada o põe em manutenção, RN-OPE-04).
     *
     * @return array{0: float, 1: float} [estoque da frota, aguardando vistoria]
     */
    private function fleetStock(Product $product, ?string $warehouseId): array
    {
        $query = Asset::query()
            ->rentableForRental()
            ->where('product_id', $product->id)
            ->whereNotIn('status', [AssetStatus::Sold->value, AssetStatus::Maintenance->value])
            ->when($warehouseId, fn ($inner) => $inner->where('warehouse_id', $warehouseId));

        $awaiting = (float) (clone $query)
            ->whereIn('id', $this->assetsAwaitingReturnInspection())
            ->count();

        return [(float) $query->count() - $awaiting, $awaiting];
    }

    /**
     * @return Builder<Inspection>
     */
    private function assetsAwaitingReturnInspection()
    {
        return Inspection::query()
            ->whereIn('status', self::OPEN_INSPECTION_STATUSES)
            ->whereNotNull('asset_id')
            ->whereHas('returnEntry')
            ->select('asset_id');
    }

    /**
     * Quantitativo devolvido com avaria cujo retorno ainda tem vistoria aberta sem bem (a do item quantitativo):
     * o retorno já devolveu a quantidade à prateleira, mas ela só fica disponível depois da vistoria (RN-DSP-08).
     */
    private function quantityAwaitingInspection(Product $product, ?string $warehouseId): float
    {
        return (float) CommercialDocumentItem::query()
            ->where('product_id', $product->id)
            ->whereNull('asset_id')
            ->where('condition', 'damaged')
            ->whereIn('commercial_document_id', ReturnEntry::query()
                ->when($warehouseId, fn ($query) => $query->where('warehouse_id', $warehouseId))
                ->whereHas('inspections', fn ($query) => $query
                    ->whereIn('status', self::OPEN_INSPECTION_STATUSES)
                    ->whereNull('asset_id'))
                ->select('id'))
            ->sum('quantity');
    }

    /**
     * Pool de locação do quantitativo (RN-PRD-05). O saldo físico é um só (`stock_balances`): o envio de locação
     * baixa o saldo (`track=rental`, saída) e o retorno devolve. Por isso a capacidade de locação é
     * saldo na prateleira − reservado para venda + o que está com clientes (saídas de locação ainda não retornadas).
     * Os compromissos da locação descontam essa capacidade só na vigência; ao fim dela, o retorno é projetado
     * e a quantidade volta, sem ser subtraída duas vezes (saldo baixado + compromisso).
     *
     * @return array{tracks_stock: bool, kind: string, stock: float, on_hand: float, with_client: float, sale_reserved: float, awaiting_inspection: float}
     */
    private function quantityRentalSnapshot(Product $product, ?string $warehouseId): array
    {
        $balances = StockBalance::query()
            ->where('product_id', $product->id)
            ->when($warehouseId, fn ($query) => $query->where('warehouse_id', $warehouseId));

        $onHand = (float) (clone $balances)->sum('quantity');
        $saleReserved = (float) (clone $balances)->sum('reserved_quantity');

        $rentalNet = (float) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('track', StockMovementTrack::Rental->value)
            ->whereNull('asset_id')
            ->when($warehouseId, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->sum('quantity');
        $withClient = max(0.0, -$rentalNet);
        $awaitingInspection = $this->quantityAwaitingInspection($product, $warehouseId);

        return [
            'tracks_stock' => true,
            'kind' => 'quantity',
            'stock' => max(0.0, $onHand - $saleReserved - $awaitingInspection) + $withClient,
            'on_hand' => $onHand,
            'with_client' => $withClient,
            'sale_reserved' => $saleReserved,
            'awaiting_inspection' => $awaitingInspection,
        ];
    }

    private function isRentalQuantityProduct(Product $product): bool
    {
        return ! $product->is_service
            && ($product->rental_enabled ?? true)
            && $product->control_mode === ControlMode::QuantityTracked
            && $product->tracks_stock !== false;
    }

    /**
     * Compromissos ativos dos produtos no período. Com depósito informado, só entram os compromissos daquele
     * depósito, resolvido pela cadeia bem → compromisso → documento de origem → depósito padrão da filial do documento.
     * Compromisso sem depósito resolvível conta só na visão "Todos os depósitos" (QA2-COM-018).
     * O que já voltou do cliente não ocupa mais (QA2-COM-015): documento de origem encerrado libera tudo, e o retorno
     * parcial libera só o bem ou a quantidade retornada.
     *
     * @param  array<int, string>  $productIds
     * @param  string|null  $exceptDocumentId  documento cujos compromissos ficam de fora (edição da própria locação)
     * @return Collection<int, OperationalCommitment>
     */
    public function commitmentsForProducts(
        array $productIds,
        string $startDate,
        string $endDate,
        ?string $warehouseId = null,
        ?string $exceptDocumentId = null,
    ): Collection {
        if ($productIds === []) {
            return collect();
        }

        $today = now()->toDateString();

        $commitments = OperationalCommitment::query()
            ->whereIn('reservation_product_id', $productIds)
            ->where('status', 'active')
            ->where(fn ($query) => $query
                ->where('start_date', '<=', $endDate)
                // QA2-COM-026: envio antes do início ocupa desde a data do envio.
                ->orWhereIn('origin_document_id', Shipment::query()
                    ->physicallyDispatched()
                    ->whereNotNull('origin_document_id')
                    ->where(fn ($dispatch) => $dispatch
                        ->whereDate('occurred_at', '<=', $endDate)
                        ->orWhere(fn ($undated) => $undated->whereNull('occurred_at')->whereDate('created_at', '<=', $endDate)))
                    ->select('origin_document_id')))
            ->where(function ($query) use ($startDate, $today) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $startDate)
                    ->orWhere('end_date', '<', $today);
            })
            ->when($exceptDocumentId, fn ($query) => $query->where(function ($inner) use ($exceptDocumentId) {
                $inner->whereNull('origin_document_id')->orWhere('origin_document_id', '!=', $exceptDocumentId);
            }))
            ->with([
                'originDocument:id,status,warehouse_id,branch_id',
                'asset:id,warehouse_id,status',
            ])
            ->orderBy('start_date')
            ->get();

        $commitments = $this->mergeRentalItemCommitments($commitments, $productIds, $startDate, $endDate, $today, $exceptDocumentId);
        $commitments = $this->withoutReturned($commitments);
        $this->loadDispatchStartDates($commitments);

        if ($warehouseId === null || $warehouseId === '') {
            return $commitments;
        }

        return $commitments
            ->filter(fn (OperationalCommitment $commitment) => $this->commitmentWarehouseId($commitment) === $warehouseId)
            ->values();
    }

    private function commitmentWarehouseId(OperationalCommitment $commitment): ?string
    {
        if (filled($commitment->asset_id) && $commitment->relationLoaded('asset') && $commitment->asset?->warehouse_id) {
            return (string) $commitment->asset->warehouse_id;
        }

        if (filled($commitment->warehouse_id)) {
            return (string) $commitment->warehouse_id;
        }

        $origin = $commitment->relationLoaded('originDocument') ? $commitment->originDocument : null;

        if (filled($origin?->warehouse_id)) {
            return (string) $origin->warehouse_id;
        }

        return $this->branchDefaultWarehouseId($origin?->branch_id ?? $commitment->branch_id);
    }

    private function branchDefaultWarehouseId(mixed $branchId): ?string
    {
        if (! filled($branchId)) {
            return null;
        }

        $key = (string) $branchId;

        if (! array_key_exists($key, $this->branchDefaultWarehouses)) {
            $this->branchDefaultWarehouses[$key] = Warehouse::defaultIdForBranch($key);
        }

        return $this->branchDefaultWarehouses[$key];
    }

    /**
     * QA2-COM-015: o retorno recebido libera o compromisso. Documento de origem concluído, cancelado ou estornado
     * não ocupa mais. Retorno parcial: o bem retornado sai e a quantidade retornada (avaria entra; ausente não volta
     * para a prateleira e não é descontada) abate os compromissos sem bem do mesmo documento e produto.
     *
     * @param  Collection<int, OperationalCommitment>  $commitments
     * @return Collection<int, OperationalCommitment>
     */
    private function withoutReturned(Collection $commitments): Collection
    {
        $commitments = $commitments
            ->reject(fn (OperationalCommitment $commitment) => in_array($this->originStatus($commitment), self::RELEASED_ORIGIN_STATUSES, true))
            ->values();

        $originIds = $commitments->pluck('commercial_document_id')->filter()->unique()->values()->all();

        if ($originIds === []) {
            return $commitments;
        }

        $returnedLines = ReturnEntry::query()
            ->whereIn('origin_document_id', $originIds)
            ->physicallyReceived()
            ->with('items:id,commercial_document_id,product_id,asset_id,quantity,condition')
            ->get(['id', 'origin_document_id', 'status'])
            ->flatMap(fn (ReturnEntry $return) => $return->items
                ->reject(fn ($line) => ($line->condition ?? 'good') === 'missing')
                ->map(fn ($line) => [
                    'origin' => (string) $return->origin_document_id,
                    'product' => (string) $line->product_id,
                    'asset' => $line->asset_id ? (string) $line->asset_id : null,
                    'quantity' => (float) $line->quantity,
                ]));

        if ($returnedLines->isEmpty()) {
            return $commitments;
        }

        $returnedAssets = $returnedLines->pluck('asset')->filter()->flip();
        $remaining = $returnedLines
            ->groupBy(fn (array $line) => $line['origin'].'|'.$line['product'])
            ->map(fn (Collection $lines) => (float) $lines->sum('quantity'))
            ->all();

        $released = $commitments->reject(function (OperationalCommitment $commitment) use ($returnedAssets, &$remaining) {
            if (! filled($commitment->asset_id) || ! $returnedAssets->has((string) $commitment->asset_id)) {
                return false;
            }

            $key = $commitment->commercial_document_id.'|'.$commitment->product_id;
            $remaining[$key] = max(0.0, ($remaining[$key] ?? 0.0) - (float) $commitment->quantity);

            return true;
        });

        return $released
            ->map(function (OperationalCommitment $commitment) use (&$remaining) {
                $key = $commitment->commercial_document_id.'|'.$commitment->product_id;
                $returned = $remaining[$key] ?? 0.0;

                if (filled($commitment->asset_id) || $returned <= 0.0001) {
                    return $commitment;
                }

                $quantity = (float) $commitment->quantity;
                $deducted = min($quantity, $returned);
                $remaining[$key] = $returned - $deducted;

                if ($deducted <= 0.0001) {
                    return $commitment;
                }

                $partial = clone $commitment;
                $partial->setAttribute('operational_quantity', $quantity - $deducted);

                return $partial;
            })
            ->filter(fn (OperationalCommitment $commitment) => (float) $commitment->quantity > 0.0001)
            ->values();
    }

    private function originStatus(OperationalCommitment $commitment): string
    {
        $origin = $commitment->relationLoaded('originDocument') ? $commitment->originDocument : null;
        $status = $origin?->status;

        return $status instanceof \BackedEnum ? $status->value : (string) ($status ?? '');
    }

    /**
     * QA2-COM-026 (RN-DSP-01/05): o bem que saiu do pátio antes do início ocupa desde a data efetiva do envio.
     * A janela de ocupação é min(início, primeiro envio físico do documento de origem) → fim (ou retorno, se atrasado).
     *
     * @param  Collection<int, OperationalCommitment>  $commitments
     */
    private function loadDispatchStartDates(Collection $commitments): void
    {
        $missing = $commitments
            ->pluck('commercial_document_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->reject(fn (string $id) => array_key_exists($id, $this->dispatchStartDates))
            ->values()
            ->all();

        if ($missing === []) {
            return;
        }

        $firstDispatch = Shipment::query()
            ->physicallyDispatched()
            ->whereIn('origin_document_id', $missing)
            ->get(['id', 'origin_document_id', 'occurred_at', 'created_at'])
            ->groupBy(fn (Shipment $shipment) => (string) $shipment->origin_document_id)
            ->map(fn (Collection $shipments) => $shipments
                ->map(fn (Shipment $shipment) => $this->dateString($shipment->occurred_at ?? $shipment->created_at))
                ->filter()
                ->min());

        foreach ($missing as $originId) {
            $this->dispatchStartDates[$originId] = $firstDispatch->get($originId);
        }
    }

    private function occupationStart(OperationalCommitment $commitment): ?string
    {
        $start = $this->dateString($commitment->start_date);
        $originId = (string) ($commitment->commercial_document_id ?? '');
        $dispatched = $originId !== '' ? ($this->dispatchStartDates[$originId] ?? null) : null;

        if ($dispatched !== null && ($start === null || $dispatched < $start)) {
            return $dispatched;
        }

        return $start;
    }

    public function occupiesDate(OperationalCommitment $commitment, string $date): bool
    {
        $start = $this->occupationStart($commitment);
        $end = $this->dateString($commitment->end_date) ?? $this->dateString($commitment->start_date) ?? $start;

        if ($start === null) {
            return false;
        }

        if ($this->isOverdue($commitment) && $date >= $start) {
            return true;
        }

        return $start <= $date && $end >= $date;
    }

    public function layer(OperationalCommitment $commitment, string $date): string
    {
        $end = $this->dateString($commitment->end_date) ?? $this->dateString($commitment->start_date);

        if ($this->isOverdue($commitment) && $end !== null && $date > $end) {
            return 'at_risk';
        }

        if ($commitment->availability_type === AvailabilityType::Maintenance) {
            return 'confirmed';
        }

        if ($this->isConfirmedCommitment($commitment)) {
            return 'confirmed';
        }

        return 'projected';
    }

    public function isOverdue(OperationalCommitment $commitment): bool
    {
        if ($commitment->status !== 'active') {
            return false;
        }

        $end = $this->dateString($commitment->end_date);

        if ($end === null || $end >= now()->toDateString()) {
            return false;
        }

        return $this->wasDispatched($commitment);
    }

    /**
     * RN-DSP-04/06: só fica "em risco" (e segue ocupando depois do fim) o que saiu e não voltou.
     * Locação/reserva nunca enviada com a vigência vencida não ocupa dias futuros: o compromisso expira
     * na data fim. Contam como enviado: bem do compromisso com cliente, envio físico do documento de origem
     * ou documento de origem numa situação pós-envio (parcialmente enviada, ativa, parcialmente retornada, em renovação).
     */
    public function wasDispatched(OperationalCommitment $commitment): bool
    {
        if (filled($commitment->asset_id)) {
            $asset = $commitment->relationLoaded('asset') ? $commitment->asset : $commitment->asset()->first();
            $assetStatus = $asset?->status instanceof AssetStatus ? $asset->status->value : (string) ($asset?->status ?? '');

            if ($assetStatus === AssetStatus::WithClient->value) {
                return true;
            }
        }

        $originId = $commitment->commercial_document_id;

        if (! filled($originId)) {
            return false;
        }

        return $this->dispatchedDocuments[$originId] ??= $this->documentWasDispatched($commitment, (string) $originId);
    }

    private function documentWasDispatched(OperationalCommitment $commitment, string $originId): bool
    {
        $origin = $commitment->relationLoaded('originDocument')
            ? $commitment->originDocument
            : CommercialDocument::query()->find($originId, ['id', 'status']);
        $status = $origin?->status instanceof \BackedEnum ? $origin->status->value : (string) ($origin?->status ?? '');

        if (in_array($status, self::DISPATCHED_STATUSES, true)) {
            return true;
        }

        return Shipment::query()
            ->where('origin_document_id', $originId)
            ->physicallyDispatched()
            ->exists();
    }

    /**
     * RN-DSP-02: as camadas não se misturam. `available` = estoque − confirmado (número principal);
     * `available_projected` desconta também o projetado; `available_worst` desconta ainda o em risco.
     *
     * @param  Collection<int, OperationalCommitment>  $dayCommitments
     * @return array{
     *     stock: float|null,
     *     confirmed: float,
     *     projected: float,
     *     at_risk: float,
     *     available: float|null,
     *     available_projected: float|null,
     *     available_worst: float|null,
     *     tracks_stock: bool,
     *     kind: string,
     *     tone: string
     * }
     */
    public function dayCell(array $snapshot, Collection $dayCommitments, string $date): array
    {
        $confirmed = 0.0;
        $projected = 0.0;
        $atRisk = 0.0;

        foreach ($dayCommitments as $commitment) {
            $quantity = (float) $commitment->quantity;
            $layer = $this->layer($commitment, $date);

            match ($layer) {
                'at_risk' => $atRisk += $quantity,
                'projected' => $projected += $quantity,
                default => $confirmed += $quantity,
            };
        }

        $tracks = $snapshot['tracks_stock'] === true;
        $stock = $tracks ? (float) $snapshot['stock'] : null;
        $available = $tracks ? $stock - $confirmed : null;
        $availableProjected = $tracks ? $available - $projected : null;
        $availableWorst = $tracks ? $availableProjected - $atRisk : null;

        return [
            'stock' => $tracks ? $this->qty($stock) : null,
            'confirmed' => $this->qty($confirmed),
            'projected' => $this->qty($projected),
            'at_risk' => $this->qty($atRisk),
            'available' => $tracks ? $this->qty($available) : null,
            'available_projected' => $tracks ? $this->qty($availableProjected) : null,
            'available_worst' => $tracks ? $this->qty($availableWorst) : null,
            'tracks_stock' => $tracks,
            'kind' => $snapshot['kind'],
            'tone' => $this->tone($tracks, $available, $confirmed, $projected, $atRisk),
        ];
    }

    /**
     * @return list<string>
     */
    public function dateRange(string $startDate, string $endDate, int $maxDays = self::MAX_RANGE_DAYS): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        if ($start->diffInDays($end) >= $maxDays) {
            $end = $start->copy()->addDays($maxDays - 1);
        }

        $dates = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    /**
     * Período pedido maior que o limite é cortado; a tela avisa o corte em vez de ajustar em silêncio.
     */
    public function rangeIsTruncated(string $startDate, string $endDate, int $maxDays = self::MAX_RANGE_DAYS): bool
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        return $end->gte($start) && $start->diffInDays($end) >= $maxDays;
    }

    public function qty(?float $value): int|float
    {
        if ($value === null) {
            return 0;
        }

        $rounded = round($value, 2);

        return abs($rounded - (int) $rounded) < 0.001 ? (int) $rounded : $rounded;
    }

    private function tone(bool $tracks, ?float $available, float $confirmed, float $projected, float $atRisk): string
    {
        if (! $tracks) {
            return 'untracked';
        }

        if ($atRisk > 0) {
            return 'at_risk';
        }

        if ($available !== null && $available <= 0) {
            return 'unavailable';
        }

        if ($projected > 0) {
            return 'projected';
        }

        if ($confirmed > 0) {
            return 'partial';
        }

        return 'available';
    }

    /**
     * Item quantitativo de locação ativa ocupa a célula mesmo sem `operational_commitments`
     * (ex.: wizard sem start_date no payload, ou compromisso só gerado para seriado).
     *
     * @param  Collection<int, OperationalCommitment>  $commitments
     * @param  array<int, string>  $productIds
     * @return Collection<int, OperationalCommitment>
     */
    private function mergeRentalItemCommitments(
        Collection $commitments,
        array $productIds,
        string $startDate,
        string $endDate,
        string $today,
        ?string $exceptDocumentId = null,
    ): Collection {
        $covered = [];

        foreach ($commitments as $commitment) {
            if ($commitment->commercial_document_id && $commitment->product_id) {
                $covered[$commitment->commercial_document_id.'|'.$commitment->product_id] = true;
            }
        }

        $items = CommercialDocumentItem::query()
            ->whereIn('product_id', $productIds)
            ->whereNotNull('product_id')
            ->when($exceptDocumentId, fn ($query) => $query->where('commercial_document_id', '!=', $exceptDocumentId))
            ->whereHas('document', function ($query) use ($startDate, $endDate, $today) {
                $query->where('type', CommercialDocumentType::Rental)
                    ->whereNotIn('status', ['draft', 'cancelled', 'completed', 'reversed'])
                    ->where(function ($dates) use ($endDate) {
                        $dates->whereNull('start_date')
                            ->orWhere('start_date', '<=', $endDate);
                    })
                    ->where(function ($dates) use ($startDate, $today) {
                        $dates->whereNull('end_date')
                            ->orWhere('end_date', '>=', $startDate)
                            ->orWhere('end_date', '<', $today);
                    });
            })
            ->with(['document:id,type,status,start_date,end_date,issue_date,warehouse_id,branch_id'])
            ->get();

        foreach ($items as $item) {
            $key = $item->commercial_document_id.'|'.$item->product_id;

            if (isset($covered[$key])) {
                continue;
            }

            $synthetic = $this->commitmentFromRentalItem($item);

            if ($synthetic === null) {
                continue;
            }

            $covered[$key] = true;
            $commitments->push($synthetic);
        }

        return $commitments;
    }

    private function commitmentFromRentalItem(CommercialDocumentItem $item): ?OperationalCommitment
    {
        $document = $item->document;

        if ($document === null) {
            return null;
        }

        $start = $this->dateString($document->start_date) ?? $this->dateString($document->issue_date);

        if ($start === null) {
            return null;
        }

        $status = $document->status instanceof \BackedEnum
            ? $document->status->value
            : (string) $document->status;
        $confirmed = ! in_array($status, ['pending'], true);

        $synthetic = new OperationalCommitment([
            'commercial_document_id' => $item->commercial_document_id,
            'product_id' => $item->product_id,
            'asset_id' => null,
            'commitment_type' => $confirmed ? CommitmentType::Rental : CommitmentType::Reservation,
            'availability_type' => $confirmed ? AvailabilityType::Rented : AvailabilityType::Reserved,
            'start_date' => $start,
            'end_date' => $this->dateString($document->end_date),
            'quantity' => (float) $item->quantity,
            'status' => 'active',
        ]);
        $synthetic->setRelation('originDocument', $document);
        $synthetic->setRelation('asset', null);

        return $synthetic;
    }

    private function isConfirmedCommitment(OperationalCommitment $commitment): bool
    {
        if (filled($commitment->asset_id)) {
            return true;
        }

        $type = $commitment->commitment_type instanceof CommitmentType
            ? $commitment->commitment_type
            : CommitmentType::tryFrom((string) ($commitment->commitment_type ?? ''));

        if (in_array($type, [CommitmentType::Allocation, CommitmentType::Rental], true)) {
            return true;
        }

        $availability = $commitment->availability_type instanceof AvailabilityType
            ? $commitment->availability_type
            : AvailabilityType::tryFrom((string) ($commitment->availability_type ?? ''));

        return in_array($availability, [AvailabilityType::Rented, AvailabilityType::Unavailable], true);
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        if (is_string($value) && $value !== '') {
            return Carbon::parse($value)->toDateString();
        }

        return null;
    }
}
