<?php

namespace App\Support\Export;

use App\Enums\CommercialDocumentType;
use App\Models\BankSlip;
use App\Models\ConstrutorPage;
use App\Models\FinancialSettlement;
use App\Models\FiscalDocument;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\PrintLayout;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Models\SlaPolicy;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Stock\StockService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FinancialSettlementTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\OperationalCommitmentTqlFields;
use App\Support\Tql\PrintLayoutTqlFields;
use App\Support\Tql\ReturnEntryTqlFields;
use App\Support\Tql\ShipmentTqlFields;
use App\Support\Tql\SlaPolicyTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use App\Support\Tql\StockMovementTqlFields;
use App\Support\Tql\TenantTqlFields;
use App\Support\Tql\TqlRelationValues;
use App\Support\Tql\UserTqlFields;
use App\Support\Tql\WebhookTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class ModuleListExportRegistrar
{
    public static function register(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        self::registerCommercialDocuments($registry, $tql);
        self::registerOperationEntities($registry, $tql);
        self::registerFinancialEntities($registry, $tql);
        self::registerFiscalEntities($registry, $tql);
        self::registerStockEntities($registry, $tql);
        self::registerSettingsEntities($registry, $tql);
        self::registerPlatformEntities($registry, $tql);
        self::registerConstrutor($registry, $tql);
    }

    /**
     * @return list<array{key: string, type: CommercialDocumentType, title: string, filename: string, route: string, columns: array<int, array{key: string, label: string}>}>
     */
    public static function commercialDocumentExportDefinitions(): array
    {
        $partyLabels = array_merge(CommercialDocumentTqlFields::labels(), [
            'customer' => 'Cliente',
            'supplier' => 'Fornecedor',
            'salesperson' => 'Vendedor',
        ]);

        return [
            [
                'key' => 'commercial-quotations',
                'type' => CommercialDocumentType::Quotation,
                'title' => 'Orçamentos',
                'filename' => 'orcamentos',
                'route' => 'commercial.quotations.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'salesperson', 'sales_channel', 'status', 'branch',
                    'subtotal', 'discount', 'total', 'issue_date', 'valid_until', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'commercial-proposals',
                'type' => CommercialDocumentType::Proposal,
                'title' => 'Propostas',
                'filename' => 'propostas',
                'route' => 'commercial.proposals.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'salesperson', 'sales_channel', 'status', 'branch',
                    'subtotal', 'discount', 'total', 'issue_date', 'valid_until', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'commercial-negotiations',
                'type' => CommercialDocumentType::Negotiation,
                'title' => 'Negociações',
                'filename' => 'negociacoes',
                'route' => 'commercial.negotiations.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'salesperson', 'sales_channel', 'status', 'branch',
                    'subtotal', 'discount', 'total', 'issue_date', 'valid_until', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'commercial-rentals',
                'type' => CommercialDocumentType::Rental,
                'title' => 'Locações',
                'filename' => 'locacoes',
                'route' => 'commercial.rentals.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'salesperson', 'sales_channel', 'status', 'branch',
                    'subtotal', 'discount', 'total', 'issue_date', 'start_date', 'end_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-sales',
                'type' => CommercialDocumentType::Sale,
                'title' => 'Vendas',
                'filename' => 'vendas',
                'route' => 'operation.sales.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'salesperson', 'sales_channel', 'status', 'branch',
                    'subtotal', 'discount', 'total', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-purchases',
                'type' => CommercialDocumentType::PurchaseOrder,
                'title' => 'Compras',
                'filename' => 'compras',
                'route' => 'operation.purchases.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'supplier', 'status', 'branch', 'warehouse',
                    'subtotal', 'discount', 'total', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-purchase-quotes',
                'type' => CommercialDocumentType::PurchaseQuote,
                'title' => 'Cotações de compra',
                'filename' => 'cotacoes-de-compra',
                'route' => 'operation.purchase-quotes.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'supplier', 'status', 'branch', 'total', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-service-orders',
                'type' => CommercialDocumentType::ServiceOrder,
                'title' => 'Ordens de serviço',
                'filename' => 'ordens-de-servico',
                'route' => 'operation.service-orders.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'status', 'branch', 'total', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-tickets',
                'type' => CommercialDocumentType::Ticket,
                'title' => 'Chamados',
                'filename' => 'chamados',
                'route' => 'operation.tickets.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'status', 'branch', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'operation-returns',
                'type' => CommercialDocumentType::SaleReturn,
                'title' => 'Devoluções de venda',
                'filename' => 'devolucoes-de-venda',
                'route' => 'operation.returns.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'status', 'branch', 'total', 'issue_date', 'created_at',
                ], $partyLabels),
            ],
            [
                'key' => 'fiscal-contracts',
                'type' => CommercialDocumentType::Rental,
                'title' => 'Contratos',
                'filename' => 'contratos',
                'route' => 'fiscal.contracts.export',
                'columns' => ListExportColumns::fromLabels([
                    'number', 'customer', 'status', 'branch', 'total', 'start_date', 'end_date', 'created_at',
                ], $partyLabels),
            ],
        ];
    }

    private static function registerCommercialDocuments(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        foreach (self::commercialDocumentExportDefinitions() as $definition) {
            $registry->register(
                $definition['key'],
                new CommercialDocumentListExportHandler(
                    documentType: $definition['type'],
                    key: $definition['key'],
                    title: $definition['title'],
                    filenamePrefix: $definition['filename'],
                    permission: 'commercial.documents.view',
                    columns: $definition['columns'],
                    tql: $tql,
                ),
                $definition['route'],
            );
        }
    }

    private static function registerOperationEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $shipmentLabels = ShipmentTqlFields::labels();
        $registry->register(
            'operation-shipments',
            new ConfigurableCatalogExportHandler(
                key: 'operation-shipments',
                title: 'Envios',
                filenamePrefix: 'envios',
                permission: 'commercial.documents.view',
                modelClass: Shipment::class,
                columns: ListExportColumns::fromLabels([
                    'status', 'document', 'warehouse', 'branch', 'carrier', 'scheduled_date', 'shipped_at', 'created_at',
                ], $shipmentLabels),
                tqlFields: fn () => TqlRelationValues::enrichShipmentFields(ShipmentTqlFields::definitions()),
                tql: $tql,
                searchColumns: ['notes'],
                queryConfigurator: fn (Builder $query) => $query->with([
                    'document:id,number',
                    'warehouse:id,name',
                    'branch:id,name',
                    'carrier',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'document' => (string) ($record->document?->number ?? ''),
                    'warehouse' => (string) ($record->warehouse?->name ?? ''),
                    'branch' => (string) ($record->branch?->name ?? ''),
                    'carrier' => (string) ($record->carrier?->name ?? ''),
                    'shipped_at' => $record->occurred_at?->format('d/m/Y H:i') ?? '',
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'operation.shipments.export',
        );

        $returnLabels = ReturnEntryTqlFields::labels();
        $registry->register(
            'operation-rental-returns',
            new ConfigurableCatalogExportHandler(
                key: 'operation-rental-returns',
                title: 'Retornos de locação',
                filenamePrefix: 'retornos-de-locacao',
                permission: 'commercial.documents.view',
                modelClass: ReturnEntry::class,
                columns: ListExportColumns::fromLabels([
                    'status', 'document', 'shipment', 'warehouse', 'returned_at', 'created_at',
                ], $returnLabels),
                tqlFields: fn () => TqlRelationValues::enrichReturnEntryFields(ReturnEntryTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'document:id,number',
                    'shipment:id,commercial_document_id',
                    'warehouse:id,name',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'document' => (string) ($record->document?->number ?? ''),
                    'shipment' => (string) ($record->shipment?->id ?? ''),
                    'warehouse' => (string) ($record->warehouse?->name ?? ''),
                    'returned_at' => $record->occurred_at?->format('d/m/Y H:i') ?? '',
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'operation.rental-returns.export',
        );

        $commitmentLabels = OperationalCommitmentTqlFields::labels();
        $registry->register(
            'operation-commitments',
            new ConfigurableCatalogExportHandler(
                key: 'operation-commitments',
                title: 'Reservas',
                filenamePrefix: 'reservas',
                permission: 'commercial.documents.view',
                modelClass: OperationalCommitment::class,
                columns: ListExportColumns::fromLabels([
                    'status', 'commitment_type', 'document', 'product', 'asset', 'start_date', 'end_date', 'quantity', 'created_at',
                ], $commitmentLabels),
                tqlFields: fn () => TqlRelationValues::enrichCommitmentFields(OperationalCommitmentTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'document:id,number',
                    'product:id,name',
                    'asset:id,serial_number',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'document' => (string) ($record->document?->number ?? ''),
                    'product' => (string) ($record->product?->name ?? ''),
                    'asset' => (string) ($record->asset?->serial_number ?? $record->asset?->id ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'operation.commitments.export',
        );

        $inspectionLabels = InspectionTqlFields::labels();
        $registry->register(
            'operation-inspections',
            new ConfigurableCatalogExportHandler(
                key: 'operation-inspections',
                title: 'Inspeções',
                filenamePrefix: 'inspecoes',
                permission: 'commercial.documents.view',
                modelClass: Inspection::class,
                columns: ListExportColumns::fromLabels([
                    'status', 'returnEntry', 'asset', 'inspector', 'inspected_at', 'created_at',
                ], $inspectionLabels),
                tqlFields: fn () => TqlRelationValues::enrichInspectionFields(InspectionTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'returnEntry.document:id,number',
                    'asset:id,serial_number',
                    'inspector:id,name',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'returnEntry' => (string) ($record->returnEntry?->document?->number ?? $record->returnEntry?->id ?? ''),
                    'asset' => (string) ($record->asset?->serial_number ?? $record->asset_label ?? ''),
                    'inspector' => (string) ($record->inspector?->name ?? $record->inspector_name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'operation.inspections.export',
        );
    }

    private static function registerFinancialEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $settlementLabels = FinancialSettlementTqlFields::labels();
        $registry->register(
            'financial-settlements',
            new ConfigurableCatalogExportHandler(
                key: 'financial-settlements',
                title: 'Baixas financeiras',
                filenamePrefix: 'baixas-financeiras',
                permission: 'financial.titles.view',
                modelClass: FinancialSettlement::class,
                columns: ListExportColumns::fromLabels([
                    'title', 'financial_account', 'payment_method', 'amount', 'settled_at', 'created_at',
                ], $settlementLabels),
                tqlFields: fn () => TqlRelationValues::enrichFinancialSettlementFields(FinancialSettlementTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'title:id,description',
                    'financialAccount:id,name',
                    'paymentMethod:id,name',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'title' => (string) ($record->title?->description ?? ''),
                    'financial_account' => (string) ($record->financialAccount?->name ?? ''),
                    'payment_method' => (string) ($record->paymentMethod?->name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'settled_at',
                defaultOrderDirection: 'desc',
            ),
            'financial.settlements.export',
        );

        $registry->register(
            'financial-boletos',
            new ConfigurableCatalogExportHandler(
                key: 'financial-boletos',
                title: 'Boletos',
                filenamePrefix: 'boletos',
                permission: 'financial.titles.view',
                modelClass: BankSlip::class,
                columns: [
                    ['key' => 'our_number', 'label' => 'Nosso número'],
                    ['key' => 'title', 'label' => 'Título'],
                    ['key' => 'partner', 'label' => 'Cliente'],
                    ['key' => 'due_date', 'label' => 'Vencimento'],
                    ['key' => 'amount', 'label' => 'Valor'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'bank', 'label' => 'Banco'],
                ],
                tqlFields: [],
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'financialTitle:id,description,amount,due_date,partner_id',
                    'financialTitle.partner:id,name',
                    'financialAccount:id,name,bank_code',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'our_number' => (string) ($record->our_number ?? ''),
                    'title' => (string) ($record->financialTitle?->description ?? ''),
                    'partner' => (string) ($record->financialTitle?->partner?->name ?? ''),
                    'due_date' => $record->financialTitle?->due_date?->format('d/m/Y') ?? '',
                    'amount' => $record->financialTitle?->amount !== null
                        ? number_format((float) $record->financialTitle->amount, 2, ',', '.')
                        : '',
                    'bank' => (string) ($record->financialAccount?->bank_code ?? ''),
                    'status' => $record->status instanceof \BackedEnum
                        ? (method_exists($record->status, 'label') ? (string) $record->status->label() : (string) $record->status->value)
                        : (string) ($record->status ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'financial.boletos.export',
        );
    }

    private static function registerFiscalEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $labels = FiscalDocumentTqlFields::labels();
        $registry->register(
            'fiscal-documents',
            new ConfigurableCatalogExportHandler(
                key: 'fiscal-documents',
                title: 'Documentos fiscais',
                filenamePrefix: 'documentos-fiscais',
                permission: 'fiscal.documents.view',
                modelClass: FiscalDocument::class,
                columns: ListExportColumns::fromLabels([
                    'number', 'type', 'status', 'partner', 'branch', 'issue_date', 'subtotal', 'tax_total', 'total', 'created_at',
                ], $labels),
                tqlFields: fn () => TqlRelationValues::enrichFiscalDocumentFields(FiscalDocumentTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with([
                    'partner:id,name',
                    'branch:id,name',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'partner' => (string) ($record->partner?->name ?? ''),
                    'branch' => (string) ($record->branch?->name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'fiscal.documents.export',
        );
    }

    private static function registerStockEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $balanceLabels = StockBalanceTqlFields::labels();
        $registry->register(
            'stock-balances',
            new ConfigurableCatalogExportHandler(
                key: 'stock-balances',
                title: 'Saldos de estoque',
                filenamePrefix: 'saldos-de-estoque',
                permission: 'stock.view',
                modelClass: StockBalance::class,
                columns: ListExportColumns::fromLabels([
                    'product', 'warehouse', 'quantity', 'reserved_quantity', 'updated_at',
                ], $balanceLabels),
                tqlFields: fn () => TqlRelationValues::enrichStockBalanceFields(StockBalanceTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->with(['product:id,name,sku', 'warehouse:id,name']),
                postFilterConfigurator: fn (Builder $query, Request $request, array $filterValues) => app(StockService::class)
                    ->applyProductSearch($query, $request->input('search')),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'product' => (string) ($record->product?->name ?? ''),
                    'warehouse' => (string) ($record->warehouse?->name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'product_id',
            ),
            'stock.export',
        );

        $movementLabels = StockMovementTqlFields::labels();
        $registry->register(
            'stock-movements',
            new ConfigurableCatalogExportHandler(
                key: 'stock-movements',
                title: 'Movimentações de estoque',
                filenamePrefix: 'movimentacoes-de-estoque',
                permission: 'stock.view',
                modelClass: StockMovement::class,
                columns: ListExportColumns::fromLabels([
                    'track', 'type', 'product', 'asset', 'warehouse', 'destinationWarehouse', 'quantity', 'balance_after', 'created_at',
                ], $movementLabels),
                tqlFields: fn () => TqlRelationValues::enrichStockMovementFields(StockMovementTqlFields::definitions()),
                tql: $tql,
                searchColumns: ['notes'],
                queryConfigurator: fn (Builder $query) => $query->with([
                    'product:id,name',
                    'asset:id,serial_number',
                    'warehouse:id,name',
                    'destinationWarehouse:id,name',
                ]),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'product' => (string) ($record->product?->name ?? ''),
                    'asset' => (string) ($record->asset?->serial_number ?? ''),
                    'warehouse' => (string) ($record->warehouse?->name ?? ''),
                    'destinationWarehouse' => (string) ($record->destinationWarehouse?->name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'stock.movements.export',
        );

        $registry->register(
            'stock-transfers',
            new ConfigurableCatalogExportHandler(
                key: 'stock-transfers',
                title: 'Transferências de estoque',
                filenamePrefix: 'transferencias-de-estoque',
                permission: 'stock.view',
                modelClass: StockMovement::class,
                columns: ListExportColumns::fromLabels([
                    'product', 'warehouse', 'destinationWarehouse', 'quantity', 'created_at',
                ], $movementLabels),
                tqlFields: fn () => TqlRelationValues::enrichStockMovementFields(StockMovementTqlFields::definitions()),
                tql: $tql,
                queryConfigurator: fn (Builder $query) => $query->transfers()->with([
                    'product:id,name',
                    'warehouse:id,name',
                    'destinationWarehouse:id,name',
                ]),
                postFilterConfigurator: fn (Builder $query, Request $request, array $filterValues) => app(StockService::class)
                    ->applyProductSearch($query, $request->input('search')),
                cellMapper: fn (object $record, string $key) => match ($key) {
                    'product' => (string) ($record->product?->name ?? ''),
                    'warehouse' => (string) ($record->warehouse?->name ?? ''),
                    'destinationWarehouse' => (string) ($record->destinationWarehouse?->name ?? ''),
                    default => '',
                },
                defaultOrderColumn: 'created_at',
                defaultOrderDirection: 'desc',
            ),
            'stock.transfers.export',
        );
    }

    private static function registerSettingsEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $registry->register(
            'settings-print-layouts',
            new ConfigurableCatalogExportHandler(
                key: 'settings-print-layouts',
                title: 'Layouts de impressão',
                filenamePrefix: 'layouts-de-impressao',
                permission: null,
                modelClass: PrintLayout::class,
                columns: ListExportColumns::fromLabels([
                    'name', 'document_type', 'paper_preset', 'active', 'is_default', 'created_at',
                ], PrintLayoutTqlFields::labels()),
                tqlFields: fn () => PrintLayoutTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name'],
            ),
            'settings.print-layouts.export',
        );

        $registry->register(
            'settings-sla-policies',
            new ConfigurableCatalogExportHandler(
                key: 'settings-sla-policies',
                title: 'Políticas de SLA',
                filenamePrefix: 'politicas-de-sla',
                permission: null,
                modelClass: SlaPolicy::class,
                columns: ListExportColumns::fromLabels([
                    'name', 'is_default', 'pause_on_waiting', 'use_business_hours', 'created_at',
                ], SlaPolicyTqlFields::labels()),
                tqlFields: fn () => SlaPolicyTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name'],
            ),
            'settings.sla-policies.export',
        );

        $registry->register(
            'settings-users',
            new ConfigurableCatalogExportHandler(
                key: 'settings-users',
                title: 'Usuários',
                filenamePrefix: 'usuarios',
                permission: 'settings.users.manage',
                modelClass: User::class,
                columns: array_merge(
                    ListExportColumns::fromLabels(['name', 'email', 'created_at'], UserTqlFields::labels()),
                    [['key' => 'roles', 'label' => 'Perfil']],
                ),
                tqlFields: fn () => UserTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'email'],
                queryConfigurator: fn (Builder $query) => $query->with('roles'),
                cellMapper: fn (object $record, string $key) => $key === 'roles'
                    ? $record->roles
                        ->map(fn ($role) => $role->displayLabel())
                        ->join(', ')
                    : '',
            ),
            'settings.users.export',
        );
    }

    private static function registerPlatformEntities(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $registry->register(
            'platform-webhooks',
            new ConfigurableCatalogExportHandler(
                key: 'platform-webhooks',
                title: 'Webhooks',
                filenamePrefix: 'webhooks',
                permission: null,
                modelClass: Webhook::class,
                columns: ListExportColumns::fromLabels([
                    'url', 'event', 'active', 'last_triggered_at', 'created_at',
                ], WebhookTqlFields::labels()),
                tqlFields: fn () => WebhookTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['url', 'event'],
            ),
            'platform.webhooks.export',
        );

        $registry->register(
            'platform-tenants',
            new ConfigurableCatalogExportHandler(
                key: 'platform-tenants',
                title: 'Empresas',
                filenamePrefix: 'empresas',
                permission: null,
                modelClass: Tenant::class,
                columns: ListExportColumns::fromLabels([
                    'name', 'trade_name', 'id', 'person_type', 'document', 'email', 'provision_status', 'created_at',
                ], TenantTqlFields::labels()),
                tqlFields: fn () => TenantTqlFields::definitions(),
                tql: $tql,
                searchColumns: ['name', 'trade_name', 'document', 'email'],
                defaultOrderColumn: 'name',
            ),
            'platform.tenants.export',
        );
    }

    private static function registerConstrutor(CatalogListExportRegistry $registry, SimpleFieldQlService $tql): void
    {
        $registry->register(
            'construtor-pages',
            new ConfigurableCatalogExportHandler(
                key: 'construtor-pages',
                title: 'Telas Construtor',
                filenamePrefix: 'telas-construtor',
                permission: null,
                modelClass: ConstrutorPage::class,
                columns: [
                    ['key' => 'name', 'label' => 'Tela'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'menu_section', 'label' => 'Menu'],
                    ['key' => 'menu_label', 'label' => 'Rótulo no menu'],
                    ['key' => 'updated_at', 'label' => 'Atualizado em'],
                ],
                tqlFields: [],
                tql: $tql,
                searchColumns: ['name', 'menu_section', 'menu_label'],
                defaultOrderColumn: 'name',
            ),
            'construtor.export',
        );
    }
}
