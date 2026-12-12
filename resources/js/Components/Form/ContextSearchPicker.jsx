import DataTable from '@/Components/DataTable';
import ListPageHeader from '@/Components/ListPageHeader';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';

/**
 * Shell reutilizável para fluxos Picker → Summary (devolução venda, retorno locação, etc.).
 */
export default function ContextSearchPicker({
    fetchRoute,
    columns,
    searchPlaceholder = 'Buscar...',
    tqlSchema = [],
    fieldLabels = {},
    initialFilters = {},
    onSelect,
    fullscreen = false,
    loadingMessage = 'Carregando…',
    errorMessage = 'Não foi possível buscar registros.',
    emptyState = {
        title: 'Nenhum registro encontrado',
        description: 'Ajuste a busca ou os filtros.',
    },
}) {
    const [search, setSearch] = useState(initialFilters.search ?? '');
    const [tql, setTql] = useState(initialFilters.tql ?? '');
    const [sort, setSort] = useState(initialFilters.sort ?? 'created_at');
    const [direction, setDirection] = useState(initialFilters.direction ?? 'desc');
    const [page, setPage] = useState(initialFilters.page ?? 1);
    const [perPage, setPerPage] = useState(initialFilters.per_page ?? 10);
    const [results, setResults] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const fetchResults = useCallback(async (overrides = {}) => {
        setLoading(true);
        setError('');

        const params = {
            search: overrides.search ?? search,
            tql: overrides.tql ?? tql,
            sort: overrides.sort ?? sort,
            direction: overrides.direction ?? direction,
            page: overrides.page ?? page,
            per_page: overrides.per_page ?? perPage,
        };

        try {
            const { data } = await axios.get(fetchRoute, { params });
            setResults(data);
            setSearch(params.search);
            setTql(params.tql);
            setSort(params.sort);
            setDirection(params.direction);
            setPage(data.current_page ?? params.page);
            setPerPage(data.per_page ?? params.per_page);
        } catch {
            setError(errorMessage);
            setResults({ data: [], links: [], total: 0 });
        } finally {
            setLoading(false);
        }
    }, [direction, errorMessage, fetchRoute, page, perPage, search, sort, tql]);

    useEffect(() => {
        fetchResults({ page: 1 });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const handleApply = () => {
        fetchResults({ page: 1 });
    };

    const handleSort = (column) => {
        const nextDirection = sort === column && direction === 'asc' ? 'desc' : 'asc';
        fetchResults({ sort: column, direction: nextDirection, page: 1 });
    };

    const handlePageChange = (nextPage) => {
        fetchResults({ page: Number(nextPage) });
    };

    const handlePerPageChange = (nextPerPage) => {
        fetchResults({ per_page: nextPerPage, page: 1 });
    };

    return (
        <div className={fullscreen ? 'flex min-h-0 flex-1 flex-col gap-3' : 'space-y-3'}>
            <ListPageHeader
                search={search}
                onSearchChange={setSearch}
                onApply={handleApply}
                searchPlaceholder={searchPlaceholder}
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                tql={tql}
                onTqlChange={setTql}
            />

            {error && <p className="text-sm text-red-600">{error}</p>}

            {loading && !results ? (
                <p className="text-sm text-gray-500">{loadingMessage}</p>
            ) : (
                <div className={fullscreen ? 'min-h-0 flex-1 overflow-auto' : undefined}>
                    <DataTable
                        columns={columns}
                        paginator={results}
                        sort={sort}
                        direction={direction}
                        onSort={handleSort}
                        onPageChange={handlePageChange}
                        onPerPageChange={handlePerPageChange}
                        onRowClick={onSelect}
                        emptyState={emptyState}
                    />
                </div>
            )}
        </div>
    );
}
