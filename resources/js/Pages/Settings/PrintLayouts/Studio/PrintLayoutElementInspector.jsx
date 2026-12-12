import Select from '@/Components/Form/Select';
import SecondaryButton from '@/Components/SecondaryButton';
import AlignButtons from '@/Pages/Settings/PrintLayouts/Studio/AlignButtons';
import VerticalAlignButtons from '@/Pages/Settings/PrintLayouts/Studio/VerticalAlignButtons';
import {
    addTableColumn,
    createParagraph,
    getStaticTableCellMeta,
    moveTableColumn,
    normalizeCellPaddingMm,
    normalizeTableBorder,
    patchStaticTableCell,
    patchTableBorder,
    removeTableColumn,
    setTableColumnWidth,
    updateTableColumn,
} from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';
import { runsToPlainText } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutInlineEditor';

const INSPECTOR_ASIDE = 'flex w-80 min-h-0 shrink-0 flex-col overflow-y-auto border-l border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-950';

function MoveButtons({ onMoveUp, onMoveDown, canMoveUp, canMoveDown }) {
    return (
        <div className="mt-3 flex gap-2">
            <SecondaryButton type="button" icon="arrow-up" disabled={!canMoveUp} onClick={onMoveUp}>
                Subir
            </SecondaryButton>
            <SecondaryButton type="button" icon="arrow-down" disabled={!canMoveDown} onClick={onMoveDown}>
                Descer
            </SecondaryButton>
        </div>
    );
}

function BlockActions({ onDuplicate, onDelete, blockId, onMoveUp, onMoveDown, canMoveUp, canMoveDown }) {
    return (
        <>
            <MoveButtons onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            <div className="mt-4 flex flex-wrap gap-2">
                <SecondaryButton type="button" icon="copy" onClick={() => onDuplicate?.(blockId)}>
                    Duplicar
                </SecondaryButton>
                <button type="button" className="text-sm text-red-600 hover:underline" onClick={() => onDelete?.(blockId)}>
                    Excluir bloco
                </button>
            </div>
        </>
    );
}

function NumberField({ label, value, onChange, min = 0, max = 999, step = 1 }) {
    return (
        <label className="mt-2 block text-xs text-gray-600 dark:text-gray-400">
            {label}
            <input
                type="number"
                min={min}
                max={max}
                step={step}
                className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                value={value ?? 0}
                onChange={(e) => onChange(Number(e.target.value))}
            />
        </label>
    );
}

function PaddingFields({ paddingMm, onChange }) {
    const padding = normalizeCellPaddingMm(paddingMm);

    const patch = (field, value) => onChange({
        ...padding,
        [field]: value,
    });

    return (
        <div className="mt-3 space-y-1">
            <p className="text-xs font-medium uppercase text-gray-500">Margem interna (mm)</p>
            <div className="grid grid-cols-2 gap-2">
                <NumberField label="Superior" value={padding.topMm} min={0} max={20} step={0.5} onChange={(v) => patch('topMm', v)} />
                <NumberField label="Direita" value={padding.rightMm} min={0} max={20} step={0.5} onChange={(v) => patch('rightMm', v)} />
                <NumberField label="Inferior" value={padding.bottomMm} min={0} max={20} step={0.5} onChange={(v) => patch('bottomMm', v)} />
                <NumberField label="Esquerda" value={padding.leftMm} min={0} max={20} step={0.5} onChange={(v) => patch('leftMm', v)} />
            </div>
        </div>
    );
}

