export const FONT_WHITELIST = ['Arial', 'Times New Roman', 'Courier New', 'Georgia', 'Calibri', 'Verdana'];

const STUDIO_HINT_PATHS = new Set(['Digite aqui...', 'Digite...']);

/** Quebras de linha do Word/LibreOffice no meio da frase viram espaço — necessário para text-align: justify. */
export function normalizeSoftLineBreaks(text) {
    return String(text ?? '')
        .replace(/\u00a0/g, ' ')
        .replace(/\r\n/g, '\n')
        .replace(/(?<=\S)\n(?=\S)/g, ' ')
        .replace(/[ \t]+\n/g, '\n')
        .replace(/\n[ \t]+/g, '\n')
        .replace(/[ \t]{2,}/g, ' ');
}

/** Converte placeholders acidentais do hint do studio em texto simples. */
export function healRuns(runs = []) {
    return (runs ?? []).map((run) => {
        if (run?.type === 'placeholder' && STUDIO_HINT_PATHS.has(run.path)) {
            return {
                text: run.path,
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
        }
        return run;
    });
}

/** Padding padrão de células de tabela estática (≈ px-2 py-1). */
export const DEFAULT_TABLE_CELL_PADDING_MM = {
    topMm: 1.5,
    rightMm: 2,
    bottomMm: 1.5,
    leftMm: 2,
};

export function normalizeCellPaddingMm(paddingMm) {
    const base = paddingMm && typeof paddingMm === 'object' ? paddingMm : {};
    return {
        topMm: Number(base.topMm ?? DEFAULT_TABLE_CELL_PADDING_MM.topMm),
        rightMm: Number(base.rightMm ?? DEFAULT_TABLE_CELL_PADDING_MM.rightMm),
        bottomMm: Number(base.bottomMm ?? DEFAULT_TABLE_CELL_PADDING_MM.bottomMm),
        leftMm: Number(base.leftMm ?? DEFAULT_TABLE_CELL_PADDING_MM.leftMm),
    };
}

export function cellPaddingCss(paddingMm) {
    const padding = normalizeCellPaddingMm(paddingMm);
    return `${padding.topMm}mm ${padding.rightMm}mm ${padding.bottomMm}mm ${padding.leftMm}mm`;
}

/** Bordas configuráveis de tabela (externas / horizontais / verticais). */
export const DEFAULT_TABLE_BORDER = {
    enabled: true,
    color: '#d7dee8',
    widthPt: 0.75,
    outer: true,
    horizontal: true,
    vertical: true,
};

export function normalizeTableBorder(block) {
    const border = block?.border ?? {};
    const enabled = border.enabled ?? (block?.borders !== false);

    return {
        enabled,
        color: border.color ?? DEFAULT_TABLE_BORDER.color,
        widthPt: Number(border.widthPt ?? DEFAULT_TABLE_BORDER.widthPt),
        outer: border.outer !== false,
        horizontal: border.horizontal !== false,
        vertical: border.vertical !== false,
    };
}

export function patchTableBorder(block, patch) {
    const next = normalizeTableBorder(block);
    const border = { ...next, ...patch };

    return {
        ...block,
        borders: border.enabled,
        border,
    };
}

/**
 * @param {{ rowIndex: number, colIndex: number, rowCount: number, colCount: number }} position
 */
export function tableCellBorderStyle(block, position) {
    const border = normalizeTableBorder(block);
    const { rowIndex, colIndex, rowCount, colCount } = position;

    if (!border.enabled) {
        return {
            borderTop: 'none',
            borderRight: 'none',
            borderBottom: 'none',
            borderLeft: 'none',
        };
    }

    const line = `${border.widthPt}pt solid ${border.color}`;

    return {
        borderTop: ((rowIndex === 0 && border.outer) || (rowIndex > 0 && border.horizontal)) ? line : 'none',
        borderLeft: ((colIndex === 0 && border.outer) || (colIndex > 0 && border.vertical)) ? line : 'none',
        borderBottom: (rowIndex === rowCount - 1 && border.outer) ? line : 'none',
        borderRight: (colIndex === colCount - 1 && border.outer) ? line : 'none',
    };
}

export function getStaticTableCellMeta(block, activeTableCell) {
    if (!block || block.type !== 'table' || !activeTableCell || block.dataSource) {
        return null;
    }

    const columns = (block.columns ?? []).filter((col) => col.visible !== false);
    const column = columns[activeTableCell.colIndex];
    if (!column) {
        return null;
    }

    if (activeTableCell.type === 'header') {
        return {
            align: column.align ?? 'left',
            verticalAlign: column.verticalAlign ?? 'top',
            background: column.headerBackground ?? null,
            paddingMm: column.headerPaddingMm ?? null,
            runs: columnHeaderRuns(column),
        };
    }

    const row = block.rows?.[activeTableCell.rowIndex];
    const field = column.field ?? `col_${activeTableCell.colIndex + 1}`;

    if (!row || typeof row !== 'object') {
        return {
            align: column.align ?? 'left',
            verticalAlign: column.verticalAlign ?? 'top',
            background: null,
            paddingMm: null,
            runs: [emptyTextRun()],
        };
    }

    const cell = row[field] ?? row[activeTableCell.colIndex] ?? row[String(activeTableCell.colIndex)] ?? {};
    if (typeof cell !== 'object') {
        return {
            align: column.align ?? 'left',
            verticalAlign: column.verticalAlign ?? 'top',
            background: null,
            paddingMm: null,
            runs: [emptyTextRun({ text: String(cell ?? '') })],
        };
    }

    return {
        align: cell.align ?? column.align ?? 'left',
        verticalAlign: cell.verticalAlign ?? column.verticalAlign ?? 'top',
        background: cell.background ?? null,
        paddingMm: cell.paddingMm ?? null,
        runs: cell.runs?.length ? cell.runs : [emptyTextRun()],
    };
}

export function emptyTextRun(overrides = {}) {
    return {
        text: '',
        bold: false,
        italic: false,
        underline: false,
        strike: false,
        color: '#111827',
        background: null,
        fontFamily: 'Arial',
        fontSizePt: 11,
        link: null,
        ...overrides,
    };
}

export function columnHeaderRuns(column) {
    if (column?.headerRuns?.length) {
        return column.headerRuns;
    }

    return [emptyTextRun({
        text: column?.label ?? '',
        fontSizePt: 10,
    })];
}

export function runsToPlainLabel(runs = []) {
    return (runs ?? []).map((run) => {
        if (run?.type === 'placeholder') {
            return `{{${run.path ?? ''}}}`;
        }

        return run?.text ?? '';
    }).join('');
}

export function applyRunPatchToRuns(runs, patch) {
    const { align, lineHeight, verticalAlign, ...runPatch } = patch;

    return (runs?.length ? runs : [emptyTextRun()]).map((run) => (
        run.type === 'placeholder' ? run : { ...run, ...runPatch }
    ));
}

/** Aplica formatação da toolbar a uma célula/cabeçalho de tabela ativo. */
export function applyToolbarPatchToTable(block, activeTableCell, patch) {
    if (!block || block.type !== 'table' || !activeTableCell) {
        return block;
    }

    const visibleColumns = (block.columns ?? []).filter((col) => col.visible !== false);
    const column = visibleColumns[activeTableCell.colIndex];
    if (!column) {
        return block;
    }

    if (activeTableCell.type === 'header') {
        const runs = applyRunPatchToRuns(columnHeaderRuns(column), patch);

        return {
            ...block,
            columns: (block.columns ?? []).map((col) => {
                if (col.id !== column.id) {
                    return col;
                }

                return {
                    ...col,
                    headerRuns: runs,
                    label: runsToPlainLabel(runs) || col.label,
                    ...(patch.align !== undefined ? { align: patch.align } : {}),
                    ...(patch.verticalAlign !== undefined ? { verticalAlign: patch.verticalAlign } : {}),
                };
            }),
        };
    }

    if (block.dataSource) {
        const { align, lineHeight, verticalAlign, ...runPatch } = patch;

        return {
            ...block,
            columns: (block.columns ?? []).map((col) => {
                if (col.id !== column.id) {
                    return col;
                }

                return {
                    ...col,
                    cellStyle: { ...(col.cellStyle ?? {}), ...runPatch },
                    ...(align !== undefined ? { align } : {}),
                    ...(verticalAlign !== undefined ? { verticalAlign } : {}),
                };
            }),
        };
    }

    const meta = getStaticTableCellMeta(block, activeTableCell);

    return patchStaticTableCell(block, activeTableCell, {
        ...(patch.align !== undefined ? { align: patch.align } : {}),
        ...(patch.verticalAlign !== undefined ? { verticalAlign: patch.verticalAlign } : {}),
        runs: applyRunPatchToRuns(meta?.runs, patch),
    });
}

export function getTableToolbarSelection(block, activeTableCell) {
    if (!block || block.type !== 'table' || !activeTableCell) {
        return null;
    }

    const visibleColumns = (block.columns ?? []).filter((col) => col.visible !== false);
    const column = visibleColumns[activeTableCell.colIndex];
    if (!column) {
        return null;
    }

    if (activeTableCell.type === 'header') {
        const runs = columnHeaderRuns(column);

        return {
            run: runs[0],
            align: column.align ?? 'left',
        };
    }

    if (block.dataSource) {
        return {
            run: {
                ...emptyTextRun({ fontSizePt: 9 }),
                ...(column.cellStyle ?? {}),
            },
            align: column.align ?? 'left',
        };
    }

    const meta = getStaticTableCellMeta(block, activeTableCell);
    const runs = meta?.runs?.length ? meta.runs : [emptyTextRun()];

    return {
        run: runs[0],
        align: meta?.align ?? column.align ?? 'left',
    };
}

export function patchStaticTableCell(block, activeTableCell, patch) {
    if (!block || block.type !== 'table' || !activeTableCell || block.dataSource) {
        return block;
    }

    if (activeTableCell.type === 'header') {
        const columns = (block.columns ?? []).map((column, index) => {
            if (index !== activeTableCell.colIndex) {
                return column;
            }

            return {
                ...column,
                ...(patch.align !== undefined ? { align: patch.align } : {}),
                ...(patch.verticalAlign !== undefined ? { verticalAlign: patch.verticalAlign } : {}),
                ...(patch.background !== undefined ? { headerBackground: patch.background } : {}),
                ...(patch.paddingMm !== undefined ? { headerPaddingMm: patch.paddingMm } : {}),
                ...(patch.runs !== undefined ? { headerRuns: patch.runs, label: runsToPlainLabel(patch.runs) || column.label } : {}),
            };
        });

        return { ...block, columns };
    }

    const columns = (block.columns ?? []).filter((col) => col.visible !== false);
    const column = columns[activeTableCell.colIndex];
    const field = column?.field ?? `col_${activeTableCell.colIndex + 1}`;

    const rows = (block.rows ?? []).map((row, rowIndex) => {
        if (rowIndex !== activeTableCell.rowIndex) {
            return row;
        }

        const existing = (row?.[field] && typeof row[field] === 'object') ? row[field] : {};
        return {
            ...row,
            [field]: {
                ...existing,
                ...(patch.align !== undefined ? { align: patch.align } : {}),
                ...(patch.verticalAlign !== undefined ? { verticalAlign: patch.verticalAlign } : {}),
                ...(patch.background !== undefined ? { background: patch.background } : {}),
                ...(patch.paddingMm !== undefined ? { paddingMm: patch.paddingMm } : {}),
                ...(patch.runs !== undefined ? { runs: patch.runs } : {}),
            },
        };
    });

    return { ...block, rows };
}

export const PAPER_PRESETS = {
    a4: { label: 'A4', widthMm: 210, heightMm: 297 },
    a5: { label: 'A5', widthMm: 148, heightMm: 210 },
    letter: { label: 'Carta', widthMm: 216, heightMm: 279 },
    oficio: { label: 'Ofício', widthMm: 216, heightMm: 330 },
    thermal_80: { label: 'Térmica 80 mm', widthMm: 80, heightMm: 297 },
    custom: { label: 'Personalizado', widthMm: 210, heightMm: 297 },
};

export function normalizeFont(font) {
    if (!font) return 'Arial';
    const match = FONT_WHITELIST.find((entry) => entry.toLowerCase() === String(font).toLowerCase());
    return match ?? 'Arial';
}

export const STUDIO_SCALE = 3.5;

export function mmToPx(mm, scale = STUDIO_SCALE) {
    return mm * scale;
}

/** Dimensões efetivas da página (paisagem inverte largura/altura). */
export function getEffectivePageDimensions(page) {
    const portrait = page.orientation !== 'landscape';
    return {
        widthMm: portrait ? page.widthMm : page.heightMm,
        heightMm: portrait ? page.heightMm : page.widthMm,
    };
}

export function ptToPx(pt) {
    return pt * (96 / 72);
}

export function pxToPt(px) {
    return px * (72 / 96);
}

export function pxToMm(px, scale = 3.5) {
    return px / scale;
}

/** Altura mínima absoluta da faixa vazia (mm). */
export const STUDIO_BAND_EMPTY_MIN_MM = 8;

/** Estimativa leve do conteúdo (só para orçamento; o canvas usa altura automática). */
export function studioRegionContentMinMm(blocks) {
    const blockCount = blocks?.length ?? 0;
    if (blockCount === 0) {
        return STUDIO_BAND_EMPTY_MIN_MM;
    }

    return Math.max(STUDIO_BAND_EMPTY_MIN_MM, Math.min(18, blockCount * 5 + 6));
}

/**
 * Distância cabeçalho/rodapé = espaçamento (como no HTML/PDF), não altura do conteúdo.
 * Mantida para compatibilidade; o studio dimensiona a faixa pelo conteúdo.
 */
export function studioRegionHeightMm(blocks, distanceMm) {
    return Math.max(0, Number(distanceMm) || 0) + studioRegionContentMinMm(blocks);
}

/** Espaçamento e recuos visíveis dentro da borda de seleção no studio (WYSIWYG). */
export function studioSpacingStyle(block, defaults = { before: 0, after: 8 }) {
    return {
        paddingTop: `${block.spaceBeforePt ?? defaults.before}pt`,
        paddingBottom: `${block.spaceAfterPt ?? defaults.after}pt`,
        paddingLeft: `${block.indentLeftMm ?? 0}mm`,
        paddingRight: `${block.indentRightMm ?? 0}mm`,
        boxSizing: 'border-box',
    };
}

export function createEmptyDesign(paperPreset = 'a4') {
    const preset = PAPER_PRESETS[paperPreset] ?? PAPER_PRESETS.a4;
    return normalizeDesign({
        page: {
            widthMm: preset.widthMm,
            heightMm: preset.heightMm,
            orientation: 'portrait',
            margin: { topMm: 25, rightMm: 20, bottomMm: 25, leftMm: 20 },
            headerDistanceMm: 12.5,
            footerDistanceMm: 12.5,
            repeatHeader: false,
            differentFirstPage: false,
            differentOddEven: false,
        },
        header: { default: { blocks: [] }, first: { blocks: [] }, odd: { blocks: [] }, even: { blocks: [] } },
        footer: { default: { blocks: [] }, first: { blocks: [] }, odd: { blocks: [] }, even: { blocks: [] } },
        body: { blocks: [] },
        absolutes: [],
    });
}

export function normalizeDesign(design) {
    const page = design?.page ?? {};
    return {
        version: 1,
        page: {
            widthMm: Number(page.widthMm ?? 210),
            heightMm: Number(page.heightMm ?? 297),
            orientation: page.orientation ?? 'portrait',
            margin: {
                topMm: Number(page.margin?.topMm ?? 25),
                rightMm: Number(page.margin?.rightMm ?? 20),
                bottomMm: Number(page.margin?.bottomMm ?? 25),
                leftMm: Number(page.margin?.leftMm ?? 20),
            },
            headerDistanceMm: Number(page.headerDistanceMm ?? 12.5),
            footerDistanceMm: Number(page.footerDistanceMm ?? 12.5),
            repeatHeader: Boolean(page.repeatHeader),
            differentFirstPage: Boolean(page.differentFirstPage),
            differentOddEven: Boolean(page.differentOddEven),
            background: page.background || '#ffffff',
            backgroundGradient: page.backgroundGradient || null,
            headerBand: page.headerBand || null,
            footerBand: page.footerBand || null,
            watermark: page.watermark || null,
        },
        header: normalizeRegion(design?.header),
        footer: normalizeRegion(design?.footer),
        body: { blocks: normalizeBlocks(design?.body?.blocks ?? []) },
        absolutes: normalizeBlocks(design?.absolutes ?? []),
    };
}

function normalizeRegion(region = {}) {
    return {
        default: { blocks: normalizeBlocks(region.default?.blocks ?? []) },
        first: { blocks: normalizeBlocks(region.first?.blocks ?? []) },
        odd: { blocks: normalizeBlocks(region.odd?.blocks ?? []) },
        even: { blocks: normalizeBlocks(region.even?.blocks ?? []) },
    };
}

function normalizeBlocks(blocks) {
    if (!Array.isArray(blocks)) {
        return [];
    }

    return blocks.map((block) => {
        const next = { ...block, id: block.id ?? crypto.randomUUID() };
        if (next.type === 'paragraph' || next.type === 'list' || next.type === 'banner') {
            next.runs = normalizeRuns(next.runs ?? []);
        }
        if (next.type === 'box') {
            next.blocks = normalizeBlocks(next.blocks ?? []);
            next.radiusMm = Number(next.radiusMm ?? 2);
            next.paddingMm = next.paddingMm || { topMm: 4, rightMm: 4, bottomMm: 4, leftMm: 4 };
        }
        if (next.type === 'columns') {
            next.gapMm = Number(next.gapMm ?? 4);
            next.columns = Array.isArray(next.columns)
                ? next.columns.map((col) => ({
                    widthPct: Number(col?.widthPct ?? 50),
                    blocks: normalizeBlocks(col?.blocks ?? []),
                }))
                : [
                    { widthPct: 50, blocks: [] },
                    { widthPct: 50, blocks: [] },
                ];
        }
        if (next.type === 'absolute') {
            next.xMm = Number(next.xMm ?? 0);
            next.yMm = Number(next.yMm ?? 0);
            next.widthMm = Number(next.widthMm ?? 40);
            next.zIndex = Number(next.zIndex ?? 1);
            next.blocks = normalizeBlocks(next.blocks ?? []);
        }
        if (next.type === 'spacer') {
            next.heightMm = Number(next.heightMm ?? 6);
        }
        if (next.type === 'customHtml') {
            next.html = String(next.html ?? '');
            next.css = String(next.css ?? '');
        }
        return next;
    });
}

function normalizeRuns(runs) {
    return healRuns(runs).map((run) => {
        if (run.type === 'placeholder') {
            return { type: 'placeholder', path: run.path ?? 'documento.numero' };
        }
        return {
            text: run.text ?? '',
            bold: Boolean(run.bold),
            italic: Boolean(run.italic),
            underline: Boolean(run.underline),
            strike: Boolean(run.strike),
            color: run.color ?? '#111827',
            background: run.background ?? null,
            fontFamily: normalizeFont(run.fontFamily),
            fontSizePt: Number(run.fontSizePt ?? 11),
            link: run.link ?? null,
        };
    });
}

export function createParagraph(text = '', style = {}) {
    const runs = [];
    const parts = String(text).split(/(\{\{[^}]+\}\})/).filter(Boolean);
    parts.forEach((part) => {
        const match = part.match(/^\{\{(.+)\}\}$/);
        if (match && !STUDIO_HINT_PATHS.has(match[1])) {
            runs.push({ type: 'placeholder', path: match[1] });
        } else if (!match) {
            runs.push({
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
            });
        }
    });

    return {
        id: crypto.randomUUID(),
        type: 'paragraph',
        align: style.align ?? 'left',
        spaceBeforePt: Number(style.spaceBeforePt ?? 0),
        spaceAfterPt: Number(style.spaceAfterPt ?? 8),
        lineHeight: Number(style.lineHeight ?? 1.15),
        indentLeftMm: 0,
        indentRightMm: 0,
        indentFirstMm: 0,
        runs: runs.length ? runs : [{ text: '', fontFamily: 'Arial', fontSizePt: 11, color: '#111827', bold: false, italic: false, underline: false, strike: false, background: null, link: null }],
    };
}

