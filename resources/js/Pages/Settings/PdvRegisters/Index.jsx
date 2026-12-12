import PdvRegisterListAssistant from '@/Components/Ai/PdvRegisterListAssistant';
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
import PdvRegisterForm from '@/Pages/Settings/PdvRegisters/Partials/PdvRegisterForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { formatDateTime } from '@/utils/datetime';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function Index({
    registers,
    filters,
    tqlSchema,
    fieldLabels,
    branches = [],
    financialAccounts = [],
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['registers', 'filters', 'modalProps', 'branches', 'financialAccounts']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: registers?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.pdv-registers.destroy', id),
        bulkDestroyRoute: route('settings.pdv-registers.bulk-destroy'),
        entityLabel: 'caixa PDV',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'code', label: 'Código', sortable: true, render: (row) => row.code ?? '—' },
            { key: 'branch', label: 'Filial', render: (row) => row.branch?.name ?? '—' },
            { key: 'financial_account', label: 'Conta caixa', render: (row) => row.financial_account?.name ?? '—' },
            {
                key: 'active',
                label: 'Situação',
                sortable: true,
                render: (row) => (row.active ? 'Ativo' : 'Inativo'),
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
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { branches, financialAccounts };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Caixas PDV" />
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
                        storageKey="list-columns-pdv-registers"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo caixa</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={registers}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'cash-register',
                        title: 'Nenhum caixa PDV',
                        message: 'Cadastre caixas para operadores abrirem turnos no balcão.',
                        actionLabel: 'Novo caixa',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Novo caixa PDV"
                size="lg"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PdvRegisterForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar caixa PDV"
                size="lg"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PdvRegisterForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListEditModalOverlay>

            <PdvRegisterListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
