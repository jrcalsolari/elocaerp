import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import { useStatusPanel } from '@/Components/Status/useStatusPanel';
import { formatDateTime } from '@/utils/datetime';
import { useEffect } from 'react';

export function formatStatusDuration(seconds) {
    if (seconds === null || seconds === undefined) {
        return '—';
    }

    if (seconds < 3600) {
        return `${Math.max(1, Math.round(seconds / 60))} min`;
    }

    if (seconds < 172800) {
        return `${(seconds / 3600).toFixed(1).replace('.', ',')} h`;
    }

    return `${(seconds / 86400).toFixed(1).replace('.', ',')} dias`;
}

/** Histórico de situações do registro: de → para, quem, quando, comentário e tempo em cada uma. */
export default function StatusHistoryPanel({ entityType, recordId }) {
    const { panel, loading, load } = useStatusPanel(entityType, recordId);

    useEffect(() => {
        if (!panel) {
            load();
        }
    }, [entityType, recordId]);

    if (!panel) {
        return (
            <p className="p-4 text-sm text-gray-500">
                {loading ? <><Icon name="spinner" className="fa-spin mr-1.5" />Carregando histórico…</> : 'Histórico indisponível.'}
            </p>
        );
    }

    if (panel.history.length === 0) {
        return <p className="p-4 text-sm text-gray-500">Nenhuma mudança de situação registrada.</p>;
    }

    return (
        <ol className="relative space-y-4 border-l border-gray-200 pl-5 dark:border-gray-700">
            {panel.history.map((entry) => (
                <li key={entry.id} className="relative">
                    <span
                        className="absolute -left-[1.6rem] top-1 h-3 w-3 rounded-full ring-4 ring-white dark:ring-gray-950"
                        style={{ backgroundColor: entry.situation.color?.startsWith('#') ? entry.situation.color : '#9CA3AF' }}
                        aria-hidden
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge label={entry.situation.label} color={entry.situation.color} icon={entry.situation.icon} />
                        {entry.is_current && <span className="text-[0.65rem] font-semibold uppercase text-indigo-600">atual</span>}
                        <span className="text-xs text-gray-500">
                            {formatDateTime(entry.entered_at)} · {entry.user ?? 'Sistema'} · {entry.is_current ? 'há ' : ''}{formatStatusDuration(entry.duration_seconds)}
                        </span>
                    </div>
                    {entry.comment && (
                        <p className="mt-1 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700 dark:bg-gray-900 dark:text-gray-300">
                            <Icon name="comment" className="mr-1.5 text-gray-400" />{entry.comment}
                        </p>
                    )}
                </li>
            ))}
        </ol>
    );
}
