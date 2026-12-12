import { useCallback, useMemo, useState } from 'react';

export function useBulkSelection(rows = [], rowId = (row) => row.id) {
    const [selectedIds, setSelectedIds] = useState([]);

    const pageIds = useMemo(
        () => rows.map((row) => rowId(row)).filter((id) => id != null),
        [rows, rowId],
    );

    const toggle = useCallback((id) => {
        setSelectedIds((current) =>
            current.includes(id) ? current.filter((item) => item !== id) : [...current, id],
        );
    }, []);

    const toggleAll = useCallback(() => {
        setSelectedIds((current) => {
            const allSelected = pageIds.length > 0 && pageIds.every((id) => current.includes(id));

            if (allSelected) {
                return current.filter((id) => !pageIds.includes(id));
            }

            return [...new Set([...current, ...pageIds])];
        });
    }, [pageIds]);

    const clear = useCallback(() => {
        setSelectedIds([]);
    }, []);

    const isAllSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));
    const isIndeterminate =
        pageIds.some((id) => selectedIds.includes(id)) && !isAllSelected;

    return {
        ids: selectedIds,
        count: selectedIds.length,
        toggle,
        toggleAll,
        clear,
        isAllSelected,
        isIndeterminate,
        setIds: setSelectedIds,
    };
}