export function createPlaceholder(path) {
    return createParagraph(`{{${path}}}`);
}

const TABLE_PRESETS = {
    items: [
        { label: 'Descrição', field: 'descricao', widthPct: 50, align: 'left', format: 'text' },
        { label: 'Qtd.', field: 'quantidade', widthPct: 15, align: 'right', format: 'qty' },
        { label: 'Valor', field: 'total', widthPct: 35, align: 'right', format: 'money' },
    ],
    settlements: [
        { label: 'Data', field: 'data', widthPct: 25, align: 'left', format: 'date' },
        { label: 'Valor', field: 'valor', widthPct: 25, align: 'right', format: 'money' },
        { label: 'Forma', field: 'forma', widthPct: 25, align: 'left', format: 'text' },
        { label: 'Conta', field: 'conta', widthPct: 25, align: 'left', format: 'text' },
    ],
    fiscal_items: [
        { label: 'Descrição', field: 'descricao', widthPct: 50, align: 'left', format: 'text' },
        { label: 'Qtd.', field: 'quantidade', widthPct: 20, align: 'right', format: 'qty' },
        { label: 'Valor', field: 'total', widthPct: 30, align: 'right', format: 'money' },
    ],
    titles: [
        { label: 'Descrição', field: 'descricao', widthPct: 40, align: 'left', format: 'text' },
        { label: 'Vencimento', field: 'vencimento', widthPct: 25, align: 'left', format: 'date' },
        { label: 'Valor', field: 'valor', widthPct: 35, align: 'right', format: 'money' },
    ],
};

