import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import KanbanBoard from '@/Components/Kanban/KanbanBoard';
import { useKanbanStatusMove } from '@/Components/Status/useKanbanStatusMove';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import ListPageHeader from '@/Components/ListPageHeader';
import ResizableSplit from '@/Components/ResizableSplit';
import ListViewToggle from '@/Components/ListViewToggle';
import { filterColumns } from '@/Components/ListPageToolbar';
import { defaultVisibleColumnKeys, hideEmptyColumns, loadVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { useKanbanRealtime } from '@/hooks/useKanbanRealtime';
import { storeListView, useListViewMode } from '@/hooks/useListViewMode';
import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

/**
 * Listagem padrão de módulo — reutilizada nas ondas 2–7.
 * Suporta busca, TQL, toggle de colunas, modo tabela/kanban e ações no header.
 */
export default function ModuleListPage({
    title,
    subtitle,
    columns,
    paginator,
    paginatorKey = 'items',
    data: dataProp,
    filters = {},
    listOnly = null,
    headerActions,
    moreActions = null,
    emptyTitle = 'Nenhum registro',
    emptyDescription = 'Os dados aparecerão aqui conforme o módulo for utilizado.',
    emptyActionLabel = null,
    onEmptyAction = null,
    onRowClick = null,
    search: searchEnabled = false,
    searchPlaceholder = 'Buscar...',
    tqlSchema = null,
    fieldLabels = {},
    exportHref = null,
    exportConfig = null,
    importConfig = null,
    exportFiltersExtra = null,
    listStorageKey = null,
    toolbarExtra = null,
    bulkActions = null,
    tableSelectionProps = null,
    topContent = null,
    leading = null,
    hideTable = false,
    valueSummary = null,
    columnTotals: columnTotalsProp = null,
    kanban = null,
    kanbanEnabled = false,
    renderCard = null,
    cardActions = null,
    onCardClick = null,
    cardHref = null,
    kanbanAmountKey = null,
    kanbanEntity = null,
    activeRowId = null,
    beforeTable = null,
    aside = null,
    asideLayout = 'split',
}) {
    const paginatorData = paginator ?? dataProp?.[paginatorKey] ?? dataProp;
    const listRows = paginatorData?.data ?? [];
    const listColumns = useMemo(
        () => hideEmptyColumns(columns, listRows),
        [columns, listRows],
    );
    const kanbanOn = Boolean(kanbanEnabled || kanban);
    const only = useMemo(() => {
        const base = listOnly ?? [paginatorKey, 'filters'];
        const withSummary = valueSummary ? [...base, 'valueSummary'] : base;
        const withKanban = kanbanOn ? [...withSummary, 'kanban'] : withSummary;

        return [...new Set(withKanban)];
    }, [kanbanOn, listOnly, paginatorKey, valueSummary]);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, only);
    const { view, setView } = useListViewMode(filters, fetchList, listStorageKey);
    const isKanban = kanbanOn && view === 'kanban';

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [tableMaximized, setTableMaximized] = useState(false);
    const splitAside = Boolean(aside) && asideLayout === 'grid';

    useEffect(() => {
        setLocalTql(filters.tql || '');
    }, [filters.tql]);
    const [kanbanColumns, setKanbanColumns] = useState(() => kanban?.columns ?? []);
    const [kanbanFlashId, setKanbanFlashId] = useState(null);

    useEffect(() => {
        setKanbanColumns(kanban?.columns ?? []);
    }, [kanban]);

    const handleKanbanFlash = useCallback((id) => {
        setKanbanFlashId(id);
    }, []);

    const kanbanStatusMove = useKanbanStatusMove({
        columns: kanbanColumns,
        onMoved: () => fetchList({ view: 'kanban' }),
    });

    useKanbanRealtime({
        enabled: isKanban && Boolean(kanbanEntity),
        entity: kanbanEntity,
        columns: kanbanColumns,
        setColumns: setKanbanColumns,
        amountKey: kanbanAmountKey,
        tql: filters.tql ?? localTql,
        search: filters.search ?? search,
        onFlash: handleKanbanFlash,
    });
    const [visibleColumns, setVisibleColumns] = useState(() =>
        listStorageKey
            ? loadVisibleColumnKeys(listStorageKey, listColumns, defaultVisibleColumnKeys(listColumns))
            : defaultVisibleColumnKeys(listColumns),
    );
    const listColumnSignature = listColumns.map((col) => col.key).join('|');
    const previousColumnSignatureRef = useRef(listColumnSignature);

    useEffect(() => {
        const previousSignature = previousColumnSignatureRef.current;
        previousColumnSignatureRef.current = listColumnSignature;

        if (previousSignature === listColumnSignature) {
            return;
        }

        setVisibleColumns((prev) => {
            const available = new Set(listColumns.map((col) => col.key));
            const previousKeys = previousSignature === '' ? [] : previousSignature.split('|');
            const previousSet = new Set(previousKeys);
            const defaults = defaultVisibleColumnKeys(listColumns);
            const kept = prev.filter((key) => available.has(key));
            const added = defaults.filter((key) => ! previousSet.has(key) && ! kept.includes(key));

            return [...kept, ...added];
        });
    }, [listColumnSignature, listColumns]);
    useEffect(() => {
        if (!kanbanOn) {
            return undefined;
        }

        const onKeyDown = (event) => {
            const target = event.target;
            if (target instanceof HTMLElement) {
                const tag = target.tagName;
                if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable) {
                    return;
                }
                if (target.closest('[role="dialog"], [data-tour-surface="overlay"]')) {
                    return;
                }
            }

            if (event.shiftKey && (event.key === 'V' || event.key === 'v') && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                setView(view === 'kanban' ? 'table' : 'kanban');
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [kanbanOn, setView, view]);

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const displayColumns = useMemo(
        () => (listStorageKey ? filterColumns(listColumns, visibleColumns) : listColumns),
        [listColumns, visibleColumns, listStorageKey],
    );

    const columnTotals = columnTotalsProp ?? resolveVisibleMoneyTotals(valueSummary, displayColumns);

    const viewToggle = kanbanOn ? (
        <ListViewToggle
            view={view}
            onChange={setView}
        />
    ) : null;

    const hasHeaderToolbar = searchEnabled || tqlSchema || listStorageKey || exportHref || exportConfig || importConfig || headerActions || moreActions?.length || toolbarExtra || bulkActions || leading || kanbanOn;

    const exportFilters = useMemo(
        () => ({
            search,
            tql: localTql,
            ...(exportFiltersExtra ?? {}),
        }),
        [search, localTql, exportFiltersExtra],
    );

    const handleLoadMore = (column) => {
        const current = filters.kanban_more && typeof filters.kanban_more === 'object' ? filters.kanban_more : {};
        const nextLimit = Math.max((column.items?.length ?? 0) + 20, 40);
        fetchList({
            view: 'kanban',
            kanban_more: { ...current, [column.key]: nextLimit },
        });
    };

    const handleShowInTable = (column) => {
        const tql = `status = "${column.key}"`;
        setLocalTql(tql);
        storeListView(listStorageKey, 'table');
        fetchList({ view: 'table', tql, page: 1, kanban_more: undefined });
    };

    const tablePane = (
        <>
            {beforeTable}
            <div className="w-0 min-w-full">
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={paginatorData}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    onRowClick={onRowClick}
                    activeRowId={activeRowId}
                    columnTotals={columnTotals}
                    totalsCount={valueSummary?.count}
                    totalsCountLabel={valueSummary?.count_label}
                    {...(tableSelectionProps ?? {})}
                    emptyState={{
                        icon: 'folder-open',
                        title: emptyTitle,
                        message: emptyDescription,
                        actionLabel: emptyActionLabel,
                        onAction: onEmptyAction,
                    }}
                />
            </div>
        </>
    );

    return (
        <>
            <Head title={title} />
            <AppShell
                fillMain={isKanban}
                header={
                    hasHeaderToolbar ? (
                        <ListPageHeader
                            search={search}
                            onSearchChange={setSearch}
                            onApply={applyFilters}
                            searchPlaceholder={searchPlaceholder}
                            showSearch={searchEnabled}
                            tqlSchema={tqlSchema}
                            fieldLabels={fieldLabels}
                            tql={localTql}
                            onTqlChange={setLocalTql}
                            columns={listColumns}
                            storageKey={listStorageKey}
                            exportHref={exportHref}
                            exportConfig={exportConfig}
                            importConfig={importConfig}
                            exportFilters={exportFilters}
                            onColumnsChange={setVisibleColumns}
                            hideColumnPicker={isKanban}
                            bulkActions={bulkActions}
                            leading={leading}
                            viewToggle={viewToggle}
                            loading={loading}
                            moreActions={moreActions}
                            actions={
                                <>
                                    {toolbarExtra}
                                    {headerActions}
                                </>
                            }
                        />
                    ) : null
                }
            >
                {subtitle && !isKanban && (
                    <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">{subtitle}</p>
                )}
                {!isKanban && !(splitAside && tableMaximized && !hideTable) && topContent}
                {isKanban ? (
                    <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                        <KanbanBoard
                            columns={kanbanColumns}
                            loading={loading}
                            amountKey={kanbanAmountKey}
                            entity={kanbanEntity}
                            renderCard={renderCard}
                            cardActions={cardActions}
                            cardHref={cardHref}
                            onCardClick={onCardClick ?? onRowClick}
                            onLoadMore={handleLoadMore}
                            onShowInTable={handleShowInTable}
                            onToggleView={() => setView(view === 'kanban' ? 'table' : 'kanban')}
                            flashId={kanbanFlashId}
                            onCardMove={kanbanStatusMove.onCardMove}
                        />
                        {kanbanStatusMove.element}
                    </div>
                ) : (
                    !hideTable && (
                        splitAside ? (
                            <ResizableSplit
                                storageKey={listStorageKey || title || 'module-list'}
                                maximized={tableMaximized}
                                onMaximizedChange={setTableMaximized}
                                left={tablePane}
                                right={<div className="min-w-0">{aside}</div>}
                            />
                        ) : (
                            <div className={aside ? 'flex flex-col gap-4 xl:flex-row xl:items-start' : undefined}>
                                <div className={aside ? 'min-w-0 flex-1' : 'w-0 min-w-full'}>
                                    {tablePane}
                                </div>
                                {aside}
                            </div>
                        )
                    )
                )}
            </AppShell>
        </>
    );
}
