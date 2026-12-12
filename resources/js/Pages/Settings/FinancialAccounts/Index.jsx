import FinancialAccountListAssistant from '@/Components/Ai/FinancialAccountListAssistant';
import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import FinancialAccountForm from '@/Pages/Settings/FinancialAccounts/Partials/FinancialAccountForm';
import { financialAccountTypeLabels } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { useMemo, useState } from 'react';

const createLabel = resolveNewEntityLabel('conta financeira');

export default function Index({
    financialAccounts,
    filters,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    valueSummary = null,
    bankCapabilities = [],
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['financialAccounts', 'filters', 'modalProps', 'valueSummary']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: financialAccounts?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.financial-accounts.destroy', id),
        bulkDestroyRoute: route('settings.financial-accounts.bulk-destroy'),
        entityLabel: 'conta financeira',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'type', label: 'Tipo', sortable: true, labels: financialAccountTypeLabels },
            { key: 'bank_code', label: 'Banco', render: (row) => row.bank_code || '—' },
            { key: 'agency', label: 'Agência', render: (row) => row.agency || '—' },
            { key: 'account_number', label: 'Conta', render: (row) => row.account_number || '—' },
            { key: 'balance', money: true, label: 'Saldo', render: (row) => formatMoney(row.balance) },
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

    const createModalProps = modal?.type === 'create' ? { record: null } : null;
    const editModalProps = modal?.type === 'edit' ? modalProps : null;

    return (
        <>
            <Head title="Contas financeiras" />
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
                        storageKey="list-columns-financial-accounts"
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
                <DataTable columns={displayColumns} paginator={financialAccounts} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)} totalsCount={valueSummary?.count} totalsCountLabel={valueSummary?.count_label} emptyState={{ icon: 'building-columns', title: 'Nenhuma conta', message: 'Cadastre contas bancárias e caixas.', actionLabel: 'Nova conta', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { record: null }} title="Nova conta financeira" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <FinancialAccountForm {...props} bankCapabilities={bankCapabilities} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar conta financeira" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <FinancialAccountForm {...props} bankCapabilities={bankCapabilities} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <FinancialAccountListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
