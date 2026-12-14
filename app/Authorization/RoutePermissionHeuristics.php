<?php

declare(strict_types=1);

namespace App\Authorization;

final class RoutePermissionHeuristics
{
    /**
     * Rotas (api.v1, controllers SimpleApiCrud/manuais) cuja permissão verbatim já é
     * exatamente o que o controller confere por dentro — não seguem a convenção genérica
     * de sufixo (.destroy -> delete etc.), então são copiadas 1:1 da checagem real do
     * controller em vez de inferidas, para não divergir (ex.: várias usam "update" no
     * destroy, ou uma única permissão legada para todas as ações).
     *
     * @var array<string, string>
     */
    private const EXACT_ROUTE_PERMISSIONS = [
        // QA2-COM-053: desfazer a venda do bem é uma transição de patrimônio.
        'products.assets.reverse-sale' => 'products.approve',
        // Assistente de importação das telas de cadastro: "pode importar dados"; o controller ainda
        // exige a permissão de inclusão/alteração do cadastro de destino.
        'imports.template' => 'platform.import_export.create',
        'imports.store' => 'platform.import_export.create',
        'imports.refresh' => 'platform.import_export.create',
        'imports.update' => 'platform.import_export.create',
        'imports.commit' => 'platform.import_export.create',
        'imports.errors' => 'platform.import_export.create',
        'imports.destroy' => 'platform.import_export.create',
        'ai.automation.flows.activation' => 'automation.flows.toggle',
        'ai.tools.store' => 'ai.tools.create',
        'ai.tools.share' => 'ai.tools.share',
        'financial.titles.receivable' => 'financial.receivables.view',
        'financial.titles.payable' => 'financial.payables.view',
        'api.branches.index' => 'branches.manage',
        'api.branches.show' => 'branches.manage',
        'api.branches.store' => 'branches.manage',
        'api.branches.update' => 'branches.manage',
        'api.branches.destroy' => 'branches.manage',
        'api.chart-of-accounts.index' => 'financial.titles.view',
        'api.chart-of-accounts.show' => 'financial.titles.view',
        'api.chart-of-accounts.store' => 'financial.titles.create',
        'api.chart-of-accounts.update' => 'financial.titles.update',
        'api.chart-of-accounts.destroy' => 'financial.titles.update',
        'api.cost-centers.index' => 'financial.titles.view',
        'api.cost-centers.show' => 'financial.titles.view',
        'api.cost-centers.store' => 'financial.titles.create',
        'api.cost-centers.update' => 'financial.titles.update',
        'api.cost-centers.destroy' => 'financial.titles.update',
        'api.financial-accounts.index' => 'financial.titles.view',
        'api.financial-accounts.show' => 'financial.titles.view',
        'api.financial-accounts.store' => 'financial.titles.create',
        'api.financial-accounts.update' => 'financial.titles.update',
        'api.financial-accounts.destroy' => 'financial.titles.update',
        'api.payment-methods.index' => 'financial.titles.view',
        'api.payment-methods.show' => 'financial.titles.view',
        'api.payment-methods.store' => 'financial.titles.create',
        'api.payment-methods.update' => 'financial.titles.update',
        'api.payment-methods.destroy' => 'financial.titles.update',
        'api.financial-settlements.index' => 'financial.titles.view',
        'api.financial-settlements.show' => 'financial.titles.view',
        'api.financial-settlements.store' => 'financial.titles.settle',
        'api.financial-settlements.reverse' => 'financial.titles.settle',
        'api.cash-flow.index' => 'financial.titles.view',
        'api.product-categories.index' => 'products.view',
        'api.product-categories.show' => 'products.view',
        'api.product-categories.store' => 'products.create',
        'api.product-categories.update' => 'products.update',
        'api.product-categories.destroy' => 'products.delete',
        'api.product-units.index' => 'products.view',
        'api.product-units.show' => 'products.view',
        'api.product-units.store' => 'products.create',
        'api.product-units.update' => 'products.update',
        'api.product-units.destroy' => 'products.delete',
        'api.custom-field-definitions.index' => 'products.view',
        'api.custom-field-definitions.show' => 'products.view',
        'api.sales-channels.index' => 'commercial.documents.view',
        'api.sales-channels.show' => 'commercial.documents.view',
        'api.sales-channels.store' => 'commercial.documents.create',
        'api.sales-channels.update' => 'commercial.documents.update',
        'api.sales-channels.destroy' => 'commercial.documents.update',
        'api.status-definitions.index' => 'commercial.documents.view',
        'api.status-definitions.show' => 'commercial.documents.view',
        'api.status-definitions.store' => 'commercial.documents.update',
        'api.status-definitions.update' => 'commercial.documents.update',
        'api.status-definitions.destroy' => 'commercial.documents.update',
        'api.sla-policies.index' => 'tickets.sla_policies.manage',
        'api.sla-policies.show' => 'tickets.sla_policies.manage',
        'api.sla-policies.store' => 'tickets.sla_policies.manage',
        'api.sla-policies.update' => 'tickets.sla_policies.manage',
        'api.sla-policies.destroy' => 'tickets.sla_policies.manage',
        'api.billing-cycles.index' => 'fiscal.documents.view',
        'api.billing-cycles.show' => 'fiscal.documents.view',
        'api.fiscal-documents.index' => 'fiscal.documents.view',
        'api.fiscal-documents.show' => 'fiscal.documents.view',
        'api.commercial-documents.nfe.danfe' => 'commercial.sales.view',
        'api.commercial-documents.nfe.download' => 'commercial.sales.view',
        'api.stock-movements.index' => 'stock.view',
        'api.stock-movements.adjust' => 'stock.adjust',
        'api.stock-movements.transfer' => 'stock.transfer',
        'api.stock-balances.index' => 'stock.view',
        'api.warehouses.index' => 'stock.view',
        'api.warehouses.show' => 'stock.view',
        'api.warehouses.store' => 'stock.view',
        'api.warehouses.update' => 'stock.view',
        'api.warehouses.destroy' => 'stock.view',
        'api.partner-origins.index' => 'partners.view',
        'api.partner-origins.show' => 'partners.view',
        'api.partner-origins.store' => 'partners.create',
        'api.partner-origins.update' => 'partners.update',
        'api.partner-origins.destroy' => 'partners.delete',
        'api.partner-classifications.index' => 'partners.view',
        'api.partner-classifications.show' => 'partners.view',
        'api.partner-classifications.store' => 'partners.create',
        'api.partner-classifications.update' => 'partners.update',
        'api.partner-classifications.destroy' => 'partners.delete',
        'api.users.index' => 'settings.users.manage',
        'api.users.show' => 'settings.users.manage',
        'api.users.update' => 'settings.users.manage',
        'api.sessions.index' => 'pdv.open',
        'api.sessions.show' => 'pdv.open',
        'api.ext.index' => 'construtor.use',
        'api.ext.show' => 'construtor.use',
        'api.ext.store' => 'construtor.use',
        'api.ext.update' => 'construtor.use',
        'api.ext.destroy' => 'construtor.use',
        'api.construtor.connections.proxy' => 'construtor.use',
        'api.field.mobile.bootstrap' => 'field.visits.view',
        'api.field.devices.register' => 'field.visits.view',
        'api.field.gps.batch' => 'field.visits.view',
        'api.field.me' => 'field.visits.view',
        'api.field.mobile.agenda.apply-optimize' => 'field.visits.update',
        'api.field.mobile.agenda.reorder' => 'field.visits.update',
        'settings.statuses.workflow.update' => 'settings.statuses.workflow',
        'settings.statuses.reorder' => 'settings.statuses.update',
        'settings.statuses.initial' => 'settings.statuses.update',
        'settings.statuses.base-default' => 'settings.statuses.update',
        'automation.flows.run' => 'automation.flows.update',
        'platform.inbound-webhooks.rotate-secret' => 'platform.inbound_webhooks.update',
        'platform.inbound-webhooks.rotate-token' => 'platform.inbound_webhooks.update',
        'platform.inbound-webhooks.listen' => 'platform.inbound_webhooks.update',
        'platform.inbound-webhooks.test' => 'platform.inbound_webhooks.update',
        'platform.inbound-webhooks.toggle' => 'platform.inbound_webhooks.update',
        'platform.inbound-webhooks.deliveries.reprocess' => 'platform.inbound_webhooks.update',
        'automation.flows.reset' => 'automation.flows.update',
        'api.field.mobile.agenda.suggest-optimize' => 'field.visits.view',
        'api.field.mobile.backpack.balances' => 'field.visits.view',
        'api.field.mobile.customers.store' => 'field.visits.update',
        'api.field.mobile.dispatch.calendar' => 'field.dispatch.view',
        'api.field.mobile.dispatch.optimize' => 'field.dispatch.view',
        'api.field.mobile.dispatch.visits.store' => 'field.dispatch.view',
        'api.field.mobile.equipments.install' => 'field.visits.update',
        'api.field.mobile.equipments.lookup' => 'field.visits.view',
        'api.field.mobile.expenses.index' => 'field.expenses.view',
        'api.field.mobile.expenses.store' => 'field.expenses.create',
        'api.field.mobile.lookups.activity-types' => 'field.dispatch.view',
        'api.field.mobile.lookups.branches' => 'field.dispatch.view',
        'api.field.mobile.lookups.catalog-products' => 'field.visits.view',
        'api.field.mobile.lookups.cep' => 'field.visits.view',
        'api.field.mobile.lookups.cnpj' => 'field.visits.view',
        'api.field.mobile.lookups.customers' => 'field.dispatch.view',
        'api.field.mobile.lookups.partner-addresses' => 'field.dispatch.view',
        'api.field.mobile.manager.summary' => 'field.dispatch.view',
        'api.field.mobile.me.base-point' => 'field.visits.update',
        'api.field.mobile.notifications.index' => 'field.visits.view',
        'api.field.mobile.notifications.mark-read' => 'field.visits.view',
        'api.field.mobile.notifications.read-one' => 'field.visits.view',
        'api.field.mobile.pause-reasons.index' => 'field.visits.view',
        'api.field.mobile.pending-tasks.index' => 'field.visits.view',
        'api.field.mobile.pendings.index' => 'field.pendings.view',
        'api.field.mobile.pendings.store' => 'field.pendings.create',
        'api.field.mobile.productivity' => 'field.visits.view',
        'api.field.mobile.quotations.index' => 'field.visits.view',
        'api.field.mobile.quotations.send' => 'field.visits.update',
        'api.field.mobile.quotations.store' => 'field.visits.update',
        'api.field.mobile.reimbursements.index' => 'field.expenses.view',
        'api.field.mobile.route.day' => 'field.visits.view',
        'api.field.mobile.routing.usage' => 'field.visits.view',
        'api.field.mobile.storage-requests.deliver' => 'field.visits.update',
        'api.field.mobile.storage-requests.index' => 'field.visits.view',
        'api.field.mobile.storage-requests.store' => 'field.visits.update',
        'api.field.mobile.storage.consume' => 'field.visits.update',
        'api.field.mobile.storage.movements' => 'field.visits.view',
        'api.field.mobile.technicians.index' => 'field.visits.view',
        'api.field.mobile.technicians.locations' => 'field.dispatch.view',
        'api.field.mobile.tickets.index' => 'field.visits.view',
        'api.field.mobile.vehicles.index' => 'field.visits.view',
        'api.field.sync.pull' => 'field.visits.view',
        'api.field.sync.push' => 'field.visits.update',
        'api.field.sync.uploads' => 'field.visits.update',
        'api.field.visits.attachments.index' => 'field.visits.view',
        'api.field.visits.attachments.store' => 'field.visits.update',
        'api.field.visits.comments.index' => 'field.visits.view',
        'api.field.visits.comments.store' => 'field.visits.update',
        'api.field.visits.dispatch.update' => 'field.dispatch.view',
        'api.field.visits.en-route-share' => 'field.visits.view',
        'api.field.visits.equipments.index' => 'field.visits.view',
        'api.field.visits.expenses.index' => 'field.visits.view',
        'api.field.visits.forms.store' => 'field.visits.update',
        'api.field.visits.index' => 'field.visits.view',
        'api.field.visits.order-lines.destroy' => 'field.visits.update',
        'api.field.visits.order-lines.index' => 'field.visits.view',
        'api.field.visits.order-lines.store' => 'field.visits.update',
        'api.field.visits.part-units.store' => 'field.visits.update',
        'api.field.visits.show' => 'field.visits.view',
        'api.field.visits.sign' => 'field.visits.update',
        'api.field.visits.signatures.index' => 'field.visits.view',
        'api.field.visits.signatures.store' => 'field.visits.update',
        'api.field.visits.tracking-link' => 'field.visits.view',
        'api.field.visits.transition' => 'field.visits.transition',
        'operation.shipments.generate-service-order' => 'operation.shipments.update',
        'operation.rental-returns.generate-service-order' => 'operation.rental_returns.update',
        'platform.activation.files.store' => 'platform.activation.upload',
        'platform.activation.files.reprocess' => 'platform.activation.upload',
        'platform.activation.files.reprocess-errors' => 'platform.activation.upload',
        'platform.activation.files.dismiss-errors' => 'platform.activation.upload',
        'platform.activation.proposals.update' => 'platform.activation.approve',
        'platform.activation.proposals.bulk-approve' => 'platform.activation.approve',
        'platform.activation.proposals.approve' => 'platform.activation.approve',
        'platform.activation.proposals.reject' => 'platform.activation.approve',
        'platform.activation.projects.store' => 'platform.activation.manage',
        'platform.activation.projects.destroy' => 'platform.activation.manage',
        'platform.activation.projects.rental-confirm' => 'platform.activation.manage',
        'platform.activation.projects.import-commit' => 'platform.activation.manage',
        'automation.connections.store' => 'automation.connections.create',
    ];

