import { useCallback, useEffect, useRef } from 'react';
import { readStoredPerPage, storePerPage } from '@/config/pagination';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useListLoading } from '@/hooks/useListLoading';

/**
 * Ordenação e paginação server-side via partial reload Inertia.
 */
export function useListQuery(filters = {}, only) {
    const sort = filters.sort ?? null;
    const direction = filters.direction ?? null;
    const { loading } = useListLoading(only);

    const fetchList = useCallback(
        (overrides = {}) => {
            const storedPerPage = readStoredPerPage();
            reloadListData(
                {
                    ...filters,
                    ...(storedPerPage ? { per_page: storedPerPage } : {}),
                    ...overrides,
                },
                only,
            );
        },
        [filters, only],
    );

    const sortBy = useCallback(
        (column) => {
            const nextDirection =
                filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';

            fetchList({ sort: column, direction: nextDirection, page: 1 });
        },
        [filters, fetchList],
    );

    const goToPage = useCallback(
        (page) => {
            fetchList({ page });
        },
        [fetchList],
    );

    const appliedStoredPerPage = useRef(false);

    useEffect(() => {
        if (appliedStoredPerPage.current) {
            return;
        }

        const stored = readStoredPerPage();

        if (stored && Number(filters.per_page) !== stored) {
            appliedStoredPerPage.current = true;
            fetchList({ per_page: stored });
        }
    }, [fetchList, filters.per_page]);

    const setPerPage = useCallback(
        (perPage) => {
            storePerPage(perPage);
            fetchList({ per_page: Number(perPage), page: 1 });
        },
        [fetchList],
    );

    return {
        sort,
        direction,
        sortBy,
        goToPage,
        setPerPage,
        fetchList,
        loading,
    };
}
