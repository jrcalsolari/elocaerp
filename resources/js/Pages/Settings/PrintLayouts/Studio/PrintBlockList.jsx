import { Fragment, useCallback, useEffect, useRef, useState } from 'react';
import {
    cellPaddingCss,
    healRuns,
    mmToPx,
    normalizeSoftLineBreaks,
    normalizeTableBorder,
    patchTableBorder,
    ptToPx,
    pxToMm,
    pxToPt,
    studioSpacingStyle,
    tableCellBorderStyle,
} from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';
import { sanitizePastedHtml } from '@/Pages/Settings/PrintLayouts/paste/sanitizePastedHtml';
import { handlePasteEvent, shouldImportWordPaste } from '@/Pages/Settings/PrintLayouts/paste/wordPasteImporter';
import { parseRunsFromEditable, runsToEditableHtml, runsToPlainText } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutInlineEditor';

const DRAG_MIME = 'application/x-gestaohub-print-block';

function adjustPt(current, delta, defaultVal = 0) {
    return Math.max(0, Math.round(((current ?? defaultVal) + pxToPt(delta)) * 10) / 10);
}

function adjustMm(current, delta, min = 5, defaultVal = 40) {
    return Math.max(min, Math.round(((current ?? defaultVal) + pxToMm(delta)) * 10) / 10);
}

function SpacingHint({ selected, spaceAfterPt, defaultAfter = 8 }) {
    if (!selected) {
        return null;
    }

    const after = spaceAfterPt ?? defaultAfter;
    if (after <= 0) {
        return null;
    }

    return (
        <div
            className="pointer-events-none absolute inset-x-0 bottom-0 border-t border-dashed border-indigo-300/70 bg-indigo-50/40 dark:bg-indigo-950/20"
            style={{ height: `${ptToPx(after)}px` }}
            aria-hidden
        />
    );
}

const STUDIO_HINT_TEXTS = new Set(['Digite aqui...', 'Digite...', '{{Digite aqui...}}', '{{Digite...}}']);

function isStudioHintPlainText(text = '') {
    const normalized = text.trim();
    return !normalized || STUDIO_HINT_TEXTS.has(normalized);
}

function emptyTextRun() {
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
    };
}

function tableCellMeta(row, column, columnIndex, isHeader = false) {
    if (isHeader) {
        return {
            runs: column?.headerRuns ?? [],
            align: column?.align ?? 'left',
            verticalAlign: column?.verticalAlign ?? 'top',
            background: column?.headerBackground ?? null,
            paddingMm: column?.headerPaddingMm ?? null,
            colspan: 1,
            rowspan: 1,
        };
    }

    if (!row || typeof row !== 'object') {
        return {
            runs: [],
            align: column?.align ?? 'left',
            verticalAlign: column?.verticalAlign ?? 'top',
            background: null,
            paddingMm: null,
            colspan: 1,
            rowspan: 1,
        };
    }

    const byField = row[column?.field ?? ''];
    if (byField?.runs || byField?.align || byField?.verticalAlign || byField?.background || byField?.paddingMm) {
        return {
            runs: byField.runs ?? [],
            align: byField.align ?? column?.align ?? 'left',
            verticalAlign: byField.verticalAlign ?? column?.verticalAlign ?? 'top',
            background: byField.background ?? null,
            paddingMm: byField.paddingMm ?? null,
            colspan: byField.colspan ?? 1,
            rowspan: byField.rowspan ?? 1,
        };
    }

    const byIndex = Array.isArray(row) ? row[columnIndex] : row[String(columnIndex)];
    if (byIndex?.runs || byIndex?.align || byIndex?.verticalAlign || byIndex?.background || byIndex?.paddingMm) {
        return {
            runs: byIndex.runs ?? [],
            align: byIndex.align ?? column?.align ?? 'left',
            verticalAlign: byIndex.verticalAlign ?? column?.verticalAlign ?? 'top',
            background: byIndex.background ?? null,
            paddingMm: byIndex.paddingMm ?? null,
            colspan: byIndex.colspan ?? 1,
            rowspan: byIndex.rowspan ?? 1,
        };
    }

    return {
        runs: [],
        align: column?.align ?? 'left',
        verticalAlign: column?.verticalAlign ?? 'top',
        background: null,
        paddingMm: null,
        colspan: 1,
        rowspan: 1,
    };
}

function TableCellRuns({ runs = [] }) {
    if (!runs.length) {
        return <span className="text-gray-400">…</span>;
    }

    return runs.map((run, index) => <RunView key={`cell-run-${index}`} run={run} />);
}

function paragraphTextStyle(align) {
    return {
        textAlign: align ?? 'left',
        ...(align === 'justify' ? { textJustify: 'inter-word' } : {}),
        width: '100%',
    };
}

function RunView({ run, align = 'left' }) {
    if (run.type === 'placeholder') {
        return (
            <span className="rounded bg-indigo-100 px-1 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                {`{{${run.path}}}`}
            </span>
        );
    }

    const style = {
        fontFamily: run.fontFamily,
        fontSize: `${ptToPx(run.fontSizePt ?? 11)}px`,
        fontWeight: run.bold ? 700 : 400,
        fontStyle: run.italic ? 'italic' : 'normal',
        textDecoration: [run.underline ? 'underline' : null, run.strike ? 'line-through' : null].filter(Boolean).join(' ') || 'none',
        color: run.color ?? '#111827',
        backgroundColor: run.background ?? 'transparent',
    };

    const rawText = run.text ?? '';
    const normalized = align === 'justify' ? normalizeSoftLineBreaks(rawText) : rawText;
    const parts = normalized.split('\n');

    return (
        <span style={style}>
            {parts.map((part, index) => (
                <Fragment key={index}>
                    {index > 0 && <br />}
                    {part}
                </Fragment>
            ))}
        </span>
    );
}

