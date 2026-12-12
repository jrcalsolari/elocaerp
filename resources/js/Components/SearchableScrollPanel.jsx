import { useEffect, useMemo, useState } from 'react';

/**
 * Painel com campo de pesquisa e lista com altura limitada + scroll.
 * Usado em seletores de colunas e menus de adicionar filtro.
 */
export default function SearchableScrollPanel({
    items = [],
    getLabel = (item) => item.label ?? String(item),
    getKey = (item, index) => item.key ?? item.id ?? index,
    searchPlaceholder = 'Pesquisar...',
    maxHeightClass = 'max-h-60',
    emptyMessage = 'Nenhum resultado.',
    open = true,
    onQueryChange,
    children,
}) {
    const [query, setQuery] = useState('');

    useEffect(() => {
        if (!open) {
            setQuery('');
        }
    }, [open]);

    useEffect(() => {
        onQueryChange?.(query.trim() !== '');
    }, [query, onQueryChange]);

    const filteredItems = useMemo(() => {
        const normalized = query.trim().toLowerCase();
        if (!normalized) {
            return items;
        }

        return items.filter((item) =>
            getLabel(item).toLowerCase().includes(normalized),
        );
    }, [items, query, getLabel]);

    return (
        <div className="flex flex-col">
            <div className="border-b border-gray-100 p-2 dark:border-gray-700">
                <input
                    type="search"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder={searchPlaceholder}
                    className="w-full rounded-md border border-gray-300 px-2.5 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                    autoFocus
                />
            </div>
            <div className={`overflow-y-auto ${maxHeightClass}`}>
                {filteredItems.length === 0 ? (
                    <p className="px-3 py-4 text-center text-sm text-gray-400">{emptyMessage}</p>
                ) : (
                    children(filteredItems)
                )}
            </div>
        </div>
    );
}
