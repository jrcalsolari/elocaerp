import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import TenantForm from '@/Pages/Platform/Tenants/Partials/TenantForm';
import TenantProvisionCell from '@/Pages/Platform/Tenants/Partials/TenantProvisionCell';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { useListQuery } from '@/hooks/useListQuery';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head, router } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { formatDocument } from '@/utils/formErrors';
import { useCallback, useMemo, useState } from 'react';

export default function Index({
    tenants,
    filters,
    tqlSchema,
    fieldLabels,
    personTypeOptions,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps', 'tenants']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, [
        'tenants',
        'filters',
        'modalProps',
        'personTypeOptions',
        'tqlSchema',
        'fieldLabels',
    ]);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [provisionById, setProvisionById] = useState({});

    const handleProvisionProgress = useCallback((payload) => {
        if (!payload?.tenant_id) {
            return;
        }

        setProvisionById((map) => ({ ...map, [payload.tenant_id]: payload }));

        if (payload.status === 'ready' || payload.status === 'failed') {
            router.reload({
                only: ['tenants'],
                preserveState: true,
                preserveScroll: true,
            });
        }
    }, []);

    useTenantChannel('platform', '.tenant.provision.progressed', handleProvisionProgress);

    const paginator = useMemo(() => {
        if (!tenants) {
            return tenants;
        }

        return {
            ...tenants,
            data: (tenants.data ?? []).map((row) => {
                const overlay = provisionById[row.id];
                if (!overlay) {
                    return row;
                }

                return {
                    ...row,
                    provision_status: overlay.status ?? row.provision_status,
                    provision_status_label: overlay.status_label ?? row.provision_status_label,
                    provision_progress: overlay.progress ?? row.provision_progress,
                    provision_step: overlay.step ?? row.provision_step,
                    provision_step_label: overlay.step_label ?? row.provision_step_label,
                    provision_error: overlay.error ?? row.provision_error,
                };
            }),
        };
    }, [tenants, provisionById]);

    const { actionsColumn, confirmDelete } = useCrudListPage({
        rows: paginator?.data ?? [],
        openModal,
        destroyRoute: (id) => route('platform.tenants.destroy', id),
        entityLabel: 'empresa',
        getDestroyConfirmOptions: (row) => ({
            title: `Excluir empresa ${row?.name ?? ''}?`,
            message: `O cadastro, o domínio e o banco de dados da empresa “${row?.id}” serão apagados. Esta ação não pode ser desfeita.\n\nDigite o identificador para confirmar.`,
            confirmLabel: 'Excluir empresa e banco',
            prompt: {
                label: 'Identificador da empresa',
                placeholder: row?.id,
                minLength: 1,
            },
            confirmValue: row?.id,
        }),
    });

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const columns = useMemo(
        () => [
            {
                key: 'name',
                label: 'Empresa',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('edit', row.id)}>
                        {row.name}
                    </ListRecordLink>
                ),
            },
            { key: 'id', label: 'Identificador', sortable: true },
            {
                key: 'trade_name',
                label: 'Nome fantasia',
                defaultVisible: false,
                render: (row) => row.trade_name || '—',
            },
            {
                key: 'person_type',
                label: 'Tipo',
                render: (row) => row.person_type_label
                    || personTypeOptions.find((option) => option.value === row.person_type)?.label
                    || '—',
            },
            {
                key: 'document',
                label: 'CPF/CNPJ',
                render: (row) => (row.document ? formatDocument(row.document, row.person_type === 'pf' ? 'pf' : 'pj') : '—'),
            },
            {
                key: 'domain',
                label: 'Domínio',
                render: (row) => row.domain || '—',
            },
            {
                key: 'provision_status',
                label: 'Criação',
                render: (row) => <TenantProvisionCell row={row} />,
            },
            {
                key: 'field_licenses',
                label: 'Lic. Field',
                defaultVisible: true,
                render: (row) => {
                    const active = row.field_license_active_snapshot;
                    const cap = row.field_max_technician_licenses;
                    if (active == null && cap == null) {
                        return '—';
                    }
                    const usage = active != null ? String(active) : '?';
                    const limit = cap != null ? String(cap) : '∞';
                    return `${usage} / ${limit}`;
                },
            },
            {
                key: 'email',
                label: 'E-mail',
                defaultVisible: false,
                render: (row) => row.email || '—',
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, openModal, personTypeOptions],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const hasSearch = Boolean(search.trim() || localTql.trim());
    const createModalProps = modal?.type === 'create'
        ? { personTypeOptions, record: null }
        : null;
    const editModalProps = modal?.type === 'edit' ? modalProps : null;

    return (
        <>
            <Head title="Empresas" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        searchPlaceholder="Buscar empresa..."
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-platform-tenants"
                        onColumnsChange={setVisibleColumns}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>
                                Nova empresa
                            </ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={paginator}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    onRowClick={(row) => openModal('edit', row.id)}
                    emptyState={{
                        icon: 'building',
                        title: hasSearch ? 'Nenhuma empresa encontrada' : 'Nenhuma empresa cadastrada',
                        message: hasSearch
                            ? 'Tente outro termo de busca ou limpe os filtros.'
                            : 'Cadastre a primeira empresa da plataforma.',
                        actionLabel: hasSearch ? undefined : 'Nova empresa',
                        onAction: hasSearch ? undefined : openCreate,
                    }}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { personTypeOptions, record: null }}
                title="Nova empresa"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <TenantForm
                        {...props}
                        personTypeOptions={props?.personTypeOptions ?? personTypeOptions}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar empresa"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <TenantForm
                        {...props}
                        personTypeOptions={props?.personTypeOptions ?? personTypeOptions}
                        record={props?.record}
                        onCancel={onClose}
                        onSuccess={onClose}
                        onDelete={() => confirmDelete(props?.record)}
                    />
                )}
            </ListEditModalOverlay>
        </>
    );
}