    /**
     * Prefixos de rota (nome) → prefixo de permissão Spatie.
     *
     * @var array<string, string>
     */
    private const ROUTE_PREFIX_TO_PERMISSION = [
        'api.lookup.partners.' => 'partners.',
        'api.lookup.commercial-documents.' => 'commercial.documents.',
        'api.lookup.products.' => 'products.',
        'api.lookups.partner-document' => 'partners.',
        'api.lookups.partner-addresses' => 'partners.',
        'api.lookups.product-assets' => 'products.',
        'api.partners.' => 'partners.',
        'api.products.' => 'products.',
        'api.services.' => 'services.',
        'api.commercial-documents.' => 'commercial.documents.',
        'api.contracts.' => 'fiscal.contracts.',
        'api.financial-titles.' => 'financial.titles.',
        'api.operational-commitments.' => 'commercial.documents.',
        'api.rental-returns.' => 'commercial.documents.',
        'api.inspections.' => 'commercial.documents.',
        'api.shipments.' => 'commercial.documents.',
        'api.price-tables.' => 'commercial.documents.',
        'api.availability.' => 'commercial.documents.',
        'api.cockpit.' => 'cockpit.',
        'partners.leads.' => 'partners.leads.',
        'partners.clients.' => 'partners.clients.',
        'partners.suppliers.' => 'partners.suppliers.',
        'partners.carriers.' => 'partners.carriers.',
        'partners.employees.' => 'partners.employees.',
        'partners.representatives.' => 'partners.representatives.',
        'partners.' => 'partners.',
        'products.equipments.' => 'products.equipments.',
        'products.' => 'products.',
        'services.' => 'services.',
        'branches.' => 'branches.',
        'settings.warehouses.' => 'settings.warehouses.',
        'settings.sla-policies.' => 'settings.sla_policies.',
        'settings.statuses.' => 'settings.statuses.',
        'settings.custom-fields.' => 'settings.custom_fields.',
        'settings.form-required-fields.' => 'settings.form_required_fields.',
        'settings.form-field-defaults.' => 'settings.form_field_defaults.',
        'settings.contact-types.' => 'settings.contact_types.',
        'settings.address-types.' => 'settings.address_types.',
        'settings.partner-origins.' => 'settings.partner_origins.',
        'settings.partner-classifications.' => 'settings.partner_classifications.',
        'settings.sales-channels.' => 'settings.sales_channels.',
        'settings.product-units.' => 'settings.product_units.',
        'settings.product-labels.' => 'settings.product_labels.',
        'settings.product-label-print-configs.' => 'settings.product_labels.',
        'settings.print-layouts.' => 'settings.print_layouts.',
        'settings.product-categories.' => 'settings.product_categories.',
        'settings.chart-of-accounts.' => 'settings.chart_of_accounts.',
        'settings.cost-centers.' => 'settings.cost_centers.',
        'settings.payment-methods.' => 'settings.payment_methods.',
        'settings.financial-accounts.' => 'settings.financial_accounts.',
        'settings.pdv-registers.' => 'settings.pdv_registers.',
        'settings.pdv-scales.' => 'settings.pdv_scales.',
        'settings.pdv-settings.' => 'settings.pdv_settings.',
        'settings.users.' => 'settings.users.',
        'settings.roles.' => 'settings.roles.',
        'settings.general.' => 'settings.general.',
        'settings.company-modules.' => 'settings.general.',
        'onboarding.' => 'settings.general.',
        'settings.document-sequences.' => 'settings.document_sequences.',
        'settings.fiscal-number-sequences.' => 'settings.document_sequences.',
        'fiscal.tax-groups.' => 'fiscal.tax_groups.',
        'fiscal.operation-natures.' => 'fiscal.operation_natures.',
        'fiscal.ncms.' => 'fiscal.ncms.',
        'fiscal.service-activities.' => 'fiscal.service_activities.',
        'fiscal.interstate-rates.' => 'fiscal.interstate_rates.',
        'fiscal.contract-templates.' => 'fiscal.contract_templates.',
        'fiscal.documents.' => 'fiscal.documents.',
        'fiscal.contracts.' => 'fiscal.contracts.',
        'fiscal.billing.' => 'fiscal.billing.',
        'fiscal.simulator.' => 'fiscal.simulator.',
        'fiscal.reports.' => 'fiscal.reports.',
        'commercial.quotations.' => 'commercial.quotations.',
        'commercial.rentals.' => 'commercial.rentals.',
        'commercial.proposals.' => 'commercial.proposals.',
        'commercial.negotiations.' => 'commercial.negotiations.',
        'commercial.documents.' => 'commercial.documents.',
        'commercial.price-tables.' => 'commercial.price_tables.',
        'availability.' => 'availability.',
        'operation.shipments.' => 'operation.shipments.',
        'operation.rental-returns.' => 'operation.rental_returns.',
        'operation.returns.' => 'operation.returns.',
        'operation.commitments.' => 'operation.commitments.',
        'operation.inspections.' => 'operation.inspections.',
        'operation.service-orders.' => 'operation.service_orders.',
        'operation.purchase-quotes.' => 'operation.purchase_quotes.',
        'operation.purchases.' => 'operation.purchases.',
        'operation.sales.' => 'commercial.sales.',
        'operation.tickets.' => 'tickets.',
        'field.form-templates.' => 'field.form_templates.',
        'field.activity-types.' => 'field.activity_types.',
        'field.partner-addresses.' => 'partners.',
        'field.location-sectors.' => 'partners.',
        'field.recurrences.' => 'field.recurrences.',
        'field.vehicles.' => 'field.vehicles.',
        'field.expenses.' => 'field.expenses.',
        'field.teams.' => 'field.teams.',
        'field.skills.' => 'field.skills.',
        'field.catalog.' => 'field.catalog.',
        'field.absences.' => 'field.technicians.',
        'field.territories.' => 'field.technicians.',
        'field.pmoc.' => 'field.recurrences.',
        'field.assets.' => 'field.visits.',
        'field.visits.' => 'field.visits.',
        'field.technicians.' => 'field.technicians.',
        'field.pendings.' => 'field.pendings.',
        'field.dispatch.' => 'field.dispatch.',
        'field.routing.' => 'field.dispatch.',
        'field.settings.' => 'field.settings.',
        'stock.' => 'stock.',
        'financial.titles.' => 'financial.titles.',
        'financial.settlements.' => 'financial.settlements.',
        'financial.cash-flow.' => 'financial.cash_flow.',
        'financial.reports.' => 'financial.reports.',
        'financial.boletos.' => 'financial.boletos.',
        'financial.transfers.' => 'financial.transfers.',
        'platform.webhooks.' => 'platform.webhooks.',
        'platform.activation.' => 'platform.activation.',
        'platform.bank-reconciliation.' => 'platform.bank_reconciliation.',
        'platform.report-hub.' => 'platform.report_hub.',
        'platform.pdv.' => 'pdv.',
        'platform.tenants.' => 'platform.tenants.',
        'cockpit.' => 'cockpit.',
        'construtor.' => 'construtor.',
        'automation.agents.' => 'automation.agents.',
        'automation.flows.' => 'automation.flows.',
        'automation.connections.' => 'automation.connections.',
        'platform.inbound-webhooks.' => 'platform.inbound_webhooks.',
        'ai.' => 'ai.',
        'api.v1.' => 'api.',
    ];

