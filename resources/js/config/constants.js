export const partnerTypeLabels = {
    pf: 'Pessoa física',
    pj: 'Pessoa jurídica',
    foreign: 'Estrangeiro',
    simplified: 'Simplificado',
};

export const priceTablePurposeLabels = {
    sale: 'Venda',
    rental: 'Locação',
};

export const priceTablePurposeOptions = Object.entries(priceTablePurposeLabels).map(([value, label]) => ({
    value,
    label,
}));

export const operationNaturePatternLabels = {
    sale: 'Venda',
    purchase: 'Compra',
    rental: 'Locação',
    rental_return: 'Retorno de locação',
    service: 'Prestação de serviços',
};

export const operationNaturePatternOptions = Object.entries(operationNaturePatternLabels).map(([value, label]) => ({
    value,
    label,
}));

export const operationNatureDirectionLabels = {
    outbound: 'Saída',
    inbound: 'Entrada',
};

export const operationNatureDirectionOptions = Object.entries(operationNatureDirectionLabels).map(([value, label]) => ({
    value,
    label,
}));

export const controlModeLabels = {
    serialized: 'Seriado',
    quantity_tracked: 'Quantidade controlada',
    quantity_untracked: 'Quantidade não controlada',
    service: 'Serviço',
    property: 'Imóvel/ativo',
    kit: 'Kit',
};

export const controlModeOptions = Object.entries(controlModeLabels).map(([value, label]) => ({
    value,
    label,
}));

export const partnerRoleLabels = {
    is_lead: 'Lead',
    is_client: 'Cliente',
    is_supplier: 'Fornecedor',
    is_carrier: 'Transportadora',
    is_employee: 'Funcionário',
    is_representative: 'Representante',
};

export const icmsTaxpayerTypeLabels = {
    contribuinte: 'Contribuinte de ICMS',
    isento: 'Isento',
    nao_contribuinte: 'Não contribuinte',
};

/** NF-e / NFS-e — indicador IE do destinatário (tag indIEDest). */
export const indIeDestLabels = {
    1: '1 - Contribuinte ICMS (informar IE)',
    2: '2 - Contribuinte isento de IE',
    9: '9 - Não contribuinte',
};

/** Reforma tributária / compra pública — tipo de ente governamental (tpEnteGov). */
export const tpEnteGovLabels = {
    1: '1 - União',
    2: '2 - Estado',
    3: '3 - Distrito Federal',
    4: '4 - Município',
};

/** @deprecated Derive from tpEnteGov via TpEnteGov::sphereSlug — coluna public_sphere removida. */
export const publicSphereLabels = {
    nenhum: 'Nenhum (setor privado)',
    uniao: 'União',
    estado: 'Estado',
    df: 'Distrito Federal',
    municipio: 'Município',
};

export const publicSphereToTpEnteGov = {
    uniao: '1',
    estado: '2',
    df: '3',
    municipio: '4',
    nenhum: '',
};

export const assetConditionLabels = {
    excellent: 'Ótimo',
    good: 'Bom',
    fair: 'Regular',
    poor: 'Ruim',
};

export const assetStatusLabels = {
    available: 'Disponível',
    reserved: 'Reservado',
    allocated: 'Alocado',
    with_client: 'Com cliente',
    maintenance: 'Manutenção',
    sold: 'Vendido',
    /** Legado — exibir como Com cliente */
    rented: 'Com cliente',
};

export const inspectionStatusLabels = {
    pending: 'Pendente',
    in_progress: 'Em andamento',
    approved: 'Aprovada',
    rejected: 'Reprovada',
};

export const inspectionStatusTones = {
    pending: 'amber',
    in_progress: 'blue',
    approved: 'green',
    rejected: 'red',
};

export const shipmentStatusLabels = {
    draft: 'Rascunho',
    pending: 'Pendente',
    scheduled: 'Agendado',
    shipped: 'Enviado',
    in_transit: 'Em transporte',
    delivered: 'Entregue',
    completed: 'Concluído',
    cancelled: 'Cancelado',
};

export const shipmentStatusTones = {
    draft: 'gray',
    pending: 'amber',
    scheduled: 'blue',
    shipped: 'green',
    in_transit: 'indigo',
    delivered: 'green',
    completed: 'green',
    cancelled: 'gray',
};

export const returnStatusLabels = {
    scheduled: 'Agendado',
    pending: 'Pendente',
    received: 'Recebido',
    in_inspection: 'Em vistoria',
    completed: 'Concluído',
    cancelled: 'Cancelado',
};

export const saleReturnTypeLabels = {
    return: 'Devolução',
    exchange: 'Troca',
};

