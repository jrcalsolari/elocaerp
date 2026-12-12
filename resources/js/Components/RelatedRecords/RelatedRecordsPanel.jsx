import DataTable from '@/Components/DataTable';
import FormSection from '@/Components/FormSection';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import RelatedRecordShowModal from '@/Components/RelatedRecords/RelatedRecordShowModal';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { buildRelatedRecordColumns, relatedRecordRowId } from '@/utils/relatedRecordColumns';
import { defaultVisibleColumnKeys, loadVisibleColumnKeys } from '@/utils/listColumns';
import { useCallback, useEffect, useMemo, useState } from 'react';

export default function RelatedRecordsPanel({
    tabId,
    title,
    icon = 'list',
    items,
    filters = {},
    tqlSchema = [],
    fieldLabels = {},
    profile = null,
    showType = null,
    listReloadExtras = {},
    tabParam = 'tab',
    reloadOnly = ['modalProps', 'relatedModalProps'],
    relatedModalProps = null,
    storageKey = null,
    showModalZIndex = 280,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const columnStorageKey = storageKey || `related-${tabId}-${profile || 'default'}`;

    const allColumns = useMemo(
        () => buildRelatedRecordColumns(profile, {}),
        [profile],
    );

    const [visibleColumns, setVisibleColumns] = useState([]);

    useEffect(() => {
        setVisibleColumns(
            loadVisibleColumnKeys(
                columnStorageKey,
                allColumns,
                defaultVisibleColumnKeys(allColumns),
            ),
        );
    }, [allColumns, columnStorageKey, tabId, profile]);

    useEffect(() => {
        setSearch(filters.search || '');
        setLocalTql(filters.tql || '');
    }, [filters.search, filters.tql, tabId]);

    const onlyProps = useMemo(
        () => [
            ...reloadOnly,
            `${tabId}Items`,
            `${tabId}Filters`,
            `${tabId}TqlSchema`,
            `${tabId}FieldLabels`,
            `${tabId}Show`,
            `${tabId}Profile`,
        ],
        [reloadOnly, tabId],
    );

    const fetchList = useCallback(
        (overrides = {}) => {
            reloadListData(
                {
                    ...listReloadExtras,
                    [tabParam]: tabId,
                    ...filters,
                    ...overrides,
                },
                onlyProps,
            );
        },
        [filters, listReloadExtras, onlyProps, tabId, tabParam],
    );

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const sortBy = useCallback(
        (column) => {
            const nextDirection =
                filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';

            fetchList({ sort: column, direction: nextDirection, page: 1 });
        },
        [fetchList, filters.direction, filters.sort],
    );

    const goToPage = useCallback((page) => fetchList({ page }), [fetchList]);
    const setPerPage = useCallback(
        (perPage) => fetchList({ per_page: Number(perPage), page: 1 }),
        [fetchList],
    );

    const openShow = useCallback(
        (row) => {
            if (!showType) {
                return;
            }

            reloadListData(
                {
                    ...listReloadExtras,
                    [tabParam]: tabId,
                    _related_modal: 'show',
                    _related_record: relatedRecordRowId(row, profile),
                    _related_show: showType,
                },
                onlyProps,
            );
        },
        [listReloadExtras, onlyProps, profile, showType, tabId, tabParam],
    );

    const columns = useMemo(
        () => buildRelatedRecordColumns(profile, { onOpenRow: openShow }),
        [openShow, profile],
    );

    const tableColumns = useMemo(
        () => filterColumns(columns, visibleColumns),
        [columns, visibleColumns],
    );

    const closeShowModal = useCallback(() => {
        reloadListData(
            {
                ...listReloadExtras,
                [tabParam]: tabId,
            },
            onlyProps,
        );
    }, [fetchList, listReloadExtras, onlyProps, tabId, tabParam]);

    return (
        <FormSection title={title} icon={icon} collapsible={false}>
            <div className="space-y-3">
                <ListPageHeader
                    search={search}
                    onSearchChange={setSearch}
                    onApply={applyFilters}
                    tqlSchema={tqlSchema}
                    fieldLabels={fieldLabels}
                    tql={localTql}
                    onTqlChange={setLocalTql}
                    columns={columns}
                    storageKey={columnStorageKey}
                    onColumnsChange={setVisibleColumns}
                />

                <DataTable
                    columns={tableColumns}
                    paginator={items}
                    sort={filters.sort}
                    direction={filters.direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{ title: 'Nenhum registro encontrado.' }}
                />
            </div>

            <RelatedRecordShowModal
                relatedModalProps={relatedModalProps}
                onClose={closeShowModal}
                zIndex={showModalZIndex}
            />
        </FormSection>
    );
}
