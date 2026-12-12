import ListExportPdfModal from '@/Components/ListExportPdfModal';
import { buildReportHubExportHref } from '@/utils/listExport';
import { openExport } from '@/utils/openExport';
import useClickOutside from '@/hooks/useClickOutside';
import { useCallback, useMemo, useRef, useState } from 'react';

export default function ReportExportMenu({
    reportId,
    filters = {},
    tableColumns = [],
    visibleColumnKeys = [],
    allColumns = [],
    pdfMaxColumns = 8,
    columnOrder = null,
}) {
    const [open, setOpen] = useState(false);
    const [pdfOpen, setPdfOpen] = useState(false);
    const menuRef = useRef(null);

    useClickOutside(menuRef, () => setOpen(false), open);

    const catalogColumns = allColumns.length > 0 ? allColumns : tableColumns;

    const exportConfig = useMemo(() => ({
        route: 'platform.report-hub.export',
        routeParams: { reportId },
        columns: catalogColumns,
        pdfMaxColumns,
    }), [catalogColumns, pdfMaxColumns, reportId]);

    const buildHref = useCallback((format, columns) => buildReportHubExportHref(reportId, {
        format,
        columns,
        filters,
    }), [filters, reportId]);

    const buildPdfHref = useCallback(
        (columns) => buildReportHubExportHref(reportId, { format: 'pdf', columns, filters }),
        [filters, reportId],
    );

    return (
        <>
            <div className="relative" ref={menuRef}>
                <button
                    type="button"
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
                            href={buildHref('xlsx', visibleColumnKeys)}
                            className="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                            onClick={(event) => {
                                setOpen(false);
                                openExport(buildHref('xlsx', visibleColumnKeys), event);
                            }}
                        >
                            <i className="fa-solid fa-file-excel text-green-600" />
                            Excel (.xlsx)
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
                initialSelectedKeys={visibleColumnKeys}
                buildDownloadHref={buildPdfHref}
            />
        </>
    );
}
