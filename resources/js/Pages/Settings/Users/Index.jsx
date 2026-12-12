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
import UserForm from '@/Pages/Settings/Users/Partials/UserForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({
    users,
    filters,
    roles,
    organizationTree = [],
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['users', 'filters', 'modalProps', 'roles']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: users?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.users.destroy', id),
        bulkDestroyRoute: route('settings.users.bulk-destroy'),
        entityLabel: 'usuário',
        updatePermission: 'settings.users.update',
        deletePermission: 'settings.users.delete',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'email', label: 'E-mail', sortable: true },
            {
                key: 'role',
                label: 'Perfil',
                render: (row) => {
                    if (row.role_label) {
                        return row.role_label;
                    }

                    if (!row.role) {
                        return '—';
                    }

                    const match = roles?.find((item) => item.name === row.role);

                    return match?.label ?? row.role;
                },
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
        [actionsColumn, roles],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { roles, organizationTree };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Usuários" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-users"
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo usuário</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={users} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'users', title: 'Nenhum usuário', message: 'Cadastre usuários do tenant.', actionLabel: 'Novo usuário', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { ...formProps, record: null }} title="Novo usuário" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <UserForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar usuário" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <UserForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>
        </>
    );
}
