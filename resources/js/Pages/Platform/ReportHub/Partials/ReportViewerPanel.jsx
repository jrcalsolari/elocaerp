import DataTable from '@/Components/DataTable';
import ListPageHeader from '@/Components/ListPageHeader';
import ReportExportMenu from '@/Components/ReportExportMenu';
import SecondaryButton from '@/Components/SecondaryButton';
import { filterColumns } from '@/Components/ListPageToolbar';
import { absoluteRoute, STUDIO_PRINT_PREVIEW_Z_INDEX, usePrintPreview } from '@/Components/PrintPreviewModal';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { loadVisibleColumnKeys, reportDefaultVisibleColumnKeys } from '@/utils/listColumns';
import ReportQuickDateFilters from '@/Pages/Platform/ReportHub/Partials/ReportQuickDateFilters';
import { saveReportLastFilters } from '@/utils/reportHubStorage';
import { useCallback, useEffect, useMemo, useState } from 'react';

function formatTotalLabel(key) {
    const labels = {
        count: 'Registros',
        total_value: 'Valor total',
        total_cost: 'Custo total',
        total_profit: 'Lucro',
        entries: 'Entradas',
        exits: 'Saídas',
        balance: 'Saldo',
        total_amount: 'Valor',
        total_paid: 'Pago',
        total_commission: 'Comissão',
        revenue: 'Receitas',
        expense: 'Despesas',
        result: 'Resultado',
    };

    return labels[key] ?? key;
}

function formatFooterTotals(totals = {}) {
    const parts = Object.entries(totals)
        .filter(([, value]) => value !== null && value !== undefined && value !== '')
        .map(([key, value]) => `${formatTotalLabel(key)}: ${value}`);

    return parts.join(' · ');
}

