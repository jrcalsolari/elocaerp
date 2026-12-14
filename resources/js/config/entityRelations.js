import { codedOptionLabel } from '@/config/formClasses';
import { financialTitleDescriptor } from '@/utils/financialTitleDisplay';
import { formatProductLabel } from '@/utils/productLabel';

/**
 * Metadados de campos de entidade — espelha config/relation_entities.php
 */
/** Autocomplete de documento novo: só parceiros ativos (RN-PAR-05, QA2-COM-031). */
export const ACTIVE_PARTNERS_ONLY = Object.freeze({ active_only: 1 });

export const entityRelations = {
    productUnit: {
        label: 'Unidade',
        optionsProp: 'productUnits',
        valueKey: 'code',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    contactType: {
        label: 'Tipo de contato',
        optionsProp: 'contactTypes',
        valueKey: 'name',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    addressType: {
        label: 'Tipo de endereço',
        optionsProp: 'addressTypes',
        valueKey: 'name',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    partnerOrigin: {
        label: 'Origem',
        optionsProp: 'partnerOrigins',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    partnerClassification: {
        label: 'Classificação',
        optionsProp: 'partnerClassifications',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    salesChannel: {
        label: 'Canal de venda',
        optionsProp: 'salesChannels',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    priceTable: {
        label: 'Tabela de preço',
        optionsProp: 'priceTables',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
    },
    paymentMethod: {
        label: 'Forma de pagamento',
        optionsProp: 'paymentMethods',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'paymentMethod',
        modalSize: 'md',
        formKey: 'paymentMethod',
    },
    productCategory: {
        label: 'Categoria',
        optionsProp: 'categories',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'productCategory',
        modalSize: 'md',
        formKey: 'productCategory',
    },
    taxGroup: {
        label: 'Tributação',
        optionsProp: 'taxGroups',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'taxGroup',
        modalSize: 'md',
        formKey: 'taxGroup',
    },
    serviceActivity: {
        label: 'Atividade de serviço',
        optionsProp: 'serviceActivities',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'description',
        kind: 'serviceActivity',
        modalSize: 'md',
        formKey: 'serviceActivity',
    },
    ncm: {
        label: 'NCM',
        optionsProp: 'ncms',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'description',
        kind: 'ncm',
        modalSize: 'md',
        formKey: 'ncm',
        search: true,
        searchEntity: 'ncms',
        getLabel: (item) => {
            const code = String(item.code ?? '').replace(/\D/g, '');
            const formatted = code.length === 8
                ? `${code.slice(0, 4)}.${code.slice(4, 6)}.${code.slice(6, 8)}`
                : (item.code ?? '');
            return item.description ? codedOptionLabel(formatted, item.description) : formatted;
        },
    },
    branch: {
        label: 'Filial',
        optionsProp: 'branches',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'branch',
        modalSize: 'fullscreen',
        formKey: 'branch',
    },
    warehouse: {
        label: 'Depósito',
        optionsProp: 'warehouses',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'warehouse',
        modalSize: 'md',
        formKey: 'warehouse',
    },
    chartOfAccount: {
        label: 'Conta contábil',
        optionsProp: 'parentOptions',
        valueKey: 'id',
        recordKey: 'id',
        getLabel: (item) => (item.code ? codedOptionLabel(item.code, item.name) : item.name),
        kind: 'chartOfAccount',
        modalSize: 'lg',
        formKey: 'chartOfAccount',
    },
    costCenter: {
        label: 'Centro de custo',
        optionsProp: 'costCenters',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'lookup',
        modalSize: 'md',
        formKey: 'lookup',
    },
    financialAccount: {
        label: 'Conta financeira',
        optionsProp: 'financialAccounts',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'financialAccount',
        modalSize: 'fullscreen',
        formKey: 'financialAccount',
    },
    commercialResponsible: {
        label: 'Responsável comercial',
        optionsProp: 'commercialResponsibles',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'user',
        modalSize: 'lg',
        formKey: 'user',
    },
    partner: {
        label: 'Parceiro',
        optionsProp: 'partners',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'partner',
        modalSize: 'fullscreen',
        formKey: 'partner',
        search: true,
        searchEntity: 'partners',
    },
    client: {
        label: 'Cliente',
        optionsProp: 'partners',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'client',
        modalSize: 'fullscreen',
        formKey: 'partner',
        search: true,
        searchEntity: 'clients',
    },
    carrier: {
        label: 'Transportadora',
        optionsProp: 'carriers',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'carrier',
        modalSize: 'fullscreen',
        formKey: 'carrier',
        search: true,
        searchEntity: 'partners',
    },
    representative: {
        label: 'Vendedor',
        optionsProp: 'representatives',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'representative',
        modalSize: 'fullscreen',
        formKey: 'representative',
        search: false,
    },
    technician: {
        label: 'Técnico',
        optionsProp: 'technicians',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'employee',
        modalSize: 'fullscreen',
        formKey: 'employee',
        search: false,
    },
    supplierPartner: {
        label: 'Fornecedor',
        optionsProp: 'supplierPartners',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'supplierPartner',
        modalSize: 'fullscreen',
        formKey: 'supplierPartner',
        search: true,
        searchEntity: 'partners',
    },
    product: {
        label: 'Produto',
        optionsProp: 'products',
        valueKey: 'id',
        recordKey: 'id',
        getLabel: (item) => formatProductLabel(item, item.name),
        kind: 'product',
        modalSize: 'fullscreen',
        formKey: 'product',
        search: true,
        searchEntity: 'products',
    },
    serviceProduct: {
        label: 'Serviço',
        optionsProp: 'serviceProducts',
        valueKey: 'id',
        recordKey: 'id',
        kind: 'serviceProduct',
        modalSize: 'fullscreen',
        formKey: 'serviceProduct',
        search: true,
        searchEntity: 'products',
    },
    commercialDocument: {
        label: 'Documento comercial',
        optionsProp: 'documents',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'number',
        getLabel: (item) => item.number || `#${item.id}`,
        kind: 'commercialDocument',
        modalSize: 'fullscreen',
        formKey: 'commercialDocument',
        warnOnCreate: true,
    },
    rentalDocument: {
        label: 'Locação',
        optionsProp: 'documents',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'number',
        getLabel: (item) => item.number || item.label || `#${item.id}`,
        kind: 'commercialDocument',
        modalSize: 'fullscreen',
        formKey: 'commercialDocument',
        search: true,
        searchEntity: 'shippableRentals',
        canCreate: false,
        canEdit: false,
    },
    shipment: {
        label: 'Envio',
        optionsProp: 'shipments',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'label',
        getLabel: (item) => item.label
            || (item.document?.number ? `Envio de ${item.document.number}` : null)
            || (item.number ? `Envio de ${item.number}` : null)
            || 'Envio',
        kind: 'shipment',
        modalSize: 'fullscreen',
        formKey: 'shipment',
        warnOnCreate: true,
    },
    returnEntry: {
        label: 'Retorno',
        optionsProp: 'returns',
        valueKey: 'id',
        recordKey: 'id',
        // QA2-COM-029: rótulo legível (locação + data) vindo do backend; o uuid nunca aparece.
        getLabel: (item) => item.label ?? (item.number ? `Retorno ${item.number}` : 'Retorno'),
        kind: 'returnEntry',
        modalSize: 'fullscreen',
        formKey: 'returnEntry',
        warnOnCreate: true,
    },
    inspection: {
        label: 'Vistoria',
        optionsProp: 'inspections',
        valueKey: 'id',
        recordKey: 'id',
        getLabel: (item) => `Vistoria #${item.id}`,
        kind: 'inspection',
        modalSize: 'fullscreen',
        formKey: 'inspection',
        warnOnCreate: true,
    },
    financialTitle: {
        label: 'Título financeiro',
        optionsProp: 'financialTitles',
        valueKey: 'id',
        recordKey: 'id',
        labelKey: 'description',
        getLabel: (item) => financialTitleDescriptor(item),
        kind: 'financialTitle',
        modalSize: 'fullscreen',
        formKey: 'financialTitle',
        warnOnCreate: true,
    },
    asset: {
        label: 'Bem seriado',
        optionsProp: 'assets',
        valueKey: 'id',
        recordKey: 'id',
        getLabel: (item) => item.asset_tag || item.serial_number || `#${item.id}`,
        kind: 'asset',
        modalSize: 'lg',
        formKey: 'asset',
        canCreate: false,
    },
};

export function resolveEntityRelation(relationKey) {
    const config = entityRelations[relationKey];
    if (!config) {
        throw new Error(`Relação desconhecida: ${relationKey}`);
    }
    return config;
}

export function getOptionLabel(item, config) {
    if (config.getLabel) {
        const custom = config.getLabel(item);
        if (custom) {
            return custom;
        }
    }
    if (item.label) {
        return item.label;
    }
    const labelKey = config.labelKey ?? 'name';
    const label = item[labelKey] ?? item.name ?? String(item.id ?? '');
    if (relationKeyUsesCode(config) && item.code && labelKey === 'name') {
        return `${item.name} (${item.code})`;
    }
    return label;
}

function relationKeyUsesCode(config) {
    return config.valueKey === 'code';
}

export function getOptionValue(item, config) {
    const key = config.valueKey ?? 'id';
    const value = item[key];
    return value ?? item.id;
}

export function resolveRecordId(value, options, config) {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const valueKey = config.valueKey ?? 'id';
    const recordKey = config.recordKey ?? valueKey;
    const match = options.find((opt) => String(getOptionValue(opt, config)) === String(value));

    if (match) {
        return match[recordKey] ?? match.id ?? null;
    }

    if (recordKey !== valueKey) {
        return null;
    }

    return value;
}
