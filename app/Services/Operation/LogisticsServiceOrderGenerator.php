<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Enums\ServiceOrderMaintenanceType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Organization\TenantSettingService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;

class LogisticsServiceOrderGenerator
{
    public function __construct(
        private readonly ServiceOrderService $serviceOrderService,
        private readonly TenantSettingService $tenantSettings,
    ) {}

    /**
     * @return list<CommercialDocument>
     */
    public function maybeAutoGenerateForShipment(Shipment $shipment): array
    {
        $settings = $this->tenantSettings->logisticsServiceOrderSettings();

        if ($settings['shipment_mode'] !== TenantSettingService::SERVICE_ORDER_MODE_AUTO) {
            return [];
        }

        return $this->generateFromShipment($shipment, $settings['shipment_grouping'], manual: false);
    }

    /**
     * @return list<CommercialDocument>
     */
    public function maybeAutoGenerateForReturn(ReturnEntry $return): array
    {
        $settings = $this->tenantSettings->logisticsServiceOrderSettings();

        if ($settings['rental_return_mode'] !== TenantSettingService::SERVICE_ORDER_MODE_AUTO) {
            return [];
        }

        return $this->generateFromReturn($return, $settings['rental_return_grouping'], manual: false);
    }

    /**
     * @return list<CommercialDocument>
     */
    public function generateForShipmentManual(Shipment $shipment): array
    {
        $settings = $this->tenantSettings->logisticsServiceOrderSettings();
        $this->assertManualMode($settings['shipment_mode'], 'envio');

        $orders = $this->generateFromShipment($shipment, $settings['shipment_grouping'], manual: true);

        if ($orders === []) {
            throw ValidationException::withMessages([
                'service_order' => 'Este envio já possui as ordens de serviço previstas pela configuração.',
            ]);
        }

        return $orders;
    }

    /**
     * @return list<CommercialDocument>
     */
    public function generateForReturnManual(ReturnEntry $return): array
    {
        $settings = $this->tenantSettings->logisticsServiceOrderSettings();
        $this->assertManualMode($settings['rental_return_mode'], 'retorno');

        $orders = $this->generateFromReturn($return, $settings['rental_return_grouping'], manual: true);

        if ($orders === []) {
            throw ValidationException::withMessages([
                'service_order' => 'Este retorno já possui as ordens de serviço previstas pela configuração.',
            ]);
        }

        return $orders;
    }

    /**
     * @return list<CommercialDocument>
     */
    private function generateFromShipment(Shipment $shipment, string $grouping, bool $manual): array
    {
        return $this->generateFromMovement(
            $shipment,
            source: 'shipment',
            maintenanceType: ServiceOrderMaintenanceType::Installation,
            movementLabel: 'envio',
            grouping: $grouping,
            manual: $manual,
        );
    }

    /**
     * @return list<CommercialDocument>
     */
    private function generateFromReturn(ReturnEntry $return, string $grouping, bool $manual): array
    {
        return $this->generateFromMovement(
            $return,
            source: 'rental_return',
            maintenanceType: ServiceOrderMaintenanceType::Inspection,
            movementLabel: 'retorno',
            grouping: $grouping,
            manual: $manual,
        );
    }

    /**
     * @return list<CommercialDocument>
     */
    private function generateFromMovement(
        CommercialDocument $movement,
        string $source,
        ServiceOrderMaintenanceType $maintenanceType,
        string $movementLabel,
        string $grouping,
        bool $manual,
    ): array {
        $movement->loadMissing([
            'items.product:id,name',
            'items.asset:id,product_id,serial_number,asset_tag',
            'originDocument:id,number,branch_id,type,status',
            'originDocument.customer',
            'branch:id,name',
        ]);

        $rental = $movement->originDocument;

        if ($rental === null || $rental->type !== CommercialDocumentType::Rental) {
            return [];
        }

        $partnerId = $rental->customer?->partner_id;

        if (! filled($partnerId)) {
            return [];
        }

        $branchId = $movement->branch_id ?? $rental->branch_id;

        $batches = $this->buildItemBatches($movement->items, $grouping);

        if ($batches === []) {
            return [];
        }

        $created = [];

        foreach ($batches as $batch) {
            $movementItemId = $batch['movement_item_id'];
            $generatedFrom = [
                'source' => $source,
                'movement_id' => $movement->id,
                'grouping' => $grouping,
                'movement_item_id' => $movementItemId,
            ];

            if ($this->findExistingGeneratedOrder($movement->id, $generatedFrom) !== null) {
                continue;
            }

            $equipments = $this->equipmentsFromItems($batch['items']);

            if ($equipments === []) {
                continue;
            }

            $rentalNumber = $rental->number ?? $rental->id;
            $movementRef = $movement->number ?? $movement->id;
            $notes = sprintf(
                'O.S. gerada a partir do %s da locação %s (movimento %s).',
                $movementLabel,
                $rentalNumber,
                $movementRef,
            );

            $order = $this->serviceOrderService->create([
                'branch_id' => $branchId,
                'partner_id' => $partnerId,
                'parent_id' => $movement->id,
                'equipment_source' => 'rental',
                'rental_id' => $rental->id,
                'maintenance_type' => $maintenanceType->value,
                'notes' => $notes,
                'equipments' => $equipments,
                'metadata' => [
                    'generated_from' => $generatedFrom,
                ],
            ]);

            $created[] = $order;
        }

        return $created;
    }