function EditableRuns({ runs, selected, onLiveChange, onCommit, onPasteBlocks, align = 'left' }) {
    const ref = useRef(null);
    const focusedRef = useRef(false);
    const wasSelectedRef = useRef(false);
    const draftRunsRef = useRef(runs);
    const onCommitRef = useRef(onCommit);
    onCommitRef.current = onCommit;

    useEffect(() => {
        if (!focusedRef.current) {
            draftRunsRef.current = runs;
        }
    }, [runs]);

    useEffect(() => {
        if (!focusedRef.current && ref.current) {
            ref.current.innerHTML = runsToEditableHtml(healRuns(runs));
        }
    }, [runs, selected]);

    useEffect(() => {
        const wasSelected = wasSelectedRef.current;

        if (wasSelected && !selected) {
            onCommitRef.current?.(draftRunsRef.current);
        } else if (!wasSelected && selected && ref.current) {
            const healed = healRuns(runs);
            const plain = runsToPlainText(healed).trim();

            if (isStudioHintPlainText(plain)) {
                ref.current.innerHTML = '';
                draftRunsRef.current = [emptyTextRun()];
            } else {
                ref.current.innerHTML = runsToEditableHtml(healed);
                draftRunsRef.current = healed;
            }

            ref.current.focus();
            const range = document.createRange();
            range.selectNodeContents(ref.current);
            range.collapse(false);
            const sel = window.getSelection();
            sel?.removeAllRanges();
            sel?.addRange(range);
        }

        wasSelectedRef.current = selected;
    }, [selected, runs]);

    const syncFromEditable = (element) => {
        const parsed = parseRunsFromEditable(element, draftRunsRef.current);
        draftRunsRef.current = parsed;
        return parsed;
    };

    if (!selected) {
        const healed = healRuns(runs);
        const visibleRuns = runsToPlainText(healed).trim().length ? healed : healRuns(draftRunsRef.current);
        const plain = runsToPlainText(visibleRuns).trim();

        if (isStudioHintPlainText(plain)) {
            return <span className="text-gray-400 italic">Digite aqui...</span>;
        }

        return (
            <span className="block w-full" style={paragraphTextStyle(align)}>
                {(visibleRuns ?? []).map((run, index) => <RunView key={`run-${index}`} run={run} align={align} />)}
            </span>
        );
    }

    return (
        <div
            ref={ref}
            contentEditable
            suppressContentEditableWarning
            role="textbox"
            aria-multiline="true"
            data-editable-text=""
            style={paragraphTextStyle(align)}
            className="block w-full min-h-[1.2em] cursor-text outline-none empty:before:text-gray-400 empty:before:italic empty:before:content-[attr(data-empty-hint)]"
            data-empty-hint="Digite aqui..."
            onFocus={() => { focusedRef.current = true; }}
            onInput={(event) => onLiveChange?.(syncFromEditable(event.currentTarget))}
            onBlur={(event) => {
                focusedRef.current = false;
                onCommitRef.current?.(syncFromEditable(event.currentTarget));
            }}
            onMouseDown={(event) => event.stopPropagation()}
            onClick={(event) => event.stopPropagation()}
            onDoubleClick={(event) => event.stopPropagation()}
            onKeyDown={(event) => event.stopPropagation()}
            onPaste={(event) => {
                const html = event.clipboardData?.getData('text/html') ?? '';
                const plain = event.clipboardData?.getData('text/plain') ?? '';
                if (!shouldImportWordPaste(html, plain)) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                handlePasteEvent(event, onPasteBlocks);
            }}
        />
    );
}

function InlineText({ value, selected, className = '', onLiveChange, onCommit, placeholder = 'Digite...' }) {
    const ref = useRef(null);
    const focusedRef = useRef(false);

    useEffect(() => {
        if (!focusedRef.current && ref.current && ref.current.textContent !== (value ?? '')) {
            ref.current.textContent = value ?? '';
        }
    }, [value, selected]);

    if (!selected) {
        return <span className={className}>{value}</span>;
    }

    return (
        <span
            ref={ref}
            contentEditable
            suppressContentEditableWarning
            role="textbox"
            className={`cursor-text outline-none ring-1 ring-indigo-300/50 ring-offset-1 empty:before:text-gray-400 empty:before:content-[attr(data-placeholder)] ${className}`}
            data-placeholder={placeholder}
            onFocus={() => { focusedRef.current = true; }}
            onInput={(event) => onLiveChange?.(event.currentTarget.textContent ?? '')}
            onBlur={(event) => {
                focusedRef.current = false;
                onCommit?.(event.currentTarget.textContent ?? '');
            }}
            onMouseDown={(event) => event.stopPropagation()}
            onClick={(event) => event.stopPropagation()}
            onKeyDown={(event) => event.stopPropagation()}
        />
    );
}

function TableColumnResizers({ block, selected, onResizeColumn, onResizeColumnEnd }) {
    const visibleColumns = (block.columns ?? []).filter((col) => col.visible !== false);
    if (!selected || visibleColumns.length < 2) {
        return null;
    }

    let cumulative = 0;

    return (
        <>
            {visibleColumns.slice(0, -1).map((col, index) => {
                cumulative += col.widthPct ?? 0;
                return (
                    <div
                        key={`resize-${col.id}`}
                        role="separator"
                        aria-orientation="vertical"
                        aria-label="Redimensionar coluna"
                        className="absolute top-0 z-20 h-full w-2 -translate-x-1/2 cursor-col-resize bg-indigo-500/0 hover:bg-indigo-500/50"
                        style={{ left: `${cumulative}%` }}
                        onMouseDown={(event) => {
                            event.preventDefault();
                            event.stopPropagation();
                            let lastX = event.clientX;
                            const tableEl = event.currentTarget.closest('[data-table-width-host]');
                            const tableWidth = tableEl?.getBoundingClientRect().width ?? 1;

                            const onMove = (moveEvent) => {
                                const deltaPx = moveEvent.clientX - lastX;
                                lastX = moveEvent.clientX;
                                const deltaPct = (deltaPx / tableWidth) * 100;
                                if (Math.abs(deltaPct) >= 0.05) {
                                    onResizeColumn?.(block.id, index, deltaPct);
                                }
                            };

                            const onUp = () => {
                                window.removeEventListener('mousemove', onMove);
                                window.removeEventListener('mouseup', onUp);
                                onResizeColumnEnd?.(block.id);
                            };

                            window.addEventListener('mousemove', onMove);
                            window.addEventListener('mouseup', onUp);
                        }}
                    />
                );
            })}
        </>
    );
}

function BlockResizeHandle({ onResize, onResizeEnd, axis = 'y' }) {
    const cursor = axis === 'y' ? 'cursor-ns-resize' : 'cursor-ew-resize';
    const position = axis === 'y'
        ? 'bottom-0 left-0 right-0 h-2'
        : 'right-0 top-0 bottom-0 w-2';

    return (
        <div
            role="separator"
            aria-orientation={axis === 'y' ? 'horizontal' : 'vertical'}
            aria-label="Redimensionar bloco"
            className={`absolute z-20 bg-indigo-500/30 hover:bg-indigo-500/60 ${cursor} ${position}`}
            onMouseDown={(event) => {
                event.preventDefault();
                event.stopPropagation();
                let last = axis === 'y' ? event.clientY : event.clientX;

                const onMove = (moveEvent) => {
                    const current = axis === 'y' ? moveEvent.clientY : moveEvent.clientX;
                    const delta = current - last;
                    last = current;
                    if (delta !== 0) {
                        onResize?.(delta);
                    }
                };

                const onUp = () => {
                    window.removeEventListener('mousemove', onMove);
                    window.removeEventListener('mouseup', onUp);
                    onResizeEnd?.();
                };

                window.addEventListener('mousemove', onMove);
                window.addEventListener('mouseup', onUp);
            }}
        />
    );
}

