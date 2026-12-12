import { useCallback, useEffect, useRef } from 'react';

const STORAGE_PREFIX = 'list-view-';

export function readStoredListView(storageKey) {
    if (!storageKey || typeof window === 'undefined') {
        return null;
    }

    try {
        const value = window.localStorage.getItem(`${STORAGE_PREFIX}${storageKey}`);

        return value === 'kanban' || value === 'table' ? value : null;
    } catch {
        return null;
    }
}

export function storeListView(storageKey, view) {
    if (!storageKey || typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(`${STORAGE_PREFIX}${storageKey}`, view);
    } catch {
        // ignore quota / private mode
    }
}

export function useListViewMode(filters, fetchList, storageKey) {
    const view = filters?.view === 'kanban' ? 'kanban' : 'table';
    const hydrated = useRef(false);

    useEffect(() => {
        if (hydrated.current || !storageKey) {
            return;
        }

        hydrated.current = true;
        const stored = readStoredListView(storageKey);

        if (stored && stored !== view) {
            fetchList({ view: stored, page: 1, kanban_more: undefined });
        }
    }, [fetchList, storageKey, view]);

    const setView = useCallback(
        (nextView) => {
            const resolved = nextView === 'kanban' ? 'kanban' : 'table';
            storeListView(storageKey, resolved);
            fetchList({ view: resolved, page: 1, kanban_more: undefined });
        },
        [fetchList, storageKey],
    );

    return { view, setView };
}
