import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import LabelPrintModal from '@/Pages/Settings/ProductLabels/Partials/LabelPrintModal';
import SecondaryButton from '@/Components/SecondaryButton';
import AssetForm from '@/Pages/Assets/Partials/AssetForm';
import AssetShowPanel from '@/Pages/Assets/Partials/AssetShowPanel';
import { assetStatusBadgeToneClass, assetStatusLabel } from '@/utils/assetStatus';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

const formatDate = (value) =>
    value ? new Date(value).toLocaleDateString('pt-BR') : '—';

export default function Index({
    product,
    assets,
    filters,
    warehouses,
    branches,
    tqlSchema,
    fieldLabels,
    assetStatusCatalog = [],
    modalProps = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const [labelsModalOpen, setLabelsModalOpen] = useState(false);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(
        filters,
        ['assets', 'filters', 'tqlSchema', 'fieldLabels', 'product', 'warehouses', 'branches', 'modalProps'],
    );

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps, selection } = useCrudListPage({
        rows: assets?.data ?? [],
        openModal,
        destroyRoute: (id) => route('products.assets.destroy', [product.id, id]),
        bulkDestroyRoute: route('products.assets.bulk-destroy', product.id),
        entityLabel: 'bem seriado',
        extraActions: (row) => [
            {
                key: 'show',
                icon: 'eye',
                label: 'Detalhe',
                onClick: () => openModal('show', row.id),
            },
        ],
    });

    const columns = useMemo(() => [
        {
            key: 'serial_number',
            label: 'Nº série',
            sortable: true,
            render: (row) => (
                <button
                    type="button"
                    onClick={() => openModal('show', row.id)}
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
    ], [actionsColumn, openModal]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formLookups = { product, warehouses, branches };
    const createModalProps = modal?.type === 'create' ? { ...formLookups, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formLookups, ...modalProps } : null;
    const showModalProps = modal?.type === 'show' ? modalProps : null;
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

    return (
        <>
            <Head title={`Bens — ${product.name}`} />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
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
                }
            >
                <p className="mb-4 text-sm text-gray-500 dark:text-gray-400">
                    {product.name}{product.sku ? ` (${product.sku})` : ''}
                </p>
                <DataTable
                    loading={loading}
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
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formLookups, record: null }}
                title="Novo bem seriado"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <AssetForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar bem seriado"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <AssetForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showTitle}
                size="xl"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => <AssetShowPanel {...props} product={product} />}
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
        </>
    );
}
