/**
 * Metadados de apresentação por rota index — modal size, colunas default e busca.
 * Filtros TQL ficam no backend (*TqlFields.php); aqui só UX de listagem/modal.
 */
export const entityPresentation = {
    'partners.index': { modalSize: 'fullscreen', modalModes: ['edit', 'show'] },
    'products.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'products.equipments.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit', 'show'] },
    'services.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'branches.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.warehouses.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'automation.agents.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit', 'show'] },
    'settings.statuses.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.sla-policies.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'platform.tenants.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'platform.inbound-webhooks.index': { modalSize: 'fullscreen', modalModes: [] },
    'platform.ai-usage.index': { modalSize: 'fullscreen', modalModes: [] },
    'platform.activation.index': { modalSize: 'fullscreen', modalModes: ['create'] },
    'settings.users.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.roles.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.custom-fields.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.form-required-fields.index': { modalSize: 'lg', modalModes: [] },
    'settings.form-field-defaults.index': { modalSize: 'lg', modalModes: [] },
    'settings.chart-of-accounts.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
    'settings.cost-centers.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.payment-methods.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.financial-accounts.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'settings.product-units.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.product-labels.index': { modalSize: 'md', modalModes: ['create', 'edit', 'studio'] },
    'settings.print-layouts.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit', 'studio'] },
    'settings.product-labels.studio': { modalSize: 'fullscreen', modalModes: [] },
    'settings.print-layouts.studio': { modalSize: 'fullscreen', modalModes: [] },
    'settings.contact-types.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.address-types.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.partner-origins.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.partner-classifications.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'settings.sales-channels.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'fiscal.tax-groups.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'fiscal.ncms.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'fiscal.operation-natures.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'fiscal.interstate-rates.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'fiscal.service-activities.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'fiscal.contract-templates.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
    'commercial.documents.index': { modalSize: 'fullscreen', modalModes: ['create', 'show-rental'] },
    'commercial.quotations.index': { modalSize: 'fullscreen', modalModes: ['create', 'duplicate', 'edit-quotation', 'show-quotation', 'convert-quotation'] },
    'commercial.proposals.index': { modalSize: 'fullscreen', modalModes: ['show-rental'] },
    'commercial.negotiations.index': { modalSize: 'fullscreen', modalModes: ['show-rental'] },
    'commercial.rentals.index': { modalSize: 'fullscreen', modalModes: ['create', 'duplicate', 'edit-rental', 'show-rental'] },
    'commercial.price-tables.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'operation.sales.index': { modalSize: 'fullscreen', modalModes: ['create', 'duplicate', 'show-sale'] },
    'operation.purchases.index': { modalSize: 'fullscreen', modalModes: ['create', 'show-purchase', 'edit-purchase'] },
    'operation.purchase-quotes.index': { modalSize: 'fullscreen', modalModes: ['create', 'show-quote'] },
    'operation.commitments.index': { modalSize: 'fullscreen', modalModes: ['show'] },
    'operation.shipments.index': { modalSize: 'fullscreen', modalModes: ['create', 'show'] },
    'operation.returns.index': { modalSize: 'fullscreen', modalModes: ['create', 'show'] },
    'operation.rental-returns.index': { modalSize: 'fullscreen', modalModes: ['create', 'show'] },
    'operation.inspections.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit', 'show'] },
    'operation.service-orders.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit', 'show'] },
    'field.visits.index': { modalSize: 'lg', modalModes: ['create', 'show'] },
    'field.activity-types.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.pendings.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.form-templates.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
    'field.recurrences.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.vehicles.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.teams.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.expenses.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
    'field.skills.index': { modalSize: 'md', modalModes: ['create', 'edit'] },
    'field.catalog.index': { modalSize: 'md', modalModes: [] },
    'field.territories.index': { modalSize: 'md', modalModes: ['create'] },
    'field.absences.index': { modalSize: 'md', modalModes: ['create'] },
    'field.settings.public-links': { modalSize: 'md', modalModes: ['create'] },
    'field.pmoc.import': { modalSize: 'lg', modalModes: [] },
    'field.settings.modules': { modalSize: 'md', modalModes: ['edit'] },
    'field.dispatch.calendar': { modalSize: 'md', modalModes: [] },
    'field.dispatch.timeline': { modalSize: 'md', modalModes: [] },
    'field.dispatch.map': { modalSize: 'md', modalModes: [] },
    'financial.titles.index': { modalSize: 'lg', modalModes: ['create'] },
    'financial.settlements.index': { modalSize: 'lg', modalModes: ['create'] },
    'fiscal.documents.index': { modalSize: 'fullscreen', modalModes: ['show-fiscal'] },
    'fiscal.billing.index': { modalSize: 'xl', modalModes: ['show'] },
    'fiscal.contracts.index': { modalSize: 'fullscreen', modalModes: ['show'] },
    'platform.webhooks.index': { modalSize: 'fullscreen', modalModes: ['create', 'edit'] },
    'construtor.index': { modalSize: 'md', modalModes: ['create', 'connections', 'studio'] },
    'stock.index': { modalSize: 'fullscreen', modalModes: ['create'] },
    'stock.transfers.index': { modalSize: 'fullscreen', modalModes: ['transfer'] },
    'platform.pdv.index': { modalSize: 'lg', modalModes: ['open-cash', 'sessions', 'show-session'] },
    'platform.pdv.sessions': { modalSize: 'fullscreen', modalModes: ['show-session'] },
    'settings.pdv-registers.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
    'settings.pdv-scales.index': { modalSize: 'lg', modalModes: ['create', 'edit'] },
};

const lookupRoutes = [
    'settings.product-units.index',
    'settings.contact-types.index',
    'settings.address-types.index',
    'settings.partner-origins.index',
    'settings.partner-classifications.index',
    'settings.sales-channels.index',
];

lookupRoutes.forEach((routeName) => {
    if (!entityPresentation[routeName]) {
        entityPresentation[routeName] = { modalSize: 'md', modalModes: ['create', 'edit'] };
    }
});

export function resolveEntityPresentation(routeName) {
    return entityPresentation[routeName] ?? { modalSize: 'md', modalModes: ['create', 'edit'] };
}

export function resolveModalSize(routeName) {
    return resolveEntityPresentation(routeName).modalSize ?? 'md';
}
