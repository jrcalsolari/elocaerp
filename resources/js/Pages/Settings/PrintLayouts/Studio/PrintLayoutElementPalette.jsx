import { useMemo, useState } from 'react';
import SecondaryButton from '@/Components/SecondaryButton';
import {
    createAbsolute,
    createBanner,
    createBarcode,
    createBox,
    createColumns,
    createCustomHtml,
    createDivider,
    createImage,
    createKv,
    createList,
    createPageBreak,
    createPagenum,
    createParagraph,
    createQr,
    createSignature,
    createSpacer,
    createTable,
} from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';

const ELEMENT_ITEMS = [
    { label: 'Parágrafo', icon: 'paragraph', factory: () => createParagraph('Texto livre') },
    { label: 'Lista', icon: 'list', factory: () => createList() },
    { label: 'Box / Card', icon: 'square', factory: () => createBox() },
    { label: 'Colunas', icon: 'table-columns', factory: () => createColumns(2) },
    { label: 'Banner', icon: 'flag', factory: () => createBanner() },
    { label: 'Espaçador', icon: 'arrows-up-down', factory: () => createSpacer() },
    { label: 'Absoluto', icon: 'crosshairs', factory: () => createAbsolute() },
    { label: 'HTML custom', icon: 'code', factory: () => createCustomHtml() },
    { label: 'Campo KV', icon: 'table-columns', factory: () => createKv('Rótulo', '{{documento.numero}}') },
    { label: 'Assinatura', icon: 'signature', factory: createSignature },
    { label: 'Imagem / logo', icon: 'image', factory: () => createImage('{{empresa.logo}}') },
    { label: 'QR Code', icon: 'qrcode', factory: () => createQr('{{documento.numero}}') },
    { label: 'Código de barras', icon: 'barcode', factory: () => createBarcode('{{documento.numero}}') },
    { label: 'Linha divisória', icon: 'minus', factory: createDivider },
    { label: 'Quebra de página', icon: 'file-dashed-line', factory: createPageBreak },
    { label: 'Número de página', icon: 'hashtag', factory: () => createPagenum() },
];

export default function PrintLayoutElementPalette({
    documentTypeLabel = null,
    fieldCatalog = [],
    tableSources = [],
    onInsertPlaceholder,
    onInsertTable,
    onInsertBlock,
}) {
    const [query, setQuery] = useState('');
    const normalizedQuery = query.trim().toLowerCase();

    const groups = useMemo(() => {
        const filtered = normalizedQuery
            ? fieldCatalog.filter((field) => (
                field.key.toLowerCase().includes(normalizedQuery)
                || field.label.toLowerCase().includes(normalizedQuery)
                || field.group.toLowerCase().includes(normalizedQuery)
            ))
            : fieldCatalog;

        return filtered.reduce((acc, field) => {
            acc[field.group] ??= [];
            acc[field.group].push(field);
            return acc;
        }, {});
    }, [fieldCatalog, normalizedQuery]);

    return (
        <aside className="flex w-64 min-h-0 shrink-0 flex-col overflow-y-auto border-r border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-950">
            {documentTypeLabel && (
                <div className="mb-4 rounded border border-indigo-200 bg-indigo-50 px-2.5 py-2 dark:border-indigo-900 dark:bg-indigo-950/40">
                    <p className="text-[10px] font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">
                        Tipo do layout
                    </p>
                    <p className="mt-0.5 text-sm font-medium text-indigo-900 dark:text-indigo-100">
                        {documentTypeLabel}
                    </p>
                    <p className="mt-1 text-[11px] text-indigo-700/80 dark:text-indigo-300/80">
                        Campos e tabelas abaixo são só deste tipo.
                    </p>
                </div>
            )}

            <h3 className="text-xs font-semibold uppercase tracking-wide text-gray-500">Elementos</h3>
            <div className="mt-2 flex flex-col gap-1.5">
                {ELEMENT_ITEMS.map((item) => (
                    <SecondaryButton
                        key={item.label}
                        type="button"
                        icon={item.icon}
                        className="justify-start text-sm"
                        onClick={() => onInsertBlock?.(item.factory)}
                    >
                        {item.label}
                    </SecondaryButton>
                ))}
            </div>

            {tableSources.length > 0 && (
                <>
                    <h3 className="mt-6 text-xs font-semibold uppercase tracking-wide text-gray-500">Tabelas</h3>
                    <div className="mt-2 flex flex-col gap-1.5">
                        {tableSources.map((item) => (
                            <SecondaryButton
                                key={item.key}
                                type="button"
                                icon="table"
                                className="justify-start text-sm"
                                onClick={() => onInsertTable?.(item.key)}
                            >
                                {item.label}
                            </SecondaryButton>
                        ))}
                    </div>
                </>
            )}

            <h3 className="mt-6 text-xs font-semibold uppercase tracking-wide text-gray-500">Campos</h3>
            <input
                type="search"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
                placeholder="Buscar placeholder…"
                className="mt-2 block w-full rounded border-gray-300 text-xs dark:border-gray-700 dark:bg-gray-900"
            />
            <div className="mt-3 space-y-4">
                {Object.entries(groups).map(([group, fields]) => (
                    <div key={group}>
                        <p className="mb-1 text-xs font-medium text-gray-600 dark:text-gray-300">{group}</p>
                        <div className="flex flex-col gap-1">
                            {fields.map((field) => (
                                <button
                                    key={field.key}
                                    type="button"
                                    title={`Inserir {{${field.key}}}`}
                                    className="rounded border border-dashed border-indigo-200 bg-white px-2 py-1.5 text-left hover:bg-indigo-50 dark:border-indigo-900 dark:bg-gray-900 dark:hover:bg-indigo-950/40"
                                    onClick={() => onInsertPlaceholder?.(field.key)}
                                >
                                    <span className="block text-xs text-gray-800 dark:text-gray-100">{field.label}</span>
                                    <span className="mt-0.5 block font-mono text-[10px] text-indigo-600 dark:text-indigo-300">{`{{${field.key}}}`}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                ))}
                {Object.keys(groups).length === 0 && (
                    <p className="text-xs text-gray-400">
                        {fieldCatalog.length === 0 ? 'Nenhum campo disponível para este tipo.' : 'Nenhum placeholder encontrado.'}
                    </p>
                )}
            </div>
        </aside>
    );
}
