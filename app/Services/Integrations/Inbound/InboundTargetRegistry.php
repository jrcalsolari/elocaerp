<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\PartnerRoleKind;
use App\Http\Requests\Commercial\StoreCommercialDocumentRequest;
use App\Http\Requests\Operation\StorePurchaseRequest;
use App\Http\Requests\Operation\StoreSaleRequest;
use App\Http\Requests\Operation\StoreServiceOrderRequest;
use App\Http\Requests\Operation\UpdatePurchaseRequest;
use App\Http\Requests\Operation\UpdateServiceOrderRequest;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Commercial\QuotationService;
use App\Services\Commercial\RentalService;
use App\Services\Integrations\Inbound\Targets\CommercialDocumentTarget;
use App\Services\Integrations\Inbound\Targets\FinancialTitleTarget;
use App\Services\Integrations\Inbound\Targets\InboundTarget;
use App\Services\Integrations\Inbound\Targets\PartnerRoleTarget;
use App\Services\Integrations\Inbound\Targets\ProductTarget;
use App\Services\Integrations\Inbound\Targets\ServiceTarget;
use App\Services\Operation\PurchaseService;
use App\Services\Operation\SaleService;
use App\Services\Operation\ServiceOrderService;
use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo dos destinos curados aceitos pelos webhooks de entrada.
 */
class InboundTargetRegistry
{
    /** @var array<string, InboundTarget>|null */
    private ?array $targets = null;

    /**
     * @return array<string, InboundTarget>
     */
    public function all(): array
    {
        if ($this->targets !== null) {
            return $this->targets;
        }

        $targets = [];

        foreach ([PartnerRoleKind::Client, PartnerRoleKind::Lead, PartnerRoleKind::Supplier, PartnerRoleKind::Carrier, PartnerRoleKind::Representative, PartnerRoleKind::Employee] as $role) {
            $targets[] = new PartnerRoleTarget($role);
        }

        $targets[] = new ProductTarget;
        $targets[] = new ServiceTarget;
        array_push($targets, ...$this->commercialTargets());
        $targets[] = new FinancialTitleTarget(FinancialTitleType::Receivable);
        $targets[] = new FinancialTitleTarget(FinancialTitleType::Payable);

        $this->targets = [];
        foreach ($targets as $target) {
            if ($target->isAvailable()) {
                $this->targets[$target->key()] = $target;
            }
        }

        return $this->targets;
    }

    public function find(?string $key): ?InboundTarget
    {
        return $key !== null ? ($this->all()[$key] ?? null) : null;
    }

    public function has(?string $key): bool
    {
        return $this->find($key) !== null;
    }

    /**
     * @return list<array{key: string, label: string, icon: string, group: string, description: string}>
     */
    public function options(?User $user = null): array
    {
        return array_values(array_map(fn (InboundTarget $target) => [
            'key' => $target->key(),
            'label' => $target->label(),
            'icon' => $target->icon(),
            'group' => $target->group(),
            'description' => $target->description(),
            'allowed' => $user === null || $user->can($target->permission()),
        ], $this->all()));
    }

