import AgentRunDetailsPanel, { RunStatusBadge } from '@/Components/Automation/AgentRunDetailsPanel';
import MarkdownContent from '@/Components/Construtor/MarkdownContent';
import Icon from '@/Components/Icon';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { formatDateTime } from '@/utils/datetime';
import { useEffect, useState } from 'react';

export default function AgentDiaryModal({ show, loading, diary, onClose }) {
    const [expandedRunId, setExpandedRunId] = useState(null);

    useEffect(() => {
        setExpandedRunId(null);
    }, [diary?.agent?.id]);

    if (!show) {
        return null;
    }

    const title = diary?.agent?.name ?? 'Diário do agente';
    const runs = diary?.runs ?? [];

    return (
        <FormModalLayout
            title={`Diário — ${title}`}
            subtitle="Execuções, passos e erros registrados pelo fluxo"
            icon="clock-rotate-left"
            tone="indigo"
            onClose={onClose}
            mainClassName="min-h-0 overflow-y-auto px-4 py-4 sm:px-6"
            actions={
                <button
                    type="button"
                    onClick={onClose}
                    className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    Fechar
                </button>
            }
        >
            {loading ? (
                <div className="flex flex-col items-center gap-3 py-16 text-center text-sm text-gray-500 dark:text-gray-400">
                    <Icon name="circle-notch" className="h-8 w-8 animate-spin text-indigo-500" />
                    Carregando execuções…
                </div>
            ) : runs.length === 0 ? (
                <div className="flex flex-col items-center gap-2 py-16 text-center">
                    <Icon name="clipboard-list" className="h-10 w-10 text-gray-300" />
                    <p className="text-sm font-medium text-gray-900 dark:text-white">Nenhuma execução ainda</p>
                    <p className="max-w-sm text-sm text-gray-500 dark:text-gray-400">
                        Quando o fluxo rodar com este cargo ligado, o resumo e os passos aparecerão aqui.
                    </p>
                </div>
            ) : (
                <ul className="space-y-3">
                    {runs.map((run) => {
                        const expanded = expandedRunId === run.id;

                        return (
                            <li
                                key={run.id}
                                className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900"
                            >
                                <button
                                    type="button"
                                    className="flex w-full items-start justify-between gap-3 text-left"
                                    onClick={() => setExpandedRunId(expanded ? null : run.id)}
                                    aria-expanded={expanded}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <RunStatusBadge status={run.status} label={run.status_label} />
                                            <span className="text-xs text-gray-500 dark:text-gray-400">
                                                {formatDateTime(run.started_at ?? run.created_at)}
                                            </span>
                                        </div>
                                        <div className="mt-2 text-sm text-gray-800 dark:text-gray-100">
                                            {run.summary ? (
                                                <MarkdownContent text={run.summary} />
                                            ) : (
                                                'Sem resumo.'
                                            )}
                                        </div>
                                    </div>
                                    <Icon
                                        name={expanded ? 'chevron-up' : 'chevron-down'}
                                        className="mt-1 h-4 w-4 shrink-0 text-gray-400"
                                    />
                                </button>
                                {expanded ? (
                                    <div className="mt-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                                        <AgentRunDetailsPanel run={run} showChildRuns={false} />
                                    </div>
                                ) : null}
                            </li>
                        );
                    })}
                </ul>
            )}
        </FormModalLayout>
    );
}