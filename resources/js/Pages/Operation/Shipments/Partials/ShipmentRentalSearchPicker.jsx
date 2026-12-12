import ContextSearchPicker from '@/Components/Form/ContextSearchPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { formatQty } from '@/utils/quantity';
import { useMemo } from 'react';

const formatDate = (value) =>
    value ? new Date(`${value}T00:00:00`).toLocaleDateString('pt-BR') : '—';

export default function ShipmentRentalSearchPicker({
    selectedRentalId = null,
    onSelect,
    fullscreen = false,
}) {
    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Locação',
                render: (row) => row.number ?? '—',
            },
            {
                key: 'customer_name',
                label: 'Cliente',
                render: (row) => row.customer_name ?? '—',
            },
            {
                key: 'period',
                label: 'Período',
                render: (row) => `${formatDate(row.start_date)} – ${formatDate(row.end_date)}`,
            },
            {
                key: 'pending',
                label: 'A enviar',
                render: (row) => {
                    const lines = Number(row.pending_lines ?? 0);
                    const qty = formatQty(row.pending_quantity);

                    return lines > 0 ? `${lines} item(ns) · ${qty}` : '—';
                },
            },
            {
                key: 'status',
                label: 'Situação',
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
                key: 'select',
                label: '',
                render: (row) => (
                    <PrimaryButton
                        type="button"
                        className="!py-1 !text-xs"
                        onClick={() => onSelect?.(row)}
                    >
                        {selectedRentalId === row.id ? 'Selecionada' : 'Enviar'}
                    </PrimaryButton>
                ),
            },
        ],
        [onSelect, selectedRentalId],
    );

    return (
        <ContextSearchPicker
            fetchRoute={route('operation.shipments.search-rentals')}
            columns={columns}
            searchPlaceholder="Buscar locação ou cliente..."
            onSelect={onSelect}
            fullscreen={fullscreen}
            loadingMessage="Carregando locações prontas para envio…"
            errorMessage="Não foi possível buscar locações."
            emptyState={{
                title: 'Nenhuma locação para enviar',
                description: 'Somente locações confirmadas com saldo pendente aparecem aqui.',
            }}
        />
    );
}
