export function formatFileSize(bytes) {
    const size = Number(bytes);

    if (!Number.isFinite(size) || size <= 0) {
        return '';
    }

    if (size < 1024) {
        return `${size} B`;
    }

    if (size < 1024 * 1024) {
        return `${(size / 1024).toFixed(1)} KB`;
    }

    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

export function fileIconName(attachment) {
    if (attachment?.is_image) {
        return 'image';
    }

    if (attachment?.is_pdf) {
        return 'file-pdf';
    }

    const name = String(attachment?.filename || attachment?.name || '').toLowerCase();

    if (name.endsWith('.csv') || name.endsWith('.xls') || name.endsWith('.xlsx')) {
        return 'file-csv';
    }

    if (name.endsWith('.zip')) {
        return 'file-zipper';
    }

    return 'file';
}

/**
 * Converte accept do react-dropzone ({ 'application/xml': ['.xml'] }) em string para input/matching.
 */
export function normalizeAcceptString(accept) {
    if (!accept) {
        return '';
    }

    if (typeof accept === 'string') {
        return accept;
    }

    if (typeof accept === 'object') {
        const parts = [];

        Object.entries(accept).forEach(([mime, extensions]) => {
            if (mime) {
                parts.push(mime);
            }

            if (Array.isArray(extensions)) {
                extensions.forEach((ext) => parts.push(ext));
            }
        });

        return parts.join(',');
    }

    return '';
}

/** Arquivos elegíveis para importação XML no Implanter Agent (ignora lixo do Windows). */
export function filterActivationXmlUploadFiles(fileList) {
    return Array.from(fileList ?? []).filter((file) => {
        const name = String(file?.name ?? '').toLowerCase();

        return name.endsWith('.xml') && !name.includes('zone.identifier');
    });
}

export function acceptMatches(file, accept) {
    const normalized = normalizeAcceptString(accept);

    if (!normalized || normalized === '*' || normalized === '*/*') {
        return true;
    }

    const tokens = normalized.split(',').map((token) => token.trim().toLowerCase()).filter(Boolean);

    return tokens.some((token) => {
        if (token.endsWith('/*')) {
            return file.type.startsWith(token.slice(0, -1));
        }

        if (token.startsWith('.')) {
            return file.name.toLowerCase().endsWith(token);
        }

        return file.type === token;
    });
}
