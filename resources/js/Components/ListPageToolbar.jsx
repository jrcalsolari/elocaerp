import ColumnPickerPanel from '@/Components/ColumnPickerPanel';
import ListExportMenu from '@/Components/ListExportMenu';
import useClickOutside from '@/hooks/useClickOutside';
import {
    defaultVisibleColumnKeys,
    loadColumnPreferences,
    orderedVisibleKeys,
    reconcileColumnPreferences,
    saveColumnPreferences,
} from '@/utils/listColumns';
import { openExport } from '@/utils/openExport';
import { useEffect, useRef, useState } from 'react';

const PINNED_FIRST = new Set(['selection']);
const PINNED_LAST = new Set(['actions']);

export default function ListPageToolbar({
    storageKey,
    columns,
    exportHref = null,
    exportConfig = null,
    exportFilters = {},
    children,
    onColumnsChange,
    onPreferencesChange,
    showColumns = true,
}) {
    const defaultKeys = defaultVisibleColumnKeys(columns);
    const columnSignature = columns.map((col) => col.key).join('|');
    const previousColumnSignatureRef = useRef(columnSignature);
    const [preferences, setPreferences] = useState(() =>
        loadColumnPreferences(storageKey, columns, defaultKeys),
    );

    useEffect(() => {
        const previousSignature = previousColumnSignatureRef.current;
        previousColumnSignatureRef.current = columnSignature;

        if (previousSignature === columnSignature) {
            return;
        }

        const previousKeys = previousSignature === '' ? [] : previousSignature.split('|');

        setPreferences((prev) => reconcileColumnPreferences(prev, columns, previousKeys, defaultKeys));
    }, [columnSignature, columns, defaultKeys]);

    const [open, setOpen] = useState(false);
    const columnsMenuRef = useRef(null);

    useClickOutside(columnsMenuRef, () => setOpen(false), open);

    const visibleKeys = orderedVisibleKeys(preferences);

    useEffect(() => {
        if (storageKey) {
            saveColumnPreferences(storageKey, preferences);
        }

        onColumnsChange?.(orderedVisibleKeys(preferences));
        onPreferencesChange?.(preferences);
    }, [preferences, storageKey, onColumnsChange, onPreferencesChange]);

    const toggleColumn = (key) => {
        setPreferences((prev) => {
            const isVisible = prev.visible.includes(key);

            if (isVisible) {
                if (prev.visible.length <= 1) {
                    return prev;
                }

                return {
                    ...prev,
                    visible: prev.visible.filter((item) => item !== key),
                };
            }

            return {
                ...prev,
                visible: [...prev.visible, key],
            };
        });
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            {children}
            {showColumns ? (
            <div className="relative" ref={columnsMenuRef} data-tour="tour-columns">
                <button
                    type="button"
                    onClick={() => setOpen((value) => ! value)}
                    className="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-table-columns mr-1" />
                    Colunas
                </button>
                {open && (
                    <div className="absolute right-0 z-20 mt-1 w-80 rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900">
                        <ColumnPickerPanel
                            columns={columns}
                            columnOrder={preferences.order}
                            visibleKeys={preferences.visible}
                            open={open}
                            onOrderChange={(order) => setPreferences((prev) => ({ ...prev, order }))}
                            onToggleColumn={toggleColumn}
                        />
                    </div>
                )}
            </div>
            ) : null}
            {exportConfig ? (
                <ListExportMenu
                    exportConfig={exportConfig}
                    filters={exportFilters}
                    visibleColumnKeys={visibleKeys}
                    tableColumns={columns}
                    columnOrder={preferences.order}
                />
            ) : exportHref ? (
                <a
                    href={exportHref}
                    data-tour="tour-export"
                    className="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                    onClick={(event) => openExport(exportHref, event)}
                >
                    <i className="fa-solid fa-file-csv mr-1" />
                    Exportar CSV
                </a>
            ) : null}
        </div>
    );
}

export function filterColumns(columns, visibleKeys) {
    const visibleSet = new Set(visibleKeys);
    const orderIndex = new Map(visibleKeys.map((key, index) => [key, index]));

    return columns
        .filter((col) => col.alwaysVisible || visibleSet.has(col.key))
        .sort((left, right) => {
            if (PINNED_FIRST.has(left.key) && ! PINNED_FIRST.has(right.key)) {
                return -1;
            }

            if (PINNED_FIRST.has(right.key) && ! PINNED_FIRST.has(left.key)) {
                return 1;
            }

            if (PINNED_LAST.has(left.key) && ! PINNED_LAST.has(right.key)) {
                return 1;
            }

            if (PINNED_LAST.has(right.key) && ! PINNED_LAST.has(left.key)) {
                return -1;
            }

            const leftIndex = orderIndex.get(left.key);
            const rightIndex = orderIndex.get(right.key);

            if (leftIndex !== undefined && rightIndex !== undefined) {
                return leftIndex - rightIndex;
            }

            if (leftIndex !== undefined) {
                return -1;
            }

            if (rightIndex !== undefined) {
                return 1;
            }

            return 0;
        });
}
