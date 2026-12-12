export function decodeEntities(value) {
    return String(value)
        .replace(/&#x([0-9a-f]+);?/gi, (_, hex) => {
            const code = Number.parseInt(hex, 16);

            return Number.isFinite(code) ? String.fromCodePoint(code) : '';
        })
        .replace(/&#(\d+);?/g, (_, dec) => {
            const code = Number.parseInt(dec, 10);

            return Number.isFinite(code) ? String.fromCodePoint(code) : '';
        })
        .replace(/&colon;/gi, ':')
        .replace(/&tab;|&newline;/gi, '')
        .replace(/&lt;/gi, '<')
        .replace(/&gt;/gi, '>')
        .replace(/&quot;/gi, '"')
        .replace(/&apos;|&#39;/gi, "'")
        .replace(/&amp;/gi, '&');
}

/**
 * Aceita apenas http(s), mailto e caminho interno. Rejeita javascript:, data: e entidades ofuscadas.
 *
 * @param {unknown} raw
 * @param {{ relative?: boolean }} [options]
 * @returns {string|null}
 */
export function safeUrl(raw, { relative = false } = {}) {
    const decoded = decodeEntities(String(raw ?? ''))
        .replace(/[\u0000-\u001F\u007F]/g, '')
        .trim();

    if (decoded === '') {
        return null;
    }

    if (relative && /^\/(?![/\\])/.test(decoded) && !decoded.includes('\\') && !decoded.includes(':')) {
        return decoded;
    }

    const compact = decoded.replace(/\s+/g, '');

    if (/^(javascript|data|vbscript):/i.test(compact)) {
        return null;
    }

    if (/^mailto:/i.test(compact)) {
        return compact;
    }

    if (/^https?:\/\//i.test(compact)) {
        return compact;
    }

    return null;
}

export function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
