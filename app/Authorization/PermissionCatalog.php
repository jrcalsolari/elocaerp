<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Enums\CommercialDocumentType;
use App\Enums\PartnerRoleKind;
use App\Support\Activation\ActivationProductName;
use App\Support\Authorization\LegacyPermissionMigrator;
use InvalidArgumentException;

final class PermissionCatalog
{
    /**
     * @return list<array{key: string, label: string, resources: list<array{key: string, label: string, actions: list<array{key: string, label: string, legacy?: bool}>}>}>
     */
    public static function modules(): array
    {
        return self::normalizeModules(self::moduleDefinitions());
    }

    /**
     * @return list<string>
     */
    public static function partnerRoleViewPermissions(): array
    {
        return array_map(
            static fn (PartnerRoleKind $kind): string => $kind->permission('view'),
            PartnerRoleKind::cases(),
        );
    }

    /**
     * Permissões exigidas pelo mapa de rotas que ainda não constam no catálogo.
     *
     * @return list<string>
     */
    public static function routePermissionsMissingFromCatalog(): array
    {
        $path = __DIR__.'/generated/route_permissions.php';

        if (! is_file($path)) {
            return [];
        }

        /** @var array<string, string> $map */
        $map = require $path;
        $catalog = self::allPermissionNames();
        $routeOnly = array_keys(LegacyPermissionMigrator::replacementMap());
        $missing = array_diff(array_unique(array_values($map)), $catalog, $routeOnly);
        sort($missing);

        return array_values($missing);
    }

    /**
     * @param  list<array{key: string, label: string, resources: list<array{key: string, label: string, permissionPrefix: string, actions: list<array{key: string, label: string, legacy?: bool}>}>}>  $definitions
     * @return list<array{key: string, label: string, resources: list<array{key: string, label: string, permissionPrefix: string, actions: list<array{key: string, label: string, legacy?: bool}>}>}>
     */
    private static function normalizeModules(array $definitions): array
    {
        return array_map(
            static fn (array $module): array => [
                'key' => $module['key'],
                'label' => $module['label'],
                'resources' => array_map(
                    static fn (array $resource): array => [
                        'key' => $resource['key'],
                        'label' => $resource['label'],
                        'permissionPrefix' => $resource['permissionPrefix'],
                        'actions' => $resource['actions'],
                    ],
                    $module['resources'],
                ),
            ],
            $definitions,
        );
    }

