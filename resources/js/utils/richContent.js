import { plainTextFromMarkdown, renderMarkdown } from './markdown.js';
import { decodeEntities, escapeHtml, safeUrl } from './safeUrl.js';

const KNOWN_HTML = new Set([
    'a', 'abbr', 'article', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'figcaption', 'figure',
    'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'head', 'hr', 'html', 'i', 'iframe', 'img', 'li',
    'mark', 'ol', 'p', 'pre', 's', 'script', 'section', 'small', 'span', 'strong', 'style', 'sub',
    'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
]);

const ALLOWED = new Set([
    'a', 'article', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'figcaption', 'figure',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'mark', 'ol', 'p', 'pre', 's',
    'section', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th',
    'thead', 'tr', 'u', 'ul',
]);

const VOID = new Set(['br', 'hr', 'img']);

const DROP_CONTENT = new Set([
    'embed', 'form', 'head', 'iframe', 'math', 'noscript', 'object', 'script', 'select', 'style',
    'svg', 'template', 'textarea', 'title',
]);

function looksLikeMarkdown(text) {
    return /(^|\n)#{1,6}\s+\S/.test(text)
        || /(^|\n)\s*[-*+–]\s+\S/.test(text)
        || /(^|\n)\s*\d+\.\s+\S/.test(text)
        || /(^|\n)\s*>\s+\S/.test(text)
        || /```/.test(text)
        || /\*\*[^*\n]+\*\*/.test(text)
        || /__[^_\n]+__/.test(text)
        || /`[^`\n]+`/.test(text)
        || /\[[^\]]+\]\([^)\s]+\)/.test(text)
        || /(^|[^*])\*(?!\s)([^*\n]+)\*/.test(text);
}

/**
 * @param {unknown} raw
 * @returns {'html'|'markdown'|'plain'}
 */
export function detectContentFormat(raw) {
    const text = String(raw ?? '').trim();

    if (text === '') {
        return 'plain';
    }

    const names = [...text.matchAll(/<\/?\s*([a-zA-Z][a-zA-Z0-9]*)\b/g)]
        .map((match) => match[1].toLowerCase())
        .filter((name) => KNOWN_HTML.has(name));
    const structural = names.filter((name) => name !== 'br');

    if (structural.length > 0) {
        return 'html';
    }

    if (looksLikeMarkdown(text)) {
        return 'markdown';
    }

    if (names.length > 0) {
        return 'html';
    }

    return 'plain';
}

function readTag(source, start) {
    if (source[start] !== '<') {
        return null;
    }

    let index = start + 1;
    let closing = false;

    if (source[index] === '/') {
        closing = true;
        index += 1;
    }

    if (!/[a-zA-Z]/.test(source[index] ?? '')) {
        return null;
    }

    const nameStart = index;
    index += 1;

    while (index < source.length && /[a-zA-Z0-9]/.test(source[index])) {
        index += 1;
    }

    const name = source.slice(nameStart, index).toLowerCase();
    let quote = null;

    while (index < source.length) {
        const char = source[index];

        if (quote) {
            if (char === quote) {
                quote = null;
            }

            index += 1;
            continue;
        }

        if (char === '"' || char === "'") {
            quote = char;
            index += 1;
            continue;
        }

        if (char === '>') {
            const rawAttrs = source.slice(nameStart + name.length, index);

            return {
                name,
                closing,
                selfClosing: /\/\s*$/.test(rawAttrs),
                rawAttrs,
                end: index + 1,
            };
        }

        index += 1;
    }

    return null;
}

function skipDropped(source, index, name) {
    let depth = 1;

    while (index < source.length && depth > 0) {
        const next = source.indexOf('<', index);

        if (next === -1) {
            return source.length;
        }

        const tag = readTag(source, next);

        if (!tag) {
            index = next + 1;
            continue;
        }

        if (tag.name === name) {
            if (tag.closing) {
                depth -= 1;
            } else if (!tag.selfClosing && !VOID.has(name)) {
                depth += 1;
            }
        }

        index = tag.end;
    }

    return index;
}

