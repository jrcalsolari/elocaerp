import PaymentMethodListAssistant from '@/Components/Ai/PaymentMethodListAssistant';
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
import PaymentMethodForm from '@/Pages/Settings/PaymentMethods/Partials/PaymentMethodForm';
import { paymentMethodTypeLabels } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

const createLabel = resolveNewEntityLabel('forma de pagamento');

export default function Index({
    paymentMethods,
    filters,
    tqlSchema,
    fieldLabels,
    financialAccounts = [],
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['paymentMethods', 'filters', 'modalProps']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: paymentMethods?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.payment-methods.destroy', id),
        bulkDestroyRoute: route('settings.payment-methods.bulk-destroy'),
        entityLabel: 'forma de pagamento',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'type', label: 'Tipo', sortable: true, labels: paymentMethodTypeLabels },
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

    const formProps = { financialAccounts };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Formas de pagamento" />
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
                        storageKey="list-columns-payment-methods"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Nova forma</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={paymentMethods} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'credit-card', title: 'Nenhuma forma', message: 'Cadastre formas de pagamento.', actionLabel: 'Nova forma', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { record: null, financialAccounts }} title="Nova forma de pagamento" size="md" onClose={closeModal}>
                {(props, onClose) => <PaymentMethodForm {...props} financialAccounts={financialAccounts} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar forma de pagamento" size="md" onClose={closeModal}>
                {(props, onClose) => <PaymentMethodForm {...props} financialAccounts={financialAccounts} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <PaymentMethodListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
