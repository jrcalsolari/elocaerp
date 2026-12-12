import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import PrimaryButton from '@/Components/PrimaryButton';
import { ICONS } from '@/config/icons';
import { statusBadge } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadModalProps, useWorkspaceModal } from '@/hooks/useWorkspaceModal';
import { useListQuery } from '@/hooks/useListQuery';
import ServiceListAssistant from '@/Components/Ai/ServiceListAssistant';
import ServiceListModals from '@/Pages/Services/Partials/ServiceListModals';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

export default function Index({
    services,
    filters,
    tqlSchema,
    fieldLabels,
    serviceFormProps,
    modalProps = null,
    valueSummary = null,
    exportConfig = null,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['services', 'filters', 'valueSummary']);

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const handleOpenModal = (type, recordId = null) => {
        openModal(type, recordId);

        if (type === 'create') {
            return;
        }

        reloadModalProps({ _modal: type, _record: recordId });
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: services?.data ?? [],
        openModal: (type, id) => handleOpenModal(type, id),
        destroyRoute: (id) => route('services.destroy', id),
        bulkDestroyRoute: route('services.bulk-destroy'),
        entityLabel: 'serviço',
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Serviço',
            sortable: true,
            render: (row) => <span className="font-medium">{row.name}</span>,
        },
        {
            key: 'sku',
            label: 'Código',
            sortable: true,
            render: (row) => row.sku || '—',
        },
        {
            key: 'description',
            label: 'Descrição',
            defaultVisible: false,
            render: (row) => row.description || '—',
        },
        {
            key: 'unit',
            label: 'Unidade',
            defaultVisible: false,
            render: (row) => row.unit || '—',
        },
        {
            key: 'sale_price',
            money: true,
            label: 'Preço',
            sortable: true,
            render: (row) => formatMoney(row.sale_price),
        },
        {
            key: 'cost_price',
            money: true,
            label: 'Preço de custo',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.cost_price),
        },
        {
            key: 'category',
            label: 'Categoria',
            render: (row) => row.category?.name ?? '—',
        },
        {
            key: 'service_activity',
            label: 'Atividade de serviço',
            defaultVisible: false,
            render: (row) => row.serviceActivity?.description ?? row.service_activity?.description ?? '—',
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => {
                const badge = statusBadge(row.status);
                return (
                    <span className={`rounded-full px-2 py-0.5 text-xs ${badge.className}`}>
                        {badge.label}
                    </span>
                );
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
    ], [actionsColumn]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);
    const activeModalProps = modal?.type === 'create' ? serviceFormProps : modalProps;

    return (
        <>
            <Head title="Serviços" />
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
                        storageKey="list-columns-services"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <PrimaryButton type="button" icon={ICONS.create} onClick={() => handleOpenModal('create')}>
                                Novo serviço
                            </PrimaryButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={services}
                    columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)}
                    totalsCount={valueSummary?.count}
                    totalsCountLabel={valueSummary?.count_label}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'briefcase',
                        title: 'Nenhum serviço encontrado',
                        message: 'Cadastre serviços para usar em orçamentos e vendas.',
                        actionLabel: 'Novo serviço',
                        onAction: () => handleOpenModal('create'),
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ServiceListModals
                modal={modal}
                modalProps={activeModalProps}
                onClose={closeModal}
            />

            <ServiceListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => handleOpenModal('edit', id)}
            />
        </>
    );
}
