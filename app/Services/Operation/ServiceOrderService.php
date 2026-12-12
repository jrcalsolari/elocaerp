<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\ServiceOrderMaintenanceType;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Maintenance;
use App\Models\Product;
use App\Models\StatusDefinition;
use App\Services\Commercial\DocumentStatusIntervalRecorder;
use App\Services\Commercial\RentalStateMachine;
use App\Services\Organization\DocumentSequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceOrderService
{
    public const ACTIVE_RENTAL_STATUSES = [
        'active',
        'partially_shipped',
        'partially_returned',
        'renewing',
    ];

    public function __construct(
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly DocumentStatusIntervalRecorder $statusIntervals,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CommercialDocument
    {
        return DB::transaction(function () use ($data) {
            $this->normalizeEquipmentContext($data);
            $this->validateEquipmentContext($data);
            $payload = $this->extractPayload($data);
            $branchId = $payload['document']['branch_id'] ?? null;

            $order = CommercialDocument::query()->create(array_merge($payload['document'], [
                'type' => CommercialDocumentType::ServiceOrder,
                'status' => $payload['document']['status'] ?? $this->defaultStatus(),
                'number' => $payload['document']['number']
                    ?? $this->documentSequenceService->allocate(CommercialDocumentType::ServiceOrder->value, $branchId),
            ]));

            $this->syncRelations($order, $payload);

            $status = $order->status instanceof \BackedEnum
                ? $order->status->value
                : (string) $order->status;
            $this->statusIntervals->open($order, $status, auth()->id());

            return $order->fresh(['items', 'parties.partner', 'asset', 'costCenter']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CommercialDocument $order, array $data): CommercialDocument
    {
        $this->assertServiceOrder($order);

        return DB::transaction(function () use ($order, $data) {
            $this->normalizeEquipmentContext($data);
            $this->validateEquipmentContext($data, $order);
            $payload = $this->extractPayload($data);

            $order->update($payload['document']);
            $order->items()->delete();
            $order->parties()->delete();
            $this->syncRelations($order, $payload);

            return $order->fresh(['items', 'parties.partner', 'asset', 'costCenter']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     document: array<string, mixed>,
     *     partner_id: ?string,
     *     salesperson_id: ?string,
     *     technician_ids: array<int, string>,
     *     items: array<int, array<string, mixed>>,
     *     equipments: array<int, array<string, mixed>>,
     *     maintenance: array<string, mixed>
     * }
     */
    private function extractPayload(array $data): array
    {
        $items = $data['items'] ?? [];
        $equipments = $data['equipments'] ?? [];
        $partnerId = $data['partner_id'] ?? null;
        $salespersonId = $data['salesperson_id'] ?? null;
        $technicianIds = array_values(array_filter($data['technician_ids'] ?? []));
        $branchId = $data['branch_id'] ?? null;

        $metadata = array_filter([
            'payment_method' => $data['payment_method'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'installments_count' => isset($data['installments_count']) ? (int) $data['installments_count'] : null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'inform_delivery_address' => (bool) ($data['inform_delivery_address'] ?? false) ?: null,
            'delivery_address' => $data['delivery_address'] ?? null,
            'equipments' => $equipments !== [] ? $equipments : null,
            'equipment_source' => $data['equipment_source'] ?? null,
            'rental_id' => ($data['equipment_source'] ?? null) === 'rental' ? ($data['rental_id'] ?? null) : null,
            'maintenance_type' => ServiceOrderMaintenanceType::normalize($data['maintenance_type'] ?? $data['type'] ?? null),
            'inspection_id' => $data['inspection_id'] ?? null,
        ], fn ($value) => $value !== null && $value !== '' && $value !== false);

        if (! empty($data['metadata']) && is_array($data['metadata'])) {
            $metadata = array_merge($data['metadata'], $metadata);
        }

        unset(
            $data['items'],
            $data['equipments'],
            $data['partner_id'],
            $data['salesperson_id'],
            $data['technician_ids'],
            $data['technician_id'],
            $data['payment_method'],
            $data['payment_terms'],
            $data['installments_count'],
            $data['internal_notes'],
            $data['inform_delivery_address'],
            $data['delivery_address'],
            $data['equipment_source'],
            $data['rental_id'],
            $data['maintenance_type'],
            $data['inspection_id'],
            $data['type'],
            $data['description'],
            $data['cost'],
            $data['metadata'],
        );

        $productSubtotal = collect($items)
            ->filter(fn ($item) => empty($item['is_service']))
            ->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
        $serviceSubtotal = collect($items)
            ->filter(fn ($item) => ! empty($item['is_service']))
            ->sum(fn ($item) => (float) ($item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
        $subtotal = $productSubtotal + $serviceSubtotal;
        $discount = (float) ($data['discount'] ?? 0);
        $freight = (float) ($data['freight_amount'] ?? 0);
        $other = (float) ($data['other_amount'] ?? 0);

        $firstAssetId = collect($equipments)->pluck('asset_id')->filter()->first()
            ?? ($data['asset_id'] ?? null);

        $document = array_merge($data, [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'freight_amount' => $freight,
            'other_amount' => $other,
            'total' => max(0, $subtotal - $discount + $freight + $other),
            'issue_date' => $data['issue_date'] ?? now()->toDateString(),
            'entry_at' => $data['entry_at'] ?? now()->toDateTimeString(),
            'due_at' => filled($data['due_at'] ?? null)
                ? $data['due_at']
                : now()->addDays(7)->toDateTimeString(),
            'metadata' => $metadata !== [] ? $metadata : null,
            'asset_id' => $firstAssetId,
            'show_total_on_print' => array_key_exists('show_total_on_print', $data)
                ? (bool) $data['show_total_on_print']
                : true,
        ]);

        return [
            'document' => $document,
            'partner_id' => $partnerId,
            'salesperson_id' => $salespersonId,
            'technician_ids' => $technicianIds,
            'items' => $items,
            'equipments' => $equipments,
            'maintenance' => [
                'asset_id' => $firstAssetId,
                'inspection_id' => $metadata['inspection_id'] ?? null,
                'type' => $metadata['maintenance_type'] ?? 'corrective',
                'description' => $data['notes'] ?? collect($equipments)->pluck('name')->filter()->first() ?? 'O.S.',
            ],
        ];
    }

    /**
     * @param  array{
     *     partner_id: ?string,
     *     salesperson_id: ?string,
     *     technician_ids: array<int, string>,
     *     items: array<int, array<string, mixed>>,
     *     equipments: array<int, array<string, mixed>>,
     *     maintenance: array<string, mixed>
     * }  $payload
     */
    private function syncRelations(CommercialDocument $order, array $payload): void
    {
        $order->attachParty($payload['partner_id'], 'customer');
        $order->attachParty($payload['salesperson_id'], 'salesperson');

        foreach ($payload['technician_ids'] as $technicianId) {
            $order->attachParty($technicianId, 'technician');
        }

        foreach ($payload['items'] as $index => $item) {
            $order->items()->create([
                'product_id' => $item['product_id'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => $item['unit_price'] ?? 0,
                'discount' => $item['discount'] ?? 0,
                'total' => $item['total'] ?? ($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0),
                'sort_order' => $index,
            ]);
        }

        $this->syncMaintenance($order, $payload['maintenance']);
    }

    /**
     * @param  array<string, mixed>  $maintenanceData
     */
    private function syncMaintenance(CommercialDocument $order, array $maintenanceData): void
    {
        $assetId = $maintenanceData['asset_id'] ?? null;

        if (! $assetId) {
            Maintenance::query()->where('commercial_document_id', $order->id)->delete();

            return;
        }

        $existing = Maintenance::query()->where('commercial_document_id', $order->id)->first();
        $description = $maintenanceData['description'] ?? 'O.S. '.$order->number;

        if ($existing) {
            $existing->update([
                'asset_id' => $assetId,
                'inspection_id' => $maintenanceData['inspection_id'] ?? null,
                'type' => $maintenanceData['type'] ?? 'corrective',
                'description' => $description,
            ]);

            return;
        }

        Maintenance::query()->create([
            'asset_id' => $assetId,
            'commercial_document_id' => $order->id,
            'inspection_id' => $maintenanceData['inspection_id'] ?? null,
            'type' => $maintenanceData['type'] ?? 'corrective',
            'status' => 'open',
            'description' => $description,
            'started_at' => now(),
        ]);
    }

    private function defaultStatus(): string
    {
        return StatusDefinition::query()
            ->where('entity_type', EntityType::ServiceOrder)
            ->where('is_default', true)
            ->value('key') ?? 'open';
    }

    private function assertServiceOrder(CommercialDocument $order): void
    {
        if ($order->type !== CommercialDocumentType::ServiceOrder) {
            throw new \InvalidArgumentException('Documento não é ordem de serviço.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizeEquipmentContext(array &$data): void
    {
        $source = $data['equipment_source'] ?? 'standalone';

        if ($source !== 'rental') {
            $data['rental_id'] = null;
        }

        $data['equipments'] = $this->hydrateEquipmentsFromCatalog(
            $this->sanitizeEquipments($data['equipments'] ?? [], $source),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $equipments
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeEquipments(array $equipments, string $source): array
    {
        return array_values(array_map(function (array $equipment) use ($source) {
            if ($source === 'standalone') {
                unset($equipment['rental_key']);
            }

            $equipment['source'] = $source;

            return $equipment;
        }, $equipments));
    }

    /**
     * @param  array<int, array<string, mixed>>  $equipments
     * @return array<int, array<string, mixed>>
     */
    private function hydrateEquipmentsFromCatalog(array $equipments): array
    {
        if ($equipments === []) {
            return $equipments;
        }

        $assetIds = collect($equipments)->pluck('asset_id')->filter()->unique()->all();
        $assets = Asset::query()
            ->with('product:id,name')
            ->whereIn('id', $assetIds)
            ->get()
            ->keyBy('id');

        $productIds = collect($equipments)
            ->filter(fn (array $equipment) => empty($equipment['asset_id']))
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->all();

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get(['id', 'name'])
            ->keyBy('id');

        return array_values(array_map(function (array $equipment) use ($assets, $products) {
            $assetId = $equipment['asset_id'] ?? null;

            if ($assetId && $assets->has($assetId)) {
                $asset = $assets[$assetId];

                return array_merge($equipment, array_filter([
                    'name' => $asset->product?->name ?? $asset->asset_tag ?? 'Equipamento',
                    'brand' => $asset->manufacturer,
                    'model' => $asset->model,
                    'serial' => $asset->serial_number ?: $asset->asset_tag,
                ], fn ($value) => $value !== null && $value !== ''));
            }

            $productId = $equipment['product_id'] ?? null;

            if ($productId && $products->has($productId)) {
                $equipment['name'] = $equipment['name'] ?: $products[$productId]->name;
                unset($equipment['brand'], $equipment['model'], $equipment['serial']);
            }

            return $equipment;
        }, $equipments));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateEquipmentContext(array $data, ?CommercialDocument $existing = null): void
    {
        $source = $data['equipment_source'] ?? 'standalone';
        $rentalId = $data['rental_id'] ?? null;
        $partnerId = $data['partner_id'] ?? null;
        $equipments = $data['equipments'] ?? [];

        if ($source === 'stock' || $source === 'third_party') {
            if ($rentalId) {
                throw ValidationException::withMessages([
                    'rental_id' => 'Contrato só pode ser informado para equipamento alugado.',
                ]);
            }

            foreach ($equipments as $index => $equipment) {
                if (! empty($equipment['rental_key'])) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.asset_id" => 'Equipamento inconsistente com a origem escolhida.',
                    ]);
                }

                if ($source === 'stock' && empty($equipment['asset_id'])) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.asset_id" => 'Selecione o bem do estoque.',
                    ]);
                }

                if ($source === 'third_party' && ! empty($equipment['asset_id'])) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.asset_id" => 'Equipamento de terceiro não usa bem do estoque.',
                    ]);
                }

                if ($source === 'third_party' && empty($equipment['name'])) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.name" => 'Informe a descrição do equipamento de terceiro.',
                    ]);
                }
            }

            return;
        }

        if ($source === 'rental') {
            if (! $partnerId) {
                throw ValidationException::withMessages([
                    'partner_id' => 'Informe o cliente antes de vincular um contrato.',
                ]);
            }

            if (! $rentalId) {
                throw ValidationException::withMessages([
                    'rental_id' => 'Selecione o contrato/locação.',
                ]);
            }

            if ($existing) {
                $previousPartnerId = $existing->parties()
                    ->whereIn('role', ['customer', 'client'])
                    ->value('partner_id');
                $previousRentalId = $existing->metadata['rental_id'] ?? null;

                if ($previousPartnerId && $partnerId !== $previousPartnerId
                    && $previousRentalId && $rentalId === $previousRentalId) {
                    throw ValidationException::withMessages([
                        'rental_id' => 'Contrato não pertence ao novo cliente. Selecione novamente.',
                    ]);
                }
            }

            $this->assertValidRentalLink($rentalId, $partnerId);

            $seen = [];

            foreach ($equipments as $index => $equipment) {
                $assetId = $equipment['asset_id'] ?? null;
                $productId = $equipment['product_id'] ?? null;

                if (! $assetId && ! $productId) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.asset_id" => 'Selecione o equipamento do contrato.',
                    ]);
                }

                $dedupeKey = $assetId ? "asset:{$assetId}" : "product:{$productId}";

                if (isset($seen[$dedupeKey])) {
                    throw ValidationException::withMessages([
                        "equipments.{$index}.asset_id" => 'Equipamento duplicado na O.S.',
                    ]);
                }

                $seen[$dedupeKey] = true;

                $this->assertEquipmentOnRental(
                    $rentalId,
                    $assetId,
                    $productId,
                    "equipments.{$index}.asset_id",
                );
            }

            return;
        }

        foreach ($equipments as $index => $equipment) {
            if (! empty($equipment['rental_key'])) {
                throw ValidationException::withMessages([
                    "equipments.{$index}.asset_id" => 'Equipamento inconsistente com origem avulsa.',
                ]);
            }

            $hasIdentity = ! empty($equipment['name'])
                || ! empty($equipment['asset_id'])
                || ! empty($equipment['product_id']);

            if (! $hasIdentity) {
                throw ValidationException::withMessages([
                    "equipments.{$index}.name" => 'Selecione um bem ou informe a descrição do equipamento.',
                ]);
            }
        }

        if ($rentalId) {
            throw ValidationException::withMessages([
                'rental_id' => 'Contrato só pode ser informado para equipamento em locação.',
            ]);
        }
    }

    private function assertValidRentalLink(string $rentalId, ?string $partnerId): void
    {
        $rental = CommercialDocument::query()->find($rentalId);

        if (! $rental || $rental->type !== CommercialDocumentType::Rental) {
            throw ValidationException::withMessages(['rental_id' => 'Contrato inválido.']);
        }

        $status = $rental->status instanceof \BackedEnum
            ? $rental->status->value
            : (string) $rental->status;

        if (! in_array($status, RentalStateMachine::serviceOrderLinkableStatuses(), true)) {
            throw ValidationException::withMessages(['rental_id' => 'Aprove o contrato ou aguarde situação operacional para vincular a O.S.']);
        }

        if ($partnerId) {
            $linked = $rental->parties()
                ->where('partner_id', $partnerId)
                ->whereIn('role', ['customer', 'client'])
                ->exists();

            if (! $linked) {
                throw ValidationException::withMessages(['rental_id' => 'Contrato não pertence ao cliente informado.']);
            }
        }
    }

    private function assertEquipmentOnRental(
        ?string $rentalId,
        ?string $assetId,
        ?string $productId,
        string $errorKey = 'asset_id',
    ): void {
        if (! $rentalId) {
            return;
        }

        $rental = CommercialDocument::query()
            ->with(['items', 'commitments'])
            ->find($rentalId);

        if (! $rental) {
            return;
        }

        if ($assetId) {
            $onRental = $rental->commitments->contains(fn ($c) => $c->asset_id === $assetId)
                || $rental->asset_id === $assetId;

            if (! $onRental) {
                throw ValidationException::withMessages([$errorKey => 'Equipamento não pertence ao contrato.']);
            }
        }

        if ($productId) {
            $onRental = $rental->items->contains(fn ($i) => $i->product_id === $productId);

            if (! $onRental) {
                throw ValidationException::withMessages([$errorKey => 'Produto não pertence ao contrato.']);
            }
        }
    }
}