export function createTable(dataSource = null) {
    const preset = TABLE_PRESETS[dataSource] ?? TABLE_PRESETS.items;

    return {
        id: crypto.randomUUID(),
        type: 'table',
        dataSource,
        showHeader: true,
        zebra: dataSource === 'settlements' || dataSource === 'titles',
        borders: true,
        border: { ...DEFAULT_TABLE_BORDER },
        columns: preset.map((col) => ({
            id: crypto.randomUUID(),
            visible: true,
            ...col,
        })),
        rows: [],
        totals: { enabled: false, fields: [] },
    };
}

export function createList(text = 'Item da lista', listKind = 'ul') {
    return {
        id: crypto.randomUUID(),
        type: 'list',
        listKind,
        align: 'left',
        spaceBeforePt: 0,
        spaceAfterPt: 8,
        items: [{
            level: 0,
            runs: [{
                text,
                bold: false,
                italic: false,
                underline: false,
                strike: false,
                color: '#111827',
                background: null,
                fontFamily: 'Arial',
                fontSizePt: 11,
                link: null,
            }],
        }],
    };
}

export function createKv(label = 'Campo', value = '{{documento.numero}}') {
    return {
        id: crypto.randomUUID(),
        type: 'kv',
        label,
        value,
        spaceAfterPt: 4,
    };
}