    /**
     * @return list<string>
     */
    public static function allPermissionNames(): array
    {
        $names = [];

        foreach (self::moduleDefinitions() as $module) {
            foreach ($module['resources'] as $resource) {
                $prefix = $resource['permissionPrefix'];

                foreach ($resource['actions'] as $action) {
                    $names[] = $prefix.'.'.$action['key'];
                }
            }
        }

        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * @return array<string, array{label: string, description: string, module_key: string, view_permission: string}>
     */
    public static function notificationEvents(): array
    {
        return [
            'partner.created' => [
                'label' => 'Parceiro criado',
                'description' => 'Disparado quando um novo parceiro é cadastrado.',
                'module_key' => 'cadastros',
                'view_permission' => 'partners.clients.view',
            ],
            'commercial.quotation.approved' => [
                'label' => 'Orçamento aprovado',
                'description' => 'Disparado quando um orçamento comercial é aprovado.',
                'module_key' => 'comercial',
                'view_permission' => 'commercial.quotations.view',
            ],
            'commercial.rental.approved' => [
                'label' => 'Locação aprovada',
                'description' => 'Disparado quando uma locação é aprovada.',
                'module_key' => 'comercial',
                'view_permission' => 'commercial.rentals.view',
            ],
            'commercial.rental.invoiced' => [
                'label' => 'Locação faturada',
                'description' => 'Disparado quando uma locação é faturada.',
                'module_key' => 'comercial',
                'view_permission' => 'commercial.rentals.view',
            ],
            'commercial.sale.approved' => [
                'label' => 'Venda aprovada',
                'description' => 'Disparado quando uma venda é aprovada.',
                'module_key' => 'comercial',
                'view_permission' => 'commercial.sales.view',
            ],
            'commercial.sale.invoiced' => [
                'label' => 'Venda faturada',
                'description' => 'Disparado quando uma venda é faturada.',
                'module_key' => 'comercial',
                'view_permission' => 'commercial.sales.view',
            ],
            'operation.shipment.created' => [
                'label' => 'Envio registrado',
                'description' => 'Disparado quando um envio operacional é criado.',
                'module_key' => 'operacao',
                'view_permission' => 'operation.shipments.view',
            ],
            'operation.rental_return.created' => [
                'label' => 'Retorno de locação registrado',
                'description' => 'Disparado quando um retorno de locação é criado.',
                'module_key' => 'operacao',
                'view_permission' => 'operation.rental_returns.view',
            ],
            'ticket.created' => [
                'label' => 'Chamado aberto',
                'description' => 'Disparado quando um chamado de atendimento é criado.',
                'module_key' => 'atendimento',
                'view_permission' => 'tickets.view',
            ],
            'financial.title.settled' => [
                'label' => 'Título quitado',
                'description' => 'Disparado quando um título financeiro é baixado ou quitado.',
                'module_key' => 'financeiro',
                'view_permission' => 'financial.titles.view',
            ],
            'financial.title.overdue' => [
                'label' => 'Título vencido',
                'description' => 'Disparado quando um título financeiro entra em atraso.',
                'module_key' => 'financeiro',
                'view_permission' => 'financial.titles.view',
            ],
            'fiscal.document.authorized' => [
                'label' => 'Documento fiscal autorizado',
                'description' => 'Disparado quando a SEFAZ autoriza um documento fiscal.',
                'module_key' => 'fiscal',
                'view_permission' => 'fiscal.documents.view',
            ],
            'automation.agent.delivery' => [
                'label' => 'Resumo de agente (só apontar)',
                'description' => 'Entrega do resumo quando um agente em modo Só apontar conclui uma execução.',
                'module_key' => 'automation',
                'view_permission' => 'automation.agents.view',
            ],
            'automation.notify.owner' => [
                'label' => 'Aviso de automação — responsável',
                'description' => 'Aviso in-app ou e-mail do passo Aviso em fluxos automatizados (responsável).',
                'module_key' => 'automation',
                'view_permission' => 'automation.agents.view',
            ],
            'automation.notify.team' => [
                'label' => 'Aviso de automação — time',
                'description' => 'Aviso in-app ou e-mail do passo Aviso em fluxos automatizados (time).',
                'module_key' => 'automation',
                'view_permission' => 'automation.agents.view',
            ],
            'automation.notify.commercial' => [
                'label' => 'Aviso de automação — comercial',
                'description' => 'Aviso in-app ou e-mail do passo Aviso em fluxos automatizados (comercial).',
                'module_key' => 'automation',
                'view_permission' => 'automation.agents.view',
            ],
            'automation.notify.fiscal' => [
                'label' => 'Aviso de automação — fiscal',
                'description' => 'Aviso in-app ou e-mail do passo Aviso em fluxos automatizados (fiscal).',
                'module_key' => 'automation',
                'view_permission' => 'automation.agents.view',
            ],
        ];
    }

    /**
     * Eventos exibidos em telas de usuário.
     *
     * @return array<string, array{label: string, description: string, module_key: string, view_permission: string}>
     */
    public static function userFacingNotificationEvents(): array
    {
        return self::notificationEvents();
    }

    /**
     * Rotas do sidebar (`routeTabs.js`) → permissão mínima de visualização (string ou qualquer uma da lista).
     *
     * @return array<string, string|list<string>>
     */
    public static function sidebarViewPermissions(): array
    {
        $partnerRoutes = [
            'partners.index',
            'partners.leads.index',
            'partners.clients.index',
            'partners.suppliers.index',
            'partners.carriers.index',
            'partners.employees.index',
            'partners.representatives.index',
        ];

        $map = [
            'cockpit.index' => 'cockpit.view',
            'dashboard' => 'cockpit.view',
            'products.index' => 'products.view',
            'products.equipments.index' => 'products.equipments.view',
            'settings.product-units.index' => 'settings.product_units.view',
            'settings.product-labels.index' => 'settings.product_labels.view',
            'commercial.price-tables.index' => 'commercial.price_tables.view',
            'services.index' => 'services.view',
            'fiscal.service-activities.index' => 'fiscal.service_activities.view',
            'branches.index' => 'branches.view',
            'settings.warehouses.index' => 'settings.warehouses.view',
            'fiscal.tax-groups.index' => 'fiscal.tax_groups.view',
            'fiscal.ncms.index' => 'fiscal.ncms.view',
            'fiscal.operation-natures.index' => 'fiscal.operation_natures.view',
            'fiscal.interstate-rates.index' => 'fiscal.interstate_rates.view',
            'fiscal.contract-templates.index' => 'fiscal.contract_templates.view',
            'settings.chart-of-accounts.index' => 'settings.chart_of_accounts.view',
            'settings.cost-centers.index' => 'settings.cost_centers.view',
            'settings.payment-methods.index' => 'settings.payment_methods.view',
            'settings.financial-accounts.index' => 'settings.financial_accounts.view',
            'settings.contact-types.index' => 'settings.contact_types.view',
            'settings.address-types.index' => 'settings.address_types.view',
            'settings.partner-origins.index' => 'settings.partner_origins.view',
            'settings.partner-classifications.index' => 'settings.partner_classifications.view',
            'settings.sales-channels.index' => 'settings.sales_channels.view',
            'settings.pdv-registers.index' => 'settings.pdv_registers.view',
            'settings.pdv-scales.index' => 'settings.pdv_scales.view',
            'settings.pdv-settings.index' => 'settings.pdv_settings.view',
            'settings.custom-fields.index' => 'settings.custom_fields.view',
            'settings.form-required-fields.index' => 'settings.form_required_fields.view',
            'settings.form-field-defaults.index' => 'settings.form_field_defaults.view',
            'automation.agents.index' => 'automation.agents.view',
            'automation.flows.index' => 'automation.flows.view',
            'automation.connections.index' => 'automation.connections.view',
            'settings.statuses.index' => 'settings.statuses.view',
            'commercial.quotations.index' => 'commercial.quotations.view',
            'commercial.rentals.index' => 'commercial.rentals.view',
            'commercial.documents.index' => 'commercial.rentals.view',
            'availability.index' => 'availability.view',
            'availability.calendar' => 'availability.view',
            'operation.sales.index' => 'commercial.sales.view',
            'operation.returns.index' => 'operation.returns.view',
            'platform.pdv.index' => 'pdv.open',
            'operation.commitments.index' => 'operation.commitments.view',
            'operation.shipments.index' => 'operation.shipments.view',
            'operation.rental-returns.index' => 'operation.rental_returns.view',
            'operation.inspections.index' => 'operation.inspections.view',
            'operation.service-orders.index' => 'operation.service_orders.view',
            'stock.index' => 'stock.view',
            'stock.movements.index' => 'stock.view',
            'stock.transfers.index' => 'stock.transfer',
            'operation.purchase-quotes.index' => 'operation.purchase_quotes.view',
            'operation.purchases.index' => 'operation.purchases.view',
            'financial.titles.receivable' => 'financial.receivables.view',
            'financial.titles.payable' => 'financial.payables.view',
            'financial.titles.index' => 'financial.titles.view',
            'financial.settlements.index' => 'financial.settlements.view',
            'financial.cash-flow.index' => 'financial.cash_flow.view',
            'financial.reports.dre' => 'financial.reports.view',
            'financial.reports.index' => 'financial.reports.view',
            'financial.boletos.index' => 'financial.boletos.view',
            'platform.bank-reconciliation.index' => 'platform.bank_reconciliation.view',
            'fiscal.documents.index' => 'fiscal.documents.view',
            'fiscal.billing.index' => 'fiscal.billing.view',
            'fiscal.contracts.index' => 'fiscal.contracts.view',
            'fiscal.reports.withholdings' => 'fiscal.reports.view',
            'fiscal.simulator.index' => 'fiscal.simulator.view',
            'operation.tickets.index' => 'tickets.view',
            'field.visits.index' => 'field.visits.view',
            'field.activity-types.index' => 'field.activity_types.view',
            'field.technicians.index' => 'field.technicians.view',
            'field.pendings.index' => 'field.pendings.view',
            'field.dispatch.calendar' => 'field.dispatch.view',
            'field.dispatch.timeline' => 'field.dispatch.view',
            'field.dispatch.map' => 'field.dispatch.view',
            'field.settings.modules' => 'field.settings.manage',
            'field.form-templates.index' => 'field.form_templates.view',
            'field.recurrences.index' => 'field.recurrences.view',
            'field.vehicles.index' => 'field.vehicles.view',
            'field.expenses.index' => 'field.expenses.view',
            'field.teams.index' => 'field.teams.view',
            'field.skills.index' => 'field.skills.view',
            'field.catalog.index' => 'field.catalog.view',
            'settings.sla-policies.index' => 'settings.sla_policies.view',
            'platform.report-hub.index' => 'platform.report_hub.view',
            'platform.tenants.index' => 'platform.tenants.view',
            'construtor.index' => 'construtor.use',
            'platform.webhooks.index' => 'platform.webhooks.view',
            'platform.inbound-webhooks.index' => 'platform.inbound_webhooks.view',
            'settings.general.index' => 'settings.general.manage',
            'settings.company-modules.index' => 'settings.general.manage',
            'settings.print-layouts.index' => 'settings.print_layouts.view',
            'settings.users.index' => 'settings.users.view',
            'commercial.proposals.index' => 'commercial.proposals.view',
            'commercial.negotiations.index' => 'commercial.negotiations.view',
        ];

        foreach ($partnerRoutes as $route) {
            $kind = PartnerRoleKind::fromIndexRoute($route);

            $map[$route] = $kind !== null
                ? $kind->permission('view')
                : self::partnerRoleViewPermissions();
        }

        ksort($map);

        return $map;
    }

    public static function commercialDocumentPermissionPrefix(string $type): string
    {
        return match ($type) {
            CommercialDocumentType::Negotiation->value => 'commercial.negotiations',
            CommercialDocumentType::Proposal->value => 'commercial.proposals',
            CommercialDocumentType::Rental->value => 'commercial.rentals',
            CommercialDocumentType::Quotation->value => 'commercial.quotations',
            CommercialDocumentType::Sale->value => 'commercial.sales',
            CommercialDocumentType::PurchaseOrder->value => 'operation.purchases',
            CommercialDocumentType::ServiceOrder->value => 'operation.service_orders',
            CommercialDocumentType::PurchaseQuote->value => 'operation.purchase_quotes',
            CommercialDocumentType::Ticket->value => 'tickets',
            CommercialDocumentType::SaleReturn->value => 'operation.returns',
            default => throw new InvalidArgumentException("Tipo de documento comercial desconhecido: {$type}"),
        };
    }

    /**
     * @return list<array{key: string, label: string, resources: list<array{key: string, label: string, permissionPrefix: string, actions: list<array{key: string, label: string, legacy?: bool}>}>}>
     */
    private static function moduleDefinitions(): array
    {
        return [
            [
                'key' => 'inicio',
                'label' => 'Início',
                'resources' => [
                    self::resource('cockpit', 'Cockpit', 'cockpit', [
                        ['key' => 'view', 'label' => 'Visualizar painel e drilldowns'],
                        ['key' => 'ai_usage', 'label' => 'Ver consumo de IA (tokens e valores)'],
                    ]),
                ],
            ],
            [
                'key' => 'cadastros',
                'label' => 'Cadastros',
                'resources' => [
                    ...self::partnerRoleResources(),
                    self::resource(
                        'products',
                        'Produtos',
                        'products',
                        self::mergeActions(
                            self::crudActions(),
                            [
                                ['key' => 'approve', 'label' => 'Transição / aprovação de patrimônio'],
                                ['key' => 'transfer', 'label' => 'Transferir equipamentos'],
                            ],
                        ),
                    ),
                    self::resource('products.equipments', 'Equipamentos', 'products.equipments', self::crudActions()),
                    self::resource(
                        'settings.product_categories',
                        'Categorias de produto',
                        'settings.product_categories',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'create', 'label' => 'Criar'],
                            ['key' => 'update', 'label' => 'Alterar'],
                        ],
                    ),
                    self::resource('services', 'Serviços', 'services', self::crudActions()),
                    self::resource(
                        'branches',
                        'Filiais',
                        'branches',
                        self::mergeActions(
                            self::crudActions(),
                            [['key' => 'certificate', 'label' => 'Certificado digital A1']],
                        ),
                    ),
                    self::resource('settings.warehouses', 'Depósitos', 'settings.warehouses', self::crudActions()),
                ],
            ],
            [
                'key' => 'comercial',
                'label' => 'Comercial',
                'resources' => [
                    self::resource(
                        'commercial.negotiations',
                        'Negociações',
                        'commercial.negotiations',
                        self::crudActions(),
                    ),
                    self::resource(
                        'commercial.proposals',
                        'Propostas',
                        'commercial.proposals',
                        self::crudActions(),
                    ),
                    self::resource(
                        'commercial.quotations',
                        'Orçamentos',
                        'commercial.quotations',
                        self::mergeActions(
                            self::crudActions(),
                            self::businessActions(['approve', 'cancel', 'print', 'convert']),
                        ),
                    ),
                    self::resource(
                        'commercial.rentals',
                        'Locações',
                        'commercial.rentals',
                        self::mergeActions(
                            self::crudActions(),
                            self::businessActions(['approve', 'cancel', 'print', 'invoice']),
                        ),
                    ),
                    self::resource(
                        'commercial.sales',
                        'Vendas',
                        'commercial.sales',
                        self::mergeActions(
                            self::crudActions(),
                            self::businessActions(['approve', 'cancel', 'print', 'invoice']),
                        ),
                    ),
                    self::resource(
                        'commercial.price_tables',
                        'Tabelas de preço',
                        'commercial.price_tables',
                        self::crudActions(),
                    ),
                    self::resource(
                        'availability',
                        'Disponibilidade',
                        'availability',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                ],
            ],
            [
                'key' => 'operacao',
                'label' => 'Operação',
                'resources' => [
                    self::resource(
                        'operation.commitments',
                        'Reservas',
                        'operation.commitments',
                        self::mergeActions(self::crudActions(), self::businessActions(['cancel'])),
                    ),
                    self::resource(
                        'operation.shipments',
                        'Envios',
                        'operation.shipments',
                        self::mergeActions(self::crudActions(), self::businessActions(['cancel', 'print'])),
                    ),
                    self::resource(
                        'operation.rental_returns',
                        'Retornos de locação',
                        'operation.rental_returns',
                        self::mergeActions(self::crudActions(), self::businessActions(['cancel', 'print'])),
                    ),
                    self::resource(
                        'operation.returns',
                        'Trocas e devoluções',
                        'operation.returns',
                        self::mergeActions(
                            self::crudActions(),
                            self::businessActions(['cancel', 'print', 'return']),
                        ),
                    ),
                    self::resource(
                        'operation.inspections',
                        'Vistorias',
                        'operation.inspections',
                        self::mergeActions(self::crudActions(), self::businessActions(['cancel', 'print'])),
                    ),
                    self::resource(
                        'operation.service_orders',
                        'Ordens de serviço',
                        'operation.service_orders',
                        self::mergeActions(
                            self::crudActions(),
                            self::businessActions(['approve', 'cancel', 'print', 'invoice']),
                        ),
                    ),
                    self::resource(
                        'operation.purchase_quotes',
                        'Cotações de compra',
                        'operation.purchase_quotes',
                        self::mergeActions(self::crudActions(), self::businessActions(['approve', 'cancel', 'print'])),
                    ),
                    self::resource(
                        'operation.purchases',
                        'Compras',
                        'operation.purchases',
                        self::mergeActions(self::crudActions(), self::businessActions(['approve', 'cancel', 'print'])),
                    ),
                ],
            ],
            [
                'key' => 'financeiro',
                'label' => 'Financeiro',
                'resources' => [
                    self::resource(
                        'financial.titles',
                        'Títulos (pagar e receber)',
                        'financial.titles',
                        self::mergeActions(self::crudActions(), [['key' => 'settle', 'label' => 'Baixar / quitar']]),
                    ),
                    self::resource(
                        'financial.receivables',
                        'Contas a receber',
                        'financial.receivables',
                        self::mergeActions(self::crudActions(), [['key' => 'settle', 'label' => 'Baixar / quitar']]),
                    ),
                    self::resource(
                        'financial.payables',
                        'Contas a pagar',
                        'financial.payables',
                        self::mergeActions(self::crudActions(), [['key' => 'settle', 'label' => 'Baixar / quitar']]),
                    ),
                    self::resource(
                        'financial.settlements',
                        'Baixas',
                        'financial.settlements',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'create', 'label' => 'Registrar'],
                            ['key' => 'settle', 'label' => 'Baixar título (ação direta)'],
                            ['key' => 'delete', 'label' => 'Estornar'],
                        ],
                    ),
                    self::resource(
                        'financial.transfers',
                        'Transferências entre contas',
                        'financial.transfers',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'transfer', 'label' => 'Transferir'],
                        ],
                    ),
                    self::resource(
                        'financial.cash_flow',
                        'Fluxo de caixa',
                        'financial.cash_flow',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'financial.reports',
                        'Relatórios financeiros',
                        'financial.reports',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'financial.boletos',
                        'Boletos',
                        'financial.boletos',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'remit', 'label' => 'Remeter'],
                            ['key' => 'return', 'label' => 'Processar retorno'],
                        ],
                    ),
                    self::resource(
                        'platform.bank_reconciliation',
                        'Conciliação bancária',
                        'platform.bank_reconciliation',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'update', 'label' => 'Conciliar'],
                        ],
                    ),
                ],
            ],
            [
                'key' => 'fiscal',
                'label' => 'Fiscal',
                'resources' => [
                    self::resource(
                        'fiscal.documents',
                        'Documentos fiscais',
                        'fiscal.documents',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'emit', 'label' => 'Emitir'],
                            ['key' => 'cancel', 'label' => 'Cancelar'],
                            ['key' => 'correct', 'label' => 'Carta de correção'],
                            ['key' => 'inutilize', 'label' => 'Inutilizar numeração'],
                            ['key' => 'certificate', 'label' => 'Gerenciar certificado'],
                        ],
                    ),
                    self::resource(
                        'fiscal.tax_groups',
                        'Tributações',
                        'fiscal.tax_groups',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.ncms',
                        'NCM',
                        'fiscal.ncms',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.operation_natures',
                        'Naturezas de operação',
                        'fiscal.operation_natures',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.service_activities',
                        'Atividades de serviço',
                        'fiscal.service_activities',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.interstate_rates',
                        'ICMS interestadual',
                        'fiscal.interstate_rates',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.contract_templates',
                        'Modelos de contrato',
                        'fiscal.contract_templates',
                        self::crudActions(),
                    ),
                    self::resource(
                        'fiscal.billing',
                        'Faturamento fiscal',
                        'fiscal.billing',
                        self::mergeActions(
                            [['key' => 'view', 'label' => 'Visualizar']],
                            self::businessActions(['invoice']),
                        ),
                    ),
                    self::resource(
                        'fiscal.contracts',
                        'Contratos fiscais',
                        'fiscal.contracts',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'fiscal.simulator',
                        'Simulador fiscal',
                        'fiscal.simulator',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'fiscal.reports',
                        'Relatórios fiscais',
                        'fiscal.reports',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                ],
            ],
            [
                'key' => 'estoque',
                'label' => 'Estoque',
                'resources' => [
                    self::resource(
                        'stock',
                        'Estoque (posição, movimentações e transferências)',
                        'stock',
                        [
                            ['key' => 'view', 'label' => 'Posição e movimentações'],
                            ['key' => 'adjust', 'label' => 'Ajustar saldo'],
                            ['key' => 'transfer', 'label' => 'Transferências entre depósitos'],
                        ],
                    ),
                ],
            ],
            [
                'key' => 'field',
                'label' => 'Serviços de campo',
                'resources' => [
                    self::resource(
                        'field.visits',
                        'Visitas',
                        'field.visits',
                        self::mergeActions(self::crudActions(), [['key' => 'transition', 'label' => 'Alterar situação']]),
                    ),
                    self::resource(
                        'field.activity_types',
                        'Tipos de atividade',
                        'field.activity_types',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.technicians',
                        'Técnicos de campo (aba em Funcionários)',
                        'field.technicians',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.pendings',
                        'Pendências',
                        'field.pendings',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.dispatch',
                        'Despacho (calendário, mapa, linha do tempo)',
                        'field.dispatch',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'field.settings',
                        'Configurações Field',
                        'field.settings',
                        [['key' => 'manage', 'label' => 'Gerenciar módulos']],
                    ),
                    self::resource(
                        'field.form_templates',
                        'Formulários de visita',
                        'field.form_templates',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.recurrences',
                        'Recorrências / planos',
                        'field.recurrences',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.vehicles',
                        'Veículos operacionais',
                        'field.vehicles',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.expenses',
                        'Despesas de campo',
                        'field.expenses',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.teams',
                        'Equipes de campo',
                        'field.teams',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.skills',
                        'Habilidades',
                        'field.skills',
                        self::crudActions(),
                    ),
                    self::resource(
                        'field.catalog',
                        'Catálogo Field (produtos)',
                        'field.catalog',
                        [['key' => 'view', 'label' => 'Visualizar'], ['key' => 'update', 'label' => 'Marcar catálogo']],
                    ),
                ],
            ],
            [
                'key' => 'atendimento',
                'label' => 'Atendimento',
                'resources' => [
                    self::resource(
                        'tickets',
                        'Chamados',
                        'tickets',
                        self::mergeActions(
                            self::crudActions(),
                            [
                                ['key' => 'assign', 'label' => 'Atribuir'],
                                ['key' => 'close', 'label' => 'Encerrar'],
                                ['key' => 'cancel', 'label' => 'Cancelar chamado'],
                            ],
                        ),
                    ),
                    self::resource(
                        'settings.sla_policies',
                        'Políticas de SLA',
                        'settings.sla_policies',
                        self::crudActions(),
                    ),
                ],
            ],
            [
                'key' => 'pdv',
                'label' => 'PDV',
                'resources' => [
                    self::resource(
                        'pdv',
                        'Ponto de venda',
                        'pdv',
                        [
                            ['key' => 'open', 'label' => 'Abrir caixa'],
                            ['key' => 'sell', 'label' => 'Vender'],
                            ['key' => 'close', 'label' => 'Fechar caixa'],
                            ['key' => 'withdrawal', 'label' => 'Sangria / suprimento'],
                        ],
                    ),
                ],
            ],
            [
                'key' => 'configuracoes',
                'label' => 'Configurações',
                'resources' => [
                    self::resource(
                        'settings.general',
                        'Configurações gerais',
                        'settings.general',
                        [['key' => 'manage', 'label' => 'Gerenciar']],
                    ),
                    self::resource(
                        'settings.document_sequences',
                        'Numeração de documentos',
                        'settings.document_sequences',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'update', 'label' => 'Sincronizar séries'],
                        ],
                    ),
                    self::resource(
                        'settings.users',
                        'Usuários',
                        'settings.users',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.roles',
                        'Perfis e permissões',
                        'settings.roles',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.print_layouts',
                        'Layouts de impressão',
                        'settings.print_layouts',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.contact_types',
                        'Tipos de contato',
                        'settings.contact_types',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.address_types',
                        'Tipos de endereço',
                        'settings.address_types',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.partner_origins',
                        'Origens de parceiro',
                        'settings.partner_origins',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.partner_classifications',
                        'Classificações de parceiro',
                        'settings.partner_classifications',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.sales_channels',
                        'Canais de venda',
                        'settings.sales_channels',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.product_units',
                        'Unidades de produto',
                        'settings.product_units',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.product_labels',
                        'Etiquetas de produto',
                        'settings.product_labels',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.custom_fields',
                        'Campos extras',
                        'settings.custom_fields',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.form_required_fields',
                        'Campos obrigatórios',
                        'settings.form_required_fields',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.form_field_defaults',
                        'Valores padrão',
                        'settings.form_field_defaults',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'update', 'label' => 'Alterar'],
                        ],
                    ),
                    self::resource(
                        'settings.statuses',
                        'Situações',
                        'settings.statuses',
                        [
                            ...self::crudActions(),
                            ['key' => 'workflow', 'label' => 'Configurar fluxo de transições'],
                        ],
                    ),
                    self::resource(
                        'settings.chart_of_accounts',
                        'Plano de contas',
                        'settings.chart_of_accounts',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.cost_centers',
                        'Centros de custo',
                        'settings.cost_centers',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.payment_methods',
                        'Formas de pagamento',
                        'settings.payment_methods',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.financial_accounts',
                        'Contas financeiras',
                        'settings.financial_accounts',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.pdv_registers',
                        'Caixas PDV',
                        'settings.pdv_registers',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.pdv_scales',
                        'Balanças PDV',
                        'settings.pdv_scales',
                        self::crudActions(),
                    ),
                    self::resource(
                        'settings.pdv_settings',
                        'Configurações PDV',
                        'settings.pdv_settings',
                        self::crudActions(),
                    ),
                ],
            ],
            [
                'key' => 'plataforma',
                'label' => 'Plataforma',
                'resources' => [
                    self::resource(
                        'platform.webhooks',
                        'Webhooks',
                        'platform.webhooks',
                        self::crudActions(),
                    ),
                    self::resource(
                        'platform.inbound_webhooks',
                        'Webhooks de entrada',
                        'platform.inbound_webhooks',
                        self::crudActions(),
                    ),
                    self::resource(
                        'platform.import_export',
                        'Importação de cadastros',
                        'platform.import_export',
                        self::crudActions(),
                    ),
                    self::resource(
                        'platform.activation',
                        ActivationProductName::DISPLAY_NAME,
                        'platform.activation',
                        [
                            ['key' => 'view', 'label' => 'Visualizar'],
                            ['key' => 'upload', 'label' => 'Enviar arquivos'],
                            ['key' => 'approve', 'label' => 'Aprovar propostas'],
                            ['key' => 'manage', 'label' => 'Gerenciar'],
                        ],
                    ),
                    self::resource(
                        'platform.tenants',
                        'Empresas (master)',
                        'platform.tenants',
                        self::crudActions(),
                    ),
                    self::resource(
                        'platform.report_hub',
                        'Hub de relatórios',
                        'platform.report_hub',
                        [['key' => 'view', 'label' => 'Visualizar']],
                    ),
                    self::resource(
                        'ai',
                        'Assistente IA',
                        'ai',
                        [
                            ['key' => 'use', 'label' => 'Usar'],
                            ['key' => 'tools.create', 'label' => 'Criar ferramentas'],
                            ['key' => 'tools.share', 'label' => 'Compartilhar ferramentas com a empresa'],
                        ],
                    ),
                    self::resource(
                        'construtor',
                        'Construtor de telas',
                        'construtor',
                        [
                            ['key' => 'use', 'label' => 'Usar'],
                            ['key' => 'pages.manage', 'label' => 'Gerenciar telas'],
                            ['key' => 'connections.manage', 'label' => 'Gerenciar conexões'],
                        ],
                    ),
                ],
            ],
            [
                'key' => 'automation',
                'label' => 'Central de automações',
                'resources' => [
                    self::resource(
                        'automation.agents',
                        'Agentes',
                        'automation.agents',
                        self::crudActions(),
                    ),
                    self::resource(
                        'automation.flows',
                        'Fluxos',
                        'automation.flows',
                        self::mergeActions(self::crudActions(), [['key' => 'toggle', 'label' => 'Ligar e desligar']]),
                    ),
                    self::resource(
                        'automation.connections',
                        'Conexões',
                        'automation.connections',
                        self::mergeActions(self::crudActions(), [['key' => 'toggle', 'label' => 'Ligar e desligar']]),
                    ),
                ],
            ],
        ];
    }

    /**
     * @param  list<array{key: string, label: string, legacy?: bool}>  $actions
     * @return array{key: string, label: string, permissionPrefix: string, actions: list<array{key: string, label: string, legacy?: bool}>}
     */
    /**
     * @return list<array{key: string, label: string, permissionPrefix: string, actions: list<array{key: string, label: string, legacy?: bool}>}>
     */
    private static function partnerRoleResources(): array
    {
        $resources = [];

        foreach (PartnerRoleKind::cases() as $kind) {
            $resources[] = self::resource(
                'partners.'.$kind->value,
                $kind->label(),
                $kind->permissionPrefix(),
                self::crudActions(),
            );
        }

        return $resources;
    }

    private static function resource(string $key, string $label, string $permissionPrefix, array $actions): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'permissionPrefix' => $permissionPrefix,
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array{key: string, label: string, legacy?: bool}>
     */
    private static function crudActions(): array
    {
        return [
            ['key' => 'view', 'label' => 'Visualizar'],
            ['key' => 'create', 'label' => 'Criar'],
            ['key' => 'update', 'label' => 'Alterar'],
            ['key' => 'delete', 'label' => 'Excluir'],
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string}>
     */
    private static function businessActions(array $keys): array
    {
        $labels = [
            'approve' => 'Aprovar',
            'cancel' => 'Cancelar',
            'print' => 'Imprimir',
            'invoice' => 'Faturar',
            'convert' => 'Converter',
            'settle' => 'Baixar / quitar',
            'return' => 'Registrar devolução',
        ];

        $actions = [];

        foreach ($keys as $key) {
            $actions[] = [
                'key' => $key,
                'label' => $labels[$key] ?? ucfirst($key),
            ];
        }

        return $actions;
    }

    /**
     * @param  list<array{key: string, label: string, legacy?: bool}>  ...$groups
     * @return list<array{key: string, label: string, legacy?: bool}>
     */
    private static function mergeActions(array ...$groups): array
    {
        return array_merge(...$groups);
    }
}
