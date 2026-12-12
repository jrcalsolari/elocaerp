import { router } from '@inertiajs/react';
import { commercialDocumentTypeLabels } from '@/config/constants';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';

/**
 * Alvo de documento comercial para abrir overlay na listagem (sem query na URL).
 */
export function commercialDocumentTarget(document) {
    if (!document?.id) {
        return null;
    }

    const open = (routeName, modal, recordId = document.id) => ({
        routeName,
        modal,
        recordId,
    });

    switch (document.type) {
        case 'sale':
        case 'sale_order':
            return open('operation.sales.index', 'show-sale');
        case 'purchase_order':
            return open('operation.purchases.index', 'show-purchase');
        case 'purchase_quote':
            return open('operation.purchase-quotes.index', 'show-quote');
        case 'ticket':
            return open('operation.tickets.index', 'show');
        case 'service_order':
            return open('operation.service-orders.index', 'show');
        case 'rental':
        case 'contract':
            return open('commercial.rentals.index', 'show-rental');
        case 'negotiation':
            return open('commercial.negotiations.index', 'show-rental');
        case 'proposal':
            return open('commercial.proposals.index', 'show-rental');
        case 'quotation':
            return open('commercial.quotations.index', 'show-quotation');
        case 'sale_return':
            return open('operation.returns.index', 'show');
        default:
            return open('commercial.rentals.index', 'show-rental');
    }
}

/** Path limpo da listagem do documento (sem `_modal` / `_record`). */
export function commercialDocumentHref(document) {
    const target = commercialDocumentTarget(document);

    if (!target || typeof route !== 'function') {
        return null;
    }

    try {
        return workspacePathname(route(target.routeName));
    } catch {
        return null;
    }
}

/**
 * Abre a listagem certa e enfileira o overlay do documento.
 * Nunca coloca query na barra de endereço.
 */
export function openCommercialDocument(document, visitOptions = {}) {
    const target = commercialDocumentTarget(document);

    if (!target) {
        return;
    }

    queueWorkspaceModal({
        routeName: target.routeName,
        type: target.modal,
        recordId: target.recordId,
    });

    const href = commercialDocumentHref(document);

    if (!href) {
        return;
    }

    router.visit(href, {
        preserveState: true,
        preserveScroll: true,
        ...visitOptions,
    });
}

/** Rótulo de CTA no hero (ex.: "Ver locação LOC-2026-001"). */
export function commercialDocumentActionLabel(document) {
    if (!document?.id) {
        return null;
    }

    const typeLabel = (commercialDocumentTypeLabels[document.type] ?? 'documento').toLowerCase();

    return document.number
        ? `Ver ${typeLabel} ${document.number}`
        : `Ver ${typeLabel}`;
}

export function commercialDocumentOriginFieldLabel(document) {
    if (!document?.type) {
        return 'Origem comercial';
    }

    const typeLabel = commercialDocumentTypeLabels[document.type] ?? 'Documento';

    return `Origem · ${typeLabel}`;
}

export function commercialDocumentLinkLabel(document, billingCycle = null) {
    if (!document) {
        return null;
    }

    const typeLabel = commercialDocumentTypeLabels[document.type] ?? document.type;
    const parts = [typeLabel, document.number].filter(Boolean);
    let label = parts.join(' ');

    if (billingCycle?.cycle_number != null) {
        label += ` · Ciclo ${billingCycle.cycle_number}`;
    }

    return label;
}
