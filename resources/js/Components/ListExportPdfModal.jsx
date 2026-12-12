import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { buildListExportHref, resolveExportPdfColumnOptions } from '@/utils/listExport';
import { openExport } from '@/utils/openExport';
import { NESTED_WORKSPACE_DIALOG_Z_INDEX } from '@/utils/modalZIndex';
import { useEffect, useMemo, useState } from 'react';

export default function ListExportPdfModal({
    show,
    onClose,
    exportConfig,
    filters = {},
    tableColumns = [],
    columnOrder = null,
    initialSelectedKeys = [],
    buildDownloadHref = null,
    zIndex = NESTED_WORKSPACE_DIALOG_Z_INDEX,
}) {
    const pdfMaxColumns = exportConfig?.pdfMaxColumns ?? 8;
    const columns = useMemo(
        () => resolveExportPdfColumnOptions(tableColumns, exportConfig?.columns ?? [], columnOrder),
        [tableColumns, exportConfig, columnOrder],
    );
    const [selected, setSelected] = useState([]);

    useEffect(() => {
        if (! show) {
            return;
        }

        const available = columns.map((column) => column.key);
        const seeded = initialSelectedKeys.filter((key) => available.includes(key)).slice(0, pdfMaxColumns);

        setSelected(seeded.length > 0 ? seeded : available.slice(0, pdfMaxColumns));
    }, [show, columns, initialSelectedKeys, pdfMaxColumns]);

    const downloadHref = useMemo(() => {
        if (selected.length === 0) {
            return null;
        }

        if (typeof buildDownloadHref === 'function') {
            return buildDownloadHref(selected);
        }

        if (! exportConfig?.route) {
            return null;
        }

        return buildListExportHref(exportConfig.route, {
            format: 'pdf',
            columns: selected,
            filters,
            routeParams: exportConfig.routeParams ?? {},
        });
    }, [buildDownloadHref, exportConfig, selected, filters]);

    const toggleColumn = (key) => {
        setSelected((current) => {
            if (current.includes(key)) {
                return current.filter((item) => item !== key);
            }

            if (current.length >= pdfMaxColumns) {
                return current;
            }

            return [...current, key];
        });
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="md" zIndex={zIndex} usePortal>
            <div className="p-6">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Exportar PDF</h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    Colunas visíveis na listagem pré-selecionadas. Ajuste até {pdfMaxColumns} colunas (A4 paisagem).
                </p>
                <p className="mt-2 text-xs font-medium text-indigo-600 dark:text-indigo-400">
                    {selected.length} / {pdfMaxColumns} colunas
                </p>

                <div className="mt-4 max-h-64 space-y-1 overflow-y-auto rounded-md border border-gray-200 p-2 dark:border-gray-700">
                    {columns.map((column) => {
                        const checked = selected.includes(column.key);
                        const disabled = ! checked && selected.length >= pdfMaxColumns;

                        return (
                            <label
                                key={column.key}
                                className={`flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm ${
                                    disabled ? 'cursor-not-allowed opacity-50' : 'hover:bg-gray-50 dark:hover:bg-gray-800'
                                }`}
                            >
                                <input
                                    type="checkbox"
                                    checked={checked}
                                    disabled={disabled}
                                    onChange={() => toggleColumn(column.key)}
                                />
                                <span>{column.label}</span>
                            </label>
                        );
                    })}
                </div>

                <div className="mt-6 flex justify-end gap-2">
                    <SecondaryButton type="button" onClick={onClose}>
                        Cancelar
                    </SecondaryButton>
                    {downloadHref ? (
                        <a href={downloadHref} onClick={(event) => { onClose(); openExport(downloadHref, event); }}>
                            <PrimaryButton type="button" icon="file-pdf">
                                Baixar PDF
                            </PrimaryButton>
                        </a>
                    ) : (
                        <PrimaryButton type="button" disabled icon="file-pdf">
                            Baixar PDF
                        </PrimaryButton>
                    )}
                </div>
            </div>
        </Modal>
    );
}