export const returnStatusTones = {
    scheduled: 'blue',
    pending: 'amber',
    received: 'green',
    in_inspection: 'indigo',
    completed: 'green',
    cancelled: 'gray',
};

export const maintenanceStatusLabels = {
    open: 'Aberta',
    in_progress: 'Em andamento',
    waiting_parts: 'Aguardando peças',
    completed: 'Concluída',
    cancelled: 'Cancelada',
};

export const maintenanceStatusTones = {
    open: 'amber',
    in_progress: 'blue',
    waiting_parts: 'indigo',
    completed: 'green',
    cancelled: 'gray',
};

export const serviceOrderPriorityLabels = {
    low: 'Baixa',
    medium: 'Média',
    high: 'Alta',
    urgent: 'Urgente',
    very_urgent: 'Muito urgente',
};

export const maintenanceTypeLabels = {
    corrective: 'Manutenção corretiva',
    preventive: 'Manutenção preventiva',
    technical_assistance: 'Assistência técnica',
    installation: 'Instalação',
    inspection: 'Inspeção',
    calibration: 'Calibração',
    warranty: 'Garantia',
    other: 'Outros',
};

export const commercialDocumentTypeLabels = {
    rental: 'Locação',
    quotation: 'Orçamento',
    proposal: 'Proposta',
    negotiation: 'Negociação',
    contract: 'Contrato',
    sale_order: 'Venda',
    sale: 'Venda',
    sale_return: 'Devolução de venda',
    purchase_order: 'Pedido de compra',
    service_order: 'Ordem de serviço',
    purchase_quote: 'Cotação de compra',
    ticket: 'Chamado',
};

export const commercialDocumentStatusLabels = {
    draft: 'Rascunho',
    negotiation: 'Em negociação',
    pending: 'Aguardando aprovação',
    approved: 'Aprovada',
    pending_signature: 'Aguardando assinatura',
    signed: 'Assinada',
    reserved: 'Reservada',
    in_preparation: 'Em preparação',
    partially_shipped: 'Parcialmente enviada',
    active: 'Ativa',
    partially_returned: 'Parcialmente retornada',
    renewing: 'Em renovação',
    completed: 'Encerrada',
    cancelled: 'Cancelada',
    reversed: 'Estornada',
};

export const commercialDocumentStatusTones = {
    draft: 'gray',
    negotiation: 'gray',
    pending: 'amber',
    approved: 'blue',
    pending_signature: 'amber',
    signed: 'blue',
    reserved: 'indigo',
    in_preparation: 'indigo',
    partially_shipped: 'indigo',
    active: 'green',
    partially_returned: 'green',
    renewing: 'blue',
    completed: 'indigo',
    cancelled: 'red',
    reversed: 'red',
};

export const rentalTransitionActionLabels = {
    negotiation: 'Iniciar negociação',
    pending: 'Enviar para aprovação',
    approved: 'Aprovar',
    draft: 'Reabrir',
    pending_signature: 'Enviar para assinatura',
    signed: 'Marcar assinada',
    reserved: 'Reservar',
    in_preparation: 'Iniciar preparação',
    partially_shipped: 'Registrar envio parcial',
    active: 'Ativar',
    partially_returned: 'Registrar retorno parcial',
    renewing: 'Renovar',
    completed: 'Encerrar',
};

export const financialTitleStatusLabels = {
    open: 'Em aberto',
    partial: 'Parcial',
    overdue: 'Atrasado',
    paid: 'Confirmado',
    cancelled: 'Cancelado',
};

export const financialTitleStatusTones = {
    open: 'indigo',
    partial: 'blue',
    overdue: 'red',
    paid: 'green',
    cancelled: 'gray',
};

export const fiscalDocumentStatusLabels = {
    draft: 'Rascunho',
    pending: 'Pendente',
    issued: 'Emitida',
    authorized: 'Autorizado',
    rejected: 'Rejeitado',
    cancelled: 'Cancelado',
    inutilized: 'Inutilizado',
    denied: 'Denegado',
    imported: 'Importado',
};

export const fiscalDocumentStatusTones = {
    draft: 'gray',
    pending: 'amber',
    issued: 'blue',
    authorized: 'green',
    rejected: 'red',
    cancelled: 'red',
    inutilized: 'red',
    denied: 'red',
    imported: 'sky',
};

export const fiscalDocumentTypeLabels = {
    rental_invoice: 'Fatura de locação',
    nfe: 'NF-e',
    nfse: 'NFS-e',
    nfce: 'NFC-e',
    nf_purchase: 'NF de compra',
};

export const fiscalDocumentEventTypeLabels = {
    cce: 'Carta de correção (CC-e)',
    cancelamento: 'Cancelamento',
    inutilizacao: 'Inutilização de numeração',
    pagamento_gov: 'Pagamento ao governo',
};