    /**
     * @param  EloquentCollection<int, CommercialDocumentItem>  $items
     * @return list<array{movement_item_id: ?string, items: EloquentCollection<int, CommercialDocumentItem>}>
     */
    private function buildItemBatches(EloquentCollection $items, string $grouping): array
    {
        if ($items->isEmpty()) {
            return [];
        }

        if ($grouping === TenantSettingService::SERVICE_ORDER_GROUPING_PER_EQUIPMENT) {
            return $items
                ->values()
                ->map(fn ($item) => [
                    'movement_item_id' => $item->id,
                    'items' => new EloquentCollection([$item]),
                ])
                ->all();
        }

        $deduped = new EloquentCollection;
        $seen = [];

        foreach ($items as $item) {
            $key = filled($item->asset_id)
                ? 'asset:'.$item->asset_id
                : 'product:'.($item->product_id ?? $item->id);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $deduped->push($item);
        }

        return [[
            'movement_item_id' => null,
            'items' => $deduped,
        ]];
    }

    /**
     * @param  EloquentCollection<int, CommercialDocumentItem>  $items
     * @return list<array<string, mixed>>
     */
    private function equipmentsFromItems(EloquentCollection $items): array
    {
        return $items
            ->map(fn ($item) => array_filter([
                'asset_id' => $item->asset_id,
                'product_id' => $item->product_id,
                'name' => $item->product?->name,
            ], fn ($value) => filled($value)))
            ->filter(fn (array $equipment) => $equipment !== [])
            ->values()
            ->all();
    }

    /**
     * @param  array{source: string, movement_id: string, grouping: string, movement_item_id: ?string}  $generatedFrom
     */
    private function findExistingGeneratedOrder(string $parentMovementId, array $generatedFrom): ?CommercialDocument
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $parentMovementId)
            ->get()
            ->first(function (CommercialDocument $order) use ($generatedFrom) {
                $existing = $order->metadata['generated_from'] ?? null;

                if (! is_array($existing)) {
                    return false;
                }

                return ($existing['grouping'] ?? null) === $generatedFrom['grouping']
                    && ($existing['movement_item_id'] ?? null) === $generatedFrom['movement_item_id'];
            });
    }

    private function assertManualMode(string $mode, string $movementLabel): void
    {
        if ($mode === TenantSettingService::SERVICE_ORDER_MODE_OFF) {
            throw ValidationException::withMessages([
                'service_order' => 'A geração de ordem de serviço em '.$movementLabel.' está desabilitada nas configurações.',
            ]);
        }

        if ($mode !== TenantSettingService::SERVICE_ORDER_MODE_MANUAL) {
            throw ValidationException::withMessages([
                'service_order' => 'A geração manual de ordem de serviço não está habilitada para '.$movementLabel.'.',
            ]);
        }
    }

    /**
     * @return list<array{id: string, number: ?string}>
     */
    public function listGeneratedOrders(CommercialDocument $movement): array
    {
        return CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->where('parent_id', $movement->id)
            ->orderBy('number')
            ->get(['id', 'number'])
            ->map(fn (CommercialDocument $order) => [
                'id' => $order->id,
                'number' => $order->number,
            ])
            ->values()
            ->all();
    }

    public function canGenerateManually(string $movementKind): bool
    {
        $settings = $this->tenantSettings->logisticsServiceOrderSettings();

        return match ($movementKind) {
            'shipment' => $settings['shipment_mode'] === TenantSettingService::SERVICE_ORDER_MODE_MANUAL,
            'rental_return' => $settings['rental_return_mode'] === TenantSettingService::SERVICE_ORDER_MODE_MANUAL,
            default => false,
        };
    }

    public function hasPendingManualGeneration(CommercialDocument $movement, string $movementKind): bool
    {
        if (! $this->canGenerateManually($movementKind)) {
            return false;
        }

        $settings = $this->tenantSettings->logisticsServiceOrderSettings();
        $grouping = $movementKind === 'shipment'
            ? $settings['shipment_grouping']
            : $settings['rental_return_grouping'];

        $movement->loadMissing('items');
        $batches = $this->buildItemBatches($movement->items, $grouping);
        $source = $movementKind === 'shipment' ? 'shipment' : 'rental_return';

        foreach ($batches as $batch) {
            $generatedFrom = [
                'source' => $source,
                'movement_id' => $movement->id,
                'grouping' => $grouping,
                'movement_item_id' => $batch['movement_item_id'],
            ];

            if ($this->findExistingGeneratedOrder($movement->id, $generatedFrom) === null) {
                return true;
            }
        }

        return false;
    }
}
