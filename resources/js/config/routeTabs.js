import { isCompanyRouteAllowed } from '@/config/companyModules';
import { IMPLANTER_AGENT_NAME } from '@/Pages/Platform/Activation/activationConstants';
import { partnerRoleMenuItems, partnerRoles } from './partnerRoles';

const partnerRoleTabMeta = Object.fromEntries(
    partnerRoles.map((role) => [
        role.indexRoute,
        { title: role.label, icon: role.icon, closable: true, tabKey: role.indexRoute },
    ]),
);

export const routeTabMeta = {
    'cockpit.index': { title: 'Cockpit', icon: 'gauge', closable: false, tabKey: 'cockpit' },
    dashboard: { title: 'Cockpit', icon: 'gauge', closable: false, tabKey: 'cockpit' },
    'partners.index': { title: 'Parceiros', icon: 'users', closable: true, tabKey: 'partners.index' },
    'partners.create': { title: 'Novo parceiro', icon: 'user-plus', closable: true, tabKey: 'partners.create' },
    ...partnerRoleTabMeta,
    'partners.show': { title: 'Parceiro', icon: 'user', closable: true, tabKey: 'partners.show' },
    'partners.edit': { title: 'Editar parceiro', icon: 'pen', closable: true, tabKey: 'partners.edit' },
    'products.index': { title: 'Produtos', icon: 'box', closable: true, tabKey: 'products.index' },
    'products.equipments.index': { title: 'Equipamentos', icon: 'barcode', closable: true, tabKey: 'products.equipments.index' },
    'products.create': { title: 'Novo produto', icon: 'plus', closable: true, tabKey: 'products.create' },
    'products.edit': { title: 'Editar produto', icon: 'pen', closable: true, tabKey: 'products.edit' },
    'services.index': { title: 'Serviços', icon: 'briefcase', closable: true, tabKey: 'services.index' },
    'services.create': { title: 'Novo serviço', icon: 'plus', closable: true, tabKey: 'services.create' },
    'services.edit': { title: 'Editar serviço', icon: 'pen', closable: true, tabKey: 'services.edit' },
    'branches.index': { title: 'Filiais', icon: 'building', closable: true, tabKey: 'branches.index' },
    'fiscal.tax-groups.index': { title: 'Tributações', icon: 'percent', closable: true, tabKey: 'fiscal.tax-groups.index' },
    'fiscal.tax-groups.edit': { title: 'Editar tributação', icon: 'pen', closable: true, tabKey: 'fiscal.tax-groups.edit' },
    'fiscal.simulator.index': { title: 'Simulador fiscal', icon: 'calculator', closable: true, tabKey: 'fiscal.simulator.index' },
    'fiscal.operation-natures.index': { title: 'Naturezas de operação', icon: 'file-invoice', closable: true, tabKey: 'fiscal.operation-natures.index' },
    'fiscal.interstate-rates.index': { title: 'ICMS interestadual', icon: 'map', closable: true, tabKey: 'fiscal.interstate-rates.index' },
    'fiscal.ncms.index': { title: 'NCM', icon: 'barcode', closable: true, tabKey: 'fiscal.ncms.index' },
    'fiscal.service-activities.index': { title: 'Atividades', icon: 'briefcase', closable: true, tabKey: 'fiscal.service-activities.index' },
    'fiscal.documents.index': { title: 'Documentos fiscais', icon: 'file-lines', closable: true, tabKey: 'fiscal.documents.index' },
    'fiscal.documents.create': { title: 'Novo documento fiscal', icon: 'plus', closable: true, tabKey: 'fiscal.documents.create' },
    'fiscal.contracts.index': { title: 'Contratos', icon: 'file-contract', closable: true, tabKey: 'fiscal.contracts.index' },
    'fiscal.contracts.show': { title: 'Contrato', icon: 'file-contract', closable: true, tabKey: 'fiscal.contracts.show' },
    'fiscal.billing.index': { title: 'Faturamento', icon: 'receipt', closable: true, tabKey: 'fiscal.billing.index' },
    'fiscal.reports.withholdings': { title: 'Retenções', icon: 'percent', closable: true, tabKey: 'fiscal.reports.withholdings' },
    'fiscal.contract-templates.index': { title: 'Modelos de contrato', icon: 'file-contract', closable: true, tabKey: 'fiscal.contract-templates.index' },
    'stock.index': { title: 'Estoque', icon: 'warehouse', closable: true, tabKey: 'stock.index' },
    'stock.movements.index': { title: 'Movimentações', icon: 'arrows-left-right', closable: true, tabKey: 'stock.movements.index' },
    'commercial.documents.index': { title: 'Locações', icon: 'file-signature', closable: true, tabKey: 'commercial.rentals.index' },
    'commercial.quotations.index': { title: 'Orçamentos', icon: 'file-invoice', closable: true, tabKey: 'commercial.quotations.index' },
    'commercial.proposals.index': { title: 'Propostas', icon: 'file-signature', closable: true, tabKey: 'commercial.proposals.index' },
    'commercial.negotiations.index': { title: 'Negociações', icon: 'handshake', closable: true, tabKey: 'commercial.negotiations.index' },
    'commercial.rentals.index': { title: 'Locações', icon: 'file-signature', closable: true, tabKey: 'commercial.rentals.index' },
    'commercial.price-tables.index': { title: 'Tabelas de preço', icon: 'tags', closable: true, tabKey: 'commercial.price-tables.index' },
    'commercial.price-tables.create': { title: 'Nova tabela', icon: 'plus', closable: true, tabKey: 'commercial.price-tables.create' },
    'availability.index': { title: 'Disponibilidade', icon: 'calendar-check', closable: true, tabKey: 'availability.index' },
    'availability.calendar': { title: 'Calendário', icon: 'calendar', closable: true, tabKey: 'availability.calendar' },
    'operation.shipments.index': { title: 'Envios', icon: 'truck', closable: true, tabKey: 'operation.shipments.index' },
    'operation.returns.index': { title: 'Trocas e devoluções', icon: 'rotate-left', closable: true, tabKey: 'operation.returns.index' },
    'operation.rental-returns.index': { title: 'Retornos de locação', icon: 'rotate-left', closable: true, tabKey: 'operation.rental-returns.index' },
    'operation.commitments.index': { title: 'Reservas', icon: 'bookmark', closable: true, tabKey: 'operation.commitments.index' },
    'operation.inspections.index': { title: 'Vistorias', icon: 'clipboard-check', closable: true, tabKey: 'operation.inspections.index' },
    'operation.service-orders.index': { title: 'Ordens de serviço', icon: 'screwdriver-wrench', closable: true, tabKey: 'operation.service-orders.index' },
    'operation.purchases.index': { title: 'Compras', icon: 'cart-shopping', closable: true, tabKey: 'operation.purchases.index' },
    'operation.sales.index': { title: 'Vendas', icon: 'cash-register', closable: true, tabKey: 'operation.sales.index' },
    'financial.titles.receivable': { title: 'Contas a receber', icon: 'arrow-down', closable: true, tabKey: 'financial.titles.receivable' },
    'financial.titles.payable': { title: 'Contas a pagar', icon: 'arrow-up', closable: true, tabKey: 'financial.titles.payable' },
    'financial.boletos.index': { title: 'Boletos', icon: 'barcode', closable: true, tabKey: 'financial.boletos.index' },
    'financial.reports.dre': { title: 'DRE', icon: 'chart-column', closable: true, tabKey: 'financial.reports.dre' },
    'operation.purchase-quotes.index': { title: 'Cotações de compra', icon: 'file-invoice-dollar', closable: true, tabKey: 'operation.purchase-quotes.index' },
    'operation.tickets.index': { title: 'Chamados', icon: 'headset', closable: true, tabKey: 'operation.tickets.index' },
    'field.visits.index': { title: 'Visitas de campo', icon: 'location-dot', closable: true, tabKey: 'field.visits.index' },
    'field.activity-types.index': { title: 'Tipos de atividade', icon: 'list-check', closable: true, tabKey: 'field.activity-types.index' },
    'field.pendings.index': { title: 'Pendências de campo', icon: 'clipboard-list', closable: true, tabKey: 'field.pendings.index' },
    'field.dispatch.calendar': { title: 'Calendário de visitas', icon: 'calendar', closable: true, tabKey: 'field.dispatch.calendar' },
    'field.dispatch.timeline': { title: 'Linha do tempo', icon: 'bars-staggered', closable: true, tabKey: 'field.dispatch.timeline' },
    'field.dispatch.map': { title: 'Mapa de campo', icon: 'map', closable: true, tabKey: 'field.dispatch.map' },
    'field.control-panel.index': { title: 'Painel de controle', icon: 'gauge-high', closable: true, tabKey: 'field.control-panel.index' },
    'field.routes.history': { title: 'Histórico de rotas', icon: 'route', closable: true, tabKey: 'field.routes.history' },
    'field.settings.cellphone': { title: 'App celular', icon: 'mobile-screen', closable: true, tabKey: 'field.settings.cellphone' },
    'field.settings.satisfaction': { title: 'Satisfação pós-visita', icon: 'star', closable: true, tabKey: 'field.settings.satisfaction' },
    'field.settings.modules': { title: 'Módulos Field', icon: 'puzzle-piece', closable: true, tabKey: 'field.settings.modules' },
    'field.form-templates.index': { title: 'Formulários Field', icon: 'file-lines', closable: true, tabKey: 'field.form-templates.index' },
    'field.recurrences.index': { title: 'Recorrências Field', icon: 'rotate', closable: true, tabKey: 'field.recurrences.index' },
    'field.vehicles.index': { title: 'Veículos Field', icon: 'car', closable: true, tabKey: 'field.vehicles.index' },
    'field.expenses.index': { title: 'Despesas de campo', icon: 'receipt', closable: true, tabKey: 'field.expenses.index' },
    'field.teams.index': { title: 'Equipes de campo', icon: 'people-group', closable: true, tabKey: 'field.teams.index' },
    'field.skills.index': { title: 'Habilidades Field', icon: 'star', closable: true, tabKey: 'field.skills.index' },
    'field.catalog.index': { title: 'Catálogo Field', icon: 'boxes-stacked', closable: true, tabKey: 'field.catalog.index' },
    'field.territories.index': { title: 'Territórios Field', icon: 'map-location-dot', closable: true, tabKey: 'field.territories.index' },
    'field.absences.index': { title: 'Ausências de campo', icon: 'calendar-xmark', closable: true, tabKey: 'field.absences.index' },
    'field.settings.public-links': { title: 'Links públicos Field', icon: 'link', closable: true, tabKey: 'field.settings.public-links' },
    'field.pmoc.import': { title: 'Importar PMOC', icon: 'file-import', closable: true, tabKey: 'field.pmoc.import' },
    'operation.tickets.show': { title: 'Chamado', icon: 'headset', closable: true, tabKey: 'operation.tickets.show' },
    'settings.sla-policies.index': { title: 'Políticas de SLA', icon: 'clock', closable: true, tabKey: 'settings.sla-policies.index' },
    'stock.transfers.index': { title: 'Transferências', icon: 'right-left', closable: true, tabKey: 'stock.transfers.index' },
    'settings.company-modules.index': {
        title: 'O que usamos aqui',
        icon: 'puzzle-piece',
        closable: true,
        tabKey: 'settings.company-modules.index',
    },
    'settings.general.index': { title: 'Config. gerais', icon: 'gear', closable: true, tabKey: 'settings.general.index' },
    'settings.contact-types.index': { title: 'Tipos de contato', icon: 'address-book', closable: true, tabKey: 'settings.contact-types.index' },
    'settings.address-types.index': { title: 'Tipos de endereço', icon: 'map-location-dot', closable: true, tabKey: 'settings.address-types.index' },
    'settings.partner-origins.index': { title: 'Origens de parceiro', icon: 'bullhorn', closable: true, tabKey: 'settings.partner-origins.index' },
    'settings.partner-classifications.index': { title: 'Classificações de parceiro', icon: 'layer-group', closable: true, tabKey: 'settings.partner-classifications.index' },
    'settings.sales-channels.index': { title: 'Canais de venda', icon: 'store', closable: true, tabKey: 'settings.sales-channels.index' },
    'settings.product-units.index': { title: 'Unidades', icon: 'ruler', closable: true, tabKey: 'settings.product-units.index' },
    'settings.product-labels.index': { title: 'Etiquetas', icon: 'tags', closable: true, tabKey: 'settings.product-labels.index' },
    'settings.product-labels.studio': { title: 'Designer de etiqueta', icon: 'object-group', closable: true, tabKey: 'settings.product-labels.studio' },
    'settings.print-layouts.index': { title: 'Layouts de impressão', icon: 'file-lines', closable: true, tabKey: 'settings.print-layouts.index' },
    'settings.print-layouts.studio': { title: 'Designer de layout', icon: 'object-group', closable: true, tabKey: 'settings.print-layouts.studio' },
    'financial.titles.index': { title: 'Títulos', icon: 'money-bill', closable: true, tabKey: 'financial.titles.index' },
    'financial.settlements.index': { title: 'Baixas', icon: 'hand-holding-dollar', closable: true, tabKey: 'financial.settlements.index' },
    'financial.cash-flow.index': { title: 'Fluxo de caixa', icon: 'chart-line', closable: true, tabKey: 'financial.cash-flow.index' },
    'platform.pdv.index': { title: 'PDV', icon: 'store', closable: true, tabKey: 'platform.pdv.index' },
    'platform.webhooks.index': { title: 'Webhooks', icon: 'plug', closable: true, tabKey: 'platform.webhooks.index' },
    'platform.inbound-webhooks.index': { title: 'Webhooks de entrada', icon: 'tower-broadcast', closable: true, tabKey: 'platform.inbound-webhooks.index' },
    'platform.report-hub.index': { title: 'Hub Relatórios', icon: 'table', closable: true, tabKey: 'platform.report-hub.index' },
    'platform.bank-reconciliation.index': { title: 'Conciliação', icon: 'building-columns', closable: true, tabKey: 'platform.bank-reconciliation.index' },
    'platform.activation.index': {
        title: IMPLANTER_AGENT_NAME,
        icon: 'rocket',
        closable: true,
        tabKey: 'platform.activation.index',
    },
    'automation.agents.index': { title: 'Central de agentes', icon: 'robot', closable: true, tabKey: 'automation.agents.index' },
    'automation.agents.diary': { title: 'Diário do agente', icon: 'clock-rotate-left', closable: true, tabKey: 'automation.agents.index' },
    'construtor.index': { title: 'Construtor de telas', icon: 'wand-magic-sparkles', closable: true, tabKey: 'construtor.index' },
    'construtor.studio.show': { title: 'Construtor de telas', icon: 'wand-magic-sparkles', closable: true, tabKey: 'construtor.studio.show' },
    'construtor.pages.show': { title: 'Tela personalizada', icon: 'table', closable: true, tabKey: 'construtor.pages.show' },
    'settings.statuses.index': { title: 'Situações', icon: 'flag', closable: true, tabKey: 'settings.statuses.index' },
    'settings.custom-fields.index': { title: 'Campos extras', icon: 'sliders', closable: true, tabKey: 'settings.custom-fields.index' },
    'settings.form-required-fields.index': { title: 'Campos obrigatórios', icon: 'asterisk', closable: true, tabKey: 'settings.form-required-fields.index' },
    'settings.form-field-defaults.index': { title: 'Valores padrão', icon: 'clipboard-list', closable: true, tabKey: 'settings.form-field-defaults.index' },
    'settings.warehouses.index': { title: 'Depósitos', icon: 'warehouse', closable: true, tabKey: 'settings.warehouses.index' },
    'platform.tenants.index': { title: 'Empresas', icon: 'building', closable: true, tabKey: 'platform.tenants.index' },
    'platform.field-billing.index': { title: 'Faturamento Field', icon: 'file-invoice-dollar', closable: true, tabKey: 'platform.field-billing.index' },
    'platform.ai-usage.index': { title: 'Uso de IA', icon: 'wand-magic-sparkles', closable: true, tabKey: 'platform.ai-usage.index' },
    'settings.users.index': { title: 'Usuários', icon: 'users', closable: true, tabKey: 'settings.users.index' },
    'settings.roles.index': { title: 'Perfis', icon: 'user-shield', closable: true, tabKey: 'settings.roles.index' },
    'notifications.index': { title: 'Notificações', icon: 'bell', closable: true, tabKey: 'notifications.index' },
    'profile.edit': { title: 'Meu perfil', icon: 'user', closable: true, tabKey: 'profile.edit' },
    'profile.api-tokens.index': { title: 'Tokens da API', icon: 'key', closable: true, tabKey: 'profile.api-tokens.index' },
    'password.confirm': { title: 'Confirmar senha', icon: 'lock', closable: true, tabKey: 'profile.api-tokens.index' },
    'settings.chart-of-accounts.index': { title: 'Plano de contas', icon: 'list', closable: true, tabKey: 'settings.chart-of-accounts.index' },
    'settings.cost-centers.index': { title: 'Centros de custo', icon: 'sitemap', closable: true, tabKey: 'settings.cost-centers.index' },
    'settings.payment-methods.index': { title: 'Formas de pagamento', icon: 'credit-card', closable: true, tabKey: 'settings.payment-methods.index' },
    'settings.pdv-registers.index': { title: 'Caixas PDV', icon: 'cash-register', closable: true, tabKey: 'settings.pdv-registers.index' },
    'settings.pdv-scales.index': { title: 'Balanças PDV', icon: 'weight-scale', closable: true, tabKey: 'settings.pdv-scales.index' },
    'settings.pdv-settings.index': { title: 'Configurações PDV', icon: 'sliders', closable: true, tabKey: 'settings.pdv-settings.index' },
    'settings.financial-accounts.index': { title: 'Contas financeiras', icon: 'building-columns', closable: true, tabKey: 'settings.financial-accounts.index' },
};