    /**
     * @var array<string, string>
     */
    private const SUFFIX_OVERRIDES = [
        'bulk-destroy' => 'delete',
        'bulk-cancel' => 'cancel',
        'bulk-group' => 'update',
        'bulk-store' => 'settle',
        'bulk-reverse' => 'delete',
        'bulk-generate' => 'invoice',
        'process-recurring' => 'invoice',
        'generate' => 'invoice',
        'reverse' => 'reverse',
        'open-cash' => 'open',
        'close-cash' => 'close',
        'quick-sale' => 'sell',
        'finalize-sale' => 'sell',
        'hold-sale' => 'sell',
        'withdrawal' => 'withdrawal',
        'supply' => 'sell',
        'emit-nfe' => 'invoice',
        'bill' => 'invoice',
        'emit-nfce' => 'sell',
        'emit-nfse' => 'invoice',
        'emit' => 'emit',
        'correction' => 'correct',
        'retry-correction' => 'correct',
        'inutilize' => 'inutilize',
        'consult' => 'view',
        'import-xml' => 'create',
        'convert-to-client' => 'update',
        'convert-service-order' => 'update',
        'generate-service-order' => 'update',
        'convert' => 'convert',
        'assign-assets' => 'update',
        // QA2-COM-072: renovar prorroga o contrato (nova data de fim / aditivo).
        'renew' => 'update',
        'assign' => 'assign',
        'transition' => 'approve',
        // QA2-FIN-004: reabrir desfaz a aprovação (cancela títulos e volta a rascunho); exige a mesma permissão de aprovar.
        'reopen' => 'approve',
        'occurrences.store' => 'update',
        'supplier-quotes' => 'update',
        'adjust' => 'adjust',
        'transfer' => 'transfer',
        'remittances.store' => 'remit',
        'returns.store' => 'return',
        'ofx' => 'update',
        'set-default' => 'update',
        'duplicate' => 'create',
        'restore-preset' => 'update',
        'update-rules' => 'update',
        'design.update' => 'update',
        'certificate.store' => 'certificate',
        'certificate.destroy' => 'certificate',
        'sync' => 'update',
        'studio.chat' => 'update',
        'chat.store' => 'use',
        'chat.confirm' => 'use',
        'chat.reject' => 'use',
        'chat.transcribe' => 'use',
        'publish' => 'manage',
        'save' => 'update',
        'restore' => 'update',
        'pages.create' => 'manage',
        'connections.store' => 'manage',
        'connections.destroy' => 'delete',
        'import' => 'create',
        'export' => 'view',
        'archive' => 'update',
        'toggle' => 'update',
        'resolve' => 'update',
        'geocode' => 'update',
        'optimize' => 'view',
        'schedule' => 'view',
    ];

