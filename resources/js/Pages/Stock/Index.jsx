import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import DataTable from '@/Components/DataTable';
import {
    ListModalOpenButton,
    ListModalOverlay,
    useWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import TableRowActions from '@/Components/TableRowActions';
import StockAdjustForm from '@/Pages/Stock/Partials/StockAdjustForm';
import StockPositionLayout from '@/Pages/Stock/Partials/StockPositionLayout';
import StockPositionMovementsPanel from '@/Pages/Stock/Partials/StockPositionMovementsPanel';
import StockTransferForm from '@/Pages/Stock/Partials/StockTransferForm';
import { useListQuery } from '@/hooks/useListQuery';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { inertiaWorkspaceVisit } from '@/utils/workspacePartialVisit';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo, useState } from 'react';

const stockListOnly = ['balances', 'filters', 'tqlSchema', 'fieldLabels', 'products', 'warehouses'];

function formatQty(value) {
    if (value == null || Number.isNaN(Number(value))) {
        return '—';
    }

    return Number(value).toLocaleString('pt-BR');
}

function balanceIds(row) {
    return {
        productId: row?.product_id ?? row?.product?.id ?? null,
        warehouseId: row?.warehouse_id ?? row?.warehouse?.id ?? null,
    };
}

function warehouseLabel(warehouse) {
    const branch = warehouse.branch?.name;
    return branch ? `${warehouse.name} (${branch})` : warehouse.name;
}

const formatDate = (value) =>
    value ? new Date(value).toLocaleDateString('pt-BR') : '—';

