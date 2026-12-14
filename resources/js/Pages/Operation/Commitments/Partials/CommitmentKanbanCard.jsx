import DefaultKanbanCardBody, { KanbanMetaChip } from '@/Components/Kanban/DefaultKanbanCardBody';
import { documentPartyName } from '@/Components/Kanban/kanbanCardMeta';
import { commitmentTypeLabels } from '@/config/constants';
import CommitmentDerivedFlag from '@/Pages/Operation/Commitments/Partials/CommitmentDerivedFlag';
import { formatDate } from '@/utils/datetime';
import { formatProductLabel } from '@/utils/productLabel';

function periodLabel(row) {
    const start = formatDate(row.start_date);
    const end = row.end_date ? formatDate(row.end_date) : 'em aberto';

    return `${start} — ${end}`;
}

export default function CommitmentKanbanCard({ row }) {
    const typeLabel = commitmentTypeLabels[row.commitment_type] ?? row.commitment_type;

    return (
        <DefaultKanbanCardBody
            row={row}
            amountKey={false}
            title={row.document?.number || 'Reserva'}
            subtitle={formatProductLabel(row.product ?? row.asset?.product, documentPartyName(row) || '—')}
            when={periodLabel(row)}
        >
            {(typeLabel || row.released_by_origin || row.expired_without_shipment) && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {typeLabel && <KanbanMetaChip>{typeLabel}</KanbanMetaChip>}
                    <CommitmentDerivedFlag row={row} />
                </div>
            )}
        </DefaultKanbanCardBody>
    );
}
