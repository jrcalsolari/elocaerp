import TextInput from '@/Components/TextInput';
import { useEffect, useMemo, useState } from 'react';

export const OPERATIONAL_ITEM_PAGE_SIZE = 20;

function itemHaystack(item) {
    return [item.product_name, item.name, item.sku, item.asset_label]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
}

export default function PagedOperationalItems({
    items = [],
    resetKey = null,
    scopeLabel = 'lançamento',
    searchPlaceholder = 'Buscar equipamento, SKU ou série...',
    children,
}) {
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const windowed = items.length > OPERATIONAL_ITEM_PAGE_SIZE;

    useEffect(() => {
        setQuery('');
        setPage(1);
    }, [resetKey]);

    const filtered = useMemo(() => {
        const term = query.trim().toLowerCase();

        return items
            .map((item, index) => ({ item, index }))
            .filter(({ item }) => term === '' || itemHaystack(item).includes(term));
    }, [items, query]);

    const pageCount = Math.max(1, Math.ceil(filtered.length / OPERATIONAL_ITEM_PAGE_SIZE));
    const safePage = Math.min(page, pageCount);
    const start = (safePage - 1) * OPERATIONAL_ITEM_PAGE_SIZE;
    const visible = windowed ? filtered.slice(start, start + OPERATIONAL_ITEM_PAGE_SIZE) : filtered;

    useEffect(() => {
        if (page > pageCount) {
            setPage(pageCount);
        }
    }, [page, pageCount]);

    return (
        <>
            {windowed && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                    <TextInput
                        value={query}
                        onChange={(event) => {
                            setQuery(event.target.value);
                            setPage(1);
                        }}
                        placeholder={searchPlaceholder}
                        className="block w-full max-w-sm"
                        aria-label="Buscar na lista de itens"
                    />
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                        {filtered.length === 0
                            ? 'Nenhum item nesta busca.'
                            : `${start + 1}–${Math.min(start + visible.length, filtered.length)} de ${filtered.length}.`}
                        {' '}
                        {query.trim() === ''
                            ? `Os itens fora desta página continuam neste ${scopeLabel}.`
                            : `A busca só filtra a tela. O ${scopeLabel} mantém os itens que não aparecem.`}
                    </p>
                </div>
            )}

            {windowed && filtered.length === 0 ? (
                <p className="px-4 py-6 text-sm text-gray-500">Nenhum equipamento encontrado nesta busca.</p>
            ) : (
                <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                    {visible.map(({ item, index }) => children(item, index))}
                </ul>
            )}

            {windowed && pageCount > 1 && (
                <div className="flex items-center justify-end gap-3 border-t border-gray-100 px-4 py-2 dark:border-gray-800">
                    <button
                        type="button"
                        className="text-sm text-indigo-600 disabled:text-gray-300"
                        disabled={safePage <= 1}
                        onClick={() => setPage(safePage - 1)}
                    >
                        Anterior
                    </button>
                    <span className="text-xs tabular-nums text-gray-500">{safePage} / {pageCount}</span>
                    <button
                        type="button"
                        className="text-sm text-indigo-600 disabled:text-gray-300"
                        disabled={safePage >= pageCount}
                        onClick={() => setPage(safePage + 1)}
                    >
                        Próxima
                    </button>
                </div>
            )}
        </>
    );
}
