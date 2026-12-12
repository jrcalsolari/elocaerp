import StatusBadge from '@/Components/StatusBadge';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { salesChannelListName, salespersonListName } from '@/utils/listColumns';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    commercialDocumentTypeLabels,
} from '@/config/constants';

export const formatCommercialListDate = formatDate;

export function customerPartyName(row) {
    return row.parties?.find((party) => party.role === 'customer' || party.role === 'client')?.partner?.name ?? '—';
}

export function supplierPartyName(row) {
    return row.parties?.find((party) => party.role === 'supplier' || party.role === 'vendor')?.partner?.name ?? '—';
}

export function commercialCustomerColumn() {
    return {
        key: 'customer',
        label: 'Cliente',
        render: (row) => customerPartyName(row),
    };
}

export function commercialSupplierColumn() {
    return {
        key: 'supplier',
        label: 'Fornecedor',
        render: (row) => supplierPartyName(row),
    };
}

export function commercialSalespersonColumn() {
    return {
        key: 'salesperson',
        label: 'Vendedor',
        render: (row) => salespersonListName(row) ?? '—',
    };
}

export function commercialSalesChannelColumn() {
    return {
        key: 'sales_channel',
        label: 'Canal',
        render: (row) => salesChannelListName(row) ?? '—',
    };
}

export function commercialBranchColumn() {
    return {
        key: 'branch',
        label: 'Filial',
        defaultVisible: false,
        render: (row) => row.branch?.name ?? '—',
    };
}

export function commercialWarehouseColumn() {
    return {
        key: 'warehouse',
        label: 'Depósito',
        defaultVisible: false,
        render: (row) => row.warehouse?.name ?? '—',
    };
}

export function commercialStatusColumn(entityType) {
    return {
        key: 'status',
        label: 'Situação',
        sortable: true,
        render: (row) => (
            <StatusBadge
                entityType={entityType}
                value={row.status}
                labels={commercialDocumentStatusLabels}
                tones={commercialDocumentStatusTones}
            />
        ),
    };
}

export function commercialTypeColumn() {
    return {
        key: 'type',
        label: 'Tipo',
        sortable: true,
        defaultVisible: false,
        render: (row) => commercialDocumentTypeLabels[row.type] ?? row.type,
    };
}

export function commercialMoneyColumns() {
    return [
        {
            key: 'subtotal',
            money: true,
            label: 'Subtotal',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.subtotal),
        },
        {
            key: 'discount',
            money: true,
            label: 'Desconto',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.discount),
        },
        {
            key: 'total',
            money: true,
            label: 'Total',
            sortable: true,
            render: (row) => formatMoney(row.total),
        },
    ];
}

export function commercialIssueDateColumn() {
    return {
        key: 'issue_date',
        label: 'Emissão',
        sortable: true,
        defaultVisible: false,
        render: (row) => formatCommercialListDate(row.issue_date),
    };
}

export function commercialRentalPeriodColumns() {
    return [
        {
            key: 'start_date',
            label: 'Início',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatCommercialListDate(row.start_date),
        },
        {
            key: 'end_date',
            label: 'Fim',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatCommercialListDate(row.end_date),
        },
    ];
}

export function commercialValidUntilColumn() {
    return {
        key: 'valid_until',
        label: 'Validade',
        sortable: true,
        defaultVisible: false,
        render: (row) => formatCommercialListDate(row.valid_until),
    };
}

export function commercialUpdatedAtColumn(formatDateTime) {
    return {
        key: 'updated_at',
        label: 'Atualizado em',
        sortable: true,
        defaultVisible: false,
        render: (row) => formatDateTime(row.updated_at),
    };
}

/** Colunas compartilhadas de pipeline comercial (venda, orçamento, locação). */
export function commercialPipelineColumns({ entityType, formatDateTime }) {
    return [
        commercialCustomerColumn(),
        commercialSalespersonColumn(),
        commercialSalesChannelColumn(),
        commercialStatusColumn(entityType),
        commercialTypeColumn(),
        commercialBranchColumn(),
        commercialWarehouseColumn(),
        ...commercialMoneyColumns(),
        commercialIssueDateColumn(),
        commercialUpdatedAtColumn(formatDateTime),
    ];
}

/** Colunas típicas de compras / cotação de compra. */
export function commercialPurchaseColumns({ entityType, formatDateTime }) {
    return [
        commercialSupplierColumn(),
        commercialStatusColumn(entityType),
        commercialBranchColumn(),
        commercialWarehouseColumn(),
        ...commercialMoneyColumns(),
        commercialIssueDateColumn(),
        commercialUpdatedAtColumn(formatDateTime),
    ];
}
