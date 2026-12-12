import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import LabelPrintModal from '@/Pages/Settings/ProductLabels/Partials/LabelPrintModal';
import SecondaryButton from '@/Components/SecondaryButton';
import AssetForm from '@/Pages/Assets/Partials/AssetForm';
import AssetShowPanel from '@/Pages/Assets/Partials/AssetShowPanel';
import { assetStatusBadgeToneClass, assetStatusLabel } from '@/utils/assetStatus';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { consumeLegacyWorkspaceQuery } from '@/utils/workspacePartialVisit';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';

function assetListReloadOnly() {
    return [
        'assets',
        'assetFilters',
        'assetTqlSchema',
        'assetFieldLabels',
        'assetModalProps',
        'modalProps',
        'relatedModalProps',
    ];
}

function assetRelatedReloadOnly() {
    return [
        ...assetListReloadOnly(),
    ];
}

const assetModalZIndex = 320;

export default function ProductAssetsPanel({
    product,
    assets,
    assetFilters = {},
    assetTqlSchema,
    assetFieldLabels,
    assetWarehouses = [],
    assetBranches = [],
    assetTypes = [],
    assetRequiredFields = [],
    assetCustomFieldDefinitions = [],
    assetStatusCatalog = [],
    assetModalProps = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    listReloadExtras = {},
    assetRelatedTabs = [],
    assetInitialTab = null,
    relatedModalProps = null,
    relatedTabProps = {},
}) {
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const [labelsModalOpen, setLabelsModalOpen] = useState(false);
    const [pendingShowId, setPendingShowId] = useState(null);
    const [search, setSearch] = useState(assetFilters.search || '');
    const [localTql, setLocalTql] = useState(assetFilters.tql || '');

    const reloadOnly = assetListReloadOnly();
    const isNestedInProductList = route().current() === 'products.index';

    const fetchList = useCallback(
        (overrides = {}) => {
            reloadListData(
                {
                    ...listReloadExtras,
                    tab: 'bens',
                    ...assetFilters,
                    ...overrides,
                },
                reloadOnly,
            );
        },
        [assetFilters, listReloadExtras, reloadOnly],
    );

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const sort = assetFilters.sort ?? null;
    const direction = assetFilters.direction ?? null;

    const sortBy = useCallback(
        (column) => {
            const nextDirection =
                assetFilters.sort === column && assetFilters.direction === 'asc' ? 'desc' : 'asc';

            fetchList({ sort: column, direction: nextDirection, page: 1 });
        },
        [assetFilters, fetchList],
    );

    const goToPage = useCallback(
        (page) => {
            fetchList({ page });
        },
        [fetchList],
    );

    const setPerPage = useCallback(
        (perPage) => {
            fetchList({ per_page: Number(perPage), page: 1 });
        },
        [fetchList],
    );

    const reloadAssetModal = useCallback(
        (type, recordId = null) => {
            const data = {
                ...listReloadExtras,
                tab: 'bens',
                ...(isNestedInProductList
                    ? { _asset_modal: type, _asset_record: recordId }
                    : { _modal: type, _record: recordId }),
            };

            reloadListData(data, reloadOnly);
        },
        [isNestedInProductList, listReloadExtras, reloadOnly],
    );

    const openCreate = () => {
        openModal('create');
    };

    const openEdit = (recordId) => {
        openModal('edit', recordId);
    };

    const openShow = (recordId) => {
        setPendingShowId(recordId);
        openModal('show', recordId);
        reloadAssetModal('show', recordId);
    };

    const handleCloseModal = () => {
        setPendingShowId(null);
        closeModal();
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps, selection } = useCrudListPage({
        rows: assets?.data ?? [],
        openModal: (type, id) => {
            if (type === 'edit') {
                openEdit(id);
                return;
            }

            if (type === 'show') {
                openShow(id);
            }
        },
        destroyRoute: (id) => route('products.assets.destroy', [product.id, id]),
        bulkDestroyRoute: route('products.assets.bulk-destroy', product.id),
        entityLabel: 'bem seriado',
    });

    const columns = useMemo(() => [
        {
            key: 'serial_number',
            label: 'Nº série',
            sortable: true,
            render: (row) => (
                <button
                    type="button"
                    onClick={() => openShow(row.id)}
                    className="font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                >
                    {row.serial_number}
                </button>
            ),
        },
        {
            key: 'asset_tag',
            label: 'Patrimônio',
            sortable: true,
            render: (row) => row.asset_tag || '—',
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => (
                <span className={`rounded-full px-2 py-0.5 text-xs ${assetStatusBadgeToneClass(row.status)}`}>
                    {assetStatusLabel(row.status, assetStatusCatalog)}
                </span>
            ),
        },
        {
            key: 'warehouse',
            label: 'Depósito',
            render: (row) => row.warehouse?.name ?? '—',
        },
        {
            key: 'branch',
            label: 'Filial',
            defaultVisible: false,
            render: (row) => row.branch?.name ?? '—',
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn, assetStatusCatalog]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formLookups = {
        product,
        warehouses: assetWarehouses,
        branches: assetBranches,
        assetTypes,
        requiredFields: assetRequiredFields,
        customFieldDefinitions: assetCustomFieldDefinitions,
    };

    const editRecord = modal?.type === 'edit'
        ? (assets?.data ?? []).find((row) => String(row.id) === String(modal.recordId)) ?? assetModalProps?.record ?? null
        : null;

    const createModalProps = modal?.type === 'create' ? { ...formLookups, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formLookups, record: editRecord } : null;
    const showModalProps = modal?.type === 'show' ? assetModalProps : null;
    const showTitle = showModalProps?.record?.serial_number
        ? `${showModalProps.record.serial_number} — ${product.name}`
        : `Bem — ${product.name}`;

    const selectedAssets = useMemo(
        () => (assets?.data ?? []).filter((row) => selection.ids.includes(row.id)),
        [assets?.data, selection.ids],
    );

    const bulkBar = selection.count > 0 ? (
        <div className="flex flex-wrap items-center gap-2">
            {bulkActionsBar}
            <SecondaryButton type="button" icon="print" onClick={() => setLabelsModalOpen(true)}>
                Imprimir etiquetas
            </SecondaryButton>
        </div>
    ) : bulkActionsBar;

    const refreshList = () => {
        fetchList();
    };

    useEffect(() => {
        if (!pendingShowId || !assetModalProps?.record?.id) {
            return;
        }

        if (String(assetModalProps.record.id) === String(pendingShowId)) {
            openModal('show', pendingShowId);
            setPendingShowId(null);
        }
    }, [assetModalProps?.record?.id, pendingShowId, openModal]);

    useEffect(() => {
        if (typeof window === 'undefined' || !assetModalProps?.record?.id) {
            return;
        }

        const legacy = consumeLegacyWorkspaceQuery();

        if (
            legacy?.type === 'show'
            && legacy.recordId
            && String(assetModalProps.record.id) === String(legacy.recordId)
        ) {
            openModal('show', legacy.recordId);
        }
    }, [assetModalProps?.record?.id, openModal]);

    return (
        <div className="space-y-4">
            <ListPageHeader
                search={search}
                onSearchChange={setSearch}
                onApply={applyFilters}
                tqlSchema={assetTqlSchema}
                fieldLabels={assetFieldLabels}
                tql={localTql}
                onTqlChange={setLocalTql}
                columns={columns}
                storageKey={`list-columns-assets-${product.id}`}
                onColumnsChange={setVisibleColumns}
                bulkActions={bulkBar}
                actions={
                    <ListModalOpenButton onClick={openCreate}>Novo bem</ListModalOpenButton>
                }
            />

            <DataTable
                columns={displayColumns}
                paginator={assets}
                sort={sort}
                direction={direction}
                onSort={sortBy}
                onPageChange={goToPage}
                onPerPageChange={setPerPage}
                emptyState={{
                    icon: 'barcode',
                    title: 'Nenhum bem seriado',
                    message: 'Cadastre unidades físicas com número de série para locação unitária.',
                    actionLabel: 'Novo bem',
                    onAction: openCreate,
                }}
                {...tableSelectionProps}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formLookups, record: null }}
                title="Novo bem seriado"
                size="fullscreen"
                zIndex={assetModalZIndex}
                onClose={handleCloseModal}
            >
                {(props, onClose) => (
                    <AssetForm
                        {...props}
                        onCancel={onClose}
                        onSuccess={() => {
                            handleCloseModal();
                            refreshList();
                        }}
                    />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar bem seriado"
                size="fullscreen"
                zIndex={assetModalZIndex}
                onClose={handleCloseModal}
            >
                {(props, onClose) => (
                    <AssetForm
                        {...props}
                        assetRelatedTabs={assetRelatedTabs}
                        assetInitialTab={assetInitialTab}
                        relatedModalProps={relatedModalProps}
                        relatedTabProps={relatedTabProps}
                        listReloadExtras={{
                            ...listReloadExtras,
                            tab: 'bens',
                            _asset_modal: 'edit',
                            _asset_record: props.record?.id ?? modal.recordId,
                        }}
                        relatedReloadOnly={assetRelatedReloadOnly()}
                        onCancel={onClose}
                        onSuccess={() => {
                            handleCloseModal();
                            refreshList();
                        }}
                    />
                )}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showTitle}
                size="fullscreen"
                recordKey="record"
                zIndex={assetModalZIndex}
                onClose={handleCloseModal}
            >
                {(props) => (
                    <AssetShowPanel
                        {...props}
                        product={product}
                        warehouses={assetWarehouses}
                        branches={assetBranches}
                        assetStatusCatalog={assetStatusCatalog}
                        listReloadExtras={listReloadExtras}
                    />
                )}
            </ListModalOverlay>

            <LabelPrintModal
                show={labelsModalOpen}
                sourceType="asset"
                assets={selectedAssets}
                productLabels={productLabels}
                printConfigs={printConfigs.filter((config) => config.source_type === 'asset')}
                labelFieldCatalog={labelFieldCatalog}
                onClose={() => setLabelsModalOpen(false)}
            />
        </div>
    );
}
