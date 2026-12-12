import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import ListSummaryChips from '@/Components/ListSummaryChips';
import StatusBadge from '@/Components/StatusBadge';
import { PROPOSAL_KIND_META } from '@/Pages/Platform/Activation/activationConstants';
import { useEffect, useMemo } from 'react';

const STATUS_TONES = {
    approved: 'green',
    rejected: 'red',
    pending: 'amber',
};

export default function ActivationHistoryTab({ proposalHistory, onPageChange, onPerPageChange, onRenderStatus = null }) {
    const paginator = proposalHistory?.data ? proposalHistory : null;
    const rows = paginator?.data ?? (Array.isArray(proposalHistory) ? proposalHistory : []);

    const summary = useMemo(() => {
        const approved = rows.filter((row) => row.status === 'approved').length;
        const rejected = rows.filter((row) => row.status === 'rejected').length;

        return [
            { key: 'total', label: 'Decisões', value: paginator?.total ?? rows.length, tone: 'gray' },
            { key: 'approved', label: 'Aceitas', value: approved, tone: 'green' },
            { key: 'rejected', label: 'Rejeitadas', value: rejected, tone: 'red' },
        ];
    }, [paginator?.total, rows]);

    useEffect(() => {
        if (!onRenderStatus) {
            return undefined;
        }

        if (rows.length === 0 && !paginator?.total) {
            onRenderStatus(null);

            return undefined;
        }

        onRenderStatus(<ListSummaryChips items={summary} className="mb-0" />);

        return () => onRenderStatus(null);
    }, [onRenderStatus, paginator?.total, rows.length, summary]);

    const columns = useMemo(
        () => [
            {
                key: 'kind',
                label: 'Tipo',
                sortable: false,
                render: (row) => PROPOSAL_KIND_META[row.kind]?.title ?? row.kind_label,
            },
            {
                key: 'label',
                label: 'Registro',
                sortable: false,
                render: (row) =>
                    row.kind === 'commercial_document'
                        ? `${row.commercial_type_label ?? row.payload?.commercial_type} · NF ${row.payload?.number ?? '—'}`
                        : row.payload?.name ?? '—',
            },
            {
                key: 'status',
                label: 'Decisão',
                sortable: false,
                render: (row) => (
                    <StatusBadge
                        value={row.status}
                        labels={{ [row.status]: row.status_label }}
                        tones={STATUS_TONES}
                    />
                ),
            },
        ],
        [],
    );

    if (rows.length === 0 && !paginator?.total) {
        return (
            <EmptyState
                icon="clock-rotate-left"
                title="Nenhuma decisão ainda"
                message="Aprovações e rejeições aparecerão aqui."
            />
        );
    }

    return (
        <div className="space-y-3">
            {!onRenderStatus && <ListSummaryChips items={summary} className="mb-0" />}
            <DataTable
                columns={columns}
                paginator={paginator ?? undefined}
                rows={paginator ? undefined : rows}
                scrollBody
                pageQueryKey="proposals_history_page"
                onPageChange={onPageChange}
                onPerPageChange={onPerPageChange}
                emptyState={
                    <EmptyState
                        icon="clock-rotate-left"
                        title="Nenhuma decisão ainda"
                        message="Aprovações e rejeições aparecerão aqui."
                    />
                }
            />
        </div>
    );
}