export function createSignature() {
    return {
        id: crypto.randomUUID(),
        type: 'signature',
        label: 'Assinatura',
        namePlaceholder: '{{parceiro.nome}}',
        spaceBeforePt: 32,
        lineWidthPct: 66,
    };
}

export function createImage(src = '{{empresa.logo}}') {
    return {
        id: crypto.randomUUID(),
        type: 'image',
        src,
        widthMm: 40,
        heightMm: 20,
        align: 'left',
    };
}

export function createQr(content = '{{documento.numero}}') {
    return {
        id: crypto.randomUUID(),
        type: 'qr',
        content,
        align: 'left',
        spaceAfterPt: 8,
    };
}

export function createBarcode(content = '{{documento.numero}}') {
    return {
        id: crypto.randomUUID(),
        type: 'barcode',
        content,
        align: 'left',
        spaceAfterPt: 8,
    };
}

export function createDivider() {
    return {
        id: crypto.randomUUID(),
        type: 'divider',
        thicknessPt: 1,
        color: '#d1d5db',
        spaceBeforePt: 4,
        spaceAfterPt: 4,
        widthPct: 100,
    };
}

export function createPageBreak() {
    return { id: crypto.randomUUID(), type: 'page_break' };
}

export function createPagenum(format = '{pagina} / {paginas}', align = 'right') {
    return { id: crypto.randomUUID(), type: 'pagenum', format, align };
}

