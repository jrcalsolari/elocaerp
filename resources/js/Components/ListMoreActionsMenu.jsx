import ActionMenu from '@/Components/ActionMenu';
import ImportWizard from '@/Components/Import/ImportWizard';
import ListExportPdfModal from '@/Components/ListExportPdfModal';
import { buildListExportHref, resolveExportColumnKeys } from '@/utils/listExport';
import { openExport } from '@/utils/openExport';
import { useState } from 'react';

/**
 * Item do menu "Mais ações" da listagem.
 *
 * @typedef {object} ListMoreAction
 * @property {string} key
 * @property {string} label
 * @property {string} [icon]
 * @property {string} [section] Agrupa itens sob um título (ex.: "Ir para").
 * @property {string} [route] Nome da rota: abre como aba do workspace.
 * @property {Function} [onClick]
 * @property {boolean} [disabled]
 * @property {string} [hint] Dica mostrada quando o item está desabilitado.
 * @property {boolean} [danger]
 */

/**
 * Um único botão "Mais ações" com tudo o que não é a ação principal da listagem (padrão do mapa de telas:
 * busca + Filtrar | Tabela/Kanban + Colunas + Mais ações + Novo). A importação e a exportação entram como seções próprias.
 */
export default function ListMoreActionsMenu({
    items = [],
    exportConfig = null,
    importConfig = null,
    exportHref = null,
    exportFilters = {},
    visibleColumnKeys = [],
    tableColumns = [],
    columnOrder = null,
}) {
    const [pdfOpen, setPdfOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const actions = (items ?? []).filter(Boolean);
    const hasExportConfig = Boolean(exportConfig?.route);
    const resolvedImport = importConfig ?? exportConfig?.import ?? null;

    if (actions.length === 0 && !hasExportConfig && !exportHref && !resolvedImport) {
        return null;
    }

    const exportColumnKeys = hasExportConfig
        ? resolveExportColumnKeys(
            tableColumns,
            visibleColumnKeys,
            exportConfig.columns ?? [],
            exportConfig.pdfMaxColumns ?? 8,
            columnOrder,
        )
        : [];

    const buildHref = (format) => buildListExportHref(exportConfig.route, {
        format,
        columns: exportColumnKeys,
        filters: exportFilters,
    });

    const exportItems = hasExportConfig
        ? [
            { key: 'export-xlsx', icon: 'file-excel', iconClass: 'text-green-600', label: 'Excel (.xlsx)', onClick: () => openExport(buildHref('xlsx')) },
            { key: 'export-csv', icon: 'file-csv', iconClass: 'text-emerald-600', label: 'CSV', onClick: () => openExport(buildHref('csv')) },
            { key: 'export-txt', icon: 'file-lines', label: 'TXT', onClick: () => openExport(buildHref('txt')) },
            { key: 'export-pdf', icon: 'file-pdf', iconClass: 'text-red-600', label: 'PDF…', onClick: () => setPdfOpen(true) },
        ]
        : exportHref
            ? [{ key: 'export-csv', icon: 'file-csv', iconClass: 'text-emerald-600', label: 'CSV', onClick: () => openExport(exportHref) }]
            : [];

    const importItems = resolvedImport
        ? [
            { key: 'import-file', icon: 'file-import', iconClass: 'text-indigo-600', label: 'Planilha ou JSON…', onClick: () => setImportOpen(true) },
            { key: 'import-template', icon: 'download', label: 'Baixar modelo', onClick: () => openExport(route('imports.template', resolvedImport.entity)) },
        ]
        : [];

    return (
        <>
            <ActionMenu
                items={[
                    ...actions,
                    ...importItems.map((item) => ({ ...item, section: 'Importar' })),
                    ...exportItems.map((item) => ({ ...item, section: 'Exportar' })),
                ]}
                triggerProps={{ 'data-tour': 'tour-more-actions' }}
            />

            {hasExportConfig ? (
                <ListExportPdfModal
                    show={pdfOpen}
                    onClose={() => setPdfOpen(false)}
                    exportConfig={exportConfig}
                    filters={exportFilters}
                    tableColumns={tableColumns}
                    columnOrder={columnOrder}
                    initialSelectedKeys={exportColumnKeys}
                />
            ) : null}

            {resolvedImport ? (
                <ImportWizard show={importOpen} onClose={() => setImportOpen(false)} config={resolvedImport} />
            ) : null}
        </>
    );
}
