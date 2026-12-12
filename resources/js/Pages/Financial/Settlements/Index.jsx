import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import ResizableSplit from '@/Components/ResizableSplit';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import {
    ListModalOpenButton,
    ListModalOverlay,
    useWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import SettlementForm from '@/Pages/Financial/Settlements/Partials/SettlementForm';
import SettlementInspector from '@/Pages/Financial/Settlements/Partials/SettlementInspector';
import SettlementSummaryCards from '@/Pages/Financial/Settlements/Partials/SettlementSummaryCards';
import { useListQuery } from '@/hooks/useListQuery';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head } from '@inertiajs/react';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useEffect, useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';
import SettlementListAssistant from '@/Components/Ai/SettlementListAssistant';

const listOnly = [
    'items',
    'filters',
    'tqlSchema',
    'fieldLabels',
    'openTitles',
    'financialAccounts',
    'paymentMethods',
    'valueSummary',
    'summary',
];

export default function Index({
    items,
    filters,
    openTitles,
    financialAccounts,
    paymentMethods,
    tqlSchema,
    fieldLabels,
    valueSummary = null,
    exportConfig = null,
    summary = {},
}) {
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [previewId, setPreviewId] = useState(null);
    const [tableMaximized, setTableMaximized] = useState(false);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, listOnly);

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const formProps = { openTitles, financialAccounts, paymentMethods };
    const rowIds = (items?.data ?? []).map((row) => row.id).join('|');

    useEffect(() => {
        const list = items?.data ?? [];

        setPreviewId((current) => {
            if (!list.length) {
                return null;
            }

            return list.some((row) => row.id === current) ? current : list[0].id;
        });
    }, [rowIds]);

    const previewRow = useMemo(
        () => (items?.data ?? []).find((row) => row.id === previewId) ?? null,
        [items?.data, previewId],
    );

    const applyCard = (key) => {
        fetchList({
            summary_card: filters.summary_card === key ? null : key,
            page: 1,
        });
    };

    const columns = useMemo(() => [
        {
            key: 'title',
            label: 'Título',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => setPreviewId(row.id)}
                    className="text-left font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                >
                    {row.title?.description || '—'}
                </button>
            ),
        },
        {
            key: 'financial_account',
            label: 'Conta financeira',
            defaultVisible: false,
            render: (row) => row.financialAccount?.name ?? row.financial_account?.name ?? '—',
        },
        {
            key: 'payment_method',
            label: 'Forma de pagamento',
            defaultVisible: false,
            render: (row) => row.paymentMethod?.name ?? row.payment_method?.name ?? '—',
        },
        {
            key: 'amount',
            money: true,
            label: 'Valor',
            sortable: true,
            render: (row) => formatMoney(row.amount),
        },
        {
            key: 'settled_at',
            label: 'Data',
            sortable: true,
            render: (row) => formatDate(row.settled_at),
        },
        {
            key: 'notes',
            label: 'Observações',
            defaultVisible: false,
            render: (row) => row.notes || '—',
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
    ], []);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);
    const table = (
        <div className="w-0 min-w-full">
            <DataTable
                loading={loading}
                columns={displayColumns}
                paginator={items}
                columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)}
                totalsCount={valueSummary?.count}
                totalsCountLabel={valueSummary?.count_label}
                sort={sort}
                direction={direction}
                onSort={sortBy}
                onPageChange={goToPage}
                onPerPageChange={setPerPage}
                onRowClick={(row) => setPreviewId(row.id)}
                activeRowId={previewId}
                emptyState={{
                    icon: 'hand-holding-dollar',
                    title: 'Nenhuma baixa',
                    message: 'Registre baixas de títulos em aberto.',
                    actionLabel: 'Nova baixa',
                    onAction: () => openModal('create'),
                }}
            />
        </div>
    );

    return (
        <>
            <Head title="Baixas financeiras" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-financial-settlements"
                        onColumnsChange={setVisibleColumns}
                        actions={
                            <ListModalOpenButton onClick={() => openModal('create')}>
                                Nova baixa
                            </ListModalOpenButton>
                        }
                    />
                }
            >
                {!tableMaximized && (
                    <SettlementSummaryCards summary={summary} filters={filters} onApply={applyCard} />
                )}
                {previewRow ? (
                    <ResizableSplit
                        storageKey="list-columns-financial-settlements"
                        maximized={tableMaximized}
                        onMaximizedChange={setTableMaximized}
                        left={table}
                        right={<SettlementInspector settlement={previewRow} />}
                    />
                ) : table}
            </AppShell>

            <ListModalOverlay
                modal={modal}
                when="create"
                modalProps={formProps}
                title="Nova baixa"
                size="lg"
                onClose={closeModal}
            >
                {(props, onClose) => <SettlementForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>

            <SettlementListAssistant
                search={search}
                tql={localTql}
                summaryCard={filters?.summary_card ?? ''}
                financialSettlementId={previewId}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
            />
        </>
    );
}