export const COCKPIT_TAB_KEY = 'cockpit';

export function isCockpitTab(tab) {
    if (!tab) {
        return false;
    }

    return (
        tab.tabKey === COCKPIT_TAB_KEY
        || tab.route === 'cockpit.index'
        || tab.route === 'dashboard'
    );
}

export function createCockpitTab() {
    const meta = routeTabMeta['cockpit.index'];
    let href = null;

    try {
        if (typeof window !== 'undefined' && typeof route === 'function') {
            href = route('cockpit.index');
        }
    } catch {
        href = typeof window !== 'undefined' ? '/cockpit' : null;
    }

    return {
        tabKey: COCKPIT_TAB_KEY,
        route: 'cockpit.index',
        title: meta.title,
        icon: meta.icon,
        closable: false,
        href,
    };
}

/** Atalhos de Configurações (IA do menu — telas já existentes). */
export const settingsMenuItems = [
    { route: 'settings.company-modules.index', label: 'O que usamos aqui', icon: 'puzzle-piece' },
    { route: 'settings.general.index', label: 'Gerais', icon: 'gear' },
    { route: 'settings.print-layouts.index', label: 'Layouts de impressão', icon: 'file-lines' },
    { route: 'settings.users.index', label: 'Usuários', icon: 'user-gear' },
    { route: 'settings.roles.index', label: 'Perfis', icon: 'user-shield' },
];