function BlockContent({
    block,
    selected,
    activeTableCell,
    onActiveTableCellChange,
    onResizeColumn,
    onResizeColumnEnd,
    onBlockResize,
    onBlockResizeEnd,
    onBlockContentChange,
    onPasteBlocks,
    onRequestSelect,
    listRegion,
    listVariant,
    selectedBlockId,
    onSelectBlock,
    onActivate,
    onReorderBlock,
    onBlockContextMenu,
}) {
    const isTableCellActive = (target) => (
        selected
        && activeTableCell?.type === target.type
        && activeTableCell?.rowIndex === target.rowIndex
        && activeTableCell?.colIndex === target.colIndex
    );

    const activateTableCell = (target, event) => {
        event?.stopPropagation();
        onRequestSelect?.();
        onActiveTableCellChange?.({
            type: target.type,
            rowIndex: target.rowIndex,
            colIndex: target.colIndex,
        });
    };
    const patchRuns = (runs, mode) => {
        if (block.type === 'paragraph') {
            onBlockContentChange?.(block.id, { runs }, mode);
        } else if (block.type === 'list') {
            onBlockContentChange?.(block.id, { items: block.items }, mode);
        }
    };

    const updateListItemRuns = (itemIndex, runs, mode) => {
        const items = (block.items ?? []).map((item, idx) => (
            idx === itemIndex ? { ...item, runs } : item
        ));
        onBlockContentChange?.(block.id, { items }, mode);
    };

    const patchField = (field, value, mode) => {
        onBlockContentChange?.(block.id, { [field]: value }, mode);
    };

    const updateTableCellRuns = (rowIndex, field, runs, mode) => {
        const rows = (block.rows ?? []).map((row, index) => {
            if (index !== rowIndex) {
                return row;
            }

            const nextRow = { ...row };
            const existing = nextRow[field] ?? {};
            nextRow[field] = { ...existing, runs };
            return nextRow;
        });
        onBlockContentChange?.(block.id, { rows }, mode);
    };

    const updateTableHeaderRuns = (colIndex, runs, mode) => {
        const columns = (block.columns ?? []).map((column, index) => {
            if (index !== colIndex) {
                return column;
            }

            return {
                ...column,
                headerRuns: runs,
                label: runsToPlainText(runs) || column.label,
            };
        });
        onBlockContentChange?.(block.id, { columns }, mode);
    };

    const headerRunsForColumn = (column) => (
        column.headerRuns?.length
            ? column.headerRuns
            : [{ ...emptyTextRun(), text: column.label ?? '', fontSizePt: 10 }]
    );

    const commonClass = `rounded px-2 py-1 ${
        selected
            ? 'ring-2 ring-indigo-400/90 ring-offset-1'
            : 'ring-1 ring-transparent hover:ring-gray-200 dark:hover:ring-gray-700'
    }`;

    if (block.type === 'paragraph') {
        return (
            <div
                className={`relative w-full ${commonClass}`}
                style={{
                    ...paragraphTextStyle(block.align ?? 'left'),
                    lineHeight: block.lineHeight ?? 1.15,
                    textIndent: `${block.indentFirstMm ?? 0}mm`,
                    ...studioSpacingStyle(block),
                }}
            >
                {(block.runs ?? []).length === 0 && !selected ? (
                    <span className="text-gray-400">Parágrafo vazio</span>
                ) : (
                    <EditableRuns
                        runs={block.runs}
                        selected={selected}
                        align={block.align ?? 'left'}
                        onLiveChange={(runs) => patchRuns(runs, 'live')}
                        onCommit={(runs) => patchRuns(runs, 'commit')}
                        onPasteBlocks={onPasteBlocks}
                    />
                )}
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 8),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'list') {
        const Tag = block.listKind === 'ol' ? 'ol' : 'ul';
        return (
            <div
                className={`relative ${commonClass}`}
                style={{ textAlign: block.align ?? 'left', ...studioSpacingStyle(block) }}
            >
                <Tag className={`ml-4 ${block.listKind === 'ol' ? 'list-decimal' : 'list-disc'}`} style={{ margin: 0 }}>
                    {(block.items ?? []).map((item, index) => (
                        <li key={`${block.id}-item-${index}`} style={{ marginLeft: `${(item.level ?? 0) * 8}mm` }}>
                            <EditableRuns
                                runs={item.runs}
                                selected={selected}
                                onLiveChange={(runs) => updateListItemRuns(index, runs, 'live')}
                                onCommit={(runs) => updateListItemRuns(index, runs, 'commit')}
                                onPasteBlocks={onPasteBlocks}
                            />
                        </li>
                    ))}
                </Tag>
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 8),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'table') {
        const visibleColumns = (block.columns ?? []).filter((col) => col.visible !== false);
        const isStaticTable = !block.dataSource;
        const previewRows = block.rows?.length ? block.rows : [[]];
        const tableAlign = block.align ?? 'left';
        const tableWidthPct = block.widthPct ?? 100;
        const colCount = visibleColumns.length;
        const hasHeader = block.showHeader !== false;
        const rowCount = (hasHeader ? 1 : 0) + previewRows.length;
        const widthSum = visibleColumns.reduce((sum, col) => sum + Number(col.widthPct ?? 0), 0);
        const colWidthsPct = visibleColumns.map((col) => {
            if (widthSum <= 0) {
                return Math.round((100 / Math.max(colCount, 1)) * 10) / 10;
            }

            return Math.round((Number(col.widthPct ?? 0) / widthSum) * 1000) / 10;
        });

        return (
            <div
                className={`relative ${commonClass}`}
                data-table-block
                style={studioSpacingStyle(block, { before: 0, after: 8 })}
            >
                {selected && (
                    <p className="mb-1 text-[10px] text-indigo-600 dark:text-indigo-400">
                        {isStaticTable
                            ? 'Clique em uma célula para editar o texto e usar a barra de formatação'
                            : 'Clique no título da coluna para formatar com a barra superior'}
                    </p>
                )}
                <div style={{ textAlign: tableAlign }}>
                    <div
                        data-table-width-host
                        className="relative"
                        style={{
                            width: `${tableWidthPct}%`,
                            margin: tableAlign === 'center' ? '0 auto' : tableAlign === 'right' ? '0 0 0 auto' : undefined,
                        }}
                    >
                    <table
                        className="w-full border-collapse text-sm"
                        style={{ tableLayout: 'fixed' }}
                    >
                    <colgroup>
                        {visibleColumns.map((col, colIndex) => (
                            <col key={`col-${col.id}`} style={{ width: `${colWidthsPct[colIndex]}%` }} />
                        ))}
                    </colgroup>
                    {hasHeader && (
                        <thead>
                            <tr>
                                {visibleColumns.map((col, colIndex) => {
                                    const headerCell = tableCellMeta(null, col, colIndex, true);

                                    return (
                                    <th
                                        key={col.id}
                                        className={`text-left ${selected ? 'cursor-text' : ''} ${isStaticTable ? '' : 'bg-gray-50 text-xs uppercase dark:bg-gray-800'} ${isTableCellActive({ type: 'header', rowIndex: -1, colIndex }) ? 'ring-2 ring-inset ring-indigo-400/80' : ''}`}
                                        style={{
                                            width: `${colWidthsPct[colIndex]}%`,
                                            textAlign: headerCell.align ?? col.align ?? 'left',
                                            verticalAlign: headerCell.verticalAlign ?? col.verticalAlign ?? 'top',
                                            backgroundColor: headerCell.background ?? undefined,
                                            padding: cellPaddingCss(headerCell.paddingMm),
                                            ...tableCellBorderStyle(block, { rowIndex: 0, colIndex, rowCount, colCount }),
                                        }}
                                        onMouseDown={(event) => {
                                            activateTableCell({ type: 'header', rowIndex: -1, colIndex }, event);
                                        }}
                                        onClick={(event) => {
                                            if (selected) {
                                                event.stopPropagation();
                                            }
                                        }}
                                    >
                                        <EditableRuns
                                            runs={headerRunsForColumn(col)}
                                            selected={isTableCellActive({ type: 'header', rowIndex: -1, colIndex })}
                                            align={col.align ?? 'left'}
                                            onLiveChange={(runs) => updateTableHeaderRuns(colIndex, runs, 'live')}
                                            onCommit={(runs) => updateTableHeaderRuns(colIndex, runs, 'commit')}
                                            onPasteBlocks={onPasteBlocks}
                                        />
                                    </th>
                                    );
                                })}
                            </tr>
                        </thead>
                    )}
                    <tbody>
                        {previewRows.map((row, rowIndex) => (
                            <tr key={`${block.id}-row-${rowIndex}`}>
                                {visibleColumns.map((col, colIndex) => {
                                    const cell = tableCellMeta(row, col, colIndex);
                                    if (cell.colspan === 0 || cell.rowspan === 0) {
                                        return null;
                                    }

                                    return (
                                        <td
                                            key={`${block.id}-cell-${rowIndex}-${colIndex}`}
                                            className={`${isStaticTable ? 'cursor-text' : 'px-2 py-1'} ${isTableCellActive({ type: 'body', rowIndex, colIndex }) ? 'ring-2 ring-inset ring-indigo-400/80' : ''}`}
                                            colSpan={cell.colspan > 1 ? cell.colspan : undefined}
                                            rowSpan={cell.rowspan > 1 ? cell.rowspan : undefined}
                                            style={{
                                                width: `${colWidthsPct[colIndex]}%`,
                                                textAlign: cell.align ?? col.align ?? 'left',
                                                verticalAlign: cell.verticalAlign ?? col.verticalAlign ?? 'top',
                                                backgroundColor: cell.background ?? undefined,
                                                padding: isStaticTable ? cellPaddingCss(cell.paddingMm) : undefined,
                                                ...tableCellBorderStyle(block, {
                                                    rowIndex: hasHeader ? rowIndex + 1 : rowIndex,
                                                    colIndex,
                                                    rowCount,
                                                    colCount,
                                                }),
                                            }}
                                            onMouseDown={(event) => {
                                                if (isStaticTable) {
                                                    activateTableCell({ type: 'body', rowIndex, colIndex }, event);
                                                }
                                            }}
                                            onClick={(event) => isStaticTable && event.stopPropagation()}
                                        >
                                            {isStaticTable ? (
                                                <EditableRuns
                                                    runs={cell.runs?.length ? cell.runs : [emptyTextRun()]}
                                                    selected={isTableCellActive({ type: 'body', rowIndex, colIndex })}
                                                    align={cell.align ?? col.align ?? 'left'}
                                                    onLiveChange={(runs) => updateTableCellRuns(rowIndex, col.field, runs, 'live')}
                                                    onCommit={(runs) => updateTableCellRuns(rowIndex, col.field, runs, 'commit')}
                                                    onPasteBlocks={onPasteBlocks}
                                                />
                                            ) : (
                                                <TableCellRuns runs={cell.runs} />
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                    </table>
                    <TableColumnResizers
                        block={block}
                        selected={selected}
                        onResizeColumn={onResizeColumn}
                        onResizeColumnEnd={onResizeColumnEnd}
                    />
                    </div>
                </div>
                {block.dataSource && (
                    <p className="mt-1 text-xs text-indigo-600 dark:text-indigo-400">
                        Ligada a: {block.dataSource}
                        {selected ? ' · Arraste as divisórias para largura · Clique no título para renomear' : ''}
                    </p>
                )}
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 8),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'image') {
        const widthPx = mmToPx(block.widthMm ?? 40);
        const heightPx = mmToPx(block.heightMm ?? 20);

        return (
            <div
                className={`relative ${commonClass}`}
                style={{ textAlign: block.align ?? 'left', ...studioSpacingStyle(block) }}
            >
                <div
                    className="relative flex items-center justify-center overflow-hidden rounded border border-dashed border-gray-300 bg-gray-50 dark:border-gray-600 dark:bg-gray-900"
                    style={{ width: widthPx, height: heightPx, minWidth: mmToPx(10), minHeight: mmToPx(5) }}
                >
                    {block.src && !String(block.src).startsWith('{{') ? (
                        <img src={block.src} alt="" className="max-h-full max-w-full object-contain" />
                    ) : (
                        <InlineText
                            value={block.src || '{{empresa.logo}}'}
                            selected={selected}
                            className="px-2 text-xs text-gray-400"
                            onLiveChange={(v) => patchField('src', v, 'live')}
                            onCommit={(v) => patchField('src', v, 'commit')}
                        />
                    )}
                    {selected && (
                        <>
                            <BlockResizeHandle
                                axis="x"
                                onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                                    widthMm: adjustMm(current.widthMm, delta, 10, 40),
                                }))}
                                onResizeEnd={onBlockResizeEnd}
                            />
                            <BlockResizeHandle
                                axis="y"
                                onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                                    heightMm: adjustMm(current.heightMm, delta, 5, 20),
                                }))}
                                onResizeEnd={onBlockResizeEnd}
                            />
                        </>
                    )}
                </div>
            </div>
        );
    }

    if (block.type === 'pagenum') {
        return (
            <div
                className={`relative ${commonClass} text-xs text-gray-500`}
                style={{ textAlign: block.align ?? 'right', ...studioSpacingStyle(block) }}
            >
                <InlineText
                    value={block.format ?? '{pagina} / {paginas}'}
                    selected={selected}
                    onLiveChange={(v) => patchField('format', v, 'live')}
                    onCommit={(v) => patchField('format', v, 'commit')}
                />
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 8),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'page_break') {
        return <div className={`${commonClass} border-t border-dashed border-gray-400 py-2 text-center text-xs text-gray-400`}>— quebra de página —</div>;
    }

    if (block.type === 'divider') {
        return (
            <div
                className={`relative ${commonClass}`}
                style={studioSpacingStyle(block, { before: 4, after: 4 })}
            >
                <hr
                    style={{
                        border: 'none',
                        borderTop: `${block.thicknessPt ?? 1}px solid ${block.color ?? '#d1d5db'}`,
                        width: `${block.widthPct ?? 100}%`,
                        margin: '0 auto',
                    }}
                />
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} defaultAfter={4} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 4),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'kv') {
        return (
            <div
                className={`relative ${commonClass} flex justify-between gap-3 text-sm`}
                style={studioSpacingStyle(block, { before: 0, after: 4 })}
            >
                <span className="text-gray-500">
                    <InlineText
                        value={block.label ?? ''}
                        selected={selected}
                        onLiveChange={(v) => patchField('label', v, 'live')}
                        onCommit={(v) => patchField('label', v, 'commit')}
                        placeholder="Rótulo"
                    />
                </span>
                <span className="font-semibold">
                    <InlineText
                        value={block.value ?? ''}
                        selected={selected}
                        onLiveChange={(v) => patchField('value', v, 'live')}
                        onCommit={(v) => patchField('value', v, 'commit')}
                        placeholder="Valor"
                    />
                </span>
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} defaultAfter={4} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 4),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'signature') {
        return (
            <div
                className={`relative ${commonClass} text-center`}
                style={studioSpacingStyle(block, { before: 32, after: 8 })}
            >
                <div className="mx-auto border-t border-gray-800 pt-1 dark:border-gray-200" style={{ width: `${block.lineWidthPct ?? 66}%` }}>
                    <InlineText
                        value={block.namePlaceholder ?? '{{parceiro.nome}}'}
                        selected={selected}
                        className="text-sm"
                        onLiveChange={(v) => patchField('namePlaceholder', v, 'live')}
                        onCommit={(v) => patchField('namePlaceholder', v, 'commit')}
                    />
                </div>
                <div className="text-xs text-gray-500">
                    <InlineText
                        value={block.label ?? 'Assinatura'}
                        selected={selected}
                        onLiveChange={(v) => patchField('label', v, 'live')}
                        onCommit={(v) => patchField('label', v, 'commit')}
                    />
                </div>
                {selected && (
                    <>
                        <BlockResizeHandle
                            axis="y"
                            onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                                spaceBeforePt: Math.max(8, adjustPt(current.spaceBeforePt, delta, 32)),
                            }))}
                            onResizeEnd={onBlockResizeEnd}
                        />
                        <BlockResizeHandle
                            axis="x"
                            onResize={(delta) => onBlockResize?.(block.id, (current) => {
                                const container = mmToPx(170);
                                const deltaPct = (delta / container) * 100;
                                return {
                                    lineWidthPct: Math.max(20, Math.min(100, Math.round(((current.lineWidthPct ?? 66) + deltaPct) * 10) / 10)),
                                };
                            })}
                            onResizeEnd={onBlockResizeEnd}
                        />
                    </>
                )}
            </div>
        );
    }

    if (block.type === 'qr' || block.type === 'barcode') {
        return (
            <div
                className={`relative ${commonClass} text-xs`}
                style={{ textAlign: block.align ?? 'left', ...studioSpacingStyle(block, { before: 0, after: 8 }) }}
            >
                <div className="inline-block rounded border border-dashed border-gray-300 px-3 py-2 font-mono text-[10px] dark:border-gray-600">
                    <i className={`fa-solid fa-${block.type === 'qr' ? 'qrcode' : 'barcode'} mr-1 text-gray-400`} aria-hidden />
                    <InlineText
                        value={block.content || '{{documento.numero}}'}
                        selected={selected}
                        onLiveChange={(v) => patchField('content', v, 'live')}
                        onCommit={(v) => patchField('content', v, 'commit')}
                    />
                </div>
                <SpacingHint selected={selected} spaceAfterPt={block.spaceAfterPt} />
                {selected && (
                    <BlockResizeHandle
                        axis="y"
                        onResize={(delta) => onBlockResize?.(block.id, (current) => ({
                            spaceAfterPt: adjustPt(current.spaceAfterPt, delta, 8),
                        }))}
                        onResizeEnd={onBlockResizeEnd}
                    />
                )}
            </div>
        );
    }

    if (block.type === 'box') {
        const pad = block.paddingMm ?? { topMm: 4, rightMm: 4, bottomMm: 4, leftMm: 4 };
        const shadow = block.shadow?.enabled
            ? `${block.shadow.offsetXMm ?? 0.3}mm ${block.shadow.offsetYMm ?? 0.6}mm ${block.shadow.blurMm ?? 1.5}mm ${block.shadow.color ?? 'rgba(15,23,42,0.12)'}`
            : undefined;
        const bg = block.fillGradient
            ? `linear-gradient(${block.fillGradient.angle ?? 135}deg, ${block.fillGradient.from}, ${block.fillGradient.to})`
            : (block.fill ?? '#f8fafc');

        return (
            <div
                className={`relative ${commonClass}`}
                style={{
                    ...studioSpacingStyle(block, { before: 0, after: 8 }),
                    background: bg,
                    borderRadius: `${block.radiusMm ?? 2}mm`,
                    boxShadow: shadow,
                    border: block.border?.enabled ? `${block.border.widthPt ?? 0.75}pt solid ${block.border.color ?? '#e2e8f0'}` : '1px dashed #cbd5e1',
                    padding: `${pad.topMm}mm ${pad.rightMm}mm ${pad.bottomMm}mm ${pad.leftMm}mm`,
                    borderLeft: block.accentBar ? `${block.accentBar.widthMm ?? 1.5}mm solid ${block.accentBar.color}` : undefined,
                }}
                onClick={(e) => {
                    e.stopPropagation();
                    onRequestSelect?.();
                }}
            >
                <div className="mb-1 text-[9px] font-semibold uppercase tracking-wide text-slate-400">Box</div>
                <NestedBlockList
                    blocks={block.blocks ?? []}
                    region={listRegion}
                    variant={listVariant}
                    parentId={block.id}
                    columnIndex={null}
                    selectedBlockId={selectedBlockId}
                    activeTableCell={activeTableCell}
                    onActiveTableCellChange={onActiveTableCellChange}
                    onSelectBlock={onSelectBlock}
                    onActivate={onActivate}
                    onPasteBlocks={onPasteBlocks}
                    onReorderBlock={onReorderBlock}
                    onResizeTableColumn={onResizeColumn}
                    onResizeTableColumnEnd={onResizeColumnEnd}
                    onBlockResize={onBlockResize}
                    onBlockResizeEnd={onBlockResizeEnd}
                    onBlockContentChange={onBlockContentChange}
                    onBlockContextMenu={onBlockContextMenu}
                />
            </div>
        );
    }

    if (block.type === 'columns') {
        const cols = block.columns ?? [];
        const gapMm = Number(block.gapMm ?? 4);
        const totalGapMm = gapMm * Math.max(0, cols.length - 1);
        const sumPct = cols.reduce((sum, col) => sum + Math.max(1, Number(col.widthPct ?? (100 / Math.max(1, cols.length)))), 0) || 100;

        return (
            <div
                className={`relative ${commonClass}`}
                style={{ ...studioSpacingStyle(block, { before: 0, after: 8 }) }}
                onClick={(e) => {
                    e.stopPropagation();
                    onRequestSelect?.();
                }}
            >
                <div className="mb-1 text-[9px] font-semibold uppercase tracking-wide text-slate-400">Colunas</div>
                <div
                    className="flex w-full"
                    data-columns-width-host
                    style={{ gap: `${gapMm}mm` }}
                >
                    {cols.map((col, colIndex) => {
                        const fraction = Math.max(1, Number(col.widthPct ?? (100 / Math.max(1, cols.length)))) / sumPct;
                        const basis = `calc((100% - ${totalGapMm}mm) * ${fraction})`;

                        return (
                            <div
                                key={`col-${block.id}-${colIndex}`}
                                className="relative min-w-0 rounded border border-dashed border-indigo-200/80 bg-white/60 p-1 dark:border-indigo-900 dark:bg-gray-900/40"
                                style={{ flex: `0 0 ${basis}`, maxWidth: basis }}
                            >
                                {colIndex > 0 && (
                                    <ColumnResizeHandle
                                        onResize={(deltaPx, hostWidthPx) => {
                                            const width = hostWidthPx > 0 ? hostWidthPx : 1;
                                            const deltaPct = (deltaPx / width) * 100;
                                            if (Math.abs(deltaPct) < 0.05) {
                                                return;
                                            }
                                            onBlockResize?.(block.id, (current) => (
                                                resizeColumnsPairLocal(current, colIndex - 1, deltaPct)
                                            ));
                                        }}
                                        onResizeEnd={() => onBlockResizeEnd?.()}
                                    />
                                )}
                                <div className="mb-0.5 text-[8px] text-indigo-400">{Math.round(col.widthPct ?? 50)}%</div>
                                <NestedBlockList
                                    blocks={col.blocks ?? []}
                                    region={listRegion}
                                    variant={listVariant}
                                    parentId={block.id}
                                    columnIndex={colIndex}
                                    selectedBlockId={selectedBlockId}
                                    activeTableCell={activeTableCell}
                                    onActiveTableCellChange={onActiveTableCellChange}
                                    onSelectBlock={onSelectBlock}
                                    onActivate={onActivate}
                                    onPasteBlocks={onPasteBlocks}
                                    onReorderBlock={onReorderBlock}
                                    onResizeTableColumn={onResizeColumn}
                                    onResizeTableColumnEnd={onResizeColumnEnd}
                                    onBlockResize={onBlockResize}
                                    onBlockResizeEnd={onBlockResizeEnd}
                                    onBlockContentChange={onBlockContentChange}
                                    onBlockContextMenu={onBlockContextMenu}
                                />
                            </div>
                        );
                    })}
                </div>
            </div>
        );
    }

    if (block.type === 'banner') {
        const pad = block.paddingMm ?? { topMm: 4, rightMm: 5, bottomMm: 4, leftMm: 5 };
        const bg = block.fillGradient
            ? `linear-gradient(${block.fillGradient.angle ?? 135}deg, ${block.fillGradient.from}, ${block.fillGradient.to})`
            : (block.fill ?? '#1e3a5f');
        return (
            <div
                className={`relative ${commonClass}`}
                style={{
                    ...studioSpacingStyle(block, { before: 0, after: 8 }),
                    background: bg,
                    borderRadius: `${block.radiusMm ?? 1}mm`,
                    padding: `${pad.topMm}mm ${pad.rightMm}mm ${pad.bottomMm}mm ${pad.leftMm}mm`,
                    color: '#fff',
                    fontWeight: 700,
                    fontSize: '12pt',
                }}
            >
                {runsToPlainText(block.runs) || 'Banner'}
            </div>
        );
    }

    if (block.type === 'spacer') {
        return (
            <div
                className={`relative ${commonClass} flex items-center justify-center border border-dashed border-gray-300 text-[10px] text-gray-400 dark:border-gray-600`}
                style={{ height: `${block.heightMm ?? 6}mm` }}
            >
                Espaço {block.heightMm ?? 6}mm
            </div>
        );
    }

    if (block.type === 'absolute') {
        return (
            <div
                className={`relative ${commonClass} border border-dashed border-amber-400 bg-amber-50/50 dark:bg-amber-950/20`}
                style={{ ...studioSpacingStyle(block, { before: 0, after: 8 }) }}
                onClick={(e) => {
                    e.stopPropagation();
                    onRequestSelect?.();
                }}
            >
                <div className="mb-1 text-[9px] font-semibold uppercase tracking-wide text-amber-600">
                    Absoluto · x={block.xMm ?? 0} y={block.yMm ?? 0}mm
                </div>
                <NestedBlockList
                    blocks={block.blocks ?? []}
                    region={listRegion}
                    variant={listVariant}
                    parentId={block.id}
                    columnIndex={null}
                    selectedBlockId={selectedBlockId}
                    activeTableCell={activeTableCell}
                    onActiveTableCellChange={onActiveTableCellChange}
                    onSelectBlock={onSelectBlock}
                    onActivate={onActivate}
                    onPasteBlocks={onPasteBlocks}
                    onReorderBlock={onReorderBlock}
                    onResizeTableColumn={onResizeColumn}
                    onResizeTableColumnEnd={onResizeColumnEnd}
                    onBlockResize={onBlockResize}
                    onBlockResizeEnd={onBlockResizeEnd}
                    onBlockContentChange={onBlockContentChange}
                    onBlockContextMenu={onBlockContextMenu}
                />
            </div>
        );
    }

    if (block.type === 'customHtml') {
        return (
            <div
                className={`relative ${commonClass} border border-dashed border-violet-300 bg-violet-50/40 p-2 dark:border-violet-900 dark:bg-violet-950/20`}
                style={studioSpacingStyle(block, { before: 0, after: 8 })}
            >
                <div className="mb-1 text-[9px] font-semibold uppercase tracking-wide text-violet-500">HTML</div>
                <div
                    className="prose prose-sm max-w-none dark:prose-invert"
                    dangerouslySetInnerHTML={{ __html: sanitizePastedHtml(block.html || '<em>HTML vazio</em>') }}
                />
            </div>
        );
    }

    return <div className={`${commonClass} text-sm text-gray-500`}>[{block.type}]</div>;
}

