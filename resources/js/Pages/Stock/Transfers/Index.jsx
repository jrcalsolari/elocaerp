import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import {
    ListModalOpenButton,
    ListModalOverlay,
    useWorkspaceModal,
} from '@/Components/ListModalOverlay';
import StockMovementShowPanel from '@/Pages/Stock/Movements/Partials/StockMovementShowPanel';
import { StockDashboardSide, StockKpiGrid } from '@/Pages/Stock/Partials/StockPositionLayout';
import { stockProductButtonClass } from '@/Pages/Stock/Partials/StockScreenLink';
import StockTransferForm from '@/Pages/Stock/Partials/StockTransferForm';
import { stockMovementTrackLabels } from '@/config/constants';
import { formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo, useState } from 'react';

function warehouseLabel(warehouse) {
    if (!warehouse) {
        return '—';
    }

    const branch = warehouse.branch?.name;

    return branch ? `${warehouse.name} (${branch})` : warehouse.name;
}

const listOnly = ['transfers', 'filters', 'tqlSchema', 'fieldLabels', 'products', 'warehouses'];

export default function Index({ transfers, filters, tqlSchema, fieldLabels, products = [], warehouses = [], dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const [selectedTransfer, setSelectedTransfer] = useState(null);
    const hasSearch = Boolean(filters?.search);

    const openDetail = useCallback((row) => {
        setSelectedTransfer(row);
        openModal('show');
    }, [openModal]);

    const closeDetail = useCallback(() => {
        setSelectedTransfer(null);
        closeModal();
    }, [closeModal]);

    const detailTitle = selectedTransfer?.product?.name
        ? `Transferência — ${selectedTransfer.product.name}`
        : 'Transferência de estoque';

    const columns = useMemo(
        () => [
            {
                key: 'created_at',
                label: 'Data',
                sortable: true,
                render: (row) => formatDateTime(row.created_at),
            },
            {
                key: 'product',
                label: 'Produto',
                render: (row) => (
                    <button type="button" className={stockProductButtonClass} onClick={() => openDetail(row)}>
                        {row.product?.name ?? '—'}
                        {row.product?.sku && (
                            <span className="ml-1 text-xs font-normal text-gray-500">({row.product.sku})</span>
                        )}
                    </button>
                ),
            },
            {
                key: 'warehouse',
                label: 'Origem',
                render: (row) => warehouseLabel(row.warehouse),
            },
            {
                key: 'destinationWarehouse',
                label: 'Destino',
                render: (row) => warehouseLabel(row.destinationWarehouse ?? row.destination_warehouse),
            },
            {
                key: 'quantity',
                label: 'Quantidade',
                sortable: true,
                render: (row) => Math.abs(Number(row.quantity)).toLocaleString('pt-BR'),
            },
            {
                key: 'track',
                label: 'Pool',
                sortable: true,
                defaultVisible: false,
                render: (row) => stockMovementTrackLabels[row.track] ?? row.track,
            },
            {
                key: 'asset',
                label: 'Bem',
                defaultVisible: false,
                render: (row) => {
                    if (!row.asset) {
                        return '—';
                    }

                    return [row.asset.serial_number, row.asset.asset_tag].filter(Boolean).join(' · ') || '—';
                },
            },
            {
                key: 'notes',
                label: 'Observação',
                defaultVisible: false,
                render: (row) => row.notes || '—',
            },
        ],
        [openDetail],
    );

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Transferências de estoque"
                columns={columns}
                paginator={transfers}
                paginatorKey="transfers"
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar produto ou SKU..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-stock-transfers"
                moreActions={[
                    { key: 'stock', route: 'stock.index', icon: 'boxes-stacked', label: 'Saldos', section: 'Ir para' },
                    { key: 'movements', route: 'stock.movements.index', icon: 'arrows-left-right', label: 'Movimentações', section: 'Ir para' },
                ]}
                headerActions={(
                    <ListModalOpenButton icon="right-left" onClick={() => openModal('transfer')}>
                        Transferir
                    </ListModalOpenButton>
                )}
                topContent={dashboard ? (
                    <div className="mb-4">
                        <StockKpiGrid kpis={dashboard.kpis} />
                    </div>
                ) : null}
                aside={dashboard ? (
                    <StockDashboardSide dashboard={dashboard} className="w-full" />
                ) : null}
                asideLayout="grid"
                onRowClick={openDetail}
                emptyTitle={hasSearch ? 'Nenhuma transferência encontrada' : 'Nenhuma transferência'}
                emptyDescription={
                    hasSearch
                        ? 'Nenhum produto ou SKU corresponde à busca.'
                        : 'Use Transferir para movimentar estoque entre depósitos.'
                }
                emptyActionLabel={hasSearch ? null : 'Transferir'}
                onEmptyAction={hasSearch ? null : () => openModal('transfer')}
            />

            <ListModalOverlay
                modal={modal}
                when="transfer"
                modalProps={{ products, warehouses }}
                title="Transferência entre depósitos"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StockTransferForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={selectedTransfer ? { movement: selectedTransfer } : null}
                title={detailTitle}
                size="fullscreen"
                onClose={closeDetail}
            >
                {() => (
                    <div className="mx-auto w-full max-w-5xl">
                        <StockMovementShowPanel movement={selectedTransfer} onClose={closeDetail} />
                    </div>
                )}
            </ListModalOverlay>
            <SpecListAssistant
                route="stock.transfers.index"
                entityType="stock_transfer"
                title="Assistente de transferências"
                subtitle="Consultar transferências entre depósitos"
                suggestions={['Quais foram as últimas transferências?', 'Quanto foi transferido para cada depósito este mês?', 'Mostre as transferências do depósito principal']}
                emptyHint="Pergunte sobre transferências por produto, origem, destino ou período."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                columnStorageKey="list-columns-stock-transfers"
                tableColumns={columns}
            />
        </>
    );
}
