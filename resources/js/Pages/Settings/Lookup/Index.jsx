import CostCenterListAssistant from '@/Components/Ai/CostCenterListAssistant';
import LookupListAssistant from '@/Components/Ai/LookupListAssistant';
import ProductUnitListAssistant from '@/Components/Ai/ProductUnitListAssistant';
import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import LookupForm from '@/Pages/Settings/Lookup/Partials/LookupForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { resolveEmptyEntityMessage, resolveEmptyEntityTitle, resolveNewEntityLabel } from '@/utils/newEntityLabel';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

const LOOKUP_EMPTY_ICONS = {
    'settings.partner-origins.store': 'bullhorn',
    'settings.partner-classifications.store': 'layer-group',
    'settings.sales-channels.store': 'store',
    'settings.contact-types.store': 'address-book',
    'settings.address-types.store': 'map-location-dot',
    'settings.product-units.store': 'ruler',
    'settings.cost-centers.store': 'sitemap',
};

export default function Index({
    title,
    entityLabel,
    items,
    filters,
    fields,
    routes,
    tqlSchema = null,
    fieldLabels = {},
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['items', 'filters', 'modalProps']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: routes.destroy ? (id) => route(routes.destroy, id) : undefined,
        bulkDestroyRoute: routes.bulkDestroy ? route(routes.bulkDestroy) : undefined,
        entityLabel,
    });

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const sortableKeys = ['name', 'code', 'active', 'is_primary', 'created_at'];

    const columns = useMemo(
        () => [
            ...fields.map((f) => ({
                key: f.key,
                label: f.label,
                sortable: sortableKeys.includes(f.key),
                ...(f.type === 'boolean'
                    ? {
                        render: (row) => (row[f.key] ? 'Sim' : 'Não'),
                    }
                    : {}),
            })),
            {
                key: 'active',
                label: 'Ativo',
                sortable: true,
                render: (row) => (row.active ? 'Sim' : 'Não'),
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) =>
                    formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, fields],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const lookupModalBase = { fields, routes };
    const createModalProps = { ...lookupModalBase, record: null };
    const editModalProps = modal?.type === 'edit' && modalProps
        ? { ...lookupModalBase, ...modalProps }
        : null;
    const emptyIcon = LOOKUP_EMPTY_ICONS[routes.store] ?? 'list';

    return (
        <>
            <Head title={title} />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        searchPlaceholder="Buscar código ou nome..."
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey={`list-columns-${routes.store}`}
                        onColumnsChange={setVisibleColumns}
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>
                                {resolveNewEntityLabel(entityLabel)}
                            </ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={items}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: emptyIcon,
                        title: filters.search
                            ? `Nenhum resultado para “${filters.search}”`
                            : resolveEmptyEntityTitle(entityLabel),
                        message: filters.search
                            ? 'Nenhum registro corresponde à busca.'
                            : resolveEmptyEntityMessage(entityLabel),
                        ...(filters.search
                            ? {}
                            : {
                                actionLabel: resolveNewEntityLabel(entityLabel),
                                onAction: openCreate,
                            }),
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title={resolveNewEntityLabel(entityLabel)}
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <LookupForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title={`Editar ${entityLabel}`}
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <LookupForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListEditModalOverlay>

            {routes.store === 'settings.product-units.store' ? (
                <ProductUnitListAssistant
                    visibleColumnKeys={visibleColumns}
                    search={search}
                    onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                    onOpenRecord={(id) => openModal('edit', id)}
                />
            ) : (
                <LookupListAssistant
                    visibleColumnKeys={visibleColumns}
                    storeRoute={routes.store}
                    search={search}
                    onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                    onOpenRecord={(id) => openModal('edit', id)}
                />
            )}

            {routes.store === 'settings.cost-centers.store' && (
                <CostCenterListAssistant
                    visibleColumnKeys={visibleColumns}
                    search={search}
                    onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                    onOpenRecord={(id) => openModal('edit', id)}
                />
            )}
        </>
    );
}
