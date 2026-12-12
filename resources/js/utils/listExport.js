/**
 * Monta URL GET de exportação de listagem (Excel, CSV, TXT, PDF).
 */
export function buildListExportHref(routeName, { format, columns = [], filters = {}, routeParams = {} } = {}) {
    const params = new URLSearchParams();
    params.set('format', format);

    columns.forEach((column) => {
        params.append('columns[]', column);
    });

    Object.entries(filters).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
            params.set(key, String(value));
        }
    });

    return `${route(routeName, routeParams)}?${params.toString()}`;
}

/**
 * Exportação do Hub Relatórios (rota com reportId).
 */
export function buildReportHubExportHref(reportId, { format, columns = [], filters = {} } = {}) {
    const exportFilters = { ...filters };
    delete exportFilters.columns;

    return buildListExportHref('platform.report-hub.export', {
        format,
        columns,
        filters: exportFilters,
        routeParams: { reportId },
    });
}

const NON_EXPORTABLE_KEYS = new Set(['actions', 'selection']);

export function isExportableListColumn(column) {
    if (! column?.key) {
        return false;
    }

    if (column.exportable === false || NON_EXPORTABLE_KEYS.has(column.key)) {
        return false;
    }

    return true;
}

function sortKeysByOrder(keys, columnOrder) {
    if (! columnOrder?.length) {
        return keys;
    }

    const orderIndex = new Map(columnOrder.map((key, index) => [key, index]));

    return [...keys].sort((left, right) => {
        const leftIndex = orderIndex.get(left);
        const rightIndex = orderIndex.get(right);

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

/**
 * Colunas para exportação = visíveis no picker Colunas, na mesma ordem, filtradas pelo catálogo do backend.
 */
export function resolveExportColumnKeys(tableColumns, visibleKeys, exportColumns, pdfMaxColumns = 8, columnOrder = null) {
    const exportableKeys = new Set((exportColumns ?? []).map((column) => column.key));

    const orderedFromPicker = sortKeysByOrder(visibleKeys ?? [], columnOrder)
        .filter((key) => exportableKeys.has(key))
        .filter((key) => {
            const column = tableColumns?.find((col) => col.key === key);

            return ! column || isExportableListColumn(column);
        });

    if (orderedFromPicker.length > 0) {
        return orderedFromPicker;
    }

    const defaultsFromTable = (tableColumns ?? [])
        .filter(isExportableListColumn)
        .filter((column) => column.defaultVisible !== false)
        .map((column) => column.key)
        .filter((key) => exportableKeys.has(key));

    if (defaultsFromTable.length > 0) {
        return defaultsFromTable.slice(0, pdfMaxColumns);
    }

    return (exportColumns ?? []).slice(0, pdfMaxColumns).map((column) => column.key);
}

/**
 * Opções do modal PDF: colunas exportáveis alinhadas ao picker da tabela.
 */
export function resolveExportPdfColumnOptions(tableColumns, exportColumns, columnOrder = null) {
    const exportableKeys = new Set((exportColumns ?? []).map((column) => column.key));
    const labelByKey = Object.fromEntries((exportColumns ?? []).map((column) => [column.key, column.label]));

    const fromTable = sortKeysByOrder(
        (tableColumns ?? [])
            .filter(isExportableListColumn)
            .map((column) => column.key)
            .filter((key) => exportableKeys.has(key)),
        columnOrder,
    );

    if (fromTable.length > 0) {
        return fromTable.map((key) => ({ key, label: labelByKey[key] ?? key }));
    }

    return exportColumns ?? [];
}
