import RecordShowPanel from '@/Components/RecordShowPanel';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import {
    availabilityTypeLabels,
    commitmentTypeLabels,
    operationalCommitmentStatusLabels,
    operationalCommitmentStatusTones,
} from '@/config/constants';
import { formatDate } from '@/utils/datetime';
import { formatProductLabel } from '@/utils/productLabel';
import { formatQty } from '@/utils/quantity';

function periodLabel(record) {
    const start = formatDate(record.start_date);
    const end = record.end_date ? formatDate(record.end_date) : 'em aberto';

    return `${start} — ${end}`;
}

function assetLabel(record) {
    if (!record.asset) {
        return null;
    }

    return [record.asset.serial_number, record.asset.asset_tag].filter(Boolean).join(' · ') || null;
}

export default function CommitmentShowPanel({ record }) {
    const statusCatalog = useStatusCatalog('commercial_document');
    const documentNumber = record.document?.number || '—';
    const productName = formatProductLabel(record.product ?? record.asset?.product, '—');
    const typeLabel = commitmentTypeLabels[record.commitment_type] ?? record.commitment_type;

    const statusLabel = statusCatalog.labels?.[record.status] ?? operationalCommitmentStatusLabels[record.status] ?? record.status;

    return (
        <RecordShowPanel
            title={productName}
            eyebrow={`Reserva · ${typeLabel}`}
            eyebrowIcon="bookmark"
            subtitle={documentNumber !== '—' ? `Locação ${documentNumber}` : null}
            meta={[record.document?.customer?.partner?.name]}
            status={record.status}
            badge={(
                <StatusBadge
                    entityType="commercial_document"
                    value={record.status}
                    labels={operationalCommitmentStatusLabels}
                    tones={operationalCommitmentStatusTones}
                    size="lg"
                />
            )}
            facts={[
                { label: 'Período', icon: 'calendar', value: periodLabel(record) },
                { label: 'Quantidade', icon: 'hashtag', value: formatQty(record.quantity) },
                { label: 'Disponibilidade', icon: 'circle-check', value: availabilityTypeLabels[record.availability_type] ?? record.availability_type ?? '—' },
                { label: 'Situação', icon: 'flag', value: statusLabel },
            ]}
            sections={[
                {
                    title: 'Locação',
                    icon: 'file-contract',
                    fields: [
                        { label: 'Locação', icon: 'hashtag', value: documentNumber },
                        { label: 'Cliente', icon: 'user', value: record.document?.customer?.partner?.name },
                        { label: 'Tipo de reserva', icon: 'bookmark', value: typeLabel },
                    ],
                },
                {
                    title: 'Item reservado',
                    icon: 'box',
                    fields: [
                        { label: 'Produto', icon: 'box', value: productName },
                        { label: 'SKU', icon: 'barcode', value: record.product?.sku, mono: true },
                        { label: 'Bem', icon: 'tag', value: assetLabel(record) ?? 'Sem S/N (aguardando alocação)' },
                    ],
                },
            ]}
        />
    );
}