export const sidebarMenu = [
    {
        section: 'Início',
        icon: 'gauge-high',
        collapsible: false,
        hideHeading: true,
        items: [{ route: 'cockpit.index', label: 'Cockpit', icon: 'gauge-high' }],
    },
    {
        section: 'Cadastros',
        icon: 'address-book',
        items: [
            {
                label: 'Parceiros',
                icon: 'users',
                children: [
                    { route: 'partners.index', label: 'Parceiros', icon: 'users' },
                    ...partnerRoleMenuItems,
                ],
            },
            {
                label: 'Produtos',
                icon: 'box',
                children: [
                    { route: 'products.index', label: 'Produtos', icon: 'box' },
                    { route: 'products.equipments.index', label: 'Equipamentos', icon: 'barcode' },
                    { route: 'settings.product-units.index', label: 'Unidades', icon: 'ruler' },
                    { route: 'settings.product-labels.index', label: 'Etiquetas', icon: 'tag' },
                    { route: 'commercial.price-tables.index', label: 'Tabelas de preço', icon: 'tags' },
                ],
            },
            {
                label: 'Serviços',
                icon: 'briefcase',
                children: [
                    { route: 'services.index', label: 'Serviços', icon: 'briefcase' },
                    { route: 'fiscal.service-activities.index', label: 'Atividades de serviço', icon: 'briefcase' },
                ],
            },
            {
                label: 'Filiais',
                icon: 'building',
                children: [
                    { route: 'branches.index', label: 'Filiais', icon: 'building' },
                    { route: 'settings.warehouses.index', label: 'Depósitos', icon: 'warehouse' },
                ],
            },
            {
                label: 'Fiscal',
                icon: 'percent',
                children: [
                    { route: 'fiscal.tax-groups.index', label: 'Tributações', icon: 'percent' },
                    { route: 'fiscal.ncms.index', label: 'NCM', icon: 'barcode' },
                    { route: 'fiscal.operation-natures.index', label: 'Naturezas', icon: 'file-invoice' },
                    { route: 'fiscal.interstate-rates.index', label: 'ICMS interestadual', icon: 'map' },
                    { route: 'fiscal.contract-templates.index', label: 'Modelos de contrato', icon: 'file-contract' },
                ],
            },
            {
                label: 'Financeiro',
                icon: 'money-bill',
                children: [
                    { route: 'settings.chart-of-accounts.index', label: 'Plano de contas', icon: 'list' },
                    { route: 'settings.cost-centers.index', label: 'Centros de custo', icon: 'sitemap' },
                    { route: 'settings.payment-methods.index', label: 'Formas de pagamento', icon: 'credit-card' },
                    { route: 'settings.financial-accounts.index', label: 'Contas financeiras', icon: 'building-columns' },
                ],
            },
            {
                label: 'Auxiliares',
                icon: 'list-check',
                children: [
                    { route: 'settings.contact-types.index', label: 'Tipos de contato', icon: 'address-book' },
                    { route: 'settings.address-types.index', label: 'Tipos de endereço', icon: 'map-location-dot' },
                    { route: 'settings.partner-origins.index', label: 'Origens de parceiro', icon: 'bullhorn' },
                    { route: 'settings.partner-classifications.index', label: 'Classificações de parceiro', icon: 'layer-group' },
                    { route: 'settings.sales-channels.index', label: 'Canais de venda', icon: 'store' },
                    { route: 'settings.pdv-registers.index', label: 'Caixas PDV', icon: 'cash-register' },
                    { route: 'settings.pdv-scales.index', label: 'Balanças PDV', icon: 'weight-scale' },
                    { route: 'settings.pdv-settings.index', label: 'Configurações PDV', icon: 'sliders' },
                    { route: 'settings.custom-fields.index', label: 'Campos extras', icon: 'sliders' },
                    { route: 'settings.form-required-fields.index', label: 'Campos obrigatórios', icon: 'asterisk' },
                    { route: 'settings.form-field-defaults.index', label: 'Valores padrão', icon: 'clipboard-list' },
                    { route: 'settings.statuses.index', label: 'Situações', icon: 'flag' },
                ],
            },
        ],
    },
    {
        section: 'Comercial',
        icon: 'handshake',
        items: [
            { route: 'commercial.quotations.index', label: 'Orçamentos', icon: 'file-invoice' },
            { route: 'commercial.rentals.index', label: 'Locações', icon: 'file-signature' },
            { route: 'availability.index', label: 'Disponibilidade', icon: 'calendar-check' },
            { route: 'operation.sales.index', label: 'Vendas', icon: 'cash-register' },
            { route: 'operation.returns.index', label: 'Trocas e devoluções', icon: 'rotate-left' },
            { route: 'platform.pdv.index', label: 'PDV balcão', icon: 'store' },
        ],
    },
    {
        section: 'Operação',
        icon: 'gears',
        items: [
            {
                label: 'Logística',
                icon: 'truck',
                children: [
                    { route: 'operation.commitments.index', label: 'Reservas', icon: 'bookmark' },
                    { route: 'operation.shipments.index', label: 'Envios', icon: 'truck' },
                    { route: 'operation.rental-returns.index', label: 'Retornos de locação', icon: 'rotate-left' },
                    { route: 'operation.inspections.index', label: 'Vistorias', icon: 'clipboard-check' },
                ],
            },
            { route: 'operation.service-orders.index', label: 'Ordens de serviço', icon: 'screwdriver-wrench' },
            {
                label: 'Estoque',
                icon: 'warehouse',
                children: [
                    { route: 'stock.index', label: 'Posição de estoque', icon: 'warehouse' },
                    { route: 'stock.movements.index', label: 'Movimentações', icon: 'arrows-left-right' },
                    { route: 'stock.transfers.index', label: 'Transferências', icon: 'right-left' },
                ],
            },
            {
                label: 'Compras',
                icon: 'cart-shopping',
                children: [
                    { route: 'operation.purchase-quotes.index', label: 'Cotações de compra', icon: 'file-invoice-dollar' },
                    { route: 'operation.purchases.index', label: 'Compras', icon: 'cart-shopping' },
                ],
            },
        ],
    },
    {
        section: 'Financeiro',
        icon: 'coins',
        items: [
            { route: 'financial.titles.receivable', label: 'Contas a receber', icon: 'arrow-down' },
            { route: 'financial.titles.payable', label: 'Contas a pagar', icon: 'arrow-up' },
            { route: 'financial.settlements.index', label: 'Baixas', icon: 'hand-holding-dollar' },
            { route: 'financial.cash-flow.index', label: 'Fluxo de caixa', icon: 'chart-line' },
            { route: 'financial.reports.dre', label: 'DRE', icon: 'chart-column' },
            { route: 'financial.boletos.index', label: 'Boletos', icon: 'barcode' },
            { route: 'platform.bank-reconciliation.index', label: 'Conciliação', icon: 'building-columns' },
        ],
    },
    {
        section: 'Fiscal',
        icon: 'file-invoice',
        items: [
            { route: 'fiscal.documents.index', label: 'NF-e / NFS-e / NFC-e', icon: 'file-lines' },
            { route: 'fiscal.billing.index', label: 'Faturamento', icon: 'receipt' },
            { route: 'fiscal.contracts.index', label: 'Contratos', icon: 'file-contract' },
            { route: 'fiscal.reports.withholdings', label: 'Retenções', icon: 'percent' },
            { route: 'fiscal.simulator.index', label: 'Simulador', icon: 'calculator' },
        ],
    },
    {
        section: 'Atendimentos',
        icon: 'headset',
        items: [
            { route: 'operation.tickets.index', label: 'Chamados', icon: 'headset' },
            { route: 'settings.sla-policies.index', label: 'Políticas de SLA', icon: 'clock' },
        ],
    },
    {
        section: 'Serviços de campo',
        icon: 'location-dot',
        items: [
            { route: 'field.visits.index', label: 'Visitas', icon: 'location-dot' },
            {
                label: 'Despacho',
                icon: 'calendar-days',
                children: [
                    { route: 'field.dispatch.calendar', label: 'Calendário', icon: 'calendar' },
                    { route: 'field.dispatch.timeline', label: 'Linha do tempo', icon: 'bars-staggered' },
                    { route: 'field.dispatch.map', label: 'Mapa', icon: 'map' },
                    { route: 'field.control-panel.index', label: 'Painel de controle', icon: 'gauge-high' },
                    { route: 'field.routes.history', label: 'Histórico de rotas', icon: 'route' },
                ],
            },
            { route: 'field.pendings.index', label: 'Pendências', icon: 'clipboard-list' },
            {
                label: 'Cadastros',
                icon: 'folder',
                children: [
                    { route: 'field.activity-types.index', label: 'Tipos de atividade', icon: 'list-check' },
                    { route: 'field.form-templates.index', label: 'Formulários', icon: 'file-lines' },
                    { route: 'field.skills.index', label: 'Habilidades', icon: 'star' },
                    { route: 'field.teams.index', label: 'Equipes', icon: 'people-group' },
                    { route: 'field.recurrences.index', label: 'Recorrências', icon: 'rotate' },
                ],
            },
            { route: 'field.expenses.index', label: 'Despesas', icon: 'receipt' },
            { route: 'field.territories.index', label: 'Territórios', icon: 'map-location-dot' },
            { route: 'field.absences.index', label: 'Ausências', icon: 'calendar-xmark' },
            { route: 'field.settings.public-links', label: 'Links públicos', icon: 'link' },
            { route: 'field.pmoc.import', label: 'Importar PMOC', icon: 'file-import' },
            { route: 'field.settings.modules', label: 'Módulos contratados', icon: 'puzzle-piece' },
            { route: 'field.settings.cellphone', label: 'App celular', icon: 'mobile-screen' },
            { route: 'field.settings.satisfaction', label: 'Satisfação pós-visita', icon: 'star' },
        ],
    },
    {
        section: 'Hub Relatórios',
        icon: 'table',
        collapsible: false,
        hideHeading: true,
        items: [{ route: 'platform.report-hub.index', label: 'Hub Relatórios', icon: 'table' }],
    },
    {
        section: 'Plataforma',
        icon: 'layer-group',
        items: [
            { route: 'platform.tenants.index', label: 'Empresas', icon: 'building', masterOnly: true },
            { route: 'platform.field-billing.index', label: 'Faturamento Field', icon: 'file-invoice-dollar', masterOnly: true },
            { route: 'platform.ai-usage.index', label: 'Uso de IA', icon: 'wand-magic-sparkles', masterOnly: true },
            { route: 'automation.agents.index', label: 'Central de agentes', icon: 'robot' },
            { route: 'construtor.index', label: 'Construtor de telas', icon: 'wand-magic-sparkles' },
            { route: 'platform.webhooks.index', label: 'Webhooks', icon: 'plug' },
            { route: 'platform.inbound-webhooks.index', label: 'Webhooks de entrada', icon: 'tower-broadcast' },
            { route: 'scramble.docs.ui', label: 'Documentação da API', icon: 'book', external: true },
            { route: 'platform.activation.index', label: IMPLANTER_AGENT_NAME, icon: 'rocket' },
        ],
    },
    {
        section: 'Configurações',
        icon: 'gear',
        items: settingsMenuItems,
    },
];

