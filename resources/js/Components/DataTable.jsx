import EmptyState from '@/Components/EmptyState';
import ListTableLoadingOverlay from '@/Components/ListTableLoadingOverlay';
import ListTableSkeleton from '@/Components/ListTableSkeleton';
import PaginationNav from '@/Components/PaginationNav';
import { LIST_PER_PAGE_OPTIONS, storePerPage } from '@/config/pagination';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { formatMoney } from '@/utils/money';
import { router, usePage } from '@inertiajs/react';
import { pluralizePt, singularizePt } from '@/utils/pluralizePt';

function formatTotalsCountLabel(count, pluralLabel = 'registros') {
    // QA2-X-010: singular pelo helper de pluralização ("1 locação", não "1 locaçõe").
    return pluralizePt(count, singularizePt(pluralLabel), String(pluralLabel));
}

function isReactElement(value) {
    return Boolean(value && typeof value === 'object' && value.$$typeof);
}

function codedValueKey(value) {
    if (value == null || value === '') {
        return null;
    }

    if (typeof value === 'object') {
        return value.id ?? value.value ?? value.key ?? null;
    }

    return value;
}

export function parseCodedLabel(value, labels) {
    if (!labels || typeof labels !== 'object') {
        return null;
    }

    const key = codedValueKey(value);

    if (key == null || labels[key] == null) {
        return null;
    }

    return labels[key];
}

function formatCellDisplay(value, column) {
    const parsed = parseCodedLabel(value, column?.labels);

    if (parsed != null) {
        return parsed;
    }

    if (value == null || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sim' : 'Não';
    }

    if (isReactElement(value)) {
        return value;
    }

    if (Array.isArray(value)) {
        return value.length > 0 ? String(value.length) : '—';
    }

    if (typeof value === 'object') {
        return value.name ?? value.label ?? value.sku ?? value.title ?? '—';
    }

    if (typeof value === 'string' && value === 'Invalid Date') {
        return '—';
    }

    return value;
}

function isPriorityColumn(column) {
    return column.key !== 'actions' && !column.money;
}

function stickyModeForColumn(column, index, columns) {
    if (column.sticky) {
        return 'always';
    }

    const firstPriorityIndex = columns.findIndex(isPriorityColumn);

    return index === firstPriorityIndex ? 'mobile' : null;
}

function stickyColumnClass(mode, { selectable = false, variant = 'cell' } = {}) {
    if (!mode) {
        return '';
    }

    if (mode === 'always') {
        const left = selectable ? 'left-10' : 'left-0';

        if (variant === 'head') {
            return `sticky z-20 bg-gray-50 shadow-[2px_0_0_0_rgba(15,23,42,0.08)] dark:bg-gray-800 dark:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] ${left}`;
        }

        if (variant === 'foot') {
            return `sticky z-10 bg-gray-50 shadow-[2px_0_0_0_rgba(15,23,42,0.08)] dark:bg-gray-800 dark:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] ${left}`;
        }

        return `sticky z-10 bg-white shadow-[2px_0_0_0_rgba(15,23,42,0.08)] group-hover:bg-gray-50 group-data-[active=true]:!bg-indigo-50 dark:bg-gray-900 dark:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] dark:group-hover:bg-gray-800/60 dark:group-data-[active=true]:!bg-indigo-950/40 ${left}`;
    }

    const left = selectable ? 'max-md:left-10' : 'max-md:left-0';

    if (variant === 'head') {
        return `max-md:sticky max-md:z-20 max-md:bg-gray-50 max-md:shadow-[2px_0_0_0_rgba(15,23,42,0.08)] dark:max-md:bg-gray-800 dark:max-md:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] ${left}`;
    }

    if (variant === 'foot') {
        return `max-md:sticky max-md:z-10 max-md:bg-gray-50 max-md:shadow-[2px_0_0_0_rgba(15,23,42,0.08)] dark:max-md:bg-gray-800 dark:max-md:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] ${left}`;
    }

    return `max-md:sticky max-md:z-10 max-md:bg-white max-md:shadow-[2px_0_0_0_rgba(15,23,42,0.08)] max-md:group-hover:bg-gray-50 max-md:group-data-[active=true]:!bg-indigo-50 dark:max-md:bg-gray-900 dark:max-md:shadow-[2px_0_0_0_rgba(0,0,0,0.35)] dark:max-md:group-hover:bg-gray-800/60 dark:max-md:group-data-[active=true]:!bg-indigo-950/40 ${left}`;
}