export function createBox(children = null) {
    return {
        id: crypto.randomUUID(),
        type: 'box',
        fill: '#f8fafc',
        fillGradient: null,
        border: { enabled: true, color: '#e2e8f0', widthPt: 0.75, sides: 'TBLR' },
        paddingMm: { topMm: 4, rightMm: 4, bottomMm: 4, leftMm: 4 },
        radiusMm: 2,
        shadow: { enabled: true, color: 'rgba(15, 23, 42, 0.12)', blurMm: 1.5, offsetXMm: 0.3, offsetYMm: 0.6 },
        accentBar: { side: 'left', color: '#1e3a5f', widthMm: 1.5 },
        blocks: children ?? [createParagraph('Conteúdo do card')],
        spaceAfterPt: 8,
    };
}

export function createColumns(columnCount = 2) {
    const widthPct = Math.round(100 / columnCount);
    return {
        id: crypto.randomUUID(),
        type: 'columns',
        gapMm: 4,
        verticalAlign: 'top',
        columns: Array.from({ length: columnCount }, () => ({
            widthPct,
            blocks: [createParagraph('')],
        })),
        spaceAfterPt: 8,
    };
}

export function createBanner(text = 'Seção') {
    return {
        id: crypto.randomUUID(),
        type: 'banner',
        fill: '#1e3a5f',
        fillGradient: null,
        paddingMm: { topMm: 4, rightMm: 5, bottomMm: 4, leftMm: 5 },
        radiusMm: 1,
        align: 'left',
        runs: [{
            text,
            bold: true,
            italic: false,
            underline: false,
            strike: false,
            color: '#ffffff',
            background: null,
            fontFamily: 'Arial',
            fontSizePt: 12,
            link: null,
        }],
        spaceAfterPt: 8,
    };
}

export function createSpacer(heightMm = 6) {
    return {
        id: crypto.randomUUID(),
        type: 'spacer',
        heightMm,
    };
}

export function createAbsolute(children = null) {
    return {
        id: crypto.randomUUID(),
        type: 'absolute',
        xMm: 150,
        yMm: 20,
        widthMm: 40,
        zIndex: 10,
        blocks: children ?? [createParagraph('')],
    };
}

export function createCustomHtml() {
    return {
        id: crypto.randomUUID(),
        type: 'customHtml',
        html: '<div class="pl-custom"><strong>Bloco customizado</strong></div>',
        css: '.pl-custom { color: #1e3a5f; font-size: 11pt; }',
        spaceAfterPt: 8,
    };
}

function cloneBlock(block) {
    const copy = structuredClone(block);
    copy.id = crypto.randomUUID();

    if (copy.type === 'table') {
        copy.columns = (copy.columns ?? []).map((col) => ({ ...col, id: crypto.randomUUID() }));
    }

    if (copy.type === 'box' || copy.type === 'absolute') {
        copy.blocks = (copy.blocks ?? []).map((child) => cloneBlock(child));
    }

    if (copy.type === 'columns') {
        copy.columns = (copy.columns ?? []).map((col) => ({
            ...col,
            blocks: (col.blocks ?? []).map((child) => cloneBlock(child)),
        }));
    }

    return copy;
}

export function duplicateBlockInRegion(design, blockId) {
    const context = findBlockContext(design, blockId);
    if (!context) {
        return design;
    }

    const copy = cloneBlock(context.block);

    if (context.parentId) {
        return insertBlockIntoContainer(
            design,
            context.parentId,
            copy,
            context.index + 1,
            context.columnIndex,
        );
    }

    return insertBlockInRegion(design, context.region, context.variant, copy, context.index + 1);
}

export function designsEqual(a, b) {
    return JSON.stringify(normalizeDesign(a)) === JSON.stringify(normalizeDesign(b));
}