export function resolveTabMeta(routeName) {
    if (!routeName) {
        return routeTabMeta['cockpit.index'];
    }

    return (
        routeTabMeta[routeName] || {
            title: routeName,
            icon: 'file',
            closable: true,
            tabKey: routeName,
        }
    );
}

export function isRouteActive(routeName) {
    let current = null;

    try {
        current = typeof route === 'function' ? route().current() : null;
    } catch {
        current = null;
    }

    if (!current) {
        return false;
    }
    if (current === routeName) {
        return true;
    }
    const prefix = routeName.replace('.index', '');
    return current.startsWith(`${prefix}.`);
}

/** Destaca item do sidebar pela aba workspace ativa (não só pela rota Inertia). */
export function isWorkspaceTabActive(routeName, activeTabKey, itemTabKey = null) {
    if (!activeTabKey) {
        return isRouteActive(routeName);
    }

    if (itemTabKey) {
        return itemTabKey === activeTabKey;
    }

    const meta = resolveTabMeta(routeName);

    return meta.tabKey === activeTabKey;
}

export function isSidebarGroupActive(item, activeTabKey) {
    if (item.heading) {
        return false;
    }

    if (item.route && !item.children?.length && !item.items?.length) {
        return isWorkspaceTabActive(item.route, activeTabKey);
    }

    const nodes = (item.children ?? item.items ?? []).filter((child) => !child.heading);

    return nodes.some((child) => isSidebarGroupActive(child, activeTabKey));
}

