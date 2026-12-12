/**
 * Prefill de create comercial: só usa parceiro quando o contexto é explícito
 * (prop Inertia). Nunca lê query string da URL (abas workspace = path limpo).
 */
export function resolveInitialPartnerId({ partners = [], initialPartnerId = '' } = {}) {
    const explicit = initialPartnerId || '';

    if (!explicit) {
        return '';
    }

    const match = partners.find((partner) => String(partner.id) === String(explicit));

    return match?.id ?? explicit;
}

export function emptyCommercialItem({ isService = false, commercialIntent = null } = {}) {
    return {
        product_id: '',
        description: '',
        quantity: 1,
        unit_price: 0,
        is_service: isService,
        commercial_intent: commercialIntent ?? (isService ? 'service' : 'sale'),
    };
}
