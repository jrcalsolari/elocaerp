import Icon from '@/Components/Icon';
import { buildPath, previewValue, TYPE_BADGES, valueType } from '@/utils/inboundMapping';
import { useMemo, useState } from 'react';

export const INBOUND_DRAG_TYPE = 'application/x-inbound-path';

/**
 * Árvore do payload de amostra: cada folha pode ser arrastada até um campo do destino (ou clicada para ligar
 * ao campo selecionado). Listas de objetos aparecem com o selo [*] e podem virar uma tabela filha.
 */
export default function JsonTreeView({ payload, mappedPaths = new Set(), onPick, pickHint = null }) {
    const [query, setQuery] = useState('');
    const normalizedQuery = query.trim().toLowerCase();

    if (payload == null) {
        return null;
    }

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="relative shrink-0">
                <Icon name="magnifying-glass" className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-gray-400" />
                <input
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder="Buscar campo recebido…"
                    className="w-full rounded-lg border border-gray-200 bg-white py-2 pl-8 pr-3 text-sm placeholder:text-gray-400 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100"
                />
            </div>
            {pickHint && (
                <p className="mt-2 shrink-0 rounded-lg bg-indigo-50 px-3 py-1.5 text-xs text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200">
                    <Icon name="hand-pointer" className="mr-1" />
                    {pickHint}
                </p>
            )}
            <div className="mt-2 min-h-0 flex-1 overflow-y-auto pr-1 font-mono text-[13px]">
                <TreeNode
                    name="payload"
                    value={payload}
                    keys={[]}
                    depth={0}
                    query={normalizedQuery}
                    mappedPaths={mappedPaths}
                    onPick={onPick}
                    defaultOpen
                />
            </div>
        </div>
    );
}

function matches(name, value, query) {
    if (!query) {
        return true;
    }

    if (String(name).toLowerCase().includes(query)) {
        return true;
    }

    if (value && typeof value === 'object') {
        return Object.entries(value).some(([key, child]) => matches(key, child, query));
    }

    return String(value ?? '').toLowerCase().includes(query);
}

function TreeNode({ name, value, keys, depth, query, mappedPaths, onPick, defaultOpen = false, insideList = false }) {
    const type = valueType(value);
    const isContainer = type === 'object' || type === 'array';
    const [open, setOpen] = useState(defaultOpen || depth < 2);
    const path = buildPath(keys);
    const listPath = type === 'array' ? `${path}[*]` : null;
    const isListOfObjects = type === 'array' && value.some((item) => item && typeof item === 'object');
    const isMapped = mappedPaths.has(path) || (listPath && mappedPaths.has(listPath));

    const children = useMemo(() => {
        if (!isContainer) {
            return [];
        }

        if (type === 'array') {
            // Mostra o primeiro elemento como modelo da lista ([*]) e os demais só como contagem.
            const first = value.find((item) => item != null);

            return first === undefined ? [] : [{ key: '*', child: first, label: `[*] · ${value.length} ${value.length === 1 ? 'item' : 'itens'}` }];
        }

        return Object.entries(value).map(([key, child]) => ({ key, child, label: key }));
    }, [isContainer, type, value]);

    if (!matches(name, value, query) && depth > 0) {
        return null;
    }

    const dragPayload = JSON.stringify({ path: listPath ?? path, isList: isListOfObjects, sample: isListOfObjects ? value.find((item) => item && typeof item === 'object') : value });
    const draggable = depth > 0 && (!isContainer || isListOfObjects);
    const badge = TYPE_BADGES[type] ?? TYPE_BADGES.string;

    const onDragStart = (event) => {
        event.dataTransfer.setData(INBOUND_DRAG_TYPE, dragPayload);
        event.dataTransfer.setData('text/plain', listPath ?? path);
        event.dataTransfer.effectAllowed = 'link';
    };

    return (
        <div>
            <div
                draggable={draggable}
                onDragStart={draggable ? onDragStart : undefined}
                onClick={() => {
                    if (isContainer && !isListOfObjects) {
                        setOpen((current) => !current);

                        return;
                    }

                    if (depth > 0) {
                        onPick?.({ path: listPath ?? path, isList: isListOfObjects, sample: isListOfObjects ? value.find((item) => item && typeof item === 'object') : value });
                    }
                }}
                className={`group flex items-center gap-1.5 rounded-md py-1 pr-2 transition ${
                    draggable ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer'
                } ${
                    isMapped
                        ? 'bg-emerald-50/80 dark:bg-emerald-950/30'
                        : 'hover:bg-indigo-50 dark:hover:bg-indigo-950/40'
                }`}
                style={{ paddingLeft: `${depth * 14 + 4}px` }}
                title={draggable ? `Arraste até um campo do destino · ${listPath ?? path}` : path}
            >
                {isContainer ? (
                    <button
                        type="button"
                        onClick={(event) => {
                            event.stopPropagation();
                            setOpen((current) => !current);
                        }}
                        className="flex h-4 w-4 shrink-0 items-center justify-center text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                        aria-label={open ? 'Recolher' : 'Expandir'}
                    >
                        <Icon name={open ? 'chevron-down' : 'chevron-right'} className="text-[10px]" />
                    </button>
                ) : (
                    <span className="flex h-4 w-4 shrink-0 items-center justify-center">
                        {draggable && <Icon name="grip-vertical" className="text-[10px] text-gray-300 group-hover:text-indigo-400 dark:text-gray-600" />}
                    </span>
                )}
                <span className={`truncate ${depth === 0 ? 'font-semibold text-gray-500 dark:text-gray-400' : 'text-gray-800 dark:text-gray-100'}`}>
                    {insideList && name === '*' ? '[*]' : name}
                </span>
                <span className={`shrink-0 rounded px-1 py-px font-sans text-[10px] font-medium ${badge.className}`}>
                    {isListOfObjects ? 'lista' : badge.label}
                </span>
                {!isContainer && (
                    <span className="ml-auto truncate pl-2 text-xs text-gray-400 dark:text-gray-500">{previewValue(value)}</span>
                )}
                {isListOfObjects && (
                    <span className="ml-auto shrink-0 pl-2 font-sans text-[11px] text-fuchsia-600 dark:text-fuchsia-300">
                        {value.length} {value.length === 1 ? 'item' : 'itens'} · arraste para itens
                    </span>
                )}
                {isMapped && <Icon name="link" className="shrink-0 text-[10px] text-emerald-500" />}
            </div>
            {isContainer && open && (
                <div>
                    {children.map(({ key, child, label }) => (
                        <TreeNode
                            key={String(key)}
                            name={type === 'array' ? label : key}
                            value={child}
                            keys={[...keys, key === '*' ? '*' : key]}
                            depth={depth + 1}
                            query={query}
                            mappedPaths={mappedPaths}
                            onPick={onPick}
                            insideList={type === 'array'}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}
