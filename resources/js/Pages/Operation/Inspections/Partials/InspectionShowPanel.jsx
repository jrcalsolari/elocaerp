import RecordShowPanel from '@/Components/RecordShowPanel';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { inspectionStatusLabels, inspectionStatusTones, returnStatusLabels } from '@/config/constants';

const formatDate = (value) =>
    value ? new Date(value).toLocaleDateString('pt-BR') : '—';

const concludedInspection = new Set(['approved', 'rejected']);

function formatInspectedAt(record) {
    if (!concludedInspection.has(record?.status)) {
        return '—';
    }

    return formatDate(record.inspected_at ?? record.occurred_at);
}

export default function InspectionShowPanel({ record }) {
    const returnCatalog = useStatusCatalog('stock_return');
    const assetLabel = record.asset_label
        || record.asset?.serial_number
        || record.asset?.asset_tag
        || record.asset?.product?.name
        || '—';

    const movement = record.return_entry ?? record.returnEntry ?? record.movement;
    const returnLabel = movement
        ? `${returnCatalog.labels?.[movement.status] ?? returnStatusLabels[movement.status] ?? movement.status} · ${formatDate(movement.occurred_at ?? movement.returned_at)}`
        : null;
    const inspector = record.inspector_name || record.inspector?.name;

    return (
        <RecordShowPanel
            title={assetLabel !== '—' ? assetLabel : 'Vistoria'}
            eyebrow="Vistoria"
            eyebrowIcon="clipboard-check"
            subtitle={record.asset?.product?.name && record.asset.product.name !== assetLabel ? record.asset.product.name : null}
            status={record.status}
            badge={<StatusBadge entityType="inspection" value={record.status} labels={inspectionStatusLabels} tones={inspectionStatusTones} size="lg" />}
            facts={[
                { label: 'Inspetor', icon: 'user-check', value: inspector ?? '—' },
                { label: 'Inspecionado em', icon: 'calendar-check', value: formatInspectedAt(record) },
                { label: 'Devolução', icon: 'rotate-left', value: returnLabel ?? '—' },
            ]}
            sections={[
                {
                    title: 'Bem vistoriado',
                    icon: 'tag',
                    fields: [
                        { label: 'Bem', icon: 'tag', value: assetLabel },
                        { label: 'Produto', icon: 'box', value: record.asset?.product?.name },
                        { label: 'Devolução', icon: 'rotate-left', value: returnLabel },
                    ],
                },
                {
                    title: 'Laudo',
                    icon: 'file-lines',
                    columns: 1,
                    fields: [
                        { label: 'Laudo / observações', value: record.notes ? <span className="whitespace-pre-wrap">{record.notes}</span> : null, span: 'full' },
                    ],
                },
            ]}
        />
    );
}
