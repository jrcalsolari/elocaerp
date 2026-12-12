const DANFE_TYPES = new Set(['nfe', 'nfce', 'nf_purchase']);

export function canPrintFiscalDanfe(fiscalDocument) {
    if (!fiscalDocument?.xml_content && !fiscalDocument?.access_key) {
        return false;
    }

    return DANFE_TYPES.has(fiscalDocument.type);
}

export function fiscalDanfePrintUrl(fiscalDocumentId) {
    return absoluteRoute('fiscal.documents.danfe', fiscalDocumentId);
}

function absoluteRoute(routeName, params) {
    const path = route(routeName, params);

    if (/^https?:\/\//i.test(path)) {
        return path;
    }

    return `${window.location.origin}${path.startsWith('/') ? path : `/${path}`}`;
}
