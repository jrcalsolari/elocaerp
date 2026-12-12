import DefaultKanbanCardBody, { KanbanMetaChip } from '@/Components/Kanban/DefaultKanbanCardBody';
import { documentPartyName, movementCardTitle } from '@/Components/Kanban/kanbanCardMeta';
import { formatDate, formatDateTime } from '@/utils/datetime';

export default function MovementKanbanCard({ row, fallbackTitle = 'Envio' }) {
    const scheduled = row.scheduled_date ? formatDate(row.scheduled_date) : null;
    const occurred = formatDate(row.returned_at ?? row.occurred_at ?? row.shipped_at);

    return (
        <DefaultKanbanCardBody
            row={row}
            amountKey={false}
            title={movementCardTitle(row, fallbackTitle)}
            subtitle={documentPartyName(row)}
            when={scheduled ? `Previsto ${scheduled}` : (occurred !== '—' ? occurred : formatDateTime(row.created_at))}
        >
            {(row.warehouse?.name || (row.items ?? []).some((item) => item.product?.name)) && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {(row.items ?? []).map((item) => item.product?.name).filter(Boolean).slice(0, 2).map((name) => (
                        <KanbanMetaChip key={name}>{name}</KanbanMetaChip>
                    ))}
                    {row.warehouse?.name && (
                        <KanbanMetaChip>{row.warehouse.name}</KanbanMetaChip>
                    )}
                </div>
            )}
        </DefaultKanbanCardBody>
    );
}
