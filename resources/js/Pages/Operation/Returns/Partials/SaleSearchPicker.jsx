import ContextSearchPicker from '@/Components/Form/ContextSearchPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { useMemo } from 'react';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';

export default function SaleSearchPicker({
    tqlSchema = [],
    fieldLabels = {},
    initialFilters = {},
    selectedSaleId = null,
    onSelect,
    fullscreen = false,
}) {
    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Número',
                sortable: true,
                render: (row) => row.number ?? '—',
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) => row.customer?.name ?? '—',
            },
            {
                key: 'issue_date',
                label: 'Emissão',
                sortable: true,
                render: (row) => formatDate(row.issue_date),
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge
                        entityType="sale"
                        value={row.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                    />
                ),
            },
            {
                key: 'total',
                label: 'Total',
                sortable: true,
                render: (row) => formatMoney(row.total),
            },
            {
                key: 'select',
                label: '',
                render: (row) => (
                    <PrimaryButton
                        type="button"
                        className="!py-1 !text-xs"
                        onClick={() => onSelect?.(row)}
                    >
                        {selectedSaleId === row.id ? 'Selecionada' : 'Selecionar'}
                    </PrimaryButton>
                ),
            },
        ],
        [onSelect, selectedSaleId],
    );

    return (
        <ContextSearchPicker
            fetchRoute={route('operation.returns.search-sales')}
            columns={columns}
            searchPlaceholder="Buscar venda..."
            tqlSchema={tqlSchema}
            fieldLabels={fieldLabels}
            initialFilters={initialFilters}
            onSelect={onSelect}
            fullscreen={fullscreen}
            loadingMessage="Carregando vendas…"
            errorMessage="Não foi possível buscar vendas."
            emptyState={{
                title: 'Nenhuma venda encontrada',
                description: 'Ajuste a busca ou os filtros para localizar a venda de origem.',
            }}
        />
    );
}