export function getRegionBlocks(design, region, variant = 'default') {
    if (region === 'body') {
        return design?.body?.blocks ?? [];
    }

    return design?.[region]?.[variant]?.blocks ?? [];
}

export function setRegionBlocks(design, region, variant, blocks) {
    if (region === 'body') {
        return {
            ...design,
            body: { blocks },
        };
    }

    return {
        ...design,
        [region]: {
            ...design[region],
            [variant]: { blocks },
        },
    };
}

export function updateBlockInRegion(design, region, variant, blockId, updater) {
    const mapTree = (blocks) => blocks.map((block) => {
        if (block.id === blockId) {
            return updater(block);
        }
        return mapNestedBlock(block, blockId, updater);
    });

    return setRegionBlocks(design, region, variant, mapTree(getRegionBlocks(design, region, variant)));
}

function mapNestedBlock(block, blockId, updater) {
    let next = block;

    if (Array.isArray(block.blocks)) {
        const blocks = block.blocks.map((child) => {
            if (child.id === blockId) {
                return updater(child);
            }
            return mapNestedBlock(child, blockId, updater);
        });
        next = { ...next, blocks };
    }

    if (block.type === 'columns' && Array.isArray(block.columns)) {
        next = {
            ...next,
            columns: block.columns.map((col) => ({
                ...col,
                blocks: (col.blocks ?? []).map((child) => {
                    if (child.id === blockId) {
                        return updater(child);
                    }
                    return mapNestedBlock(child, blockId, updater);
                }),
            })),
        };
    }

    return next;
}

export function deleteBlockFromRegion(design, region, variant, blockId) {
    return setRegionBlocks(
        design,
        region,
        variant,
        removeBlockFromTree(getRegionBlocks(design, region, variant), blockId),
    );
}

function removeBlockFromTree(blocks, blockId) {
    return blocks
        .filter((block) => block.id !== blockId)
        .map((block) => {
            let next = block;
            if (Array.isArray(block.blocks)) {
                next = { ...next, blocks: removeBlockFromTree(block.blocks, blockId) };
            }
            if (block.type === 'columns' && Array.isArray(block.columns)) {
                next = {
                    ...next,
                    columns: block.columns.map((col) => ({
                        ...col,
                        blocks: removeBlockFromTree(col.blocks ?? [], blockId),
                    })),
                };
            }
            return next;
        });
}

export function insertBlockInRegion(design, region, variant, block, index = null) {
    const blocks = [...getRegionBlocks(design, region, variant)];
    if (index === null || index >= blocks.length) {
        blocks.push(block);
    } else {
        blocks.splice(index, 0, block);
    }
    return setRegionBlocks(design, region, variant, blocks);
}

/**
 * Insere um bloco dentro de um container (box/absolute) ou coluna.
 * parentPath: { parentId, columnIndex? }
 */
export function insertBlockIntoContainer(design, parentId, block, index = null, columnIndex = null) {
    const context = findBlockContext(design, parentId);
    if (!context) {
        return design;
    }

    return updateBlockInRegion(design, context.region, context.variant, parentId, (parent) => {
        if (parent.type === 'columns' && columnIndex !== null) {
            const columns = [...(parent.columns ?? [])];
            const col = columns[columnIndex];
            if (!col) {
                return parent;
            }
            const kids = [...(col.blocks ?? [])];
            if (index === null || index >= kids.length) {
                kids.push(block);
            } else {
                kids.splice(index, 0, block);
            }
            columns[columnIndex] = { ...col, blocks: kids };
            return { ...parent, columns };
        }

        if (parent.type === 'box' || parent.type === 'absolute') {
            const kids = [...(parent.blocks ?? [])];
            if (index === null || index >= kids.length) {
                kids.push(block);
            } else {
                kids.splice(index, 0, block);
            }
            return { ...parent, blocks: kids };
        }

        return parent;
    });
}

export function findBlockContext(design, blockId) {
    if (!blockId) {
        return null;
    }

    const searchList = (blocks, region, variant, parentId = null, columnIndex = null) => {
        for (let index = 0; index < blocks.length; index += 1) {
            const block = blocks[index];
            if (block.id === blockId) {
                return {
                    block,
                    region,
                    variant,
                    index,
                    parentId,
                    columnIndex,
                    path: parentId ? 'nested' : 'root',
                };
            }

            if (Array.isArray(block.blocks)) {
                const nested = searchList(block.blocks, region, variant, block.id, null);
                if (nested) {
                    return nested;
                }
            }

            if (block.type === 'columns' && Array.isArray(block.columns)) {
                for (let ci = 0; ci < block.columns.length; ci += 1) {
                    const nested = searchList(block.columns[ci].blocks ?? [], region, variant, block.id, ci);
                    if (nested) {
                        return nested;
                    }
                }
            }
        }

        return null;
    };

    const bodyHit = searchList(design.body?.blocks ?? [], 'body', 'default');
    if (bodyHit) {
        return bodyHit;
    }

    for (const region of ['header', 'footer']) {
        for (const variant of ['default', 'first', 'odd', 'even']) {
            const hit = searchList(getRegionBlocks(design, region, variant), region, variant);
            if (hit) {
                return hit;
            }
        }
    }

    const absHit = searchList(design.absolutes ?? [], 'absolutes', 'default');
    if (absHit) {
        return absHit;
    }

    return null;
}

/**
 * Move bloco entre regiões, containers e colunas.
 * to: { region, variant, index, parentId?, columnIndex? }
 */
