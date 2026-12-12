import { createParagraph, normalizeFont, normalizeSoftLineBreaks } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';
import { sanitizePastedHtml } from '@/Pages/Settings/PrintLayouts/paste/sanitizePastedHtml';

const MAX_PASTE_BYTES = 1.5 * 1024 * 1024;
const BLOCK_TAGS = new Set(['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'ul', 'ol']);

export function shouldImportWordPaste(html, plainText = '') {
    if (!html?.trim()) {
        return false;
    }

    if (/WordSection|MsoNormal|StartFragment|xmlns:o=|xmlns:w=|mso-/i.test(html)) {
        return true;
    }

    const clean = sanitizePastedHtml(html);
    if (!clean) {
        return false;
    }

    if (/<table[\s>]/i.test(clean) || /<img[\s>]/i.test(clean)) {
        return true;
    }

    const doc = new DOMParser().parseFromString(clean, 'text/html');
    const blockElements = collectBlockElements(doc.body);

    if (blockElements.length > 1) {
        return true;
    }

    if (/<(?:b|strong|i|em|u|s|span|font)[\s>]/i.test(clean) && clean.length > (plainText?.length ?? 0) * 1.15) {
        return true;
    }

    return false;
}

function extractFragmentHtml(html) {
    const fragmentMatch = html.match(/<!--StartFragment-->([\s\S]*?)<!--EndFragment-->/i);
    return fragmentMatch?.[1]?.trim() || html;
}

function unwrapWordBody(root) {
    let node = root;

    while (node.nodeType === Node.ELEMENT_NODE) {
        const elementChildren = [...node.children];
        if (elementChildren.length !== 1) {
            break;
        }

        const onlyChild = elementChildren[0];
        const tag = onlyChild.tagName.toLowerCase();

        if (tag === 'div' && /WordSection/i.test(onlyChild.className)) {
            node = onlyChild;
            continue;
        }

        if (tag === 'div' && collectBlockElements(onlyChild).length > 0 && onlyChild.textContent?.trim()) {
            node = onlyChild;
            continue;
        }

        break;
    }

    return node;
}

function collectBlockElements(root) {
    const blocks = [];
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT);

    while (walker.nextNode()) {
        const tag = walker.currentNode.tagName.toLowerCase();
        if (BLOCK_TAGS.has(tag)) {
            blocks.push(walker.currentNode);
        }
    }

    return blocks;
}

function isEmptyWordParagraph(el) {
    const text = el.textContent?.replace(/\u00a0/g, ' ').trim() ?? '';
    return text.length === 0;
}

export function importWordHtml(html, plainText = '') {
    if (html && html.length > MAX_PASTE_BYTES) {
        throw new Error('Conteúdo colado excede o tamanho máximo (1,5 MB).');
    }

    const fragmentHtml = extractFragmentHtml(html || '');
    const clean = sanitizePastedHtml(fragmentHtml);
    if (!clean && plainText) {
        return plainText.split(/\r?\n/).filter((line) => line.length > 0).map((line) => createParagraph(line));
    }

    const doc = new DOMParser().parseFromString(clean || '<div></div>', 'text/html');
    const body = unwrapWordBody(doc.body);
    const blocks = [];

    body.childNodes.forEach((node) => {
        const parsed = parseNode(node, {});
        if (Array.isArray(parsed)) {
            blocks.push(...parsed);
        } else if (parsed) {
            blocks.push(parsed);
        }
    });

    return blocks.length ? blocks : [createParagraph(plainText || '')];
}

function normalizeAlign(value, fallback = 'left') {
    const raw = String(value ?? fallback).trim().toLowerCase();
    const align = raw === 'both' ? 'justify' : raw;

    return ['left', 'center', 'right', 'justify'].includes(align) ? align : fallback;
}

function extractParagraphAlign(el, inheritedAlign = 'left') {
    const styleAlign = extractStyle(el, 'text-align');
    const attrAlign = el.getAttribute?.('align');

    if (styleAlign) {
        return normalizeAlign(styleAlign, inheritedAlign);
    }

    if (attrAlign) {
        return normalizeAlign(attrAlign, inheritedAlign);
    }

    return normalizeAlign(inheritedAlign);
}

function extractTableAlign(table, context = {}) {
    if (context.align && context.align !== 'left') {
        return normalizeAlign(context.align);
    }

    const attrAlign = table.getAttribute('align');
    if (attrAlign) {
        return normalizeAlign(attrAlign);
    }

    const style = table.getAttribute('style') ?? '';
    if (/margin:\s*0(?:px)?\s+auto/i.test(style) || /margin-left:\s*auto/i.test(style)) {
        return 'center';
    }

    if (table.parentElement?.tagName.toLowerCase() === 'center') {
        return 'center';
    }

    return 'left';
}

function extractTableSpacing(table) {
    const wrapper = table.parentElement?.tagName.toLowerCase() === 'center'
        ? table.parentElement
        : table;

    const marginTop = extractStyle(wrapper, 'margin-top') || extractStyle(table, 'margin-top');
    const marginBottom = extractStyle(wrapper, 'margin-bottom') || extractStyle(table, 'margin-bottom');

    return {
        spaceBeforePt: marginTop ? parseLengthToMm(marginTop) * 2.83465 : 0,
        spaceAfterPt: marginBottom ? parseLengthToMm(marginBottom) * 2.83465 : 8,
        indentLeftMm: parseLengthToMm(extractStyle(wrapper, 'margin-left') || extractStyle(wrapper, 'padding-left')),
        indentRightMm: parseLengthToMm(extractStyle(wrapper, 'margin-right') || extractStyle(wrapper, 'padding-right')),
    };
}

function extractTableWidthPct(table) {
    const raw = table.getAttribute('width') || extractStyle(table, 'width') || '';
    const px = parseFloat(raw);
    if (Number.isNaN(px) || px <= 0) {
        return 100;
    }

    if (String(raw).includes('%')) {
        return Math.max(20, Math.min(100, Math.round(px)));
    }

    return Math.max(20, Math.min(100, Math.round((px / 720) * 100)));
}

function parseNode(node, context = {}) {
    if (node.nodeType === Node.TEXT_NODE) {
        const text = node.textContent?.trim();
        if (!text) {
            return null;
        }

        return {
            ...createParagraph(text),
            align: normalizeAlign(context.align ?? 'left'),
        };
    }

    if (node.nodeType !== Node.ELEMENT_NODE) {
        return null;
    }

    const tag = node.tagName.toLowerCase();

    if (tag === 'o:p') {
        return null;
    }

    if (tag === 'table') {
        return tableFromElement(node, context);
    }

    if (tag === 'ul' || tag === 'ol') {
        return listFromElement(node, tag, context);
    }

    if (tag === 'br') {
        return {
            ...createParagraph(''),
            align: normalizeAlign(context.align ?? 'left'),
        };
    }

    if (tag === 'center') {
        const centeredContext = { ...context, align: 'center' };
        const childBlocks = [...node.children].filter((child) => BLOCK_TAGS.has(child.tagName.toLowerCase()));
        if (childBlocks.length > 0) {
            return childBlocks.flatMap((child) => {
                const parsed = parseNode(child, centeredContext);
                if (Array.isArray(parsed)) {
                    return parsed;
                }
                return parsed ? [parsed] : [];
            });
        }
    }

    if (tag === 'div') {
        const childBlocks = [...node.children].filter((child) => BLOCK_TAGS.has(child.tagName.toLowerCase()));
        if (childBlocks.length > 0) {
            return childBlocks.flatMap((child) => {
                const parsed = parseNode(child, context);
                if (Array.isArray(parsed)) {
                    return parsed;
                }
                return parsed ? [parsed] : [];
            });
        }

        if (/footer/i.test(node.getAttribute('title') ?? '')) {
            return null;
        }
    }

    if (tag === 'p' || tag === 'div' || tag.startsWith('h')) {
        if (isEmptyWordParagraph(node)) {
            return null;
        }

        return paragraphFromElement(node, context);
    }

    return paragraphFromElement(node, context);
}

function parseLengthToMm(value) {
    if (!value) {
        return 0;
    }

    const normalized = value.trim().toLowerCase();
    const amount = parseFloat(normalized);
    if (Number.isNaN(amount)) {
        return 0;
    }

    if (normalized.includes('cm')) {
        return amount * 10;
    }
    if (normalized.includes('mm')) {
        return amount;
    }
    if (normalized.includes('in')) {
        return amount * 25.4;
    }
    if (normalized.includes('pt')) {
        return amount * 0.352778;
    }
    if (normalized.includes('px')) {
        return amount * 0.264583;
    }

    return amount;
}

function parseHtmlFontSize(sizeAttr) {
    const size = Number(sizeAttr);
    if (Number.isNaN(size)) {
        return null;
    }

    const map = { 1: 8, 2: 10, 3: 12, 4: 14, 5: 18, 6: 24, 7: 36 };
    return map[size] ?? null;
}

function paragraphFromElement(el, context = {}) {
    const align = extractParagraphAlign(el, context.align ?? 'left');
    const runs = typeof el.querySelector === 'function' ? collectRuns(el) : runFromStyle(el.textContent ?? '', {});

    return {
        id: crypto.randomUUID(),
        type: 'paragraph',
        align,
        spaceBeforePt: parseLengthToMm(extractStyle(el, 'margin-top')) * 2.83465 || 0,
        spaceAfterPt: parseLengthToMm(extractStyle(el, 'margin-bottom')) * 2.83465 || 8,
        lineHeight: 1.15,
        indentLeftMm: parseLengthToMm(extractStyle(el, 'margin-left') || extractStyle(el, 'padding-left')),
        indentRightMm: parseLengthToMm(extractStyle(el, 'margin-right') || extractStyle(el, 'padding-right')),
        indentFirstMm: parseLengthToMm(extractStyle(el, 'text-indent')),
        runs: runs.length ? runs : [{ text: el.textContent ?? '', fontFamily: 'Arial', fontSizePt: 11, color: '#111827', bold: false, italic: false, underline: false, strike: false, background: null, link: null }],
    };
}

function collectRuns(node, inherited = {}) {
    const runs = [];

    node.childNodes.forEach((child) => {
        if (child.nodeType === Node.TEXT_NODE) {
            const text = child.textContent ?? '';
            if (text) {
                runs.push(...runFromStyle(text, inherited));
            }
            return;
        }

        if (child.nodeType !== Node.ELEMENT_NODE) {
            return;
        }

        const tag = child.tagName.toLowerCase();
        if (tag === 'o:p') {
            return;
        }

        if (tag === 'br') {
            runs.push(...runFromStyle('\n', inherited));
            return;
        }

        const childStyle = child.getAttribute('style') ?? '';
        const explicitNormal = tag === 'span' && /font-weight:\s*normal/i.test(childStyle);
        const style = {
            ...inherited,
            bold: explicitNormal
                ? false
                : inherited.bold
                    || tag === 'b'
                    || tag === 'strong'
                    || /font-weight:\s*(bold|700|800|900)/i.test(childStyle)
                    || /mso-bidi-font-weight:\s*(bold|700)/i.test(childStyle),
            italic: inherited.italic || tag === 'i' || tag === 'em' || /font-style:\s*italic/i.test(childStyle),
            underline: inherited.underline || tag === 'u' || /text-decoration:[^;]*underline/i.test(childStyle),
            strike: inherited.strike || tag === 's' || tag === 'strike' || /line-through/i.test(childStyle),
            color: normalizeColor(child.getAttribute('color'))
                ?? normalizeColor(extractStyle(child, 'color'))
                ?? inherited.color,
            background: normalizeColor(extractStyle(child, 'background-color'))
                ?? normalizeColor(extractStyle(child, 'background'))
                ?? inherited.background,
            fontFamily: normalizeFont(extractStyle(child, 'face')?.replace(/["']/g, '').split(',')[0]
                ?? extractStyle(child, 'font-family')?.replace(/["']/g, '').split(',')[0]
                ?? inherited.fontFamily),
            fontSizePt: parseFontSize(extractStyle(child, 'font-size'))
                ?? parseHtmlFontSize(child.getAttribute('size'))
                ?? inherited.fontSizePt,
        };

        if (child.childNodes.length) {
            runs.push(...collectRuns(child, style));
        } else {
            runs.push(...runFromStyle(child.textContent ?? '', style));
        }
    });

    return runs;
}

function runFromStyle(text, style = {}) {
    const normalizedText = text === '\n' ? text : normalizeSoftLineBreaks(text);
    const parts = String(normalizedText).split(/(\{\{[^}]+\}\})/).filter(Boolean);
    return parts.flatMap((part) => {
        const match = part.match(/^\{\{(.+)\}\}$/);
        if (match) {
            return [{ type: 'placeholder', path: match[1] }];
        }
        if (!part) {
            return [];
        }
        return [{
            text: part,
            bold: Boolean(style.bold),
            italic: Boolean(style.italic),
            underline: Boolean(style.underline),
            strike: Boolean(style.strike),
            color: style.color ?? '#111827',
            background: style.background ?? null,
            fontFamily: normalizeFont(style.fontFamily ?? 'Arial'),
            fontSizePt: Number(style.fontSizePt ?? 11),
            link: null,
        }];
    });
}

function normalizeColor(value) {
    if (!value) {
        return null;
    }

    const normalized = value.trim().toLowerCase();
    if (normalized === 'windowtext' || normalized === 'window' || normalized === 'transparent') {
        return normalized === 'transparent' ? null : '#111827';
    }

    if (/^#[0-9a-f]{3}$/i.test(normalized)) {
        return `#${normalized[1]}${normalized[1]}${normalized[2]}${normalized[2]}${normalized[3]}${normalized[3]}`;
    }

    return normalized.startsWith('#') ? normalized : value;
}

function extractStyle(el, prop) {
    const style = el.getAttribute('style') ?? '';
    const match = style.match(new RegExp(`${prop.replace('-', '\\-')}\\s*:\\s*([^;]+)`, 'i'));
    return match?.[1]?.trim() ?? null;
}

function extractCellBackground(cell) {
    const direct = normalizeColor(cell.getAttribute('bgcolor'))
        ?? normalizeColor(extractStyle(cell, 'background-color'))
        ?? normalizeColor(extractStyle(cell, 'background'));
    if (direct && direct !== 'transparent') {
        return direct;
    }

    const shading = extractStyle(cell, 'mso-shading');
    if (shading && !/windowtext|auto/i.test(shading)) {
        return normalizeColor(shading);
    }

    const nested = cell.querySelector('p, div, span');
    return normalizeColor(extractStyle(nested, 'background-color'))
        ?? normalizeColor(extractStyle(nested, 'background'));
}

function parseFontSize(value) {
    if (!value) return null;
    const px = parseFloat(value);
    if (Number.isNaN(px)) return null;
    if (value.includes('pt')) return px;
    return px * 0.75;
}

function runsToPlainText(runs = []) {
    return runs.map((run) => {
        if (run.type === 'placeholder') {
            return `{{${run.path}}}`;
        }

        return run.text ?? '';
    }).join('');
}

function defaultRun(overrides = {}) {
    return {
        text: '',
        fontFamily: 'Arial',
        fontSizePt: 10,
        color: '#111827',
        bold: false,
        italic: false,
        underline: false,
        strike: false,
        background: null,
        link: null,
        ...overrides,
    };
}

function isBoldCell(cell) {
    if (cell.tagName.toLowerCase() === 'th') {
        return true;
    }

    const style = cell.getAttribute('style') ?? '';
    if (/font-weight:\s*(bold|700)/i.test(style)) {
        return true;
    }

    return Boolean(cell.querySelector('b, strong, [style*="font-weight:700"], [style*="font-weight:bold"]'));
}

function extractCellAlign(cell) {
    const sources = [cell, ...cell.querySelectorAll('p, div, span')];

    for (const source of sources) {
        const attrAlign = source.getAttribute?.('align');
        if (attrAlign) {
            return normalizeAlign(attrAlign);
        }

        const styleAlign = extractStyle(source, 'text-align');
        if (styleAlign) {
            return normalizeAlign(styleAlign);
        }
    }

    return 'left';
}

function extractCellVerticalAlign(cell) {
    const attr = cell.getAttribute?.('valign');
    const style = extractStyle(cell, 'vertical-align');
    const raw = String(style || attr || 'top').toLowerCase().trim();

    if (raw === 'center' || raw === 'middle') {
        return 'middle';
    }
    if (raw === 'bottom') {
        return 'bottom';
    }

    return 'top';
}

function paragraphStyleInheritance(cell) {
    const paragraph = cell.querySelector('p, div, span');
    if (!paragraph) {
        return {};
    }

    const style = paragraph.getAttribute('style') ?? '';
    return {
        fontFamily: normalizeFont(extractStyle(paragraph, 'font-family')?.replace(/["']/g, '').split(',')[0] ?? undefined),
        fontSizePt: parseFontSize(extractStyle(paragraph, 'font-size')) ?? undefined,
        color: normalizeColor(extractStyle(paragraph, 'color')) ?? undefined,
        bold: /font-weight:\s*(bold|700|800|900)/i.test(style) || /mso-bidi-font-weight:\s*(bold|700)/i.test(style),
    };
}

function parsePaddingShorthand(value) {
    const parts = String(value ?? '').split(/\s+/).filter(Boolean).map((part) => parseLengthToMm(part));
    if (!parts.length) {
        return null;
    }

    if (parts.length === 1) {
        return { topMm: parts[0], rightMm: parts[0], bottomMm: parts[0], leftMm: parts[0] };
    }

    if (parts.length === 2) {
        return { topMm: parts[0], rightMm: parts[1], bottomMm: parts[0], leftMm: parts[1] };
    }

    if (parts.length === 3) {
        return { topMm: parts[0], rightMm: parts[1], bottomMm: parts[2], leftMm: parts[1] };
    }

    return { topMm: parts[0], rightMm: parts[1], bottomMm: parts[2], leftMm: parts[3] };
}

function extractCellPadding(cell) {
    const sides = ['top', 'right', 'bottom', 'left'];
    const values = {};
    let hasIndividual = false;

    sides.forEach((side) => {
        const raw = extractStyle(cell, `padding-${side}`);
        if (raw) {
            values[`${side}Mm`] = parseLengthToMm(raw);
            hasIndividual = true;
        }
    });

    if (hasIndividual) {
        return {
            topMm: values.topMm ?? 0,
            rightMm: values.rightMm ?? 0,
            bottomMm: values.bottomMm ?? 0,
            leftMm: values.leftMm ?? 0,
        };
    }

    return parsePaddingShorthand(extractStyle(cell, 'padding'));
}

function cellFromElement(cell) {
    const inherited = paragraphStyleInheritance(cell);
    const runs = collectRuns(cell, inherited);
    const normalizedRuns = runs.length
        ? runs.map((run) => ({ ...defaultRun({ fontSizePt: inherited.fontSizePt ?? 11 }), ...run }))
        : [defaultRun({
            text: cell.textContent?.replace(/\u00a0/g, ' ').trim() ?? '',
            bold: isBoldCell(cell),
            fontSizePt: inherited.fontSizePt ?? 11,
            fontFamily: inherited.fontFamily ?? 'Arial',
            color: inherited.color ?? '#111827',
        })];

    return {
        runs: normalizedRuns,
        colspan: Number(cell.getAttribute('colspan') || 1),
        rowspan: Number(cell.getAttribute('rowspan') || 1),
        align: extractCellAlign(cell),
        verticalAlign: extractCellVerticalAlign(cell),
        background: extractCellBackground(cell),
        paddingMm: extractCellPadding(cell),
        bold: isBoldCell(cell),
    };
}

function rowLooksLikeHeader(cells) {
    if (!cells.length) {
        return false;
    }

    return cells.every((cell) => cell.tagName.toLowerCase() === 'th' || isBoldCell(cell));
}

function extractColumnWidths(table, columnCount) {
    const widths = [];
    const cols = [...table.querySelectorAll('col[width],colgroup col[width]')];
    cols.forEach((col) => {
        const raw = col.getAttribute('width') ?? '';
        const px = parseFloat(raw);
        if (!Number.isNaN(px)) {
            widths.push(px);
        }
    });

    if (widths.length === columnCount) {
        const total = widths.reduce((sum, value) => sum + value, 0) || 1;
        return widths.map((value) => Math.max(5, Math.round((value / total) * 100)));
    }

    const firstRow = table.querySelector('tr');
    if (firstRow) {
        const cellWidths = [...firstRow.querySelectorAll('th,td')].map((cell) => {
            const raw = extractStyle(cell, 'width') || cell.getAttribute('width') || '';
            const px = parseFloat(raw);
            return Number.isNaN(px) ? null : px;
        });

        if (cellWidths.every((value) => value !== null) && cellWidths.length === columnCount) {
            const total = cellWidths.reduce((sum, value) => sum + (value ?? 0), 0) || 1;
            return cellWidths.map((value) => Math.max(5, Math.round(((value ?? 0) / total) * 100)));
        }
    }

    return Array.from({ length: columnCount }, () => Math.floor(100 / Math.max(columnCount, 1)));
}

function tableHasBorders(table) {
    const border = table.getAttribute('border');
    if (border && border !== '0') {
        return true;
    }

    const style = table.getAttribute('style') ?? '';
    if (/border/i.test(style)) {
        return true;
    }

    return /MsoTableGrid|MsoNormalTable/i.test(table.className);
}

function parseBorderWidthPt(value) {
    if (!value) {
        return null;
    }

    const match = String(value).trim().match(/^([\d.]+)\s*(pt|px|cm|mm)?$/i);
    if (!match) {
        return null;
    }

    const amount = parseFloat(match[1]);
    const unit = (match[2] ?? 'px').toLowerCase();

    if (unit === 'pt') {
        return amount;
    }
    if (unit === 'px') {
        return amount * 0.75;
    }
    if (unit === 'cm') {
        return amount * 28.35;
    }
    if (unit === 'mm') {
        return amount * 2.835;
    }

    return null;
}

function extractTableBorder(table) {
    const enabled = tableHasBorders(table);
    const cell = table.querySelector('td, th');
    let color = '#d7dee8';
    let widthPt = 0.75;

    if (cell) {
        const borderColor = extractStyle(cell, 'border-color')
            ?? extractStyle(cell, 'border-top-color')
            ?? extractStyle(cell, 'border-left-color');
        if (borderColor) {
            color = normalizeColor(borderColor) ?? color;
        }

        const borderWidth = extractStyle(cell, 'border-width')
            ?? extractStyle(cell, 'border-top-width')
            ?? extractStyle(cell, 'border-left-width');
        const parsedWidth = parseBorderWidthPt(borderWidth);
        if (parsedWidth !== null) {
            widthPt = parsedWidth;
        }

        const shorthand = (cell.getAttribute('style') ?? '').match(/border(?:-(?:top|left|right|bottom))?\s*:\s*([^;]+)/i);
        if (shorthand?.[1]) {
            shorthand[1].trim().split(/\s+/).forEach((token) => {
                if (/^#|^rgb/i.test(token)) {
                    color = normalizeColor(token) ?? color;
                    return;
                }
                const width = parseBorderWidthPt(token);
                if (width !== null) {
                    widthPt = width;
                }
            });
        }
    }

    return {
        enabled,
        color,
        widthPt,
        outer: true,
        horizontal: true,
        vertical: true,
    };
}

function buildTableGrid(table) {
    const trElements = [...table.querySelectorAll('tr')];
    const grid = [];

    trElements.forEach((tr, rowIndex) => {
        if (!grid[rowIndex]) {
            grid[rowIndex] = [];
        }

        let colIndex = 0;
        [...tr.querySelectorAll('th,td')].forEach((cell) => {
            while (grid[rowIndex][colIndex]?.merged) {
                colIndex += 1;
            }

            const colspan = Number(cell.getAttribute('colspan') || 1);
            const rowspan = Number(cell.getAttribute('rowspan') || 1);
            const cellData = cellFromElement(cell);

            for (let rowOffset = 0; rowOffset < rowspan; rowOffset += 1) {
                const targetRow = rowIndex + rowOffset;
                if (!grid[targetRow]) {
                    grid[targetRow] = [];
                }

                for (let colOffset = 0; colOffset < colspan; colOffset += 1) {
                    const targetCol = colIndex + colOffset;
                    grid[targetRow][targetCol] = rowOffset === 0 && colOffset === 0
                        ? cellData
                        : { merged: true, anchor: { row: rowIndex, col: colIndex } };
                }
            }

            colIndex += colspan;
        });
    });

    return grid;
}

function tableFromElement(table, context = {}) {
    const grid = buildTableGrid(table);
    const tableRows = grid.map((row) => (row ?? []).filter((cell) => cell && !cell.merged));
    if (!tableRows.length) {
        const border = extractTableBorder(table);
        return {
            id: crypto.randomUUID(),
            type: 'table',
            dataSource: null,
            showHeader: true,
            zebra: false,
            borders: border.enabled,
            border,
            align: extractTableAlign(table, context),
            widthPct: extractTableWidthPct(table),
            ...extractTableSpacing(table),
            columns: [{ id: crypto.randomUUID(), label: 'Coluna', field: 'col_1', widthPct: 100, align: 'left', format: 'text', visible: true }],
            rows: [],
            totals: { enabled: false, fields: [] },
        };
    }

    const columnCount = Math.max(...grid.map((row) => row?.length ?? 0), 1);
    const widths = extractColumnWidths(table, columnCount);
    const headerRow = grid[0] ?? [];
    const headerCandidates = headerRow.filter((cell) => cell && !cell.merged);
    const useHeader = headerCandidates.length > 0 && headerCandidates.every((cell) => cell.bold);
    const headerCells = useHeader
        ? headerRow.filter((cell) => cell && !cell.merged)
        : null;
    const bodyGrid = useHeader ? grid.slice(1) : grid;

    const columns = Array.from({ length: columnCount }, (_, index) => {
        const headerCell = headerCells?.[index];
        const label = headerCell ? runsToPlainText(headerCell.runs) : `Coluna ${index + 1}`;

        return {
            id: crypto.randomUUID(),
            label: label || `Coluna ${index + 1}`,
            field: `col_${index + 1}`,
            widthPct: widths[index] ?? Math.floor(100 / columnCount),
            align: headerCell?.align ?? 'left',
            verticalAlign: headerCell?.verticalAlign ?? 'top',
            headerRuns: headerCell?.runs ?? null,
            headerBackground: headerCell?.background ?? null,
            headerPaddingMm: headerCell?.paddingMm ?? null,
            format: 'text',
            visible: true,
        };
    });

    const rows = bodyGrid.map((rowCells) => {
        const row = {};
        columns.forEach((column, index) => {
            const cell = rowCells?.[index];
            row[column.field] = cell && !cell.merged
                ? cell
                : { runs: [defaultRun()] };
        });
        return row;
    });

    const border = extractTableBorder(table);

    return {
        id: crypto.randomUUID(),
        type: 'table',
        dataSource: null,
        showHeader: useHeader,
        zebra: false,
        borders: border.enabled,
        border,
        align: extractTableAlign(table, context),
        widthPct: extractTableWidthPct(table),
        ...extractTableSpacing(table),
        columns,
        rows,
        totals: { enabled: false, fields: [] },
    };
}

function listFromElement(listEl, tag, context = {}) {
    const items = [...listEl.querySelectorAll(':scope > li')].map((li) => ({
        level: 0,
        runs: collectRuns(li).length ? collectRuns(li) : [{ text: li.textContent ?? '', fontFamily: 'Arial', fontSizePt: 11, color: '#111827', bold: false, italic: false, underline: false, strike: false, background: null, link: null }],
    }));

    return {
        id: crypto.randomUUID(),
        type: 'list',
        listKind: tag === 'ol' ? 'ol' : 'ul',
        align: normalizeAlign(context.align ?? 'left'),
        items,
    };
}

export function handlePasteEvent(event, onBlocks) {
    const html = event.clipboardData?.getData('text/html') ?? '';
    const plain = event.clipboardData?.getData('text/plain') ?? '';
    if (!html && !plain) return false;

    event.preventDefault();
    try {
        const blocks = importWordHtml(html, plain);
        onBlocks(blocks);
        return true;
    } catch (error) {
        window.alert(error.message ?? 'Não foi possível colar o conteúdo.');
        return false;
    }
}