export const fiscalDocumentEventStatusLabels = {
    pending: 'Pendente',
    authorized: 'Autorizado',
    rejected: 'Rejeitado',
};

export const fiscalDocumentEventStatusTones = {
    pending: 'amber',
    authorized: 'green',
    rejected: 'red',
};

// Espelho de App\Enums\PaymentMethodType (mesma ordem; conferido por teste — QA2-X-008).
export const paymentMethodTypeOptions = [
    { value: 'cash', label: 'Dinheiro' },
    { value: 'pix', label: 'PIX' },
    { value: 'card', label: 'Cartão' },
    { value: 'bank_slip', label: 'Boleto' },
    { value: 'transfer', label: 'Transferência' },
    { value: 'other', label: 'Outro' },
];

export const paymentMethodTypeLabels = {
    ...Object.fromEntries(paymentMethodTypeOptions.map((option) => [option.value, option.label])),
    boleto: 'Boleto',
    credit_card: 'Cartão de crédito',
    debit_card: 'Cartão de débito',
};

export const financialAccountTypeLabels = {
    bank: 'Banco',
    cash: 'Caixa',
    investment: 'Investimento',
};

export const chartOfAccountTypeLabels = {
    asset: 'Ativo',
    liability: 'Passivo',
    equity: 'Patrimônio líquido',
    revenue: 'Receita',
    expense: 'Despesa',
};

export const fieldExpenseStatusLabels = {
    draft: 'Rascunho',
    submitted: 'Enviada',
    approved: 'Aprovada',
    rejected: 'Rejeitada',
};

export const billingCycleStatusLabels = {
    pending: 'Pendente',
    invoiced: 'Faturado',
    reversed: 'Estornado',
    cancelled: 'Cancelado',
};

export const billingCycleStatusTones = {
    pending: 'amber',
    invoiced: 'green',
    reversed: 'rose',
    cancelled: 'gray',
};

export const defaultAddressTypeOptions = [
    'Principal',
    'Entrega',
    'Cobrança',
    'Correspondência',
];

export const legacyAddressTypeMap = {
    main: 'Principal',
};

export function resolveAddressTypeOptions(addressTypes = []) {
    if (addressTypes.length > 0) {
        return addressTypes.map((type) => type.name);
    }

    return defaultAddressTypeOptions;
}

export function resolvePrimaryAddressType(addressTypes = []) {
    return addressTypes.find((type) => type.is_primary) ?? null;
}

export function resolvePrimaryAddressTypeName(addressTypes = []) {
    return resolvePrimaryAddressType(addressTypes)?.name
        ?? defaultAddressTypeOptions[0]
        ?? 'Principal';
}

export function resolveSecondaryAddressTypeName(addressTypes = []) {
    const primaryName = resolvePrimaryAddressTypeName(addressTypes);
    const options = resolveAddressTypeOptions(addressTypes);

    return options.find((name) => name !== primaryName) ?? options[0] ?? 'Entrega';
}

export function isPrimaryAddressTypeName(typeName, addressTypes = []) {
    if (! typeName) {
        return false;
    }

    const primaryType = resolvePrimaryAddressType(addressTypes);
    if (primaryType) {
        return typeName === primaryType.name;
    }

    return typeName === (legacyAddressTypeMap.main ?? defaultAddressTypeOptions[0]);
}

export function normalizeAddressType(type, addressTypes = []) {
    const primaryName = resolvePrimaryAddressTypeName(addressTypes);
    const mapped = legacyAddressTypeMap[type] ?? type;
    const options = resolveAddressTypeOptions(addressTypes);

    if (mapped && options.includes(mapped)) {
        return mapped;
    }

    return primaryName;
}

export function partnerRolesFromFlags(partner) {
    return Object.entries(partnerRoleLabels)
        .filter(([key]) => partner[key])
        .map(([, label]) => label);
}

export function statusBadge(status) {
    const active = status === 'active';
    return {
        label: active ? 'Ativo' : status === 'inactive' ? 'Inativo' : (status || '—'),
        className: active
            ? 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300'
            : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400',
    };
}

export function tracksStock(controlMode) {
    return controlMode === 'serialized' || controlMode === 'quantity_tracked';
}

export function hasRentalFleet(product) {
    return Boolean(product?.rental_enabled !== false && product?.control_mode === 'serialized');
}

export function hasSaleQuantityStock(product) {
    if (product?.is_service || product?.sale_enabled === false) {
        return false;
    }

    if (product?.control_mode === 'quantity_tracked') {
        return product?.tracks_stock !== false;
    }

    return product?.control_mode === 'serialized';
}