function filterSidebarNodes(nodes, permissions, isMaster, sidebarViewPermissions, companyModules) {
    return (nodes ?? [])
        .map((item) => {
            if (item.masterOnly && !isMaster) {
                return null;
            }

            const children = filterSidebarNodes(
                item.children ?? item.items,
                permissions,
                isMaster,
                sidebarViewPermissions,
                companyModules,
            );

            if (item.route) {
                const required = sidebarViewPermissions?.[item.route];

                if (required) {
                    const allowed = Array.isArray(required) ? required : [required];
                    const hasAccess = allowed.some((permission) => permissions.includes(permission));

                    if (!hasAccess) {
                        return null;
                    }
                }

                if (!isCompanyRouteAllowed(item.route, companyModules)) {
                    return null;
                }
            }

            if (children.length > 0) {
                return { ...item, children: children.length ? children : undefined, items: children.length ? children : undefined };
            }

            if (item.children?.length || item.items?.length) {
                return null;
            }

            return item;
        })
        .filter(Boolean);
}

export function resolveSidebarMenu(
    isMaster = false,
    permissions = [],
    sidebarViewPermissions = {},
    companyModules = null,
) {
    return sidebarMenu
        .map((group) => ({
            ...group,
            items: filterSidebarNodes(group.items, permissions, isMaster, sidebarViewPermissions, companyModules),
        }))
        .filter((group) => (group.items?.length ?? 0) > 0);
}

function collectSidebarRoutes(nodes, acc = []) {
    for (const node of nodes ?? []) {
        if (node.heading) {
            continue;
        }

        if (node.route) {
            acc.push(node.route);
        }

        collectSidebarRoutes(node.children ?? node.items, acc);
    }

    return acc;
}

/** Rotas alcançáveis pelo sidebar (inclui atalhos de configurações). */
export function flattenSidebarRoutes(isMaster = false) {
    return collectSidebarRoutes(resolveSidebarMenu(isMaster));
}

/**
 * Abas recentes do workspace (sessionStorage / context), sem Cockpit.
 */
export function recentSidebarTabs(tabs, limit = 4) {
    return [...(tabs ?? [])]
        .reverse()
        .filter((tab) => tab?.route && !isCockpitTab(tab))
        .filter((tab, index, list) => list.findIndex((item) => item.tabKey === tab.tabKey) === index)
        .slice(0, limit);
}
