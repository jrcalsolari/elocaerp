<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Asset\AssetStateMachine;
use App\Services\Fiscal\BillingCycleGeneratorService;
use App\Services\Notifications\DomainNotificationDispatcher;
use App\Services\Stock\StockLedger;
use App\Support\ProductStockRules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ReturnService
{
    public function __construct(
        private readonly StockLedger $stockLedger,
        private readonly AssetStateMachine $assetStateMachine,
        private readonly RentalOperationalStatusService $operationalStatus,
    ) {}

    public function create(array $data): ReturnEntry
    {
        return DB::transaction(function () use ($data) {
            if (isset($data['shipment_id'])) {
                $data['parent_id'] = $data['shipment_id'];
                unset($data['shipment_id']);
            }

            if (isset($data['returned_at'])) {
                $data['occurred_at'] = $data['returned_at'];
                unset($data['returned_at']);
            }

            $document = isset($data['commercial_document_id'])
                ? CommercialDocument::query()->with('items')->find($data['commercial_document_id'])
                : null;

            $this->assertRentalDocument($document, $data['commercial_document_id'] ?? null);

            $items = $data['items'] ?? [];
            unset($data['items']);

            $warehouse = isset($data['warehouse_id'])
                ? Warehouse::query()->find($data['warehouse_id'])
                : null;

            $products = Product::query()
                ->whereIn('id', collect($items)->pluck('product_id')->filter()->unique()->values())
                ->get()
                ->keyBy('id');

            $this->assertReturnableItems($items, $document);
            $this->assertReturnDateAfterShipment($items, $document, $data['occurred_at'] ?? null);

            foreach ($items as $index => $item) {
                $this->validateItem($item, $products->get($item['product_id'] ?? null), $warehouse, $index);
            }

            $requiresInspection = collect($items)->contains(
                fn (array $item) => in_array($item['condition'] ?? 'good', ['damaged', 'missing'], true),
            );

            $data['status'] = $requiresInspection ? 'in_inspection' : 'received';
            $data['occurred_at'] = $data['occurred_at'] ?? now();

            if (isset($data['commercial_document_id'])) {
                $data['origin_document_id'] = $data['commercial_document_id'];
                unset($data['commercial_document_id']);
            }

            $return = ReturnEntry::query()->create($data);

            foreach ($items as $item) {
                $product = $products->get($item['product_id']);
                $return->items()->create($item);
                $this->applyReturnEffects($return, $product, $item, $warehouse, $requiresInspection);
            }

            if ($requiresInspection) {
                $this->createInspectionsForReturn($return, $items);
            }

            $return = $return->fresh(['items', 'items.product', 'items.asset', 'originDocument']);

            app(LogisticsServiceOrderGenerator::class)->maybeAutoGenerateForReturn($return);

            if ($document !== null) {
                $this->operationalStatus->syncFromPhysicalMovements($document->fresh());
                // RN-REC-07/08: o retorno de tudo fecha o período (modelo saída → volta) e os ciclos não faturados acompanham.
                app(BillingCycleGeneratorService::class)->rebuildRentalCycles($document->fresh(), 'Ciclos de cobrança recalculados pelo retorno');
            }

            $return = $return->fresh('items');

            app(DomainNotificationDispatcher::class)->rentalReturnCreated($return);

            return $return;
        });
    }

    protected function assertRentalDocument(?CommercialDocument $document, mixed $documentId): void
    {
        if ($documentId === null || $documentId === '') {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'Selecione a locação do retorno.',
            ]);
        }

        if ($document === null || $document->type !== CommercialDocumentType::Rental) {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'O retorno deve estar vinculado a uma locação. O documento informado não é uma locação.',
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    /**
     * QA2-COM-073: a data do retorno não pode ser anterior ao envio do item (bem: o último envio dele nesta locação;
     * quantitativo: o primeiro envio do produto). A data marca o fim da posse e da cobrança (RN-REC-07).
     *
     * @param  array<int, array<string, mixed>>  $items
     *
     * @throws ValidationException
     */
    protected function assertReturnDateAfterShipment(array $items, ?CommercialDocument $document, mixed $occurredAt): void
    {
        if ($document === null || blank($occurredAt)) {
            return;
        }

        $returnDay = Carbon::parse($occurredAt)->startOfDay();
        $shipments = Shipment::query()
            ->where('origin_document_id', $document->id)
            ->physicallyDispatched()
            ->whereNotNull('occurred_at')
            ->with('items:id,commercial_document_id,product_id,asset_id')
            ->get(['id', 'occurred_at']);

        $latestShipment = null;

        foreach ($items as $item) {
            $productId = (string) ($item['product_id'] ?? '');
            $assetId = filled($item['asset_id'] ?? null) ? (string) $item['asset_id'] : null;

            $dates = $shipments
                ->filter(fn (Shipment $shipment) => $shipment->items->contains(
                    fn ($line) => $assetId !== null
                        ? (string) $line->asset_id === $assetId
                        : (string) $line->product_id === $productId && blank($line->asset_id),
                ))
                ->map(fn (Shipment $shipment) => Carbon::parse($shipment->occurred_at)->startOfDay());

            if ($dates->isEmpty()) {
                continue;
            }

            $shippedOn = $assetId !== null ? $dates->max() : $dates->min();

            if ($latestShipment === null || $shippedOn->greaterThan($latestShipment)) {
                $latestShipment = $shippedOn;
            }
        }

        if ($latestShipment !== null && $returnDay->lessThan($latestShipment)) {
            throw ValidationException::withMessages([
                'returned_at' => sprintf(
                    'A data do retorno não pode ser anterior ao envio (%s).',
                    $latestShipment->format('d/m/Y'),
                ),
            ]);
        }
    }

    protected function assertReturnableItems(array $items, ?CommercialDocument $document): void
    {
        if ($document === null) {
            return;
        }

        $returnable = collect($this->operationalStatus->returnableItems($document));

        if ($returnable->isEmpty()) {
            throw ValidationException::withMessages([
                'commercial_document_id' => 'Não há itens em posse do cliente para esta locação.',
            ]);
        }

        $requested = [];
        $errors = [];

        foreach ($items as $index => $item) {
            $productId = (string) ($item['product_id'] ?? '');
            $assetId = isset($item['asset_id']) ? (string) $item['asset_id'] : null;
            $qty = (float) ($item['quantity'] ?? 0);

            $match = $returnable->first(function (array $entry) use ($productId, $assetId) {
                if ((string) ($entry['product_id'] ?? '') !== $productId) {
                    return false;
                }

                if ($assetId !== null && $assetId !== '') {
                    return (string) ($entry['asset_id'] ?? '') === $assetId;
                }

                return empty($entry['asset_id']);
            });

            if ($match === null) {
                $assetsWithCustomer = $returnable
                    ->filter(fn (array $entry) => (string) ($entry['product_id'] ?? '') === $productId && ! empty($entry['asset_id']))
                    ->pluck('asset_label')
                    ->filter()
                    ->values();

                $errors += ($assetId === null || $assetId === '') && $assetsWithCustomer->isNotEmpty()
                    ? ["items.{$index}.asset_id" => 'Item seriado: informe o bem devolvido (um por linha). Com o cliente: '.$assetsWithCustomer->implode(', ').'.']
                    : ["items.{$index}.product_id" => 'Este item não está em posse do cliente nesta locação.'];

                continue;
            }

            $available = (float) ($match['available_quantity'] ?? 0);
            $key = $assetId ?: $productId;
            $requested[$key] = ($requested[$key] ?? 0) + $qty;

            if ($requested[$key] > $available + 0.0001) {
                $errors["items.{$index}.quantity"] = $assetId
                    ? 'Bem seriado volta um por linha: use quantidade 1 para cada bem.'
                    : 'Quantidade maior que o saldo em posse do cliente (com o cliente: '.rtrim(rtrim(number_format($available, 4, ',', ''), '0'), ',').').';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function validateItem(
        array $item,
        ?Product $product,
        ?Warehouse $warehouse,
        int $index,
    ): void {
        if ($product === null) {
            throw new InvalidArgumentException("Item {$index}: produto inválido.");
        }

        $condition = $item['condition'] ?? 'good';

        if ($condition === 'missing') {
            return;
        }

        if (ProductStockRules::hasRentalFleet($product)) {
            $assetId = $item['asset_id'] ?? null;

            if ($assetId === null || $assetId === '') {
                throw ValidationException::withMessages([
                    "items.{$index}.asset_id" => 'Selecione o bem seriado devolvido.',
                ]);
            }

            $asset = Asset::query()->find($assetId);

            if ($asset === null || $asset->product_id !== $product->id) {
                throw ValidationException::withMessages([
                    "items.{$index}.asset_id" => 'Bem inválido para o produto informado.',
                ]);
            }

            return;
        }

        if (ProductStockRules::preventsNegativeShipmentStock($product) && $warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Selecione o depósito de destino para entrada de estoque.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function applyReturnEffects(
        ReturnEntry $return,
        Product $product,
        array $item,
        ?Warehouse $warehouse,
        bool $requiresInspection,
    ): void {
        $condition = $item['condition'] ?? 'good';

        if ($condition === 'missing') {
            return;
        }

        if (ProductStockRules::hasRentalFleet($product)) {
            $asset = Asset::query()->findOrFail($item['asset_id']);

            if ($warehouse !== null) {
                $asset->update(['warehouse_id' => $warehouse->id]);
            }

            // Só o bem avariado fica em manutenção à espera da vistoria (aberta para ele); o devolvido em bom estado volta à prateleira.
            $needsMaintenance = $condition === 'damaged';
            $this->assetStateMachine->returnFromClient($asset->fresh(), $needsMaintenance);

            if (! $needsMaintenance) {
                $this->stockLedger->recordAssetEntry(
                    $asset->fresh(),
                    $return,
                    'Entrada por retorno de locação',
                    auth()->id(),
                );
            }

            return;
        }

        if (ProductStockRules::preventsNegativeShipmentStock($product) && $warehouse !== null) {
            $this->stockLedger->recordShipmentEntry(
                $product,
                $warehouse,
                (float) ($item['quantity'] ?? 0),
                $return,
                'Entrada por retorno de locação',
                auth()->id(),
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function createInspectionsForReturn(ReturnEntry $return, array $items): void
    {
        $createdForAssets = [];

        foreach ($items as $item) {
            if (! in_array($item['condition'] ?? 'good', ['damaged', 'missing'], true)) {
                continue;
            }

            $assetId = $item['asset_id'] ?? null;

            if ($assetId && in_array((string) $assetId, $createdForAssets, true)) {
                continue;
            }

            Inspection::query()->create([
                'predecessor_id' => $return->id,
                'asset_id' => $assetId,
                'status' => 'pending',
                'notes' => $item['condition'] === 'missing'
                    ? 'Vistoria aberta automaticamente: item ausente no retorno.'
                    : 'Vistoria aberta automaticamente: item devolvido com avaria.',
                'inspector_id' => auth()->id(),
            ]);

            if ($assetId) {
                $createdForAssets[] = (string) $assetId;
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function serializeRentalForLookup(CommercialDocument $rental): ?array
    {
        $items = $this->operationalStatus->returnableItems($rental);

        if ($items === []) {
            return null;
        }

        $customer = $rental->parties()
            ->whereIn('role', ['customer', 'client'])
            ->with('partner:id,name')
            ->first()
            ?->partner;

        return [
            'id' => $rental->id,
            'number' => $rental->number,
            'warehouse_id' => $rental->warehouse_id,
            'branch_id' => $rental->branch_id,
            'customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
            'items' => $items,
            'shipments' => Shipment::query()
                ->where('origin_document_id', $rental->id)
                ->physicallyDispatched()
                ->orderByDesc('occurred_at')
                ->get(['id', 'origin_document_id', 'warehouse_id', 'occurred_at', 'scheduled_date'])
                ->map(fn (Shipment $shipment) => [
                    'id' => $shipment->id,
                    'label' => ($rental->number ?? 'Locação').' · Envio '.($shipment->occurred_at?->format('d/m') ?? ''),
                    'warehouse_id' => $shipment->warehouse_id,
                ])
                ->values()
                ->all(),
        ];
    }

    public function applyListSearch(Builder $query, string $search): void
    {
        $term = trim($search);

        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function (Builder $inner) use ($like) {
            $inner->where('notes', 'like', $like)
                ->orWhereHas('document', fn (Builder $document) => $document->where('number', 'like', $like))
                ->orWhereHas('document.customer.partner', fn (Builder $partner) => $partner->where('name', 'like', $like))
                ->orWhereHas('warehouse', fn (Builder $warehouse) => $warehouse->where('name', 'like', $like));
        });
    }
}
