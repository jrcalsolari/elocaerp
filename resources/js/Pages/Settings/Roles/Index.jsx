import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import RoleForm from '@/Pages/Settings/Roles/Partials/RoleForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { usePermission } from '@/hooks/usePermission';
import { Head } from '@inertiajs/react';
import { useMemo } from 'react';

export default function Index({ roles, permissionModules, notificationEvents, modalProps = null }) {
    const { can } = usePermission();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);

    const roleRows = roles ?? [];

    const { actionsColumn } = useCrudListPage({
        rows: roleRows,
        openModal,
        destroyRoute: (id) => route('settings.roles.destroy', id),
        entityLabel: 'perfil',
        updatePermission: 'settings.roles.update',
        deletePermission: 'settings.roles.delete',
    });

    const columns = useMemo(
        () => [
            { key: 'label', label: 'Perfil' },
            { key: 'name', label: 'Identificador' },
            {
                key: 'permissions_count',
                label: 'Ações',
                render: (row) => (row.full_access ? 'Acesso total' : row.permissions_count),
            },
            { key: 'notifications_count', label: 'Notificações' },
            actionsColumn,
        ],
        [actionsColumn],
    );

    const formProps = { permissionModules, notificationEvents };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Perfis" />
            <AppShell
                header={
                    <ListPageHeader
                        title="Perfis"
                        actions={
                            can('settings.roles.create') ? (
                                <ListModalOpenButton onClick={openCreate}>Novo perfil</ListModalOpenButton>
                            ) : null
                        }
                    />
                }
            >
                <DataTable
                    columns={columns}
                    rows={roleRows}
                    rowKey="id"
                    emptyState={{
                        icon: 'user-shield',
                        title: 'Nenhum perfil customizado',
                        message: 'Crie perfis com permissões e avisos para sua equipe.',
                        actionLabel: 'Novo perfil',
                        onAction: can('settings.roles.create') ? openCreate : undefined,
                    }}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Novo perfil"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <RoleForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title={
                    editModalProps?.record?.label
                        ? `Editar perfil — ${editModalProps.record.label}`
                        : 'Editar perfil'
                }
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <RoleForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>
        </>
    );
}
