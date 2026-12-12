import DefaultKanbanCardBody from '@/Components/Kanban/DefaultKanbanCardBody';
import { formatDateTime } from '@/utils/datetime';

export function fieldVisitCardTitle(row) {
    const os = row?.service_order?.number;
    const seq = row?.sequence;

    if (os && seq != null) {
        return `O.S. ${os} · Visita #${seq}`;
    }

    if (seq != null) {
        return `Visita #${seq}`;
    }

    return os ? `O.S. ${os}` : 'Visita';
}

export default function FieldVisitKanbanCard({ row }) {
    const subtitle = [row?.activity_type?.name, row?.technician_name].filter(Boolean).join(' · ');

    return (
        <DefaultKanbanCardBody
            row={row}
            amountKey={false}
            title={fieldVisitCardTitle(row)}
            subtitle={subtitle || '—'}
            when={row?.scheduled_at ? formatDateTime(row.scheduled_at) : null}
        />
    );
}
