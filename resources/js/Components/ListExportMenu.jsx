import ListExportPdfModal from '@/Components/ListExportPdfModal';
import { buildListExportHref, resolveExportColumnKeys } from '@/utils/listExport';
import { openExport } from '@/utils/openExport';
import useClickOutside from '@/hooks/useClickOutside';
import { useRef, useState } from 'react';

export default function ListExportMenu({
    exportConfig,
    filters = {},
    visibleColumnKeys = [],
    tableColumns = [],
    columnOrder = null,
}) {
    const [open, setOpen] = useState(false);
    const [pdfOpen, setPdfOpen] = useState(false);
    const menuRef = useRef(null);

    useClickOutside(menuRef, () => setOpen(false), open);

    if (! exportConfig?.route) {
        return null;
    }

    const columnKeys = resolveExportColumnKeys(
        tableColumns,
        visibleColumnKeys,
        exportConfig.columns ?? [],
        exportConfig.pdfMaxColumns ?? 8,
        columnOrder,
    );

    const buildHref = (format) => buildListExportHref(exportConfig.route, {
        format,
        columns: columnKeys,
        filters,
    });

    return (
        <>
            <div className="relative" ref={menuRef}>
                <button
                    type="button"
                    data-tour="tour-export"
                    onClick={() => setOpen((value) => ! value)}
                    className="rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-file-export mr-1" />
                    Exportar
                    <i className="fa-solid fa-chevron-down ml-1 text-[10px]" />
                </button>

                {open && (
                    <div className="absolute right-0 z-20 mt-1 min-w-[11rem] rounded-md border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900">
                        <a
                            href={buildHref('xlsx')}
                            className="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                            onClick={(event) => {
                                setOpen(false);
                                openExport(buildHref('xlsx'), event);
                            }}
                        >
                            <i className="fa-solid fa-file-excel text-green-600" />
                            Excel (.xlsx)
                        </a>
                        <a
                            href={buildHref('csv')}
                            className="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                            onClick={(event) => {
                                setOpen(false);
                                openExport(buildHref('csv'), event);
                            }}
                        >
                            <i className="fa-solid fa-file-csv text-emerald-600" />
                            CSV
                        </a>
                        <a
                            href={buildHref('txt')}
                            className="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                            onClick={(event) => {
                                setOpen(false);
                                openExport(buildHref('txt'), event);
                            }}
                        >
                            <i className="fa-solid fa-file-lines text-gray-500" />
                            TXT
                        </a>
                        <button
                            type="button"
                            className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                            onClick={() => {
                                setOpen(false);
                                setPdfOpen(true);
                            }}
                        >
                            <i className="fa-solid fa-file-pdf text-red-600" />
                            PDF…
                        </button>
                    </div>
                )}
            </div>

            <ListExportPdfModal
                show={pdfOpen}
                onClose={() => setPdfOpen(false)}
                exportConfig={exportConfig}
                filters={filters}
                tableColumns={tableColumns}
                columnOrder={columnOrder}
                initialSelectedKeys={columnKeys}
            />
        </>
    );
}
