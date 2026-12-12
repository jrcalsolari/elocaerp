import CompactFormModal from '@/Components/CompactFormModal';
import DataTable from '@/Components/DataTable';
import StockMovementShowPanel from '@/Pages/Stock/Movements/Partials/StockMovementShowPanel';
import { stockMovementTrackLabels, stockMovementTypeLabels } from '@/config/constants';
import { NESTED_WORKSPACE_DIALOG_Z_INDEX } from '@/utils/modalZIndex';
import { formatDateTime } from '@/utils/datetime';
import { useState } from 'react';

function formatQty(value) {
    if (value == null || Number.isNaN(Number(value))) {
        return '—';
    }

    return Number(value).toLocaleString('pt-BR');
}

function warehouseLabel(warehouse) {
    if (!warehouse) {
        return '—';
    }

    const branch = warehouse.branch?.name;

    return branch ? `${warehouse.name} (${branch})` : warehouse.name;
}

export default function StockPositionMovementsPanel({
    row,
    payload,
    loading = false,
    onPageChange,
    onPerPageChange,
    onSort,
}) {
    const [selectedMovement, setSelectedMovement] = useState(null);
    const productId = row?.product_id ?? row?.product?.id ?? null;
    const warehouseId = row?.warehouse_id ?? row?.warehouse?.id ?? null;
    const matches = Boolean(
        payload
        && String(payload.product_id) === String(productId ?? '')
        && String(payload.warehouse_id) === String(warehouseId ?? ''),
    );
    const movements = matches ? payload.movements : null;
    const available = row?.available ?? (Number(row?.quantity ?? 0) - Number(row?.reserved_quantity ?? 0));

    const columns = [
        {
            key: 'created_at',
            label: 'Data',
            sortable: true,
            render: (movement) => formatDateTime(movement.created_at),
        },
        {
            key: 'track',
            label: 'Pool',
            sortable: true,
            render: (movement) => stockMovementTrackLabels[movement.track] ?? movement.track,
        },
        {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            render: (movement) => stockMovementTypeLabels[movement.type] ?? movement.type,
        },
        {
            key: 'asset',
            label: 'Bem',
            render: (movement) => {
                if (!movement.asset) {
                    return '—';
                }

                return [movement.asset.serial_number, movement.asset.asset_tag].filter(Boolean).join(' · ') || '—';
            },
        },
        {
            key: 'destinationWarehouse',
            label: 'Depósito destino',
            render: (movement) => movement.destinationWarehouse?.name ?? movement.destination_warehouse?.name ?? '—',
        },
        {
            key: 'quantity',
            label: 'Quantidade',
            sortable: true,
            render: (movement) => formatQty(movement.quantity),
        },
        {
            key: 'balance_after',
            label: 'Saldo após',
            sortable: true,
            render: (movement) => formatQty(movement.balance_after),
        },
        {
            key: 'notes',
            label: 'Observação',
            render: (movement) => movement.notes || '—',
        },
    ];

    const panelTitle = selectedMovement?.product?.name
        ? `Movimentação — ${selectedMovement.product.name}`
        : 'Movimentação de estoque';

    return (
        <div className="space-y-4">
            <div className="grid gap-3 sm:grid-cols-3">
                <div className="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-xs text-gray-500 dark:text-gray-400">Depósito</p>
                    <p className="mt-1 text-sm font-medium text-gray-900 dark:text-gray-100">{warehouseLabel(row?.warehouse)}</p>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-xs text-gray-500 dark:text-gray-400">Saldo</p>
                    <p className="mt-1 text-sm font-medium tabular-nums text-gray-900 dark:text-gray-100">{formatQty(row?.quantity)}</p>
                </div>
                <div className="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-xs text-gray-500 dark:text-gray-400">Disponível</p>
                    <p className="mt-1 text-sm font-medium tabular-nums text-gray-900 dark:text-gray-100">
                        {formatQty(available)}
                        {Number(row?.reserved_quantity) > 0 ? (
                            <span className="ml-2 font-normal text-gray-500 dark:text-gray-400">
                                reservado {formatQty(row.reserved_quantity)}
                            </span>
                        ) : null}
                    </p>
                </div>
            </div>

            <DataTable
                loading={loading || !matches}
                columns={columns}
                paginator={movements}
                sort={matches ? payload.sort : 'created_at'}
                direction={matches ? payload.direction : 'desc'}
                onSort={onSort}
                onPageChange={onPageChange}
                onPerPageChange={onPerPageChange}
                onRowClick={setSelectedMovement}
                emptyState={{
                    icon: 'arrows-left-right',
                    title: 'Nenhuma movimentação',
                    message: 'Ajustes e transferências deste saldo aparecem aqui.',
                }}
            />

            {selectedMovement && (
                <CompactFormModal
                    title={panelTitle}
                    maxWidth="lg"
                    zIndex={NESTED_WORKSPACE_DIALOG_Z_INDEX}
                    onClose={() => setSelectedMovement(null)}
                >
                    <StockMovementShowPanel
                        movement={selectedMovement}
                        onClose={() => setSelectedMovement(null)}
                    />
                </CompactFormModal>
            )}
        </div>
    );
}