function stickyHeadTopClass(scrollBody, stickyMode) {
    if (!scrollBody) {
        return '';
    }

    const z = stickyMode === 'always' ? 'z-[25]' : 'z-[15]';

    return `sticky top-0 ${z} bg-gray-50 dark:bg-gray-800`;
}

function SortIndicator({ active, direction }) {
    if (!active) {
        return <i className="fa-solid fa-sort ml-1 text-[10px] opacity-40" aria-hidden />;
    }

    return (
        <i
            className={`fa-solid fa-sort-${direction === 'asc' ? 'up' : 'down'} ml-1 text-[10px] text-indigo-600 dark:text-indigo-400`}
            aria-hidden
        />
    );
}

function DataTable({
    columns,
    paginator,
    rows: rowsProp = null,
    emptyState,
    rowHref,
    onRowClick,
    className = '',
    sort = null,
    direction = null,
    onSort,
    onPageChange,
    onPerPageChange,
    selectable = false,
    selectedIds = [],
    onToggleRow,
    onToggleAll,
    rowId = (row) => row.id,
    isAllSelected = false,
    isIndeterminate = false,
    columnTotals = null,
    totalsCount = null,
    totalsCountLabel = 'registros',
    loading = false,
    activeRowId = null,
    scrollBody = false,
    pageQueryKey = 'page',
}) {
    const page = usePage();
    const rows = paginator?.data ?? rowsProp ?? [];
    const links = paginator?.links ?? [];
    const useClientPagination = typeof onPageChange === 'function';
    const selectedSet = new Set(selectedIds);
    const currentPerPage = Number(paginator?.per_page);
    const showPerPageSelect = Number.isFinite(currentPerPage) && currentPerPage > 0;
    const showPageLinks = links.length > 3;
    const showFooter = showPerPageSelect || showPageLinks;
    const perPageOptions = LIST_PER_PAGE_OPTIONS.includes(currentPerPage)
        ? LIST_PER_PAGE_OPTIONS
        : [...LIST_PER_PAGE_OPTIONS, currentPerPage].sort((a, b) => a - b);

    const handlePerPageChange = (nextPerPage) => {
        storePerPage(nextPerPage);

        if (typeof onPerPageChange === 'function') {
            onPerPageChange(nextPerPage);
            return;
        }

        const filters = page.props?.filters ?? {};
        reloadListData({ ...filters, per_page: nextPerPage, page: 1 });
    };

    const handleRowClick = (row, event) => {
        if (event.target.closest('a, button, input[type="checkbox"], label')) {
            return;
        }

        if (onRowClick) {
            onRowClick(row);
            return;
        }

        const href = rowHref?.(row);
        if (href) {
            router.visit(href);
        }
    };

    const handleSort = (column) => {
        if (loading || !column.sortable || typeof onSort !== 'function') {
            return;
        }

        onSort(column.key);
    };

    const clickable = Boolean(onRowClick || rowHref);
    const hasColumnTotals = Boolean(columnTotals) && rows.length > 0 && columns.some((column) => column.money && columnTotals[column.key] != null);
    const firstLabelColumnIndex = columns.findIndex((column) => column.key !== 'actions' && !column.money);
    const totalRecords = totalsCount ?? paginator?.total ?? 0;
    const showSkeleton = loading && rows.length === 0;
    const showOverlay = loading && rows.length > 0;
    const showEmpty = !showSkeleton && rows.length === 0 && !loading;
    const interactionLocked = loading ? 'pointer-events-none opacity-60' : '';

    const moneyHeaderClass = 'text-right';
    const moneyCellClass = 'text-right tabular-nums';
    const mobileCellClass = 'max-md:whitespace-nowrap';

    const rootClass = scrollBody
        ? `relative flex min-h-0 w-0 min-w-full max-w-full flex-1 flex-col overflow-hidden rounded-lg bg-white shadow dark:bg-gray-900 ${className}`
        : `relative w-0 min-w-full max-w-full overflow-x-auto rounded-lg bg-white shadow dark:bg-gray-900 ${className}`;
    const scrollWrapClass = scrollBody
        ? `table-scroll relative min-h-0 flex-1 overflow-auto${showEmpty ? ' flex flex-col' : ''}`
        : 'table-scroll relative overflow-x-auto';

    const emptyStateNode = emptyState ? (
        <EmptyState {...emptyState} />
    ) : (
        <EmptyState message="Nenhum registro encontrado com os filtros atuais." />
    );

    return (
        <div className={rootClass} data-tour="tour-table">
            {loading && (
                <div className="absolute inset-x-0 top-0 z-30 h-0.5 overflow-hidden bg-indigo-100 dark:bg-indigo-950" aria-hidden>
                    <div className="h-full w-1/3 animate-[list-loading_1.2s_ease-in-out_infinite] bg-indigo-500 dark:bg-indigo-400" />
                </div>
            )}

            <div className={scrollWrapClass} data-table-scroll>
                {showOverlay && <ListTableLoadingOverlay />}

                <table className="min-w-full divide-y divide-gray-200 max-md:w-max dark:divide-gray-700">
                    <thead className="bg-gray-50 dark:bg-gray-800" data-tour="tour-table-head">
                        <tr>
                            {selectable && (
                                <th
                                    scope="col"
                                    className={`sticky left-0 w-10 px-4 py-3 bg-gray-50 dark:bg-gray-800 ${
                                        scrollBody ? 'top-0 z-[30]' : 'z-20'
                                    }`}
                                >
                                    <input
                                        type="checkbox"
                                        checked={isAllSelected}
                                        disabled={loading}
                                        ref={(el) => {
                                            if (el) {
                                                el.indeterminate = isIndeterminate;
                                            }
                                        }}
                                        onChange={onToggleAll}
                                        aria-label="Selecionar todos da página"
                                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800"
                                    />
                                </th>
                            )}
                            {columns.map((col, columnIndex) => {
                                const sortable = col.sortable && typeof onSort === 'function';
                                const isActive = sortable && sort === col.key;
                                const stickyMode = stickyModeForColumn(col, columnIndex, columns);

                                return (
                                    <th
                                        key={col.key}
                                        scope="col"
                                        className={`px-4 py-3 text-xs font-medium text-gray-500 dark:text-gray-400 ${mobileCellClass} ${
                                            col.money ? moneyHeaderClass : 'text-left'
                                        } ${
                                            sortable ? 'select-none' : ''
                                        } ${stickyColumnClass(stickyMode, { selectable, variant: 'head' })} ${stickyHeadTopClass(scrollBody, stickyMode)} ${col.headerClassName ?? ''}`}
                                    >
                                        {sortable ? (
                                            <button
                                                type="button"
                                                onClick={() => handleSort(col)}
                                                disabled={loading}
                                                className={`${col.money ? 'ml-auto flex w-full justify-end' : 'inline-flex'} items-center gap-0.5 hover:text-gray-800 disabled:cursor-not-allowed disabled:opacity-60 dark:hover:text-gray-200`}
                                            >
                                                {col.label}
                                                <SortIndicator
                                                    active={isActive}
                                                    direction={isActive ? direction : null}
                                                />
                                            </button>
                                        ) : (
                                            col.label
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>

                    {showSkeleton ? (
                        <ListTableSkeleton columns={columns} selectable={selectable} />
                    ) : (
                        <tbody className={`divide-y divide-gray-200 dark:divide-gray-700 ${showOverlay ? 'opacity-50' : ''}`}>
                            {rows.map((row, rowIndex) => {
                                const href = rowHref?.(row);
                                const id = rowId(row);
                                const rowClickable = clickable && !loading;
                                const isActive = activeRowId != null && String(id) === String(activeRowId);

                                return (
                                    <tr
                                        key={row.id ?? JSON.stringify(row)}
                                        data-active={isActive ? 'true' : undefined}
                                        onClick={rowClickable ? (e) => handleRowClick(row, e) : undefined}
                                        className={`group ${
                                            isActive
                                                ? 'bg-indigo-50 hover:bg-indigo-50 dark:bg-indigo-950/40 dark:hover:bg-indigo-950/40'
                                                : 'hover:bg-gray-50 dark:hover:bg-gray-800/60'
                                        } ${rowClickable ? 'cursor-pointer' : ''}`}
                                    >
                                        {selectable && (
                                            <td
                                                className="sticky left-0 z-10 bg-white px-4 py-3 group-hover:bg-gray-50 group-data-[active=true]:!bg-indigo-50 dark:bg-gray-900 dark:group-hover:bg-gray-800/60 dark:group-data-[active=true]:!bg-indigo-950/40"
                                                onClick={(event) => event.stopPropagation()}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={selectedSet.has(id)}
                                                    disabled={loading}
                                                    onChange={() => onToggleRow?.(id)}
                                                    aria-label="Selecionar linha"
                                                    className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800"
                                                />
                                            </td>
                                        )}
                                        {columns.map((col, columnIndex) => (
                                            <td
                                                key={col.key}
                                                data-tour={col.key === 'actions' && rowIndex === 0 ? 'tour-row-actions' : undefined}
                                                className={`px-4 py-3 text-sm text-gray-900 dark:text-gray-100 ${mobileCellClass} ${
                                                    col.money ? moneyCellClass : ''
                                                } ${stickyColumnClass(stickyModeForColumn(col, columnIndex, columns), { selectable, variant: 'cell' })} ${col.cellClassName ?? ''}`}
                                            >
                                                {formatCellDisplay(
                                                    col.render
                                                        ? col.render(row)
                                                        : col.money
                                                            ? formatMoney(row[col.key])
                                                            : (row[col.key] ?? '—'),
                                                    col,
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                );
                            })}
                        </tbody>
                    )}

                    {hasColumnTotals && !showSkeleton && (
                        <tfoot className="border-t-2 border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800">
                            <tr>
                                {selectable && <td className="px-4 py-2.5" />}
                                {columns.map((col, index) => {
                                    const isMoney = Boolean(col.money) && columnTotals[col.key] != null;
                                    const isLabel = index === firstLabelColumnIndex;
                                    const stickyMode = stickyModeForColumn(col, index, columns);

                                    return (
                                        <td
                                            key={`total-${col.key}`}
                                            className={`px-4 py-2.5 text-sm ${mobileCellClass} ${
                                                col.money ? moneyCellClass : ''
                                            } ${stickyColumnClass(stickyMode, { selectable, variant: 'foot' })} ${col.cellClassName ?? ''}`}
                                        >
                                            {isMoney ? (
                                                <span className="font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                                    {formatMoney(columnTotals[col.key])}
                                                </span>
                                            ) : isLabel ? (
                                                <span className="font-medium text-gray-700 dark:text-gray-200">
                                                    Totais
                                                    {totalRecords > 0 ? (
                                                        <span className="ml-1 font-normal text-gray-500 dark:text-gray-400">
                                                            · {formatTotalsCountLabel(totalRecords, totalsCountLabel)}
                                                        </span>
                                                    ) : null}
                                                </span>
                                            ) : null}
                                        </td>
                                    );
                                })}
                            </tr>
                        </tfoot>
                    )}
                </table>

                {scrollBody && showEmpty && (
                    <div className="flex min-h-[10rem] flex-1 flex-col items-center justify-center p-6">
                        {emptyStateNode}
                    </div>
                )}
            </div>

            {!scrollBody && showEmpty && emptyStateNode}

            {showFooter && (
                <div className={`flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 px-4 py-3 dark:border-gray-700 ${interactionLocked}`} data-tour="tour-pagination">
                    <div className="flex flex-wrap items-center gap-3">
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            {paginator.from ?? 0}–{paginator.to ?? 0} de {paginator.total ?? rows.length}
                        </p>
                        {showPerPageSelect && (
                            <div className="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                                <label htmlFor="data-table-per-page" className="sr-only">
                                    Itens por página
                                </label>
                                <span aria-hidden="true">Exibir</span>
                                <select
                                    id="data-table-per-page"
                                    className="rounded-lg border-gray-300 py-1.5 pr-8 text-sm font-medium text-gray-700 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                                    value={currentPerPage}
                                    disabled={loading}
                                    onChange={(event) => handlePerPageChange(Number(event.target.value))}
                                    aria-label="Itens por página"
                                >
                                    {perPageOptions.map((size) => (
                                        <option key={size} value={size}>
                                            {size}
                                        </option>
                                    ))}
                                </select>
                                <span aria-hidden="true">por página</span>
                            </div>
                        )}
                    </div>
                    {showPageLinks && (
                        <PaginationNav
                            links={links}
                            pageQueryKey={pageQueryKey}
                            onPageChange={useClientPagination ? onPageChange : undefined}
                        />
                    )}
                </div>
            )}
        </div>
    );
}

export default DataTable;
export { DataTable };
