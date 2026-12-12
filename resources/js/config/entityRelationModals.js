import { partnerRoles } from '@/config/partnerRoles';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';

/** Rótulos de lookup — espelham entityLabel das telas Settings/Lookup/Index. */
export const lookupEntityLabels = {
    productUnit: 'unidade',
    contactType: 'tipo de contato',
    addressType: 'tipo de endereço',
    partnerOrigin: 'origem',
    partnerClassification: 'classificação',
    costCenter: 'centro de custo',
    salesChannel: 'canal de venda',
};

const partnerRoleByRelationKey = Object.fromEntries(
    partnerRoles.map((role) => [role.roleKey === 'supplier' ? 'supplierPartner' : role.roleKey, role]),
);

/**
 * Metadados de modal por entidade de relação — títulos e rotas index iguais às telas originais.
 * @type {Record<string, {
 *   type: 'lookup' | 'listOverlay' | 'partnerListModals' | 'productListModals' | 'serviceListModals',
 *   indexRouteName?: string,
 *   createTitle?: string,
 *   editTitle?: string,
 *   size?: string,
 *   partnerRole?: object,
 *   modalType?: string,
 * }>}
 */
export const entityRelationModals = {
    productUnit: {
        type: 'lookup',
        indexRouteName: 'settings.product-units.index',
    },
    contactType: {
        type: 'lookup',
        indexRouteName: 'settings.contact-types.index',
    },
    addressType: {
        type: 'lookup',
        indexRouteName: 'settings.address-types.index',
    },
    partnerOrigin: {
        type: 'lookup',
        indexRouteName: 'settings.partner-origins.index',
    },
    partnerClassification: {
        type: 'lookup',
        indexRouteName: 'settings.partner-classifications.index',
    },
    salesChannel: {
        type: 'lookup',
        indexRouteName: 'settings.sales-channels.index',
    },
    costCenter: {
        type: 'lookup',
        indexRouteName: 'settings.cost-centers.index',
    },
    paymentMethod: {
        type: 'listOverlay',
        indexRouteName: 'settings.payment-methods.index',
        createTitle: 'Nova forma de pagamento',
        editTitle: 'Editar forma de pagamento',
        size: 'md',
    },
    productCategory: {
        type: 'listOverlay',
        createTitle: 'Nova categoria',
        editTitle: 'Editar categoria',
        size: 'md',
    },
    taxGroup: {
        type: 'listOverlay',
        indexRouteName: 'fiscal.tax-groups.index',
        createTitle: 'Nova tributação',
        editTitle: 'Editar tributação',
        size: 'fullscreen',
    },
    serviceActivity: {
        type: 'listOverlay',
        indexRouteName: 'fiscal.service-activities.index',
        createTitle: 'Nova atividade de serviço',
        editTitle: 'Editar atividade de serviço',
        size: 'md',
    },
    operationNature: {
        type: 'listOverlay',
        indexRouteName: 'fiscal.operation-natures.index',
        createTitle: 'Nova natureza de operação',
        editTitle: 'Editar natureza de operação',
        size: 'fullscreen',
    },
    ncm: {
        type: 'listOverlay',
        indexRouteName: 'fiscal.ncms.index',
        createTitle: 'Novo NCM',
        editTitle: 'Editar NCM',
        size: 'md',
    },
    branch: {
        type: 'listOverlay',
        indexRouteName: 'branches.index',
        createTitle: 'Nova filial',
        editTitle: 'Editar filial',
        size: 'fullscreen',
    },
    warehouse: {
        type: 'listOverlay',
        indexRouteName: 'settings.warehouses.index',
        createTitle: 'Novo depósito',
        editTitle: 'Editar depósito',
        size: 'md',
    },
    chartOfAccount: {
        type: 'listOverlay',
        indexRouteName: 'settings.chart-of-accounts.index',
        createTitle: 'Nova conta contábil',
        editTitle: 'Editar conta contábil',
        size: 'lg',
    },
    financialAccount: {
        type: 'listOverlay',
        indexRouteName: 'settings.financial-accounts.index',
        createTitle: 'Nova conta financeira',
        editTitle: 'Editar conta financeira',
        size: 'fullscreen',
    },
    commercialResponsible: {
        type: 'listOverlay',
        indexRouteName: 'settings.users.index',
        createTitle: 'Novo usuário',
        editTitle: 'Editar usuário',
        size: 'fullscreen',
    },
    partner: {
        type: 'partnerListModals',
        indexRouteName: 'partners.index',
    },
    client: {
        type: 'partnerListModals',
        indexRouteName: 'partners.clients.index',
        partnerRole: partnerRoleByRelationKey.client,
    },
    carrier: {
        type: 'partnerListModals',
        indexRouteName: 'partners.carriers.index',
        partnerRole: partnerRoleByRelationKey.carrier,
    },
    representative: {
        type: 'partnerListModals',
        indexRouteName: 'partners.representatives.index',
        partnerRole: partnerRoleByRelationKey.representative,
    },
    technician: {
        type: 'partnerListModals',
        indexRouteName: 'partners.employees.index',
        partnerRole: partnerRoleByRelationKey.employee,
    },
    supplierPartner: {
        type: 'partnerListModals',
        indexRouteName: 'partners.suppliers.index',
        partnerRole: partnerRoleByRelationKey.supplierPartner,
    },
    product: {
        type: 'productListModals',
        indexRouteName: 'products.index',
    },
    serviceProduct: {
        type: 'serviceListModals',
        indexRouteName: 'services.index',
        createTitle: 'Novo serviço',
        editTitle: 'Editar serviço',
    },
    commercialDocument: {
        type: 'listOverlay',
        indexRouteName: 'commercial.quotations.index',
        createTitle: 'Novo orçamento',
        modalType: 'quotation',
    },
    shipment: {
        type: 'listOverlay',
        indexRouteName: 'operation.shipments.index',
        createTitle: 'Novo envio',
    },
    returnEntry: {
        type: 'listOverlay',
        indexRouteName: 'operation.rental-returns.index',
        createTitle: 'Novo retorno de locação',
    },
    saleReturn: {
        type: 'listOverlay',
        indexRouteName: 'operation.returns.index',
        createTitle: 'Nova devolução',
    },
    inspection: {
        type: 'listOverlay',
        indexRouteName: 'operation.inspections.index',
        createTitle: 'Nova vistoria',
    },
    financialTitle: {
        type: 'listOverlay',
        indexRouteName: 'financial.titles.index',
        createTitle: 'Novo título financeiro',
    },
};

export function resolveEntityRelationModal(relationKey) {
    const config = entityRelationModals[relationKey];
    if (!config) {
        throw new Error(`Modal de relação desconhecido: ${relationKey}`);
    }
    return config;
}

export function resolveRelationModalTitle(relationKey, modalType) {
    const config = resolveEntityRelationModal(relationKey);

    if (config.type === 'lookup') {
        const entityLabel = lookupEntityLabels[relationKey] ?? relationKey;
        return modalType === 'edit' ? `Editar ${entityLabel}` : resolveNewEntityLabel(entityLabel);
    }

    if (modalType === 'edit') {
        return config.editTitle ?? `Editar registro`;
    }

    return config.createTitle ?? `Novo registro`;
}