function BlockMarginFields({
    block,
    onChange,
    defaultBefore = 0,
    defaultAfter = 8,
    showFirstLine = false,
}) {
    return (
        <div className="mt-4 rounded border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
            <p className="text-xs font-medium uppercase text-gray-500">Margem do bloco</p>
            <p className="mt-1 text-[11px] text-gray-400">
                Espaço ao redor do item — vale no cabeçalho, corpo e rodapé (não altera margens da página).
            </p>
            <NumberField
                label="Espaço antes (pt)"
                value={block.spaceBeforePt ?? defaultBefore}
                min={0}
                max={120}
                step={1}
                onChange={(spaceBeforePt) => onChange({ ...block, spaceBeforePt })}
            />
            <NumberField
                label="Espaço depois (pt)"
                value={block.spaceAfterPt ?? defaultAfter}
                min={0}
                max={120}
                step={1}
                onChange={(spaceAfterPt) => onChange({ ...block, spaceAfterPt })}
            />
            <NumberField
                label="Recuo esquerdo (mm)"
                value={block.indentLeftMm ?? 0}
                min={0}
                max={80}
                step={0.5}
                onChange={(indentLeftMm) => onChange({ ...block, indentLeftMm })}
            />
            <NumberField
                label="Recuo direito (mm)"
                value={block.indentRightMm ?? 0}
                min={0}
                max={80}
                step={0.5}
                onChange={(indentRightMm) => onChange({ ...block, indentRightMm })}
            />
            {showFirstLine && (
                <NumberField
                    label="Recuo 1ª linha (mm)"
                    value={block.indentFirstMm ?? 0}
                    min={0}
                    max={80}
                    step={0.5}
                    onChange={(indentFirstMm) => onChange({ ...block, indentFirstMm })}
                />
            )}
        </div>
    );
}