export function isHybridProduct(product) {
    return hasRentalFleet(product) && hasSaleQuantityStock(product);
}

export const commercialItemIntentLabels = {
    sale: 'Venda',
    rental: 'Locação',
    service: 'Serviço',
};

export function productCommercialIntents(product) {
    if (!product) {
        return ['sale'];
    }

    if (product.is_service) {
        return ['service'];
    }

    const intents = [];

    if (product.sale_enabled !== false) {
        intents.push('sale');
    }

    if (product.rental_enabled !== false) {
        intents.push('rental');
    }

    return intents.length ? intents : ['sale'];
}

export function defaultCommercialIntent(product) {
    const intents = productCommercialIntents(product);

    if (intents.includes('service')) {
        return 'service';
    }

    if (intents.length === 1) {
        return intents[0];
    }

    return 'sale';
}

export function resolveCommercialIntent(item, product) {
    const allowed = productCommercialIntents(product);

    if (item?.commercial_intent && allowed.includes(item.commercial_intent)) {
        return item.commercial_intent;
    }

    return defaultCommercialIntent(product);
}

export const stockMovementTrackLabels = {
    sale: 'Venda',
    rental: 'Locação',
};

export const stockMovementTypeLabels = {
    adjustment: 'Ajuste',
    transfer_in: 'Transferência entrada',
    transfer_out: 'Transferência saída',
    entry: 'Entrada',
    exit: 'Saída',
};

export const commitmentTypeLabels = {
    reservation: 'Reserva',
    allocation: 'Alocação',
    rental: 'Locação',
};

export const availabilityTypeLabels = {
    available: 'Disponível',
    reserved: 'Reservado',
    rented: 'Locado',
    maintenance: 'Manutenção',
    unavailable: 'Indisponível',
};

export const operationalCommitmentStatusLabels = {
    active: 'Ativo',
    completed: 'Concluído',
    cancelled: 'Cancelado',
};

export const operationalCommitmentStatusTones = {
    active: 'green',
    completed: 'indigo',
    cancelled: 'gray',
};

export const substitutionStatusLabels = {
    pending: 'Pendente',
    completed: 'Concluída',
    cancelled: 'Cancelada',
};

export const substitutionStatusTones = {
    pending: 'amber',
    completed: 'green',
    cancelled: 'gray',
};

export const damageSeverityLabels = {
    minor: 'Leve',
    moderate: 'Moderada',
    severe: 'Grave',
};

export const damageSeverityTones = {
    minor: 'amber',
    moderate: 'indigo',
    severe: 'red',
};

export const pdvSessionStatusLabels = {
    open: 'Aberto',
    closed: 'Fechado',
};

export const pdvSessionStatusTones = {
    open: 'green',
    closed: 'gray',
};

export function controlModeFromTrackStock(trackStock, currentMode) {
    if (trackStock) {
        return currentMode === 'serialized' ? 'serialized' : 'quantity_tracked';
    }
    return currentMode === 'service' ? 'service' : 'quantity_untracked';
}

export const ticketStatusLabels = {
    open: 'Aberto',
    in_progress: 'Em atendimento',
    waiting: 'Aguardando',
    resolved: 'Resolvido',
    closed: 'Encerrado',
    cancelled: 'Cancelado',
};

export const ticketStatusTones = {
    open: 'blue',
    in_progress: 'indigo',
    waiting: 'amber',
    resolved: 'green',
    closed: 'gray',
    cancelled: 'red',
};

/** Rótulos de situação para qualquer `commercial_documents` (inclui chamados). */
export const commercialDocumentDisplayStatusLabels = {
    ...commercialDocumentStatusLabels,
    ...ticketStatusLabels,
};

export const commercialDocumentDisplayStatusTones = {
    ...commercialDocumentStatusTones,
    ...ticketStatusTones,
};

export const ticketPriorityLabels = {
    critical: 'Crítica (P1)',
    high: 'Alta (P2)',
    medium: 'Média (P3)',
    low: 'Baixa (P4)',
};

export const ticketCategoryLabels = {
    equipment_failure: 'Falha de equipamento',
    replacement: 'Substituição',
    visit: 'Visita técnica',
    question: 'Dúvida',
    billing: 'Cobrança',
    delivery_pickup: 'Entrega / retirada',
    other: 'Outro',
};

export const slaStateLabels = {
    on_track: 'No prazo',
    at_risk: 'Em risco',
    breached: 'Violado',
    paused: 'Pausado',
    met: 'Cumprido',
};

export const slaStateTones = {
    on_track: 'green',
    at_risk: 'amber',
    breached: 'red',
    paused: 'gray',
    met: 'green',
};