    public static function isAllowlisted(string $routeName): bool
    {
        $prefixes = [
            'login',
            'logout',
            'register',
            'password.',
            'verification.',
            'sanctum.',
            'passport.',
            'broadcasting.',
            'ignition.',
            'storage.',
            'up',
            'profile.',
            'dashboard',
            'relation-modal.',
            // Autorizada no FormRequest pela permissão de alterar o registro de destino (StatusPermissionMap).
            'status-transitions.',
            'notifications.',
            'comments.destroy',
            'attachments.download',
            'attachments.update',
            'attachments.destroy',
            'api.lookup.cep',
            'api.lookup.cnpj',
            'api.brazilian.cep',
            'api.brazilian.cnpj',
            'api.auth.',
            'api.inbound-webhooks.receive',
            'inertia.',
        ];

        foreach ($prefixes as $prefix) {
            if ($routeName === rtrim($prefix, '.')) {
                return true;
            }

            if (str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public static function resolve(string $routeName): ?string
    {
        if (isset(self::EXACT_ROUTE_PERMISSIONS[$routeName])) {
            return self::EXACT_ROUTE_PERMISSIONS[$routeName];
        }

        $permissionPrefix = self::matchPermissionPrefix($routeName);

        if ($permissionPrefix === null) {
            return null;
        }

        $action = self::resolveActionSuffix($routeName, $permissionPrefix);

        if ($action === null) {
            return null;
        }

        if (str_ends_with($permissionPrefix, '.')) {
            return $permissionPrefix.$action;
        }

        return $permissionPrefix.'.'.$action;
    }

    private static function matchPermissionPrefix(string $routeName): ?string
    {
        $sorted = self::ROUTE_PREFIX_TO_PERMISSION;
        uksort($sorted, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($sorted as $routePrefix => $permissionPrefix) {
            if (str_starts_with($routeName, $routePrefix)) {
                return $permissionPrefix;
            }
        }

        return null;
    }

    private static function resolveActionSuffix(string $routeName, string $permissionPrefix): ?string
    {
        foreach (self::SUFFIX_OVERRIDES as $needle => $action) {
            if (str_ends_with($routeName, '.'.$needle) || str_contains($routeName, '.'.$needle)) {
                return self::normalizeActionForPrefix($permissionPrefix, $action);
            }
        }

        if (preg_match('/\.(index|show|create|edit|store|update|destroy|cancel|print|preview|invoice|receipt|danfe|calendar|receivable|payable|terminal|sessions|show-panel|check|run|withholdings|simulate|drilldown|tabs\.show|lookup|search-rentals|lookup-rental|search-sales|lookup-sale|carnes|dre|show|download|merge|duplicates|attachments\.store|comments\.store|comments\.destroy|attachments\.update|attachments\.destroy|meters\.store|assets\.(index|show|store|update|destroy|transition|transfer)|labels\.print|labels\.print\.post|logo\.store|logo\.destroy|favicon\.store|favicon\.destroy|bulk-destroy|bulk-cancel|import|export)$/', $routeName, $matches)) {
            $suffix = $matches[1];

            return match ($suffix) {
                'index', 'show', 'show-panel', 'calendar', 'receivable', 'payable', 'terminal', 'sessions', 'check', 'run', 'withholdings', 'simulate', 'drilldown', 'tabs.show', 'lookup', 'search-rentals', 'lookup-rental', 'search-sales', 'lookup-sale', 'carnes', 'dre', 'download', 'duplicates', 'export', 'preview', 'invoice', 'receipt', 'danfe', 'print', 'labels.print', 'labels.print.post', 'assets.index', 'assets.show' => self::normalizeActionForPrefix($permissionPrefix, 'view'),
                'create', 'edit' => self::normalizeActionForPrefix($permissionPrefix, 'create'),
                'store', 'merge', 'attachments.store', 'comments.store', 'assets.store', 'meters.store', 'assets.transfer', 'logo.store', 'favicon.store', 'import' => self::normalizeActionForPrefix($permissionPrefix, 'create'),
                'update', 'attachments.update', 'assets.update', 'assets.transition' => self::normalizeActionForPrefix($permissionPrefix, 'update'),
                'destroy', 'bulk-destroy', 'attachments.destroy', 'assets.destroy', 'comments.destroy', 'logo.destroy', 'favicon.destroy' => self::normalizeActionForPrefix($permissionPrefix, 'delete'),
                'cancel', 'bulk-cancel' => self::normalizeActionForPrefix($permissionPrefix, 'cancel'),
                default => self::normalizeActionForPrefix($permissionPrefix, 'view'),
            };
        }

        return self::normalizeActionForPrefix($permissionPrefix, 'view');
    }

    private static function normalizeActionForPrefix(string $permissionPrefix, string $action): ?string
    {
        if ($permissionPrefix === 'financial.settlements.' && $action === 'reverse') {
            return 'delete';
        }

        if ($permissionPrefix === 'fiscal.billing.' && $action === 'reverse') {
            return 'invoice';
        }

        if ($permissionPrefix === 'pdv.') {
            return match ($action) {
                'view', 'create', 'update', 'delete' => $action === 'view' ? 'open' : ($action === 'create' ? 'sell' : $action),
                'open', 'sell', 'close', 'withdrawal' => $action,
                default => 'sell',
            };
        }

        if ($permissionPrefix === 'stock.') {
            return match ($action) {
                'adjust', 'transfer' => $action,
                'view', 'create', 'update', 'delete' => $action === 'view' ? 'view' : $action,
                default => 'view',
            };
        }

        if ($permissionPrefix === 'fiscal.documents.') {
            return match ($action) {
                'emit' => 'emit',
                'cancel' => 'cancel',
                'correct' => 'correct',
                'inutilize' => 'inutilize',
                'certificate' => 'certificate',
                'print', 'view' => 'view',
                'create' => 'emit',
                'update' => 'correct',
                'delete' => 'cancel',
                default => 'view',
            };
        }

        if ($permissionPrefix === 'financial.titles.') {
            return match ($action) {
                'settle' => 'settle',
                'print', 'view' => 'view',
                'create' => 'create',
                'update' => 'update',
                'delete', 'cancel' => 'delete',
                default => 'view',
            };
        }

        if ($permissionPrefix === 'financial.boletos.') {
            return match ($action) {
                'remit' => 'remit',
                'return' => 'return',
                default => 'view',
            };
        }

        if ($permissionPrefix === 'tickets.') {
            return match ($action) {
                'assign' => 'assign',
                'close', 'approve' => 'close',
                default => $action,
            };
        }

        if ($permissionPrefix === 'construtor.') {
            return match ($action) {
                'manage', 'create', 'update', 'delete' => 'use',
                default => 'use',
            };
        }

        if ($permissionPrefix === 'ai.') {
            return 'use';
        }

        if ($permissionPrefix === 'settings.general.') {
            return 'manage';
        }

        if ($permissionPrefix === 'field.settings.') {
            return 'manage';
        }

        if ($permissionPrefix === 'field.visits.' && $action === 'approve') {
            return 'transition';
        }

        if (str_ends_with($permissionPrefix, '.') && in_array($action, ['view', 'create', 'update', 'delete', 'approve', 'cancel', 'print', 'invoice', 'convert'], true)) {
            return $action;
        }

        return $action;
    }
}