function resizeColumnsPairLocal(block, columnIndex, deltaPct) {
    const columns = [...(block.columns ?? [])];
    if (columnIndex < 0 || columnIndex >= columns.length - 1) {
        return block;
    }
    const left = columns[columnIndex];
    const right = columns[columnIndex + 1];
    const minPct = 15;
    const maxLeft = left.widthPct + right.widthPct - minPct;
    const nextLeftPct = Math.round(Math.max(minPct, Math.min(maxLeft, left.widthPct + deltaPct)) * 10) / 10;
    const actualDelta = nextLeftPct - left.widthPct;
    columns[columnIndex] = { ...left, widthPct: nextLeftPct };
    columns[columnIndex + 1] = { ...right, widthPct: Math.round((right.widthPct - actualDelta) * 10) / 10 };
    return { ...block, columns };
}

function ColumnResizeHandle({ onResize, onResizeEnd }) {
    const startDrag = (event) => {
        if (event.button !== 0) return;
        event.preventDefault();
        event.stopPropagation();
        let last = event.clientX;
        const host = event.currentTarget.closest('[data-columns-width-host]');
        const hostWidth = host?.getBoundingClientRect().width ?? 1;
        const previousUserSelect = document.body.style.userSelect;
        const previousCursor = document.body.style.cursor;
        document.body.style.userSelect = 'none';
        document.body.style.cursor = 'col-resize';

        const onMove = (moveEvent) => {
            const delta = moveEvent.clientX - last;
            last = moveEvent.clientX;
            if (delta !== 0) onResize?.(delta, hostWidth);
        };
        const onUp = () => {
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mouseup', onUp);
            document.body.style.userSelect = previousUserSelect;
            document.body.style.cursor = previousCursor;
            onResizeEnd?.();
        };
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
    };

    return (
        <div
            role="separator"
            aria-orientation="vertical"
            title="Redimensionar colunas"
            className="absolute inset-y-0 -left-1 z-10 w-2 -translate-x-1/2 cursor-ew-resize rounded bg-indigo-300/50 hover:bg-indigo-500"
            onMouseDown={startDrag}
        />
    );
}

