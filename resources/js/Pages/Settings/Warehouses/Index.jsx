import WarehouseListAssistant from '@/Components/Ai/WarehouseListAssistant';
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
import WarehouseForm from '@/Pages/Settings/Warehouses/Partials/WarehouseForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({
    warehouses,
    filters,
    branches,
    fieldTechnicians = [],
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['warehouses', 'filters', 'modalProps', 'branches']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: warehouses?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.warehouses.destroy', id),
        bulkDestroyRoute: route('settings.warehouses.bulk-destroy'),
        entityLabel: 'depósito',
    });

    const columns = useMemo(
        () => [
            { key: 'code', label: 'Código', sortable: true },
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'branch', label: 'Filial', render: (row) => row.branch?.name ?? '—' },
            {
                key: 'is_field_backpack',
                label: 'Mochila',
                sortable: true,
                render: (row) =>
                    row.is_field_backpack ? (
                        <span className="inline-flex rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-800">
                            Mochila
                        </span>
                    ) : (
                        '—'
                    ),
            },
            {
                key: 'field_technician',
                label: 'Colaborador',
                render: (row) => row.field_technician?.partner?.name ?? row.field_technician?.name ?? '—',
            },
            { key: 'active', label: 'Ativo', sortable: true, render: (row) => (row.active ? 'Sim' : 'Não') },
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
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { branches, fieldTechnicians: modalProps?.fieldTechnicians ?? fieldTechnicians };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Depósitos" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        searchPlaceholder="Buscar código ou nome..."
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-warehouses"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo depósito</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={warehouses}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'warehouse',
                        title: filters.search ? 'Nenhum depósito encontrado' : 'Nenhum depósito',
                        message: filters.search
                            ? 'Nenhum código ou nome corresponde à busca.'
                            : 'Cadastre depósitos vinculados às filiais.',
                        ...(filters.search
                            ? {}
                            : { actionLabel: 'Novo depósito', onAction: openCreate }),
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { ...formProps, record: null }} title="Novo depósito" size="md" onClose={closeModal}>
                {(props, onClose) => <WarehouseForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar depósito" size="md" onClose={closeModal}>
                {(props, onClose) => <WarehouseForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <WarehouseListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
