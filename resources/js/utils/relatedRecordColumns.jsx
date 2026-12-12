import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import {
    commercialDocumentDisplayStatusLabels,
    commercialDocumentDisplayStatusTones,
    commitmentTypeLabels,
    damageSeverityLabels,
    damageSeverityTones,
    financialTitleStatusLabels,
    financialTitleStatusTones,
    fiscalDocumentStatusLabels,
    fiscalDocumentStatusTones,
    fiscalDocumentTypeLabels,
    inspectionStatusLabels,
    inspectionStatusTones,
    maintenanceStatusLabels,
    maintenanceStatusTones,
    maintenanceTypeLabels,
    priceTablePurposeLabels,
    operationalCommitmentStatusLabels,
    operationalCommitmentStatusTones,
    returnStatusLabels,
    returnStatusTones,
    shipmentStatusLabels,
    shipmentStatusTones,
    stockMovementTrackLabels,
    stockMovementTypeLabels,
    substitutionStatusLabels,
    substitutionStatusTones,
} from '@/config/constants';
import { assetStatusLabel } from '@/utils/assetStatus';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';

export function buildRelatedRecordColumns(profile, { onOpenRow }) {
    const open = (row) => (
        <ListRecordLink onClick={() => onOpenRow?.(row)}>
            {row.number || row.description || row.id?.slice?.(-6)?.toUpperCase?.() || 'Ver'}
        </ListRecordLink>
    );

    switch (profile) {
        case 'commercial_document':
            return [
                { key: 'number', label: 'Número', sortable: true, render: (row) => open(row) },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            entityType="commercial_document"
                            value={row.status}
                            labels={commercialDocumentDisplayStatusLabels}
                            tones={commercialDocumentDisplayStatusTones}
                        />
                    ),
                },
                { key: 'branch', label: 'Filial', render: (row) => row.branch?.name ?? '—' },
                { key: 'issue_date', label: 'Emissão', sortable: true, render: (row) => formatDate(row.issue_date) },
                { key: 'total', label: 'Total', sortable: true, render: (row) => formatMoney(row.total) },
            ];
        case 'financial_title':
            return [
                { key: 'description', label: 'Descrição', sortable: true, render: (row) => open(row) },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            entityType="financial_title"
                            value={row.status}
                            labels={financialTitleStatusLabels}
                            tones={financialTitleStatusTones}
                        />
                    ),
                },
                { key: 'due_date', label: 'Vencimento', sortable: true, render: (row) => formatDate(row.due_date) },
                { key: 'amount', label: 'Valor', sortable: true, render: (row) => formatMoney(row.amount) },
            ];
        case 'fiscal_document':
            return [
                { key: 'number', label: 'Número', sortable: true, render: (row) => open(row) },
                { key: 'type', label: 'Tipo', sortable: true, render: (row) => fiscalDocumentTypeLabels[row.type] ?? row.type },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            entityType="fiscal_document"
                            value={row.status}
                            labels={fiscalDocumentStatusLabels}
                            tones={fiscalDocumentStatusTones}
                        />
                    ),
                },
                { key: 'issue_date', label: 'Emissão', sortable: true, render: (row) => formatDate(row.issue_date) },
                { key: 'total', label: 'Total', sortable: true, render: (row) => formatMoney(row.total) },
            ];
        case 'billing_cycle':
            return [
                {
                    key: 'cycle_number',
                    label: 'Ciclo',
                    sortable: true,
                    render: (row) => (
                        <ListRecordLink onClick={() => onOpenRow?.(row)}>
                            {row.cycle_number ?? 'Ver'}
                        </ListRecordLink>
                    ),
                },
                { key: 'document', label: 'Locação', render: (row) => row.commercial_document?.number ?? row.document?.number ?? '—' },
                { key: 'period_start', label: 'Início', sortable: true, render: (row) => formatDate(row.period_start) },
                { key: 'due_date', label: 'Vencimento', sortable: true, render: (row) => formatDate(row.due_date) },
                { key: 'amount', label: 'Valor', sortable: true, render: (row) => formatMoney(row.amount) },
            ];
        case 'shipment':
            return [
                {
                    key: 'document',
                    label: 'Documento',
                    render: (row) => (
                        <ListRecordLink onClick={() => onOpenRow?.(row)}>
                            {row.origin_document?.number ?? row.document?.number ?? 'Envio'}
                        </ListRecordLink>
                    ),
                },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge entityType="shipment" value={row.status} labels={shipmentStatusLabels} tones={shipmentStatusTones} />
                    ),
                },
                { key: 'warehouse', label: 'Depósito', render: (row) => row.warehouse?.name ?? '—' },
                { key: 'scheduled_date', label: 'Previsto', sortable: true, render: (row) => formatDate(row.scheduled_date) },
            ];
        case 'return':
            return [
                {
                    key: 'document',
                    label: 'Documento',
                    render: (row) => (
                        <ListRecordLink onClick={() => onOpenRow?.(row)}>
                            {row.origin_document?.number ?? row.document?.number ?? 'Retorno'}
                        </ListRecordLink>
                    ),
                },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge entityType="stock_return" value={row.status} labels={returnStatusLabels} tones={returnStatusTones} />
                    ),
                },
                { key: 'warehouse', label: 'Depósito', render: (row) => row.warehouse?.name ?? '—' },
                { key: 'scheduled_date', label: 'Previsto', sortable: true, render: (row) => formatDate(row.scheduled_date) },
            ];
        case 'inspection':
            return [
                { key: 'reference', label: 'Vistoria', sortable: false, render: (row) => open(row) },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            entityType="inspection"
                            value={row.status}
                            labels={inspectionStatusLabels}
                            tones={inspectionStatusTones}
                        />
                    ),
                },
                { key: 'asset', label: 'Bem', render: (row) => row.asset?.serial_number ?? row.asset?.asset_tag ?? '—' },
                { key: 'inspected_at', label: 'Vistoriado em', sortable: true, render: (row) => formatDateTime(row.inspected_at) },
            ];
        case 'maintenance':
            return [
                { key: 'description', label: 'Descrição', sortable: true, render: (row) => open(row) },
                {
                    key: 'type',
                    label: 'Tipo',
                    sortable: true,
                    render: (row) => maintenanceTypeLabels[row.type] ?? row.type ?? '—',
                },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            entityType="service_order"
                            value={row.status}
                            labels={maintenanceStatusLabels}
                            tones={maintenanceStatusTones}
                        />
                    ),
                },
                { key: 'cost', label: 'Custo', sortable: true, render: (row) => formatMoney(row.cost) },
            ];
        case 'stock_movement':
            return [
                { key: 'created_at', label: 'Data', sortable: true, render: (row) => formatDateTime(row.created_at) },
                {
                    key: 'type',
                    label: 'Tipo',
                    sortable: true,
                    render: (row) => stockMovementTypeLabels[row.type] ?? row.type ?? '—',
                },
                {
                    key: 'track',
                    label: 'Pool',
                    sortable: true,
                    render: (row) => stockMovementTrackLabels[row.track] ?? row.track ?? '—',
                },
                { key: 'quantity', label: 'Qtd.', sortable: true, render: (row) => row.quantity ?? '—' },
                { key: 'warehouse', label: 'Depósito', render: (row) => row.warehouse?.name ?? '—' },
            ];
        case 'stock_balance':
            return [
                { key: 'warehouse', label: 'Depósito', render: (row) => row.warehouse?.name ?? '—' },
                { key: 'quantity', label: 'Saldo', sortable: true, render: (row) => row.quantity ?? '—' },
                { key: 'reserved_quantity', label: 'Reservado', sortable: true, render: (row) => row.reserved_quantity ?? '—' },
            ];
        case 'operational_commitment':
            return [
                { key: 'document', label: 'Documento', render: (row) => open(row) },
                {
                    key: 'commitment_type',
                    label: 'Tipo',
                    sortable: true,
                    render: (row) => commitmentTypeLabels[row.commitment_type] ?? row.commitment_type ?? '—',
                },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            value={row.status}
                            entityType="commercial_document"
                            labels={operationalCommitmentStatusLabels}
                            tones={operationalCommitmentStatusTones}
                        />
                    ),
                },
                { key: 'start_date', label: 'Início', sortable: true, render: (row) => formatDate(row.start_date) },
                { key: 'quantity', label: 'Qtd.', sortable: true, render: (row) => row.quantity ?? '—' },
            ];
        case 'movement_item':
            return [
                { key: 'movement', label: 'Movimento', render: (row) => open(row) },
                { key: 'quantity', label: 'Qtd.', sortable: true, render: (row) => row.quantity ?? '—' },
                { key: 'product', label: 'Produto', render: (row) => row.product?.name ?? '—' },
                { key: 'asset', label: 'Bem', render: (row) => row.asset?.serial_number ?? '—' },
            ];
        case 'product_supplier':
            return [
                { key: 'product', label: 'Produto', render: (row) => open(row) },
                { key: 'supplier_sku', label: 'SKU fornecedor', render: (row) => row.supplier_sku ?? '—' },
                { key: 'cost_price', label: 'Custo', render: (row) => formatMoney(row.cost_price) },
            ];
        case 'asset_supplier':
            return [
                { key: 'serial_number', label: 'Série', sortable: true, render: (row) => open(row) },
                { key: 'asset_tag', label: 'Patrimônio', sortable: true, render: (row) => row.asset_tag ?? '—' },
                { key: 'product', label: 'Produto', render: (row) => row.product?.name ?? '—' },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => assetStatusLabel(row.status),
                },
            ];
        case 'price_table_item':
            return [
                {
                    key: 'price_table',
                    label: 'Tabela',
                    render: (row) => (
                        <span>
                            {row.price_table?.name ?? '—'}
                            {row.price_table?.purpose ? (
                                <span className="ml-2 text-xs text-gray-500">
                                    ({priceTablePurposeLabels[row.price_table.purpose] ?? row.price_table.purpose})
                                </span>
                            ) : null}
                        </span>
                    ),
                },
                { key: 'unit_price', label: 'Preço', sortable: true, render: (row) => formatMoney(row.unit_price) },
                { key: 'min_quantity', label: 'Qtd. mín.', sortable: true, render: (row) => row.min_quantity ?? '—' },
            ];
        case 'product_bom':
            return [
                { key: 'product', label: 'Kit / produto pai', render: (row) => open(row) },
                { key: 'quantity', label: 'Qtd.', sortable: true, render: (row) => row.quantity ?? '—' },
            ];
        case 'damage':
            return [
                {
                    key: 'severity',
                    label: 'Gravidade',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            value={row.severity}
                            labels={damageSeverityLabels}
                            tones={damageSeverityTones}
                        />
                    ),
                },
                { key: 'description', label: 'Descrição', render: (row) => row.description ?? '—' },
                { key: 'estimated_cost', label: 'Custo est.', sortable: true, render: (row) => formatMoney(row.estimated_cost) },
            ];
        case 'substitution':
            return [
                { key: 'document', label: 'Documento', render: (row) => open(row) },
                {
                    key: 'status',
                    label: 'Situação',
                    sortable: true,
                    render: (row) => (
                        <StatusBadge
                            value={row.status}
                            labels={substitutionStatusLabels}
                            tones={substitutionStatusTones}
                        />
                    ),
                },
                { key: 'substituted_at', label: 'Substituído em', sortable: true, render: (row) => formatDateTime(row.substituted_at) },
            ];
        default:
            return [
                { key: 'created_at', label: 'Cadastro', sortable: true, render: (row) => formatDateTime(row.created_at) },
            ];
    }
}

export function relatedRecordRowId(row, profile) {
    if (profile === 'movement_item') {
        return row.movement?.id ?? row.id;
    }

    if (profile === 'operational_commitment') {
        return row.commercial_document?.id ?? row.commercial_document_id ?? row.id;
    }

    if (profile === 'product_supplier' || profile === 'product_bom') {
        return row.product?.id ?? row.product_id ?? row.id;
    }

    if (profile === 'price_table_item') {
        return row.price_table?.id ?? row.price_table_id ?? row.id;
    }

    if (profile === 'shipment' || profile === 'return') {
        return row.id;
    }

    return row.id;
}