    /**
     * @return list<InboundTarget>
     */
    private function commercialTargets(): array
    {
        return [
            new CommercialDocumentTarget(
                key: 'sale',
                label: 'Venda',
                icon: 'cart-shopping',
                description: 'Pedidos pagos de loja virtual ou marketplace, com itens.',
                entityType: EntityType::Sale,
                storeRequest: StoreSaleRequest::class,
                updateRequest: StoreSaleRequest::class,
                creator: fn (array $data): Model => app(SaleService::class)->create($data),
                updater: fn (Model $record, array $data): Model => $this->asDocument($record, fn (CommercialDocument $doc) => app(SaleService::class)->update($doc, $data)),
                indexRoute: 'operation.sales.index',
                permission: 'commercial.sales.create',
                essential: ['partner_id', 'issue_date', 'warehouse_id', 'notes', 'discount'],
                prepare: fn (array $data, ?Model $existing): array => $existing === null ? $this->withDefaultSaleLocation($data) : $data,
            ),
            new CommercialDocumentTarget(
                key: 'quotation',
                label: 'Orçamento',
                icon: 'file-signature',
                description: 'Pedidos de cotação vindos do site ou do CRM, com itens.',
                entityType: EntityType::Quotation,
                storeRequest: StoreCommercialDocumentRequest::class,
                updateRequest: StoreCommercialDocumentRequest::class,
                creator: fn (array $data): Model => app(QuotationService::class)->create($data),
                updater: fn (Model $record, array $data): Model => $this->asDocument($record, fn (CommercialDocument $doc) => app(QuotationService::class)->update($doc, $data)),
                indexRoute: 'commercial.quotations.index',
                permission: 'commercial.quotations.create',
                essential: ['partner_id', 'valid_until', 'notes', 'discount'],
                storeRouteName: 'commercial.quotations.store',
                updateRouteName: 'commercial.quotations.update',
            ),
            new CommercialDocumentTarget(
                key: 'rental',
                label: 'Locação',
                icon: 'file-contract',
                description: 'Reservas e contratos de locação vindos de portais de reserva, com itens.',
                entityType: EntityType::Rental,
                storeRequest: StoreCommercialDocumentRequest::class,
                updateRequest: StoreCommercialDocumentRequest::class,
                creator: fn (array $data): Model => app(RentalService::class)->create($data),
                updater: fn (Model $record, array $data): Model => $this->asDocument($record, fn (CommercialDocument $doc) => app(RentalService::class)->update($doc, $data)),
                indexRoute: 'commercial.rentals.index',
                permission: 'commercial.rentals.create',
                essential: ['partner_id', 'start_date', 'end_date', 'notes'],
                storeRouteName: 'commercial.rentals.store',
                updateRouteName: 'commercial.rentals.update',
            ),
            new CommercialDocumentTarget(
                key: 'purchase',
                label: 'Pedido de compra',
                icon: 'basket-shopping',
                description: 'Pedidos de compra vindos de portais de fornecedores, com itens.',
                entityType: EntityType::Purchase,
                storeRequest: StorePurchaseRequest::class,
                updateRequest: UpdatePurchaseRequest::class,
                creator: fn (array $data): Model => app(PurchaseService::class)->create($data),
                updater: fn (Model $record, array $data): Model => $this->asDocument($record, fn (CommercialDocument $doc) => app(PurchaseService::class)->update($doc, $data)),
                indexRoute: 'operation.purchases.index',
                permission: 'operation.purchases.create',
            ),
            new CommercialDocumentTarget(
                key: 'service_order',
                label: 'Ordem de serviço',
                icon: 'clipboard-list',
                description: 'Ordens de serviço abertas por help desk ou portal do cliente.',
                entityType: EntityType::ServiceOrder,
                storeRequest: StoreServiceOrderRequest::class,
                updateRequest: UpdateServiceOrderRequest::class,
                creator: fn (array $data): Model => app(ServiceOrderService::class)->create($data),
                updater: fn (Model $record, array $data): Model => $this->asDocument($record, fn (CommercialDocument $doc) => app(ServiceOrderService::class)->update($doc, $data)),
                indexRoute: 'operation.service-orders.index',
                permission: 'operation.service_orders.create',
            ),
        ];
    }

    /**
     * @param  callable(CommercialDocument): CommercialDocument  $callback
     */
    private function asDocument(Model $record, callable $callback): Model
    {
        if (! $record instanceof CommercialDocument) {
            throw new \InvalidArgumentException('Registro vinculado não é um documento comercial.');
        }

        return $callback($record);
    }

    /**
     * Mesmo padrão da tela de venda: filial principal e o primeiro depósito ativo dela, quando o de/para não informa.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultSaleLocation(array $data): array
    {
        if (blank($data['branch_id'] ?? null)) {
            $branch = Branch::query()->where('is_main', true)->value('id') ?? Branch::query()->orderBy('name')->value('id');
            if ($branch !== null) {
                $data['branch_id'] = $branch;
            }
        }

        if (blank($data['warehouse_id'] ?? null)) {
            $warehouses = Warehouse::query()->where('active', true)->orderBy('name');
            $warehouse = (clone $warehouses)->where('branch_id', $data['branch_id'] ?? null)->value('id') ?? $warehouses->value('id');
            if ($warehouse !== null) {
                $data['warehouse_id'] = $warehouse;
            }
        }

        return $data;
    }
}
