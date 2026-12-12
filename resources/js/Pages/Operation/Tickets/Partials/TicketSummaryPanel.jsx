import {
    ticketCategoryLabels,
    ticketPriorityLabels,
} from '@/config/constants';

export default function TicketSummaryPanel({
    branch,
    partnerName,
    subject,
    category,
    priority,
    fileCount = 0,
    sla = null,
    status = null,
}) {
    return (
        <div className="space-y-4 rounded-xl border border-gray-200 bg-gray-50/80 p-4 dark:border-gray-700 dark:bg-gray-900/50">
            <div>
                <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Resumo</h3>
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    SLA calculado em hora útil da filial selecionada.
                </p>
            </div>

            <dl className="space-y-3 text-sm">
                <SummaryRow label="Filial" value={branch?.name ?? '—'} />
                <SummaryRow label="Cliente" value={partnerName || '—'} />
                <SummaryRow label="Assunto" value={subject || '—'} />
                <SummaryRow label="Categoria" value={ticketCategoryLabels[category] ?? '—'} />
                <SummaryRow label="Prioridade" value={ticketPriorityLabels[priority] ?? '—'} />
                {status && <SummaryRow label="Situação" value={status} />}
                {fileCount > 0 && <SummaryRow label="Anexos" value={`${fileCount} arquivo(s)`} />}
            </dl>

            {sla && (
                <div className="rounded-lg border border-indigo-200 bg-indigo-50/70 p-3 text-xs text-indigo-900 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100">
                    <p className="font-medium">Prazos SLA</p>
                    {sla.first_response_due_at && (
                        <p className="mt-1">1ª resposta: {formatDue(sla.first_response_due_at)}</p>
                    )}
                    {sla.resolution_due_at && (
                        <p className="mt-0.5">Resolução: {formatDue(sla.resolution_due_at)}</p>
                    )}
                </div>
            )}
        </div>
    );
}

function SummaryRow({ label, value }) {
    return (
        <div>
            <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">{label}</dt>
            <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{value}</dd>
        </div>
    );
}

function formatDue(value) {
    if (!value) {
        return '—';
    }
    return new Date(value).toLocaleString('pt-BR');
}