export default function ReportViewerPanel({
    report,
    filters = {},
    reportId,
    hubLabel = '',
    tqlSchema = null,
    fieldLabels = {},
    filterPresetKey = null,
    searchFilterKey = null,
    searchPlaceholder = 'Buscar...',
    pdfMaxColumns = 8,
    filterKind = 'none',
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const storageKey = reportId ? `report-columns-v2:${reportId}` : null;
    const allColumns = Array.isArray(report?.allColumns)
        ? report.allColumns
        : (Array.isArray(report?.columns) ? report.columns : []);
    const meta = report?.meta ?? {};

    const [visibleColumns, setVisibleColumns] = useState(() =>
        storageKey
            ? loadVisibleColumnKeys(storageKey, allColumns, reportDefaultVisibleColumnKeys(allColumns))
            : reportDefaultVisibleColumnKeys(allColumns),
    );

    const [search, setSearch] = useState(() => (
        searchFilterKey ? (filters[searchFilterKey] ?? '') : ''
    ));
    const [tql, setTql] = useState(() => filters.tql ?? '');
    const [dateFrom, setDateFrom] = useState(() => filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(() => filters.date_to ?? '');
    const [birthMonth, setBirthMonth] = useState(() => (
        filters.birth_month != null && filters.birth_month !== ''
            ? String(filters.birth_month)
            : String(new Date().getMonth() + 1)
    ));
    const [sort, setSort] = useState(() => filters.sort ?? null);
    const [direction, setDirection] = useState(() => filters.direction ?? 'asc');

    const defaultVisibleKeys = useMemo(
        () => reportDefaultVisibleColumnKeys(allColumns),
        [allColumns],
    );

    const columnSignature = useMemo(
        () => allColumns.map((col) => col.key).join('|'),
        [allColumns],
    );

    useEffect(() => {
        setDateFrom(filters.date_from ?? '');
        setDateTo(filters.date_to ?? '');
        if (filters.birth_month != null && filters.birth_month !== '') {
            setBirthMonth(String(filters.birth_month));
        }
    }, [filters.date_from, filters.date_to, filters.birth_month]);

    useEffect(() => {
        setTql(filters.tql ?? '');
        setSort(filters.sort ?? null);
        setDirection(filters.direction ?? 'asc');
        if (searchFilterKey) {
            setSearch(filters[searchFilterKey] ?? '');
        }
    }, [reportId, filters.tql, filters, searchFilterKey]);

    useEffect(() => {
        if (!reportId || allColumns.length === 0) {
            return;
        }

        setVisibleColumns(
            storageKey
                ? loadVisibleColumnKeys(storageKey, allColumns, defaultVisibleKeys)
                : defaultVisibleKeys,
        );
    }, [reportId, storageKey, columnSignature, allColumns, defaultVisibleKeys]);

    const displayColumns = useMemo(() => {
        if (!storageKey) {
            return allColumns;
        }

        const filtered = filterColumns(allColumns, visibleColumns);

        if (filtered.length === 0 && allColumns.length > 0) {
            return filterColumns(allColumns, defaultVisibleKeys);
        }

        return filtered;
    }, [allColumns, defaultVisibleKeys, storageKey, visibleColumns]);

    const tableColumns = useMemo(
        () => displayColumns.map((col) => ({
            key: col.key,
            label: col.label,
            sortable: col.sortable !== false,
            render: (row) => row[col.key] ?? '—',
        })),
        [displayColumns],
    );

    const exportFilters = useMemo(() => ({
        ...filters,
        date_from: dateFrom,
        date_to: dateTo,
        birth_month: birthMonth,
        tql,
        ...(searchFilterKey ? { [searchFilterKey]: search } : {}),
        columns: visibleColumns.join(','),
        sort: sort ?? undefined,
        direction: sort ? direction : undefined,
    }), [filters, birthMonth, dateFrom, dateTo, direction, search, searchFilterKey, sort, tql, visibleColumns]);

    const filterSnapshot = useMemo(() => ({
        date_from: dateFrom,
        date_to: dateTo,
        birth_month: birthMonth,
        tql,
        ...(searchFilterKey ? { [searchFilterKey]: search } : {}),
    }), [birthMonth, dateFrom, dateTo, search, searchFilterKey, tql]);

    const applyFilters = useCallback((extra = {}) => {
        const nextTql = extra.tql ?? tql;
        const nextSearch = searchFilterKey
            ? (extra[searchFilterKey] ?? search)
            : search;
        const nextDateFrom = extra.date_from ?? dateFrom;
        const nextDateTo = extra.date_to ?? dateTo;
        const nextBirthMonth = extra.birth_month ?? birthMonth;

        if (extra.tql !== undefined) {
            setTql(nextTql);
        }
        if (searchFilterKey && extra[searchFilterKey] !== undefined) {
            setSearch(nextSearch);
        }
        if (extra.date_from !== undefined) {
            setDateFrom(nextDateFrom);
        }
        if (extra.date_to !== undefined) {
            setDateTo(nextDateTo);
        }
        if (extra.birth_month !== undefined) {
            setBirthMonth(String(nextBirthMonth));
        }

        const nextSort = extra.sort !== undefined ? extra.sort : sort;
        const nextDirection = extra.direction ?? direction;
        if (extra.sort !== undefined) {
            setSort(extra.sort);
            setDirection(nextDirection);
        }

        const payload = {
            date_from: nextDateFrom,
            date_to: nextDateTo,
            birth_month: nextBirthMonth,
            tql: nextTql,
            columns: visibleColumns.join(','),
            ...(nextSort ? { sort: nextSort, direction: nextDirection } : {}),
            ...(searchFilterKey ? { [searchFilterKey]: nextSearch } : {}),
        };

        saveReportLastFilters(reportId, payload);

        reloadModalProps({
            _modal: 'report',
            _record: reportId,
            ...payload,
        }, ['modalProps']);
    }, [birthMonth, dateFrom, dateTo, direction, reportId, search, searchFilterKey, sort, tql, visibleColumns]);

    const handleSort = useCallback((columnKey) => {
        const nextDirection = sort === columnKey && direction === 'asc' ? 'desc' : 'asc';
        applyFilters({ sort: columnKey, direction: nextDirection });
    }, [applyFilters, direction, sort]);

    const applyQuickDates = useCallback((patch) => {
        applyFilters(patch);
    }, [applyFilters]);

    const handleApply = useCallback((snapshot) => {
        if (snapshot && typeof snapshot === 'object') {
            applyFilters(snapshot);
            return;
        }

        applyFilters();
    }, [applyFilters]);

    const handlePrint = () => {
        openPrintPreview(
            absoluteRoute('platform.report-hub.print', {
                reportId,
                ...exportFilters,
            }),
            report?.label ?? 'Relatório',
            { zIndex: STUDIO_PRINT_PREVIEW_Z_INDEX },
        );
    };

    const rows = report?.rows ?? [];
    const totals = report?.totals ?? {};
    const footerLine = formatFooterTotals(totals);

    return (
        <div className="flex h-full min-h-0 flex-col gap-3 overflow-hidden">
            <div className="shrink-0 -mx-1 border-b border-slate-200/80 bg-slate-50 px-1 pb-3 pt-0 dark:border-slate-800 dark:bg-slate-950">
                <ListPageHeader
                    leading={(
                        <ReportQuickDateFilters
                            filterKind={filterKind}
                            dateFrom={dateFrom}
                            dateTo={dateTo}
                            birthMonth={birthMonth}
                            onDateFromChange={(value) => applyQuickDates({ date_from: value })}
                            onDateToChange={(value) => applyQuickDates({ date_to: value })}
                            onBirthMonthChange={(value) => applyQuickDates({ birth_month: value })}
                        />
                    )}
                    search={search}
                    onSearchChange={setSearch}
                    onApply={handleApply}
                    showSearch={Boolean(searchFilterKey)}
                    searchPlaceholder={searchPlaceholder}
                    tqlSchema={tqlSchema}
                    fieldLabels={fieldLabels}
                    tql={tql}
                    onTqlChange={setTql}
                    useFilterPresets={Boolean(tqlSchema && filterPresetKey)}
                    filterPresetKey={filterPresetKey}
                    filterSnapshot={filterSnapshot}
                    columns={allColumns}
                    storageKey={storageKey}
                    onColumnsChange={setVisibleColumns}
                    actions={(
                        <div className="flex items-center gap-2">
                            <ReportExportMenu
                                reportId={reportId}
                                filters={exportFilters}
                                title={report?.label ?? 'Relatório'}
                                tableColumns={allColumns}
                                visibleColumnKeys={visibleColumns}
                                allColumns={allColumns}
                                pdfMaxColumns={pdfMaxColumns}
                            />
                            <SecondaryButton type="button" onClick={handlePrint}>
                                Imprimir
                            </SecondaryButton>
                        </div>
                    )}
                />
            </div>

            {meta.truncated && (
                <p className="shrink-0 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100">
                    Mostrando {meta.displayedRows ?? rows.length} de {meta.totalRows ?? rows.length} registros.
                    {' '}
                    Exportar ou imprimir inclui o conjunto completo (até o limite do servidor).
                </p>
            )}

            <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                <DataTable
                    scrollBody
                    columns={tableColumns}
                    sort={sort}
                    direction={direction}
                    onSort={handleSort}
                    paginator={{ data: rows }}
                    emptyState={{
                        title: 'Nenhum registro',
                        description: 'Nenhum registro encontrado para os filtros informados.',
                    }}
                />
            </div>

            {(footerLine || hubLabel) && (
                <div className="shrink-0 border-t border-slate-200 pt-2 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
                    {hubLabel && report?.label ? (
                        <span className="font-medium text-slate-800 dark:text-slate-200">
                            {hubLabel}
                            {' · '}
                            {report.label}
                        </span>
                    ) : null}
                    {footerLine ? (
                        <span className={hubLabel ? ' ml-2' : ''}>{footerLine}</span>
                    ) : null}
                </div>
            )}
        </div>
    );
}
