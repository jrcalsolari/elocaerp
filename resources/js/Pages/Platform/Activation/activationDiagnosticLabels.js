/** Rótulos em português para dados vindos do backend (slugs em inglês). */

export const FISCAL_REVIEW_STATUS_LABELS = {
    pending: 'Aguardando análise',
    scheduled: 'Na fila',
    running: 'Em análise',
    awaiting_cadastros: 'Aguardando cadastros',
    completed: 'Concluída',
    failed: 'Falhou',
    waived: 'Dispensada',
};

export const POST_COLLECTION_STATUS_LABELS = {
    completed: 'Concluída',
    failed: 'Falhou',
    running: 'Em andamento',
    pending: 'Pendente',
};

export const COMMERCIAL_CLASS_LABELS = {
    retail_candidate: 'Varejo (NFC-e)',
    purchase_candidate: 'Compra',
    sale_candidate: 'Venda',
    remessa: 'Remessa / transferência',
    devolucao: 'Devolução',
    indefinida: 'Indefinida',
};

export const DOCUMENT_KIND_LABELS = {
    nfe: 'NF-e',
    nfce: 'NFC-e',
    nfse: 'NFS-e',
    cte: 'CT-e',
    unknown: 'Outro',
};

export const TAX_DIRECTION_LABELS = {
    entrada: 'Entrada',
    saida: 'Saída',
    outbound: 'Saída',
    inbound: 'Entrada',
};

export const REGIME_LABELS = {
    simples_nacional: 'Simples Nacional',
    simples_excesso: 'Simples (excesso sublimite)',
    regime_normal: 'Regime normal',
    unknown: 'Não identificado',
};

export function labelFiscalReviewStatus(value) {
    if (!value) {
        return '—';
    }

    return FISCAL_REVIEW_STATUS_LABELS[value] ?? value.replaceAll('_', ' ');
}

export function labelPostCollectionStatus(value) {
    if (!value) {
        return '—';
    }

    return POST_COLLECTION_STATUS_LABELS[value] ?? value;
}

export function labelCommercialClass(value) {
    if (!value) {
        return '—';
    }

    return COMMERCIAL_CLASS_LABELS[value] ?? value.replaceAll('_', ' ');
}

export function labelDocumentKind(value) {
    if (!value) {
        return '—';
    }

    return DOCUMENT_KIND_LABELS[value] ?? value;
}

export function labelTaxDirection(value) {
    if (!value) {
        return '—';
    }

    return TAX_DIRECTION_LABELS[value] ?? value;
}

export function labelRegime(value) {
    if (!value) {
        return '—';
    }

    return REGIME_LABELS[value] ?? value.replaceAll('_', ' ');
}

export function translateCategoryList(categories = [], mapFn = (x) => x) {
    return (categories ?? []).map((item) => mapFn(item));
}