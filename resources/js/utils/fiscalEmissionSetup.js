import { fiscalDocumentTypeLabels } from '@/config/constants';

/**
 * @param {import('@inertiajs/react').PageProps['fiscalEmissionReadiness']} readiness
 * @param {string | null | undefined} documentType
 */
export function filterFiscalSetupGaps(readiness, documentType = null) {
    if (!readiness?.gaps?.length) {
        return [];
    }

    if (!documentType) {
        return readiness.gaps;
    }

    return readiness.gaps.filter((gap) => gap.document_types?.includes(documentType));
}

/**
 * @param {import('@inertiajs/react').PageProps['fiscalEmissionReadiness']} readiness
 * @param {string | null | undefined} documentType
 */
export function fiscalSetupBlocksTransmission(readiness, documentType) {
    return filterFiscalSetupGaps(readiness, documentType).length > 0;
}

/**
 * @param {import('@inertiajs/react').PageProps['fiscalEmissionReadiness']} readiness
 * @param {string} documentType
 */
export function fiscalSetupBlockingMessage(readiness, documentType) {
    const gaps = filterFiscalSetupGaps(readiness, documentType);

    if (!gaps.length) {
        return null;
    }

    return gaps.map((gap) => gap.message).join('\n');
}

export function formatFiscalSetupDocumentTypes(documentTypes = []) {
    if (!documentTypes.length) {
        return '';
    }

    return documentTypes.map((type) => fiscalDocumentTypeLabels[type] ?? type).join(', ');
}