import { healRuns, normalizeFont } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';

const DEFAULT_RUN = {
    bold: false,
    italic: false,
    underline: false,
    strike: false,
    color: '#111827',
    background: null,
    fontFamily: 'Arial',
    fontSizePt: 11,
    link: null,
};

function runStyle(run) {
    const parts = [];
    if (run.bold) parts.push('font-weight:700');
    if (run.italic) parts.push('font-style:italic');
    const deco = [run.underline ? 'underline' : null, run.strike ? 'line-through' : null].filter(Boolean);
    if (deco.length) parts.push(`text-decoration:${deco.join(' ')}`);
    if (run.color) parts.push(`color:${run.color}`);
    if (run.background && run.background !== 'transparent') parts.push(`background-color:${run.background}`);
    if (run.fontFamily) parts.push(`font-family:${run.fontFamily}`);
    if (run.fontSizePt) parts.push(`font-size:${run.fontSizePt}pt`);
    return parts.join(';');
}

function escapeHtml(text) {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function textToEditableHtml(text) {
    return escapeHtml(text).replace(/\n/g, '<br>');
}

export function runsToEditableHtml(runs = []) {
    return healRuns(runs ?? []).map((run) => {
        if (run.type === 'placeholder') {
            return `<span data-placeholder="${run.path}" contenteditable="false" class="rounded bg-indigo-100 px-1 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">{{${run.path}}}</span>`;
        }
        const style = runStyle(run);
        const html = textToEditableHtml(run.text ?? '');
        return style ? `<span style="${style}">${html || '<br>'}</span>` : (html || '<br>');
    }).join('');
}

function styleFromElement(el, inherited = DEFAULT_RUN) {
    const style = window.getComputedStyle(el);
    return {
        bold: style.fontWeight === '700' || style.fontWeight === 'bold' || inherited.bold,
        italic: style.fontStyle === 'italic' || inherited.italic,
        underline: style.textDecorationLine?.includes('underline') || inherited.underline,
        strike: style.textDecorationLine?.includes('line-through') || inherited.strike,
        color: style.color && style.color !== 'rgb(0, 0, 0)' ? rgbToHex(style.color) : (inherited.color ?? '#111827'),
        background: style.backgroundColor && !['rgba(0, 0, 0, 0)', 'transparent'].includes(style.backgroundColor)
            ? rgbToHex(style.backgroundColor)
            : inherited.background,
        fontFamily: normalizeFont(style.fontFamily?.split(',')[0]?.replace(/['"]/g, '') ?? inherited.fontFamily),
        fontSizePt: style.fontSize ? Math.round(parseFloat(style.fontSize) * 0.75 * 10) / 10 : inherited.fontSizePt,
        link: inherited.link,
    };
}

function rgbToHex(rgb) {
    if (rgb.startsWith('#')) return rgb;
    const match = rgb.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
    if (!match) return '#111827';
    const [, r, g, b] = match;
    return `#${[r, g, b].map((n) => Number(n).toString(16).padStart(2, '0')).join('')}`;
}

const BLOCK_LINE_TAGS = new Set(['DIV', 'P']);

function isBlockLineElement(node) {
    return node?.nodeType === Node.ELEMENT_NODE
        && BLOCK_LINE_TAGS.has(node.tagName)
        && node.dataset?.editableText === undefined;
}

function needsLineBreakBetween(previous, next) {
    return isBlockLineElement(previous) || isBlockLineElement(next);
}

function appendNewline(runs, inherited) {
    const previous = runs[runs.length - 1];
    if (previous && previous.type !== 'placeholder') {
        previous.text = `${previous.text ?? ''}\n`;
        return;
    }
    runs.push({ ...inherited, text: '\n' });
}

function collectRunsFromNode(node, inherited = DEFAULT_RUN, runs = []) {
    if (node.nodeType === Node.TEXT_NODE) {
        const text = node.textContent ?? '';
        if (text.length) {
            runs.push({ ...inherited, text });
        }
        return runs;
    }

    if (node.nodeType !== Node.ELEMENT_NODE) {
        return runs;
    }

    const el = node;

    // Spans de merge field usam data-placeholder; o contentEditable do studio usa data-editable-text.
    if (el.dataset?.placeholder && el.dataset.editableText === undefined) {
        runs.push({ type: 'placeholder', path: el.dataset.placeholder });
        return runs;
    }

    if (el.tagName === 'BR') {
        appendNewline(runs, inherited);
        return runs;
    }

    const nextInherited = styleFromElement(el, inherited);

    if (isBlockLineElement(el)) {
        el.childNodes.forEach((child) => collectRunsFromNode(child, nextInherited, runs));
        return runs;
    }

    if (el.childNodes.length === 0) {
        runs.push({ ...nextInherited, text: '' });
        return runs;
    }

    el.childNodes.forEach((child) => collectRunsFromNode(child, nextInherited, runs));
    return runs;
}

function isStudioHintPlaceholder(run) {
    return run?.type === 'placeholder' && (run.path === 'Digite aqui...' || run.path === 'Digite...');
}

function inheritedRunStyle(fallbackRuns = []) {
    return {
        ...DEFAULT_RUN,
        ...(fallbackRuns[0]?.type !== 'placeholder' ? fallbackRuns[0] : {}),
    };
}

function plainTextFromEditable(element) {
    return (element.innerText ?? element.textContent ?? '')
        .replace(/\u00a0/g, ' ')
        .replace(/\r\n/g, '\n');
}

export function parseRunsFromEditable(element, fallbackRuns = []) {
    if (!element) {
        return fallbackRuns;
    }

    const inherited = inheritedRunStyle(healRuns(fallbackRuns));
    const isStudioRoot = element.dataset?.editableText !== undefined;
    const runs = [];

    if (isStudioRoot) {
        const children = [...element.childNodes];
        children.forEach((child, index) => {
            if (index > 0 && needsLineBreakBetween(children[index - 1], child)) {
                appendNewline(runs, inherited);
            }
            collectRunsFromNode(child, inherited, runs);
        });
    } else {
        collectRunsFromNode(element, inherited, runs);
    }

    const plainText = plainTextFromEditable(element);
    const merged = mergeAdjacentTextRuns(
        healRuns(runs.filter((run) => run.type === 'placeholder' || (run.text ?? '').length > 0)),
    );

    if (merged.length === 1 && isStudioHintPlaceholder(merged[0])) {
        return [{ ...inherited, text: plainText || merged[0].path }];
    }

    if (merged.length) {
        return healRuns(merged);
    }

    if (plainText.length) {
        return [{ ...inherited, text: plainText }];
    }

    return [{ ...inherited, text: '' }];
}

function mergeAdjacentTextRuns(runs) {
    const result = [];

    runs.forEach((run) => {
        if (run.type === 'placeholder') {
            result.push(run);
            return;
        }

        const prev = result[result.length - 1];
        if (prev && prev.type !== 'placeholder' && runsEqualStyle(prev, run)) {
            prev.text = (prev.text ?? '') + (run.text ?? '');
        } else {
            result.push({ ...run });
        }
    });

    return result;
}

function runsEqualStyle(a, b) {
    return a.bold === b.bold
        && a.italic === b.italic
        && a.underline === b.underline
        && a.strike === b.strike
        && a.color === b.color
        && a.background === b.background
        && a.fontFamily === b.fontFamily
        && a.fontSizePt === b.fontSizePt;
}

export function runsToPlainText(runs = []) {
    return (runs ?? []).map((run) => {
        if (run.type === 'placeholder') {
            return `{{${run.path}}}`;
        }
        return run.text ?? '';
    }).join('');
}
