import { relation } from '@/utils/model';

export const FINANCIAL_TITLE_ORIGIN_HINT =
    'Este título foi gerado por um documento comercial. Cancele ou estorne pelo documento de origem.';

export function financialTitleHasDocumentOrigin(row) {
    if (!row) {
        return false;
    }

    return Boolean(row.commercial_document_id || row.billing_cycle_id || relation(row, 'commercialDocument'));
}

export function isManualFinancialTitle(row) {
    return !financialTitleHasDocumentOrigin(row);
}

/** Baixas de títulos manuais ou gerados por ciclo de faturamento podem ser estornadas na UI. */
export function canReverseSettlement(row) {
    if (!row) {
        return false;
    }

    if (isManualFinancialTitle(row)) {
        return true;
    }

    return Boolean(row.billing_cycle_id || relation(row, 'billingCycle'));
}

/** Cancelamento só quando manual, em aberto e sem histórico de baixa (inclui estornadas). */
export function canCancelFinancialTitle(row, statusCatalog) {
    if (!row || !isManualFinancialTitle(row)) {
        return false;
    }

    const cancelledKeys = statusCatalog?.cancelledKeys ?? ['cancelled'];
    const settledKeys = statusCatalog?.settledKeys ?? ['paid'];

    if (cancelledKeys.includes(row.status) || settledKeys.includes(row.status)) {
        return false;
    }

    if (Number(row.paid_amount ?? 0) > 0) {
        return false;
    }

    return Number(row.settlements_count ?? 0) === 0;
}
