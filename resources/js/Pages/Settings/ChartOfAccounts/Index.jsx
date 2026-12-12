import ChartOfAccountListAssistant from '@/Components/Ai/ChartOfAccountListAssistant';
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
import ChartOfAccountForm from '@/Pages/Settings/ChartOfAccounts/Partials/ChartOfAccountForm';
import { chartOfAccountTypeLabels } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

const createLabel = resolveNewEntityLabel('conta contábil');

export default function Index({
    accounts,
    filters,
    parentOptions,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['accounts', 'filters', 'modalProps', 'parentOptions']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: accounts?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.chart-of-accounts.destroy', id),
        bulkDestroyRoute: route('settings.chart-of-accounts.bulk-destroy'),
        entityLabel: 'conta contábil',
    });

    const columns = useMemo(
        () => [
            { key: 'code', label: 'Código', sortable: true },
            { key: 'name', label: 'Nome', sortable: true },
            {
                key: 'type',
                label: 'Tipo',
                sortable: true,
                labels: chartOfAccountTypeLabels,
            },
            {
                key: 'parent',
                label: 'Conta pai',
                defaultVisible: false,
                render: (row) => (row.parent ? `${row.parent.code} — ${row.parent.name}` : '—'),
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

    const formProps = { parentOptions };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Plano de contas" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-chart-of-accounts"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Nova conta</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={accounts} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'list', title: 'Nenhuma conta', message: 'Cadastre o plano de contas contábil.', actionLabel: 'Nova conta', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { ...formProps, record: null }} title="Nova conta contábil" size="lg" onClose={closeModal}>
                {(props, onClose) => <ChartOfAccountForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar conta contábil" size="lg" onClose={closeModal}>
                {(props, onClose) => <ChartOfAccountForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <ChartOfAccountListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
