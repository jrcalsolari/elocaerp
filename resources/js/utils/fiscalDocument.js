const DANFE_TYPES = new Set(['nfe', 'nfce', 'nf_purchase']);

export function canPrintFiscalDanfe(fiscalDocument) {
    if (!fiscalDocument?.xml_content && !fiscalDocument?.access_key) {
        return false;
    }

    return DANFE_TYPES.has(fiscalDocument.type);
}

/** QA2-COM-077: XML gravado (NF-e, NFC-e, NF de compra) pode ser baixado do documento fiscal. */
export function canDownloadFiscalXml(fiscalDocument) {
    return canPrintFiscalDanfe(fiscalDocument);
}

export function downloadFiscalXml(fiscalDocumentId) {
    const link = document.createElement('a');
    link.href = absoluteRoute('fiscal.documents.xml', fiscalDocumentId);
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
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