export function moveBlockDeep(design, blockId, to) {
    const context = findBlockContext(design, blockId);
    if (!context) {
        return design;
    }

    const moved = structuredClone(context.block);
    let next = design;

    if (context.parentId) {
        next = updateBlockInRegion(next, context.region, context.variant, context.parentId, (parent) => {
            if (parent.type === 'columns' && context.columnIndex !== null) {
                const columns = [...(parent.columns ?? [])];
                const col = columns[context.columnIndex];
                columns[context.columnIndex] = {
                    ...col,
                    blocks: (col.blocks ?? []).filter((b) => b.id !== blockId),
                };
                return { ...parent, columns };
            }
            return { ...parent, blocks: (parent.blocks ?? []).filter((b) => b.id !== blockId) };
        });
    } else if (context.region === 'absolutes') {
        next = { ...next, absolutes: (next.absolutes ?? []).filter((b) => b.id !== blockId) };
    } else {
        next = deleteBlockFromRegion(next, context.region, context.variant, blockId);
    }

    const { region, variant = 'default', index = null, parentId = null, columnIndex = null } = to;

    if (parentId) {
        return insertBlockIntoContainer(next, parentId, moved, index, columnIndex);
    }

    if (region === 'absolutes') {
        const absolutes = [...(next.absolutes ?? [])];
        if (index === null || index >= absolutes.length) {
            absolutes.push(moved);
        } else {
            absolutes.splice(index, 0, moved);
        }
        return { ...next, absolutes };
    }

    return insertBlockInRegion(next, region, variant, moved, index);
}

export function reorderBlocksInRegion(design, region, variant, fromIndex, toIndex) {
    const blocks = [...getRegionBlocks(design, region, variant)];
    if (fromIndex < 0 || fromIndex >= blocks.length || toIndex < 0 || toIndex >= blocks.length) {
        return design;
    }
    if (fromIndex === toIndex) {
        return design;
    }

    const [moved] = blocks.splice(fromIndex, 1);
    blocks.splice(toIndex, 0, moved);

    return setRegionBlocks(design, region, variant, blocks);
}

export function moveBlockToRegion(design, blockId, toRegion, toVariant, toIndex) {
    return moveBlockDeep(design, blockId, {
        region: toRegion,
        variant: toVariant,
        index: toIndex,
    });
}

export function resizeColumnsPair(block, columnIndex, deltaPct) {
    const columns = [...(block.columns ?? [])];
    if (columnIndex < 0 || columnIndex >= columns.length - 1) {
        return block;
    }

    const left = columns[columnIndex];
    const right = columns[columnIndex + 1];
    const minPct = 15;
    const maxLeft = left.widthPct + right.widthPct - minPct;
    const nextLeftPct = Math.max(minPct, Math.min(maxLeft, left.widthPct + deltaPct));
    const actualDelta = nextLeftPct - left.widthPct;

    columns[columnIndex] = { ...left, widthPct: nextLeftPct };
    columns[columnIndex + 1] = { ...right, widthPct: right.widthPct - actualDelta };

    return { ...block, columns };
}

export function moveBlockByOffset(design, blockId, offset) {
    const context = findBlockContext(design, blockId);
    if (!context) {
        return design;
    }

    if (context.parentId) {
        const parentCtx = findBlockContext(design, context.parentId);
        if (!parentCtx) {
            return design;
        }
        const parent = parentCtx.block;
        let siblings;
        if (parent.type === 'columns' && context.columnIndex !== null) {
            siblings = parent.columns?.[context.columnIndex]?.blocks ?? [];
        } else {
            siblings = parent.blocks ?? [];
        }
        const fromIndex = siblings.findIndex((b) => b.id === blockId);
        const toIndex = fromIndex + offset;
        if (fromIndex === -1 || toIndex < 0 || toIndex >= siblings.length) {
            return design;
        }
        return moveBlockDeep(design, blockId, {
            region: context.region,
            variant: context.variant,
            parentId: context.parentId,
            columnIndex: context.columnIndex,
            index: toIndex,
        });
    }

    const blocks = getRegionBlocks(design, context.region, context.variant);
    const fromIndex = blocks.findIndex((block) => block.id === blockId);
    const toIndex = fromIndex + offset;
    if (fromIndex === -1 || toIndex < 0 || toIndex >= blocks.length) {
        return design;
    }

    return reorderBlocksInRegion(design, context.region, context.variant, fromIndex, toIndex);
}

export function resizeTableColumnPair(block, columnIndex, deltaPct) {
    const columns = [...(block.columns ?? [])];
    const visibleIndices = columns
        .map((col, index) => ({ col, index }))
        .filter(({ col }) => col.visible !== false);

    if (columnIndex < 0 || columnIndex >= visibleIndices.length - 1) {
        return block;
    }

    const left = visibleIndices[columnIndex];
    const right = visibleIndices[columnIndex + 1];
    const minPct = 8;
    const maxLeft = left.col.widthPct + right.col.widthPct - minPct;
    const nextLeftPct = Math.max(minPct, Math.min(maxLeft, left.col.widthPct + deltaPct));
    const actualDelta = nextLeftPct - left.col.widthPct;

    columns[left.index] = { ...columns[left.index], widthPct: nextLeftPct };
    columns[right.index] = { ...columns[right.index], widthPct: right.col.widthPct - actualDelta };

    return { ...block, columns };
}

export function normalizeTableColumnWidths(block) {
    const columns = block.columns ?? [];
    const visible = columns.filter((col) => col.visible !== false);
    const total = visible.reduce((sum, col) => sum + Number(col.widthPct ?? 0), 0);
    if (!total) {
        return block;
    }

    const factor = 100 / total;
    return {
        ...block,
        columns: columns.map((col) => (
            col.visible === false
                ? col
                : { ...col, widthPct: Math.round(Number(col.widthPct ?? 0) * factor * 10) / 10 }
        )),
    };
}

const TABLE_MONEY_FIELDS = new Set(['valor', 'valor_unitario', 'desconto', 'total', 'saldo']);
const TABLE_QTY_FIELDS = new Set(['quantidade']);
const TABLE_DATE_FIELDS = new Set(['data', 'vencimento']);
const TABLE_RIGHT_FIELDS = new Set([...TABLE_MONEY_FIELDS, ...TABLE_QTY_FIELDS]);