function parseAttributes(raw) {
    const attributes = {};
    const pattern = /([^\s=/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?/g;
    let match = pattern.exec(raw);

    while (match) {
        const name = match[1].toLowerCase();

        if (!name.startsWith('on') && name !== 'style' && name !== 'srcdoc' && name !== 'formaction') {
            attributes[name] = match[2] ?? match[3] ?? match[4] ?? '';
        }

        match = pattern.exec(raw);
    }

    return attributes;
}

function renderAttributes(tag, raw) {
    const attributes = parseAttributes(raw);

    if (tag === 'a') {
        const href = safeUrl(attributes.href ?? '', { relative: true });

        if (!href) {
            return '';
        }

        const title = attributes.title ? ` title="${escapeHtml(attributes.title)}"` : '';
        const external = /^https?:\/\//i.test(href)
            ? ' target="_blank" rel="noopener noreferrer"'
            : '';

        return ` href="${escapeHtml(href)}"${title}${external}`;
    }

    if (tag === 'img') {
        const src = safeUrl(attributes.src ?? '', { relative: true });
        const alt = ` alt="${escapeHtml(attributes.alt ?? '')}"`;

        return src ? ` src="${escapeHtml(src)}"${alt}` : alt;
    }

    if (tag === 'td' || tag === 'th') {
        return ['colspan', 'rowspan']
            .filter((name) => /^\d{1,3}$/.test(attributes[name] ?? ''))
            .map((name) => ` ${name}="${attributes[name]}"`)
            .join('');
    }

    return '';
}

/** Mantém só marcação segura. Script, evento e URL perigosa são removidos. */
export function sanitizeHtml(input) {
    const source = String(input ?? '');
    let index = 0;
    let html = '';

    while (index < source.length) {
        if (source.startsWith('<!--', index)) {
            const end = source.indexOf('-->', index + 4);
            index = end === -1 ? source.length : end + 3;
            continue;
        }

        if (source[index] !== '<') {
            const next = source.indexOf('<', index);
            const text = next === -1 ? source.slice(index) : source.slice(index, next);
            html += escapeHtml(text);
            index = next === -1 ? source.length : next;
            continue;
        }

        const tag = readTag(source, index);

        if (!tag) {
            html += '&lt;';
            index += 1;
            continue;
        }

        if (DROP_CONTENT.has(tag.name)) {
            index = tag.closing || tag.selfClosing
                ? tag.end
                : skipDropped(source, tag.end, tag.name);
            continue;
        }

        if (tag.closing) {
            if (ALLOWED.has(tag.name) && !VOID.has(tag.name)) {
                html += `</${tag.name}>`;
            }

            index = tag.end;
            continue;
        }

        if (!ALLOWED.has(tag.name)) {
            index = tag.end;
            continue;
        }

        const attrs = renderAttributes(tag.name, tag.rawAttrs);

        if (VOID.has(tag.name) || tag.selfClosing) {
            html += `<${tag.name}${attrs}>`;
            index = tag.end;
            continue;
        }

        html += `<${tag.name}${attrs}>`;
        index = tag.end;
    }

    return html;
}

export function plainPreview(raw) {
    const text = String(raw ?? '').replace(/\r\n/g, '\n').trim();

    if (text === '') {
        return '';
    }

    if (detectContentFormat(text) === 'html') {
        const stripped = text
            .replace(/<!--[\s\S]*?-->/g, ' ')
            .replace(/<(script|style)\b[\s\S]*?<\/\1>/gi, ' ')
            .replace(/<[^>]+>/g, ' ');

        return decodeEntities(stripped).replace(/\s+/g, ' ').trim();
    }

    return plainTextFromMarkdown(text);
}

/** HTML sanitizado, markdown renderizado ou texto puro escapado. */
export function renderRichContent(raw) {
    const text = String(raw ?? '').replace(/\r\n/g, '\n').trim();

    if (text === '') {
        return '';
    }

    const format = detectContentFormat(text);

    if (format === 'html') {
        return sanitizeHtml(text);
    }

    if (format === 'markdown') {
        return renderMarkdown(text);
    }

    return `<p class="whitespace-pre-wrap">${escapeHtml(text).replace(/\n/g, '<br />')}</p>`;
}
