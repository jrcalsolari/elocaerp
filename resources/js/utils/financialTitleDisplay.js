import { commercialDocumentTypeLabels } from '@/config/constants';
import { relation } from '@/utils/model';

const GENERIC_NUMBER_COPY = /^(.+?)\s+de\s+n[ºo°]\s+(.+)$/i;

export const financialTitleTypeLabels = {
    receivable: 'A receber',
    payable: 'A pagar',
};

export function resolveDocumentTypeKey(type) {
    if (type == null) {
        return null;
    }

    if (typeof type === 'string') {
        return type;
    }

    return type.value ?? type.name ?? null;
}

export function financialTitleTypeLabel(type) {
    return financialTitleTypeLabels[resolveDocumentTypeKey(type)] ?? null;
}

export function financialTitleKindLabel(title) {
    const document = relation(title, 'commercialDocument');
    const originType = commercialDocumentTypeLabels[resolveDocumentTypeKey(document?.type)];

    if (originType) {
        return originType;
    }

    return financialTitleTypeLabel(title?.type) || 'Título';
}

export function commercialOriginLabel(document) {
    if (!document) {
        return null;
    }

    const typeLabel = commercialDocumentTypeLabels[resolveDocumentTypeKey(document.type)] ?? null;
    const number = document.number ? String(document.number).trim() : '';

    if (typeLabel && number) {
        return `${typeLabel} ${number}`;
    }

    return typeLabel || number || null;
}

export function financialTitleDescriptor(title) {
    if (!title) {
        return '—';
    }

    const document = relation(title, 'commercialDocument');
    const fromDocument = commercialOriginLabel(document);

    if (fromDocument) {
        return fromDocument;
    }

    const raw = String(title.description ?? '').trim();

    if (!raw) {
        return financialTitleTypeLabel(title.type) || 'Título financeiro';
    }

    const generic = raw.match(GENERIC_NUMBER_COPY);

    if (generic) {
        const [, prefix, number] = generic;
        const typeLabel = commercialDocumentTypeLabels[guessTypeFromPrefix(prefix)]
            ?? prefix.trim();

        return `${typeLabel} ${number.trim()}`;
    }

    return raw;
}

function guessTypeFromPrefix(prefix) {
    const normalized = String(prefix ?? '').trim().toLowerCase();

    return Object.entries(commercialDocumentTypeLabels).find(
        ([, label]) => label.toLowerCase() === normalized,
    )?.[0] ?? null;
}