export function inferTableColumnFormat(field) {
    if (TABLE_MONEY_FIELDS.has(field)) {
        return 'money';
    }
    if (TABLE_QTY_FIELDS.has(field)) {
        return 'qty';
    }
    if (TABLE_DATE_FIELDS.has(field)) {
        return 'date';
    }

    return 'text';
}

function emptyTableCell() {
    return {
        runs: [{
            text: '',
            bold: false,
            italic: false,
            underline: false,
            strike: false,
            color: '#111827',
            background: null,
            fontFamily: 'Arial',
            fontSizePt: 11,
            link: null,
        }],
    };
}

export function createTableColumn(spec = {}) {
    const field = spec.field ?? '';

    return {
        id: spec.id ?? crypto.randomUUID(),
        visible: spec.visible !== false,
        label: spec.label ?? 'Coluna',
        field,
        widthPct: Number(spec.widthPct ?? 15),
        align: spec.align ?? (TABLE_RIGHT_FIELDS.has(field) ? 'right' : 'left'),
        verticalAlign: spec.verticalAlign ?? 'top',
        format: spec.format ?? inferTableColumnFormat(field),
    };
}

/**
 * @param {object} block
 * @param {list<{key: string, label: string}>} [catalogFields]
 * @param {{key?: string, label?: string}|null} [preferred]
 */
export function addTableColumn(block, catalogFields = [], preferred = null) {
    const columns = [...(block.columns ?? [])];
    const used = new Set(columns.map((col) => col.field).filter(Boolean));
    const catalog = catalogFields ?? [];
    const preferredField = preferred?.key
        ? catalog.find((field) => field.key === preferred.key) ?? preferred
        : null;
    const unused = preferredField ?? catalog.find((field) => !used.has(field.key));
    const field = unused?.key ?? `col_${columns.length + 1}`;
    const column = createTableColumn({
        label: unused?.label ?? `Coluna ${columns.length + 1}`,
        field,
    });

    const rows = (block.rows ?? []).map((row) => {
        if (!row || typeof row !== 'object' || Array.isArray(row)) {
            return row;
        }
        if (row[field] != null) {
            return row;
        }

        return { ...row, [field]: emptyTableCell() };
    });

    return normalizeTableColumnWidths({
        ...block,
        columns: [...columns, column],
        rows,
    });
}

export function removeTableColumn(block, columnId) {
    const columns = (block.columns ?? []).filter((col) => col.id !== columnId);
    if (columns.length === 0) {
        return block;
    }

    return normalizeTableColumnWidths({ ...block, columns });
}

export function updateTableColumn(block, columnId, patch) {
    return {
        ...block,
        columns: (block.columns ?? []).map((col) => {
            if (col.id !== columnId) {
                return col;
            }

            const next = { ...col, ...patch };

            if (patch.label !== undefined) {
                const previous = col.headerRuns?.[0] && col.headerRuns[0].type !== 'placeholder'
                    ? col.headerRuns[0]
                    : {};
                next.headerRuns = [{
                    text: String(patch.label ?? ''),
                    bold: previous.bold ?? false,
                    italic: previous.italic ?? false,
                    underline: previous.underline ?? false,
                    strike: previous.strike ?? false,
                    color: previous.color ?? '#111827',
                    background: previous.background ?? null,
                    fontFamily: previous.fontFamily ?? 'Arial',
                    fontSizePt: previous.fontSizePt ?? 10,
                    link: previous.link ?? null,
                }];
            }

            if (patch.field && patch.format === undefined) {
                next.format = inferTableColumnFormat(patch.field);
            }

            if (patch.field && patch.align === undefined) {
                const previousDefault = TABLE_RIGHT_FIELDS.has(col.field) ? 'right' : 'left';
                if ((col.align ?? 'left') === previousDefault) {
                    next.align = TABLE_RIGHT_FIELDS.has(patch.field) ? 'right' : 'left';
                }
            }

            return next;
        }),
    };
}

export function moveTableColumn(block, columnId, offset) {
    const columns = [...(block.columns ?? [])];
    const from = columns.findIndex((col) => col.id === columnId);
    const to = from + offset;
    if (from < 0 || to < 0 || to >= columns.length) {
        return block;
    }

    const [moved] = columns.splice(from, 1);
    columns.splice(to, 0, moved);

    return { ...block, columns };
}

export function setTableColumnWidth(block, columnId, widthPct) {
    const columns = [...(block.columns ?? [])];
    const index = columns.findIndex((col) => col.id === columnId);
    if (index < 0 || columns[index].visible === false) {
        return block;
    }

    const minPct = 8;
    const others = columns
        .map((col, i) => ({ col, i }))
        .filter(({ col, i }) => i !== index && col.visible !== false);

    if (others.length === 0) {
        columns[index] = { ...columns[index], widthPct: 100 };
        return { ...block, columns };
    }

    const othersTotal = others.reduce((sum, entry) => sum + Number(entry.col.widthPct ?? 0), 0);
    const maxThis = 100 - (others.length * minPct);
    const nextThis = Math.max(minPct, Math.min(maxThis, Number(widthPct)));
    const remaining = 100 - nextThis;
    const factor = othersTotal > 0 ? remaining / othersTotal : 0;

    return {
        ...block,
        columns: columns.map((col, i) => {
            if (i === index) {
                return { ...col, widthPct: Math.round(nextThis * 10) / 10 };
            }
            if (col.visible === false) {
                return col;
            }

            return { ...col, widthPct: Math.round(Number(col.widthPct ?? 0) * factor * 10) / 10 };
        }),
    };
}
