import ContextSearchPicker from '@/Components/Form/ContextSearchPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { useMemo } from 'react';

const formatDate = (value) =>
    value ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('pt-BR') : '—';

export default function RentalReturnSearchPicker({
    tqlSchema = [],
    fieldLabels = {},
    initialFilters = {},
    selectedRentalId = null,
    onSelect,
    fullscreen = false,
}) {
    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Locação',
                sortable: true,
                render: (row) => row.number ?? '—',
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) => row.customer?.name ?? '—',
            },
            {
                key: 'period',
                label: 'Período',
                render: (row) => `${formatDate(row.start_date)} – ${formatDate(row.end_date)}`,
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge
                        entityType="rental"
                        value={row.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                    />
                ),
            },
            {
                key: 'returnable_count',
                label: 'A devolver',
                render: (row) => {
                    const lines = Number(row.returnable_count ?? 0);

                    return lines > 0 ? `${lines} item(ns)` : '—';
                },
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
                        {selectedRentalId === row.id ? 'Selecionada' : 'Receber'}
                    </PrimaryButton>
                ),
            },
        ],
        [onSelect, selectedRentalId],
    );

    return (
        <ContextSearchPicker
            fetchRoute={route('operation.rental-returns.search-rentals')}
            columns={columns}
            searchPlaceholder="Buscar locação ou cliente..."
            tqlSchema={tqlSchema}
            fieldLabels={fieldLabels}
            initialFilters={initialFilters}
            onSelect={onSelect}
            fullscreen={fullscreen}
            loadingMessage="Carregando locações…"
            errorMessage="Não foi possível buscar locações."
            emptyState={{
                title: 'Nenhuma locação com itens em posse',
                description: 'Somente locações com envio e saldo para retorno aparecem aqui.',
            }}
        />
    );
}
