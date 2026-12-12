import { escapeHtml, safeUrl } from './safeUrl.js';

const LINK_CLASS = 'font-medium text-indigo-600 underline decoration-indigo-600/40 underline-offset-2 dark:text-indigo-300';

function renderInline(text) {
    return escapeHtml(text)
        .replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (full, label, href) => {
            const url = safeUrl(href, { relative: true });

            if (!url) {
                return full;
            }

            const external = /^https?:\/\//i.test(url);
            const target = external ? ' target="_blank" rel="noopener noreferrer"' : '';

            return `<a href="${escapeHtml(url)}" class="${LINK_CLASS}"${target}>${label}</a>`;
        })
        .replace(/`([^`]+)`/g, '<code class="rounded bg-black/10 px-1 py-0.5 text-[0.85em] dark:bg-white/10">$1</code>')
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/__(.+?)__/g, '<strong>$1</strong>')
        .replace(/(^|[^*])\*(?!\s)([^*\n]+?)\*(?!\*)/g, '$1<em>$2</em>');
}

function isStructuralLine(line) {
    return /^(#{1,3}) /.test(line)
        || /^\s*[-*–] /.test(line)
        || /^\s*\d+\. /.test(line)
        || /^\s*> /.test(line)
        || /^\u0000FENCE\d+\u0000$/.test(line.trim());
}

/** Resumo em lista: remove marcação sem interpretar HTML. */
export function plainTextFromMarkdown(raw) {
    return String(raw ?? '')
        .replace(/\r\n/g, '\n')
        .replace(/```[\s\S]*?```/g, '')
        .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
        .replace(/`([^`]+)`/g, '$1')
        .replace(/\*\*(.+?)\*\*/g, '$1')
        .replace(/__(.+?)__/g, '$1')
        .replace(/(^|[^*])\*(?!\s)([^*\n]+?)\*(?!\*)/g, '$1$2')
        .replace(/^#{1,3}\s+/gm, '')
        .replace(/^\s*>\s?/gm, '')
        .replace(/^\s*[-*–]\s+/gm, '')
        .replace(/^\s*\d+\.\s+/gm, '')
        .replace(/<[^>\n]+>/g, ' ')
        .replace(/\n{2,}/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function renderMarkdown(raw) {
    const source = String(raw ?? '').replace(/\r\n/g, '\n').trim();

    if (source === '') {
        return '';
    }

    const fences = [];
    const withFences = source.replace(/```[\w]*\n?([\s\S]*?)```/g, (_, code) => {
        const html = `<pre class="my-2 overflow-x-auto rounded-lg bg-gray-900 p-3 text-xs text-gray-100"><code>${escapeHtml(code.trim())}</code></pre>`;
        fences.push(html);

        return `\u0000FENCE${fences.length - 1}\u0000`;
    });

    const lines = withFences.split('\n');
    const html = [];
    let index = 0;

    while (index < lines.length) {
        const line = lines[index];
        const fenceMatch = line.trim().match(/^\u0000FENCE(\d+)\u0000$/);

        if (fenceMatch) {
            html.push(fences[Number(fenceMatch[1])] ?? '');
            index += 1;
            continue;
        }

        if (line.trim() === '') {
            index += 1;
            continue;
        }

        const heading = line.match(/^(#{1,3}) (.+)$/);

        if (heading) {
            const level = Math.min(heading[1].length + 2, 5);
            html.push(`<h${level} class="mt-2 font-semibold text-gray-900 dark:text-gray-100">${renderInline(heading[2])}</h${level}>`);
            index += 1;
            continue;
        }

        if (/^\s*> /.test(line)) {
            const items = [];

            while (index < lines.length && /^\s*> /.test(lines[index])) {
                items.push(renderInline(lines[index].replace(/^\s*> /, '')));
                index += 1;
            }

            html.push(`<blockquote class="my-2 border-l-2 border-gray-300 pl-3 text-gray-600 dark:border-gray-600 dark:text-gray-300">${items.join('<br />')}</blockquote>`);
            continue;
        }

        if (/^\s*[-*–] /.test(line)) {
            const items = [];

            while (index < lines.length && /^\s*[-*–] /.test(lines[index])) {
                items.push(`<li>${renderInline(lines[index].replace(/^\s*[-*–] /, ''))}</li>`);
                index += 1;
            }

            html.push(`<ul class="my-1.5 list-disc space-y-0.5 pl-5">${items.join('')}</ul>`);
            continue;
        }

        if (/^\s*\d+\. /.test(line)) {
            const items = [];

            while (index < lines.length && /^\s*\d+\. /.test(lines[index])) {
                items.push(`<li>${renderInline(lines[index].replace(/^\s*\d+\. /, ''))}</li>`);
                index += 1;
            }

            html.push(`<ol class="my-1.5 list-decimal space-y-0.5 pl-5">${items.join('')}</ol>`);
            continue;
        }

        const paragraph = [];

        while (index < lines.length && lines[index].trim() !== '' && !isStructuralLine(lines[index])) {
            paragraph.push(lines[index]);
            index += 1;
        }

        if (paragraph.length > 0) {
            html.push(`<p class="whitespace-pre-wrap">${paragraph.map((item) => renderInline(item)).join('<br />')}</p>`);
        }
    }

    return html.join('');
}
