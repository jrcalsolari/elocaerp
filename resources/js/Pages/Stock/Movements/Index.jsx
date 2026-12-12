import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import DataTable from '@/Components/DataTable';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import { ListModalOverlay, useWorkspaceModal } from '@/Components/ListModalOverlay';
import StockMovementShowPanel from '@/Pages/Stock/Movements/Partials/StockMovementShowPanel';
import StockPositionLayout from '@/Pages/Stock/Partials/StockPositionLayout';
import { stockProductButtonClass } from '@/Pages/Stock/Partials/StockScreenLink';
import { useListQuery } from '@/hooks/useListQuery';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head } from '@inertiajs/react';
import { stockMovementTrackLabels, stockMovementTypeLabels } from '@/config/constants';
import { formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo, useState } from 'react';

export default function Index({ movements, filters, tqlSchema, fieldLabels, dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [selectedMovement, setSelectedMovement] = useState(null);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(
        filters,
        ['movements', 'filters', 'tqlSchema', 'fieldLabels'],
    );

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const openDetail = useCallback((row) => {
        setSelectedMovement(row);
        openModal('show');
    }, [openModal]);

    const closeDetail = useCallback(() => {
        setSelectedMovement(null);
        closeModal();
    }, [closeModal]);

    const columns = useMemo(() => [
        {
            key: 'created_at',
            label: 'Data',
            sortable: true,
            render: (row) => formatDateTime(row.created_at),
        },
        {
            key: 'track',
            label: 'Pool',
            sortable: true,
            render: (row) => stockMovementTrackLabels[row.track] ?? row.track,
        },
        {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            render: (row) => stockMovementTypeLabels[row.type] ?? row.type,
        },
        {
            key: 'product',
            label: 'Produto',
            render: (row) => (
                <button type="button" className={stockProductButtonClass} onClick={() => openDetail(row)}>
                    {row.product?.name ?? '—'}
                    {row.product?.sku ? (
                        <span className="ml-1 text-xs font-normal text-gray-500">({row.product.sku})</span>
                    ) : null}
                </button>
            ),
        },
        {
            key: 'asset',
            label: 'Bem',
            render: (row) => {
                if (!row.asset) {
                    return '—';
                }

                return [row.asset.serial_number, row.asset.asset_tag].filter(Boolean).join(' · ') || '—';
            },
        },
        {
            key: 'warehouse',
            label: 'Depósito',
            render: (row) => row.warehouse?.name ?? '—',
        },
        {
            key: 'destinationWarehouse',
            label: 'Depósito destino',
            defaultVisible: false,
            render: (row) => row.destinationWarehouse?.name ?? row.destination_warehouse?.name ?? '—',
        },
        {
            key: 'quantity',
            label: 'Quantidade',
            sortable: true,
            render: (row) => Number(row.quantity).toLocaleString('pt-BR'),
        },
        {
            key: 'balance_after',
            label: 'Saldo após',
            sortable: true,
            defaultVisible: false,
            render: (row) =>
                row.balance_after != null
                    ? Number(row.balance_after).toLocaleString('pt-BR')
                    : '—',
        },
        {
            key: 'notes',
            label: 'Observação',
            defaultVisible: false,
            render: (row) => row.notes || '—',
        },
    ], [openDetail]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const panelTitle = selectedMovement?.product?.name
        ? `Movimentação — ${selectedMovement.product.name}`
        : 'Movimentação de estoque';

    return (
        <>
            <Head title="Movimentações de estoque" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        searchPlaceholder="Buscar produto ou SKU..."
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-stock-movements"
                        onColumnsChange={setVisibleColumns}
                        moreActions={[
                            { key: 'stock', route: 'stock.index', icon: 'boxes-stacked', label: 'Saldos', section: 'Ir para' },
                            { key: 'transfers', route: 'stock.transfers.index', icon: 'right-left', label: 'Transferências', section: 'Ir para' },
                        ]}
                    />
                }
            >
                <StockPositionLayout dashboard={dashboard} splitStorageKey="list-columns-stock-movements">
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={movements}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    onRowClick={openDetail}
                    emptyState={{
                        icon: 'warehouse',
                        title: 'Nenhuma movimentação',
                        message: 'Ajustes e transferências aparecerão aqui.',
                    }}
                />
                </StockPositionLayout>
            </AppShell>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={selectedMovement ? { movement: selectedMovement } : null}
                title={panelTitle}
                size="fullscreen"
                onClose={closeDetail}
            >
                {() => (
                    <div className="mx-auto w-full max-w-5xl">
                        <StockMovementShowPanel movement={selectedMovement} onClose={closeDetail} />
                    </div>
                )}
            </ListModalOverlay>
            <SpecListAssistant
                route="stock.movements.index"
                entityType="stock_movement"
                title="Assistente de movimentações"
                subtitle="Consultar o razão de estoque"
                suggestions={['Quais foram as últimas saídas de estoque?', 'Quantas movimentações de ajuste houve este mês?', 'Mostre as movimentações do produto mais movimentado']}
                emptyHint="Pergunte sobre movimentações por produto, tipo, depósito ou período."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => { setLocalTql(tql); fetchList({ search, tql, page: 1 }); }}
                onReloadList={() => fetchList({ search, tql: localTql })}
                columnStorageKey="list-columns-stock-movements"
                tableColumns={columns}
            />
        </>
    );
}