export default function PrintLayoutElementInspector({
    block,
    activeTableCell = null,
    onSelectTableCell,
    tableFieldCatalog = {},
    canMoveUp = false,
    canMoveDown = false,
    onMoveUp,
    onMoveDown,
    onChange,
    onDelete,
    onDuplicate,
}) {
    if (!block) {
        return (
            <aside className={`${INSPECTOR_ASIDE} text-sm text-gray-500`}>
                Selecione um bloco para editar propriedades. Arraste pelo ícone ⋮⋮ para reordenar.
            </aside>
        );
    }

    if (block.type === 'table') {
        const sources = Object.keys(tableFieldCatalog);
        const isStaticTable = !block.dataSource;
        const cellMeta = isStaticTable && activeTableCell
            ? getStaticTableCellMeta(block, activeTableCell)
            : null;

        const patchCell = (patch) => {
            if (!activeTableCell) {
                return;
            }
            onChange(patchStaticTableCell(block, activeTableCell, patch));
        };

        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Tabela</h3>
                <p className="mt-1 text-xs text-gray-500">
                    {block.dataSource
                        ? 'Arraste as divisórias no cabeçalho para ajustar larguras.'
                        : cellMeta
                            ? 'Ajuste a célula selecionada. Clique em outra célula para trocar.'
                            : 'Clique em uma célula no documento para editar texto e margens internas.'}
                </p>

                {cellMeta && (
                    <div className="mt-4 rounded border border-indigo-200 bg-indigo-50/60 p-3 dark:border-indigo-800 dark:bg-indigo-950/30">
                        <p className="text-xs font-semibold uppercase text-indigo-700 dark:text-indigo-300">
                            Célula {activeTableCell.type === 'header' ? 'do cabeçalho' : `linha ${activeTableCell.rowIndex + 1}`}
                        </p>

                        <p className="mt-2 text-xs text-gray-600 dark:text-gray-400">Alinhamento horizontal</p>
                        <AlignButtons
                            value={cellMeta.align ?? 'left'}
                            onChange={(align) => patchCell({ align })}
                        />

                        <p className="mt-2 text-xs text-gray-600 dark:text-gray-400">Alinhamento vertical</p>
                        <VerticalAlignButtons
                            value={cellMeta.verticalAlign ?? 'top'}
                            onChange={(verticalAlign) => patchCell({ verticalAlign })}
                        />

                        <PaddingFields paddingMm={cellMeta.paddingMm} onChange={(paddingMm) => patchCell({ paddingMm })} />

                        <label className="mt-3 block text-xs text-gray-600 dark:text-gray-400">
                            Cor de fundo
                            <div className="mt-1 flex items-center gap-2">
                                <input
                                    type="color"
                                    className="h-8 w-12 cursor-pointer rounded border border-gray-300"
                                    value={cellMeta.background ?? '#ffffff'}
                                    onChange={(e) => patchCell({ background: e.target.value })}
                                />
                                <button
                                    type="button"
                                    className="text-xs text-gray-500 hover:underline"
                                    onClick={() => patchCell({ background: null })}
                                >
                                    Limpar
                                </button>
                            </div>
                        </label>
                    </div>
                )}

                {!block.dataSource && !cellMeta && (
                    <>
                        <p className="mt-3 text-xs text-gray-600 dark:text-gray-400">Alinhamento da tabela</p>
                        <AlignButtons
                            includeJustify={false}
                            value={block.align ?? 'left'}
                            onChange={(align) => onChange({ ...block, align })}
                        />
                        <NumberField
                            label="Largura da tabela (%)"
                            value={block.widthPct ?? 100}
                            min={20}
                            max={100}
                            step={1}
                            onChange={(widthPct) => onChange({ ...block, widthPct })}
                        />
                    </>
                )}

                {isStaticTable && (
                    <div className="mt-4 rounded border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                        <p className="text-xs font-medium uppercase text-gray-500">Margem da tabela</p>
                        <p className="mt-1 text-[11px] text-gray-400">Espaço ao redor do bloco — não altera margens da página.</p>
                        <NumberField
                            label="Espaço antes (pt)"
                            value={block.spaceBeforePt ?? 0}
                            min={0}
                            max={120}
                            step={1}
                            onChange={(spaceBeforePt) => onChange({ ...block, spaceBeforePt })}
                        />
                        <NumberField
                            label="Espaço depois (pt)"
                            value={block.spaceAfterPt ?? 8}
                            min={0}
                            max={120}
                            step={1}
                            onChange={(spaceAfterPt) => onChange({ ...block, spaceAfterPt })}
                        />
                        <NumberField
                            label="Recuo esquerdo (mm)"
                            value={block.indentLeftMm ?? 0}
                            min={0}
                            max={80}
                            step={0.5}
                            onChange={(indentLeftMm) => onChange({ ...block, indentLeftMm })}
                        />
                        <NumberField
                            label="Recuo direito (mm)"
                            value={block.indentRightMm ?? 0}
                            min={0}
                            max={80}
                            step={0.5}
                            onChange={(indentRightMm) => onChange({ ...block, indentRightMm })}
                        />
                    </div>
                )}

                {!isStaticTable && (
                    <BlockMarginFields block={block} onChange={onChange} />
                )}

                <label className="mt-3 block text-xs text-gray-600">Vincular a dados</label>
                <Select
                    value={block.dataSource ?? ''}
                    onChange={(e) => onChange({ ...block, dataSource: e.target.value || null })}
                >
                    <option value="">Estática (colada)</option>
                    {sources.map((source) => (
                        <option key={source} value={source}>{source}</option>
                    ))}
                </Select>

                <label className="mt-3 flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={block.showHeader !== false} onChange={(e) => onChange({ ...block, showHeader: e.target.checked })} />
                    Exibir cabeçalho
                </label>

                <label className="mt-2 flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={block.zebra ?? false} onChange={(e) => onChange({ ...block, zebra: e.target.checked })} />
                    Linhas zebradas
                </label>

                <div className="mt-4 rounded border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-xs font-medium uppercase text-gray-500">Bordas</p>
                    {(() => {
                        const border = normalizeTableBorder(block);
                        const patchBorder = (patch) => onChange(patchTableBorder(block, patch));

                        return (
                            <>
                                <label className="mt-2 flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={border.enabled}
                                        onChange={(e) => patchBorder({ enabled: e.target.checked })}
                                    />
                                    Exibir bordas
                                </label>

                                {border.enabled && (
                                    <>
                                        <label className="mt-2 block text-xs text-gray-600 dark:text-gray-400">
                                            Cor
                                            <input
                                                type="color"
                                                className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300"
                                                value={border.color}
                                                onChange={(e) => patchBorder({ color: e.target.value })}
                                            />
                                        </label>
                                        <NumberField
                                            label="Espessura (pt)"
                                            value={border.widthPt}
                                            min={0.25}
                                            max={6}
                                            step={0.25}
                                            onChange={(widthPt) => patchBorder({ widthPt })}
                                        />
                                        <label className="mt-2 flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={border.outer}
                                                onChange={(e) => patchBorder({ outer: e.target.checked })}
                                            />
                                            Contorno externo
                                        </label>
                                        <label className="mt-1 flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={border.horizontal}
                                                onChange={(e) => patchBorder({ horizontal: e.target.checked })}
                                            />
                                            Linhas horizontais (entre linhas)
                                        </label>
                                        <label className="mt-1 flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={border.vertical}
                                                onChange={(e) => patchBorder({ vertical: e.target.checked })}
                                            />
                                            Linhas verticais (entre colunas)
                                        </label>
                                    </>
                                )}
                            </>
                        );
                    })()}
                </div>

                <div className="mt-4 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-xs font-medium uppercase text-gray-500">Colunas</p>
                        <SecondaryButton
                            type="button"
                            icon="plus"
                            className="!px-2 !py-1 text-xs"
                            onClick={() => onChange(addTableColumn(block, tableFieldCatalog[block.dataSource] ?? []))}
                        >
                            Adicionar
                        </SecondaryButton>
                    </div>
                    <p className="text-[11px] text-gray-400">
                        Clique na coluna para formatar o título pela barra superior (negrito, fonte…). Arraste as divisórias no documento para largura.
                    </p>
                    {(block.columns ?? []).filter((col) => col.visible !== false).map((column, visibleIndex, visibleColumns) => {
                        const columnSelected = activeTableCell?.type === 'header'
                            && activeTableCell.colIndex === visibleIndex;

                        return (
                        <div
                            key={column.id}
                            role="button"
                            tabIndex={0}
                            className={`rounded border p-2 dark:bg-gray-900 ${
                                columnSelected
                                    ? 'border-indigo-400 bg-indigo-50/70 ring-1 ring-indigo-300 dark:border-indigo-600 dark:bg-indigo-950/40'
                                    : 'border-gray-200 bg-white dark:border-gray-700'
                            }`}
                            onMouseDown={() => onSelectTableCell?.({ type: 'header', rowIndex: -1, colIndex: visibleIndex })}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' || event.key === ' ') {
                                    event.preventDefault();
                                    onSelectTableCell?.({ type: 'header', rowIndex: -1, colIndex: visibleIndex });
                                }
                            }}
                        >
                            <label className="block text-[11px] font-medium text-gray-500">Título da coluna</label>
                            <input
                                className="mt-0.5 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                                value={column.label}
                                onFocus={() => onSelectTableCell?.({ type: 'header', rowIndex: -1, colIndex: visibleIndex })}
                                onChange={(e) => onChange(updateTableColumn(block, column.id, { label: e.target.value }))}
                            />

                            {block.dataSource && (
                                <>
                                    <label className="mt-2 block text-[11px] font-medium text-gray-500">Campo de dados</label>
                                    <Select
                                        value={column.field}
                                        onChange={(e) => onChange(updateTableColumn(block, column.id, { field: e.target.value }))}
                                    >
                                        {(tableFieldCatalog[block.dataSource] ?? []).map((field) => (
                                            <option key={field.key} value={field.key}>{field.label}</option>
                                        ))}
                                        {(tableFieldCatalog[block.dataSource] ?? []).every((field) => field.key !== column.field) && column.field && (
                                            <option value={column.field}>{column.field}</option>
                                        )}
                                    </Select>
                                </>
                            )}

                            <p className="mt-2 text-[11px] font-medium text-gray-500">Alinhamento horizontal</p>
                            <AlignButtons
                                includeJustify={false}
                                value={column.align ?? 'left'}
                                onChange={(align) => onChange(updateTableColumn(block, column.id, { align }))}
                            />

                            <p className="mt-2 text-[11px] font-medium text-gray-500">Alinhamento vertical</p>
                            <VerticalAlignButtons
                                value={column.verticalAlign ?? 'top'}
                                onChange={(verticalAlign) => onChange(updateTableColumn(block, column.id, { verticalAlign }))}
                            />

                            <NumberField
                                label="Largura (%)"
                                value={column.widthPct ?? 0}
                                min={8}
                                max={92}
                                step={0.5}
                                onChange={(widthPct) => onChange(setTableColumnWidth(block, column.id, widthPct))}
                            />

                            <div className="mt-2 flex flex-wrap gap-1.5">
                                <SecondaryButton
                                    type="button"
                                    icon="arrow-left"
                                    className="!px-2 !py-1 text-xs"
                                    disabled={visibleIndex === 0}
                                    onClick={() => onChange(moveTableColumn(block, column.id, -1))}
                                >
                                    Esquerda
                                </SecondaryButton>
                                <SecondaryButton
                                    type="button"
                                    icon="arrow-right"
                                    className="!px-2 !py-1 text-xs"
                                    disabled={visibleIndex >= visibleColumns.length - 1}
                                    onClick={() => onChange(moveTableColumn(block, column.id, 1))}
                                >
                                    Direita
                                </SecondaryButton>
                                <button
                                    type="button"
                                    className="ml-auto text-xs text-red-600 hover:underline disabled:opacity-40"
                                    disabled={visibleColumns.length <= 1}
                                    onClick={() => onChange(removeTableColumn(block, column.id))}
                                >
                                    Remover
                                </button>
                            </div>
                        </div>
                        );
                    })}
                </div>

                <BlockActions
                    blockId={block.id}
                    onDuplicate={onDuplicate}
                    onDelete={onDelete}
                    onMoveUp={onMoveUp}
                    onMoveDown={onMoveDown}
                    canMoveUp={canMoveUp}
                    canMoveDown={canMoveDown}
                />
            </aside>
        );
    }

    if (block.type === 'paragraph' || block.type === 'list') {
        const textContent = block.type === 'paragraph'
            ? runsToPlainText(block.runs)
            : (block.items ?? []).map((item) => runsToPlainText(item.runs)).join('\n');

        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">{block.type === 'list' ? 'Lista' : 'Parágrafo'}</h3>
                <p className="mt-1 text-xs text-gray-500">Clique no bloco no documento para digitar diretamente.</p>

                <label className="mt-3 block text-xs text-gray-600 dark:text-gray-400">
                    Conteúdo
                    <textarea
                        rows={4}
                        className="mt-1 block w-full rounded border-gray-300 font-mono text-sm dark:border-gray-700 dark:bg-gray-800"
                        value={textContent}
                        onChange={(e) => {
                            if (block.type === 'paragraph') {
                                const next = createParagraph(e.target.value);
                                onChange({
                                    ...block,
                                    runs: next.runs,
                                });
                            } else {
                                const lines = e.target.value.split('\n');
                                onChange({
                                    ...block,
                                    items: lines.map((line, index) => ({
                                        level: block.items?.[index]?.level ?? 0,
                                        runs: createParagraph(line || 'Item').runs,
                                    })),
                                });
                            }
                        }}
                    />
                </label>

                {block.type === 'list' && (
                    <label className="mt-2 block text-xs text-gray-600">
                        Tipo
                        <Select value={block.listKind ?? 'ul'} onChange={(e) => onChange({ ...block, listKind: e.target.value })}>
                            <option value="ul">Marcadores</option>
                            <option value="ol">Numerada</option>
                        </Select>
                    </label>
                )}
                <p className="mt-2 text-xs text-gray-600">Alinhamento</p>
                <AlignButtons
                    value={block.align ?? 'left'}
                    onChange={(align) => onChange({ ...block, align })}
                />
                <NumberField label="Entrelinhas" value={block.lineHeight ?? 1.15} min={0.8} max={3} step={0.05} onChange={(v) => onChange({ ...block, lineHeight: v })} />
                <BlockMarginFields
                    block={block}
                    onChange={onChange}
                    showFirstLine={block.type === 'paragraph'}
                />
                <BlockActions
                    blockId={block.id}
                    onDuplicate={onDuplicate}
                    onDelete={onDelete}
                    onMoveUp={onMoveUp}
                    onMoveDown={onMoveDown}
                    canMoveUp={canMoveUp}
                    canMoveDown={canMoveDown}
                />
            </aside>
        );
    }

    if (block.type === 'image') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Imagem</h3>
                <label className="mt-2 block text-xs text-gray-600">
                    Origem / placeholder
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.src ?? ''} onChange={(e) => onChange({ ...block, src: e.target.value })} />
                </label>
                <NumberField label="Largura (mm)" value={block.widthMm ?? 40} min={10} max={200} onChange={(v) => onChange({ ...block, widthMm: v })} />
                <NumberField label="Altura (mm)" value={block.heightMm ?? 20} min={5} max={200} onChange={(v) => onChange({ ...block, heightMm: v })} />
                <p className="mt-2 text-xs text-gray-600">Alinhamento</p>
                <AlignButtons
                    includeJustify={false}
                    value={block.align ?? 'left'}
                    onChange={(align) => onChange({ ...block, align })}
                />
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'signature') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Assinatura</h3>
                <NumberField label="Largura da linha (%)" value={block.lineWidthPct ?? 66} min={20} max={100} onChange={(v) => onChange({ ...block, lineWidthPct: v })} />
                <label className="mt-2 block text-xs text-gray-600">
                    Rótulo
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.label ?? 'Assinatura'} onChange={(e) => onChange({ ...block, label: e.target.value })} />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Nome (placeholder)
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.namePlaceholder ?? ''} onChange={(e) => onChange({ ...block, namePlaceholder: e.target.value })} />
                </label>
                <BlockMarginFields block={block} onChange={onChange} defaultBefore={32} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'kv') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Campo chave-valor</h3>
                <label className="mt-2 block text-xs text-gray-600">
                    Rótulo
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.label ?? ''} onChange={(e) => onChange({ ...block, label: e.target.value })} />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Valor
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.value ?? ''} onChange={(e) => onChange({ ...block, value: e.target.value })} />
                </label>
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'divider') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Linha divisória</h3>
                <NumberField label="Espessura (pt)" value={block.thicknessPt ?? 1} min={0.5} max={6} step={0.5} onChange={(v) => onChange({ ...block, thicknessPt: v })} />
                <NumberField label="Largura (%)" value={block.widthPct ?? 100} min={10} max={100} onChange={(v) => onChange({ ...block, widthPct: v })} />
                <label className="mt-2 block text-xs text-gray-600">
                    Cor
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.color ?? '#d1d5db'} onChange={(e) => onChange({ ...block, color: e.target.value })} />
                </label>
                <BlockMarginFields block={block} onChange={onChange} defaultBefore={4} defaultAfter={4} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'qr' || block.type === 'barcode') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">{block.type === 'qr' ? 'QR Code' : 'Código de barras'}</h3>
                <label className="mt-2 block text-xs text-gray-600">
                    Conteúdo
                    <input className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800" value={block.content ?? ''} onChange={(e) => onChange({ ...block, content: e.target.value })} />
                </label>
                <p className="mt-2 text-xs text-gray-600">Alinhamento</p>
                <AlignButtons
                    includeJustify={false}
                    value={block.align ?? 'left'}
                    onChange={(align) => onChange({ ...block, align })}
                />
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'box') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Box / Card</h3>
                <label className="mt-2 block text-xs text-gray-600">
                    Preenchimento
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.fill ?? '#f8fafc'} onChange={(e) => onChange({ ...block, fill: e.target.value })} />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Gradiente de
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.fillGradient?.from ?? '#1e3a5f'} onChange={(e) => onChange({
                        ...block,
                        fillGradient: { from: e.target.value, to: block.fillGradient?.to ?? '#3b82f6', angle: block.fillGradient?.angle ?? 135 },
                    })} />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Gradiente até
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.fillGradient?.to ?? '#3b82f6'} onChange={(e) => onChange({
                        ...block,
                        fillGradient: { from: block.fillGradient?.from ?? '#1e3a5f', to: e.target.value, angle: block.fillGradient?.angle ?? 135 },
                    })} />
                </label>
                <button type="button" className="mt-1 text-xs text-indigo-600 hover:underline" onClick={() => onChange({ ...block, fillGradient: null })}>
                    Remover gradiente
                </button>
                <NumberField label="Raio (mm)" value={block.radiusMm ?? 2} min={0} max={20} step={0.5} onChange={(radiusMm) => onChange({ ...block, radiusMm })} />
                <label className="mt-2 flex items-center gap-2 text-xs text-gray-600">
                    <input type="checkbox" checked={Boolean(block.border?.enabled)} onChange={(e) => onChange({
                        ...block,
                        border: { ...(block.border ?? {}), enabled: e.target.checked, color: block.border?.color ?? '#e2e8f0', widthPt: block.border?.widthPt ?? 0.75, sides: 'TBLR' },
                    })} />
                    Borda
                </label>
                {block.border?.enabled && (
                    <label className="mt-2 block text-xs text-gray-600">
                        Cor da borda
                        <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.border?.color ?? '#e2e8f0'} onChange={(e) => onChange({
                            ...block,
                            border: { ...block.border, color: e.target.value },
                        })} />
                    </label>
                )}
                <label className="mt-2 flex items-center gap-2 text-xs text-gray-600">
                    <input type="checkbox" checked={Boolean(block.shadow?.enabled)} onChange={(e) => onChange({
                        ...block,
                        shadow: e.target.checked
                            ? { enabled: true, color: 'rgba(15, 23, 42, 0.12)', blurMm: 1.5, offsetXMm: 0.3, offsetYMm: 0.6 }
                            : null,
                    })} />
                    Sombra
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Barra de destaque
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.accentBar?.color ?? '#1e3a5f'} onChange={(e) => onChange({
                        ...block,
                        accentBar: { side: block.accentBar?.side ?? 'left', widthMm: block.accentBar?.widthMm ?? 1.5, color: e.target.value },
                    })} />
                </label>
                <button type="button" className="mt-1 text-xs text-indigo-600 hover:underline" onClick={() => onChange({ ...block, accentBar: null })}>
                    Remover barra
                </button>
                <PaddingFields paddingMm={block.paddingMm} onChange={(paddingMm) => onChange({ ...block, paddingMm })} />
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'columns') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Colunas</h3>
                <NumberField label="Espaço entre colunas (mm)" value={block.gapMm ?? 4} min={0} max={20} step={0.5} onChange={(gapMm) => onChange({ ...block, gapMm })} />
                <p className="mt-3 text-xs font-medium uppercase text-gray-500">Larguras (%)</p>
                {(block.columns ?? []).map((col, index) => (
                    <NumberField
                        key={`col-${index}`}
                        label={`Coluna ${index + 1}`}
                        value={col.widthPct ?? 50}
                        min={15}
                        max={85}
                        step={1}
                        onChange={(widthPct) => {
                            const columns = [...(block.columns ?? [])];
                            columns[index] = { ...columns[index], widthPct };
                            onChange({ ...block, columns });
                        }}
                    />
                ))}
                <div className="mt-2 flex gap-2">
                    <SecondaryButton
                        type="button"
                        disabled={(block.columns ?? []).length >= 3}
                        onClick={() => {
                            const columns = [...(block.columns ?? [])];
                            const widthPct = Math.round(100 / (columns.length + 1));
                            onChange({
                                ...block,
                                columns: [
                                    ...columns.map((c) => ({ ...c, widthPct })),
                                    { widthPct, blocks: [createParagraph('')] },
                                ],
                            });
                        }}
                    >
                        + Coluna
                    </SecondaryButton>
                    <SecondaryButton
                        type="button"
                        disabled={(block.columns ?? []).length <= 2}
                        onClick={() => {
                            const columns = (block.columns ?? []).slice(0, -1);
                            const widthPct = Math.round(100 / columns.length);
                            onChange({
                                ...block,
                                columns: columns.map((c) => ({ ...c, widthPct })),
                            });
                        }}
                    >
                        − Coluna
                    </SecondaryButton>
                </div>
                <p className="mt-3 text-xs text-gray-500">Arraste a alça entre colunas no canvas para redimensionar.</p>
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'banner') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Banner</h3>
                <label className="mt-2 block text-xs text-gray-600">
                    Texto
                    <input
                        className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                        value={runsToPlainText(block.runs)}
                        onChange={(e) => onChange({
                            ...block,
                            runs: [{
                                ...(block.runs?.[0] ?? {}),
                                text: e.target.value,
                                bold: true,
                                color: block.runs?.[0]?.color ?? '#ffffff',
                                fontSizePt: block.runs?.[0]?.fontSizePt ?? 12,
                                fontFamily: 'Arial',
                            }],
                        })}
                    />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    Fundo
                    <input type="color" className="mt-1 block h-8 w-full cursor-pointer rounded border border-gray-300" value={block.fill ?? '#1e3a5f'} onChange={(e) => onChange({ ...block, fill: e.target.value })} />
                </label>
                <NumberField label="Raio (mm)" value={block.radiusMm ?? 1} min={0} max={12} step={0.5} onChange={(radiusMm) => onChange({ ...block, radiusMm })} />
                <PaddingFields paddingMm={block.paddingMm} onChange={(paddingMm) => onChange({ ...block, paddingMm })} />
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'spacer') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Espaçador</h3>
                <NumberField label="Altura (mm)" value={block.heightMm ?? 6} min={1} max={80} step={0.5} onChange={(heightMm) => onChange({ ...block, heightMm })} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'absolute') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">Posição absoluta</h3>
                <NumberField label="X (mm)" value={block.xMm ?? 0} min={0} max={300} step={0.5} onChange={(xMm) => onChange({ ...block, xMm })} />
                <NumberField label="Y (mm)" value={block.yMm ?? 0} min={0} max={400} step={0.5} onChange={(yMm) => onChange({ ...block, yMm })} />
                <NumberField label="Largura (mm)" value={block.widthMm ?? 40} min={10} max={200} step={0.5} onChange={(widthMm) => onChange({ ...block, widthMm })} />
                <NumberField label="z-index" value={block.zIndex ?? 10} min={0} max={100} step={1} onChange={(zIndex) => onChange({ ...block, zIndex })} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    if (block.type === 'customHtml') {
        return (
            <aside className={INSPECTOR_ASIDE}>
                <h3 className="text-sm font-semibold">HTML customizado</h3>
                <p className="mt-1 text-[11px] text-gray-400">Sanitizado no servidor (whitelist de tags/CSS).</p>
                <label className="mt-2 block text-xs text-gray-600">
                    HTML
                    <textarea
                        rows={6}
                        className="mt-1 block w-full rounded border-gray-300 font-mono text-xs dark:border-gray-700 dark:bg-gray-800"
                        value={block.html ?? ''}
                        onChange={(e) => onChange({ ...block, html: e.target.value })}
                    />
                </label>
                <label className="mt-2 block text-xs text-gray-600">
                    CSS
                    <textarea
                        rows={4}
                        className="mt-1 block w-full rounded border-gray-300 font-mono text-xs dark:border-gray-700 dark:bg-gray-800"
                        value={block.css ?? ''}
                        onChange={(e) => onChange({ ...block, css: e.target.value })}
                    />
                </label>
                <BlockMarginFields block={block} onChange={onChange} />
                <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
            </aside>
        );
    }

    return (
        <aside className={INSPECTOR_ASIDE}>
            <h3 className="text-sm font-semibold capitalize">{block.type.replace('_', ' ')}</h3>
            {block.type === 'pagenum' && (
                <>
                    <label className="mt-3 block text-xs">
                        Formato
                        <input
                            className="mt-1 block w-full rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                            value={block.format ?? '{pagina} / {paginas}'}
                            onChange={(e) => onChange({ ...block, format: e.target.value })}
                        />
                    </label>
                    <p className="mt-2 text-xs text-gray-600">Alinhamento</p>
                    <AlignButtons
                        includeJustify={false}
                        value={block.align ?? 'right'}
                        onChange={(align) => onChange({ ...block, align })}
                    />
                    <BlockMarginFields block={block} onChange={onChange} />
                </>
            )}
            <BlockActions blockId={block.id} onDuplicate={onDuplicate} onDelete={onDelete} onMoveUp={onMoveUp} onMoveDown={onMoveDown} canMoveUp={canMoveUp} canMoveDown={canMoveDown} />
        </aside>
    );
}