export default function Index({ balances, filters, products, warehouses, dashboard = null, positionMovements = null, tqlSchema, fieldLabels, exportConfig = null }) {
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [adjustContext, setAdjustContext] = useState(null);
    const [movementRow, setMovementRow] = useState(null);
    const [movementQuery, setMovementQuery] = useState({
        page: 1,
        per_page: 20,
        sort: 'created_at',
        direction: 'desc',
    });
    const [movementsLoading, setMovementsLoading] = useState(false);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(
        filters,
        stockListOnly,
    );
    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const openAdjust = useCallback((row = null) => {
        setAdjustContext(row ? {
            product_id: row.product_id ?? row.product?.id ?? null,
            warehouse_id: row.warehouse_id ?? row.warehouse?.id ?? null,
            quantity: row.quantity,
        } : null);
        openModal('adjust');
    }, [openModal]);

    const closeAdjust = useCallback(() => {
        setAdjustContext(null);
        closeModal();
    }, [closeModal]);

    const loadMovements = useCallback((row, query) => {
        const { productId, warehouseId } = balanceIds(row);

        if (!productId || !warehouseId) {
            return;
        }

        setMovementsLoading(true);
        inertiaWorkspaceVisit({
            movement_product: productId,
            movement_warehouse: warehouseId,
            movement_page: query.page,
            movement_per_page: query.per_page,
            movement_sort: query.sort,
            movement_direction: query.direction,
        }, ['positionMovements'], {
            onFinish: () => setMovementsLoading(false),
        });
    }, []);

    const openMovements = useCallback((row) => {
        const nextQuery = { page: 1, per_page: 20, sort: 'created_at', direction: 'desc' };
        setMovementRow(row);
        setMovementQuery(nextQuery);
        openModal('movements');
        loadMovements(row, nextQuery);
    }, [loadMovements, openModal]);

    const closeMovements = useCallback(() => {
        setMovementRow(null);
        closeModal();
    }, [closeModal]);

    const changeMovementQuery = useCallback((patch) => {
        if (!movementRow) {
            return;
        }

        const nextQuery = { ...movementQuery, ...patch };
        setMovementQuery(nextQuery);
        loadMovements(movementRow, nextQuery);
    }, [loadMovements, movementQuery, movementRow]);

    const formProps = { products, warehouses, balances: balances?.data ?? [] };

    const columns = useMemo(() => [
        {
            key: 'product',
            label: 'Produto',
            render: (row) => (
                <button
                    type="button"
                    className="text-left font-medium text-indigo-700 hover:underline dark:text-indigo-300"
                    onClick={() => openMovements(row)}
                >
                    {row.product?.name}
                    {row.product?.sku && (
                        <span className="ml-1 text-xs font-normal text-gray-500">({row.product.sku})</span>
                    )}
                </button>
            ),
        },
        {
            key: 'warehouse',
            label: 'Depósito',
            render: (row) => (row.warehouse ? warehouseLabel(row.warehouse) : '—'),
        },
        {
            key: 'quantity',
            label: 'Saldo',
            sortable: true,
            render: (row) => formatQty(row.quantity),
        },
        {
            key: 'available',
            label: 'Disponível',
            render: (row) => formatQty(
                row.available ?? (Number(row.quantity ?? 0) - Number(row.reserved_quantity ?? 0)),
            ),
        },
        {
            key: 'reserved_quantity',
            label: 'Reservado',
            sortable: true,
            render: (row) => formatQty(row.reserved_quantity),
        },
        {
            key: 'updated_at',
            label: 'Atualizado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.updated_at),
        },
        {
            key: 'actions',
            label: '',
            render: (row) => (
                <TableRowActions
                    extraActions={[
                        {
                            key: 'adjust',
                            icon: 'arrows-up-down',
                            label: 'Ajustar',
                            onClick: () => openAdjust(row),
                            className: 'rounded-md border border-gray-200 bg-white text-gray-500 shadow-sm hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-indigo-500 dark:hover:bg-indigo-950 dark:hover:text-indigo-300',
                        },
                    ]}
                />
            ),
        },
    ], [openAdjust, openMovements]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    return (
        <>
            <Head title="Estoque" />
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
                        storageKey="list-columns-stock-balances"
                        onColumnsChange={setVisibleColumns}
                        moreActions={[
                            { key: 'transfer', icon: 'right-left', label: 'Transferir entre depósitos', onClick: () => openModal('transfer') },
                            { key: 'movements', route: 'stock.movements.index', icon: 'arrows-left-right', label: 'Movimentações', section: 'Ir para' },
                        ]}
                        actions={(
                            <ListModalOpenButton onClick={() => openAdjust()}>
                                Ajuste
                            </ListModalOpenButton>
                        )}
                    />
                }
            >
                <StockPositionLayout dashboard={dashboard} splitStorageKey="list-columns-stock-balances">
                    <DataTable
                        loading={loading}
                        columns={displayColumns}
                        paginator={balances}
                        sort={sort}
                        direction={direction}
                        onSort={sortBy}
                        onPageChange={goToPage}
                        onPerPageChange={setPerPage}
                        onRowClick={openMovements}
                        emptyState={{
                            icon: 'warehouse',
                            title: filters.search ? 'Nenhum saldo encontrado' : 'Nenhum saldo registrado',
                            message: filters.search
                                ? 'Nenhum produto ou SKU corresponde à busca.'
                                : 'Use ajuste ou transferência para movimentar estoque.',
                            ...(filters.search
                                ? {}
                                : {
                                    actionLabel: 'Ajuste',
                                    onAction: () => openAdjust(),
                                }),
                        }}
                    />
                </StockPositionLayout>
            </AppShell>

            <ListModalOverlay
                modal={modal}
                when="movements"
                modalProps={movementRow ? { row: movementRow } : null}
                title={movementRow?.product?.name ? `Movimentações — ${movementRow.product.name}` : 'Movimentações'}
                size="fullscreen"
                onClose={closeMovements}
            >
                {() => (
                    <StockPositionMovementsPanel
                        row={movementRow}
                        payload={positionMovements}
                        loading={movementsLoading}
                        onPageChange={(page) => changeMovementQuery({ page })}
                        onPerPageChange={(perPage) => changeMovementQuery({ per_page: perPage, page: 1 })}
                        onSort={(column) => changeMovementQuery({
                            sort: column,
                            direction: movementQuery.sort === column && movementQuery.direction === 'asc' ? 'desc' : 'asc',
                            page: 1,
                        })}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="adjust"
                modalProps={formProps}
                title="Ajuste de estoque"
                size="fullscreen"
                onClose={closeAdjust}
            >
                {(props, onClose) => (
                    <StockAdjustForm
                        key={`${adjustContext?.product_id ?? 'none'}-${adjustContext?.warehouse_id ?? 'none'}`}
                        {...props}
                        productId={adjustContext?.product_id ?? null}
                        warehouseId={adjustContext?.warehouse_id ?? null}
                        currentQuantity={adjustContext?.quantity ?? null}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="transfer"
                modalProps={formProps}
                title="Transferência entre depósitos"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StockTransferForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>
            <SpecListAssistant
                route="stock.index"
                entityType="stock_balance"
                title="Assistente de estoque"
                subtitle="Consultar saldos por produto e depósito"
                suggestions={['Quais produtos estão com saldo zerado?', 'Qual o saldo disponível do produto mais vendido?', 'Quanto há reservado por depósito?']}
                emptyHint="Pergunte sobre saldo, reservado e disponível por produto ou depósito."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => { setLocalTql(tql); fetchList({ search, tql, page: 1 }); }}
                onReloadList={() => fetchList({ search, tql: localTql })}
                columnStorageKey="list-columns-stock-balances"
                tableColumns={columns}
            />
        </>
    );
}