/** Lista aninhada dentro de box/columns — reutiliza PrintBlockList com parentId. */
function NestedBlockList(props) {
    return <PrintBlockList {...props} nested />;
}

function DropIndicator({ active, onDrop, onDragEnter }) {
    return (
        <div
            className={`relative transition-all ${active ? 'my-1 h-2' : 'h-1'}`}
            onDragOver={(event) => {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                onDragEnter?.();
            }}
            onDrop={onDrop}
        >
            <div className={`absolute inset-x-2 top-1/2 h-0.5 -translate-y-1/2 rounded ${active ? 'bg-indigo-500' : 'bg-transparent'}`} />
        </div>
    );
}

function encodeDragPayload(payload) {
    return JSON.stringify(payload);
}

function blockAriaLabel(block) {
    if (block.type === 'paragraph') {
        return runsToPlainText(block.runs) || 'Parágrafo';
    }
    if (block.type === 'list') {
        return runsToPlainText(block.items?.[0]?.runs) || 'Lista';
    }
    if (block.type === 'divider') {
        return 'Linha divisória';
    }
    if (block.type === 'page_break') {
        return 'Quebra de página';
    }
    if (block.type === 'kv') {
        return `${block.label ?? 'Campo'} ${block.value ?? ''}`.trim();
    }
    if (block.type === 'table') {
        return 'Tabela';
    }
    if (block.type === 'image') {
        return block.src || 'Imagem';
    }
    if (block.type === 'signature') {
        return block.label || 'Assinatura';
    }
    if (block.type === 'qr' || block.type === 'barcode') {
        return block.type === 'qr' ? 'QR Code' : 'Código de barras';
    }
    if (block.type === 'pagenum') {
        return block.format ?? 'Paginação';
    }
    if (block.type === 'box') {
        return 'Box / Card';
    }
    if (block.type === 'columns') {
        return 'Colunas';
    }
    if (block.type === 'banner') {
        return 'Banner';
    }
    if (block.type === 'spacer') {
        return 'Espaçador';
    }
    if (block.type === 'absolute') {
        return 'Absoluto';
    }
    if (block.type === 'customHtml') {
        return 'HTML custom';
    }
    return block.type;
}

function decodeDragPayload(raw) {
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

export default function PrintBlockList({
    blocks,
    region,
    variant,
    parentId = null,
    columnIndex = null,
    nested = false,
    selectedBlockId,
    activeTableCell,
    onActiveTableCellChange,
    onSelectBlock,
    onActivate,
    onPasteBlocks,
    onReorderBlock,
    onResizeTableColumn,
    onResizeTableColumnEnd,
    onBlockResize,
    onBlockResizeEnd,
    onBlockContentChange,
    onBlockContextMenu,
}) {
    const [draggedBlockId, setDraggedBlockId] = useState(null);
    const [dropIndex, setDropIndex] = useState(null);
    const dragImageRef = useRef(null);

    const handleDragStart = useCallback((event, block, index) => {
        const payload = {
            blockId: block.id,
            region,
            variant,
            index,
            parentId,
            columnIndex,
        };
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData(DRAG_MIME, encodeDragPayload(payload));
        event.dataTransfer.setData('text/plain', block.id);

        if (dragImageRef.current) {
            event.dataTransfer.setDragImage(dragImageRef.current, 0, 0);
        }

        setDraggedBlockId(block.id);
    }, [region, variant, parentId, columnIndex]);

    const handleDragEnd = useCallback(() => {
        setDraggedBlockId(null);
        setDropIndex(null);
    }, []);

    const handleDropAt = useCallback((index) => (event) => {
        event.preventDefault();
        event.stopPropagation();

        const raw = event.dataTransfer.getData(DRAG_MIME) || event.dataTransfer.getData('text/plain');
        let payload = decodeDragPayload(raw);
        if (!payload && raw) {
            payload = { blockId: raw, region, variant, index: blocks.findIndex((b) => b.id === raw) };
        }

        if (payload?.blockId) {
            onReorderBlock?.(
                payload.blockId,
                payload.region,
                payload.variant,
                region,
                variant,
                index,
                {
                    fromParentId: payload.parentId ?? null,
                    fromColumnIndex: payload.columnIndex ?? null,
                    toParentId: parentId,
                    toColumnIndex: columnIndex,
                },
            );
        }

        setDraggedBlockId(null);
        setDropIndex(null);
    }, [blocks, onReorderBlock, region, variant, parentId, columnIndex]);

    const clearDrop = useCallback(() => setDropIndex(null), []);

    if (blocks.length === 0) {
        return (
            <div
                tabIndex={0}
                className={`rounded border border-dashed border-gray-300/80 bg-white/50 px-3 text-center text-xs text-gray-400 outline-none focus:border-indigo-400 focus:ring-2 focus:ring-indigo-300/60 dark:border-gray-600 dark:bg-gray-900/30 ${nested ? 'py-3' : 'py-6'}`}
                onMouseDown={(event) => {
                    event.stopPropagation();
                    event.currentTarget.focus();
                    onActivate?.(region, variant);
                }}
                onPaste={(event) => {
                    event.stopPropagation();
                    handlePasteEvent(event, (newBlocks) => onPasteBlocks?.(region, variant, newBlocks));
                }}
                onDragOver={(event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    setDropIndex(0);
                }}
                onDragLeave={clearDrop}
                onDrop={handleDropAt(0)}
            >
                {dropIndex === 0 ? 'Solte aqui' : (nested ? 'Solte blocos aqui' : 'Clique aqui e cole do Word (Ctrl+V) ou use a paleta à esquerda')}
            </div>
        );
    }

    return (
        <div className="space-y-0">
            <div ref={dragImageRef} className="pointer-events-none fixed -left-[9999px] h-px w-px opacity-0" aria-hidden />

            <DropIndicator active={dropIndex === 0} onDrop={handleDropAt(0)} onDragEnter={() => setDropIndex(0)} />

            {blocks.map((block, index) => {
                const selected = selectedBlockId === block.id;
                const isDragging = draggedBlockId === block.id;

                return (
                    <div key={block.id} className={`group relative ${isDragging ? 'opacity-40' : ''}`}>
                        <div className="flex items-stretch gap-0.5">
                            <button
                                type="button"
                                draggable
                                aria-label="Arrastar bloco"
                                title="Arrastar para reordenar"
                                className={`relative z-[4] mt-1 flex w-6 shrink-0 cursor-grab items-start justify-center rounded py-0.5 text-gray-500 transition-opacity hover:bg-gray-100 hover:text-gray-800 active:cursor-grabbing dark:hover:bg-gray-800 ${selected || isDragging ? 'opacity-100' : 'opacity-70 group-hover:opacity-100'}`}
                                onDragStart={(event) => handleDragStart(event, block, index)}
                                onDragEnd={handleDragEnd}
                                onMouseDown={(event) => event.stopPropagation()}
                                onClick={(event) => event.stopPropagation()}
                            >
                                <i className="fa-solid fa-grip-vertical text-xs" aria-hidden />
                            </button>

                            <div
                                className="min-w-0 flex-1 cursor-pointer"
                                role="button"
                                tabIndex={-1}
                                aria-label={blockAriaLabel(block)}
                                onClick={(event) => {
                                    event.stopPropagation();
                                    onActivate?.(region, variant);
                                    onSelectBlock?.(block);
                                }}
                                onContextMenu={(event) => {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    onActivate?.(region, variant);
                                    onSelectBlock?.(block);
                                    onBlockContextMenu?.(event, block, index, region, variant);
                                }}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter' || event.key === ' ') {
                                        event.preventDefault();
                                        onActivate?.(region, variant);
                                        onSelectBlock?.(block);
                                    }
                                }}
                            >
                                <BlockContent
                                    block={block}
                                    selected={selected}
                                    activeTableCell={selected ? activeTableCell : null}
                                    onActiveTableCellChange={onActiveTableCellChange}
                                    onResizeColumn={onResizeTableColumn}
                                    onResizeColumnEnd={onResizeTableColumnEnd}
                                    onBlockResize={onBlockResize}
                                    onBlockResizeEnd={onBlockResizeEnd}
                                    onBlockContentChange={onBlockContentChange}
                                    onPasteBlocks={(newBlocks) => onPasteBlocks?.(region, variant, newBlocks)}
                                    onRequestSelect={() => {
                                        onActivate?.(region, variant);
                                        onSelectBlock?.(block);
                                    }}
                                    listRegion={region}
                                    listVariant={variant}
                                    selectedBlockId={selectedBlockId}
                                    onSelectBlock={onSelectBlock}
                                    onActivate={onActivate}
                                    onReorderBlock={onReorderBlock}
                                    onBlockContextMenu={onBlockContextMenu}
                                />
                            </div>
                        </div>

                        <div
                            onDragOver={(event) => {
                                event.preventDefault();
                                event.stopPropagation();
                                setDropIndex(index + 1);
                            }}
                            onDragLeave={clearDrop}
                        >
                            <DropIndicator active={dropIndex === index + 1} onDrop={handleDropAt(index + 1)} onDragEnter={() => setDropIndex(index + 1)} />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
