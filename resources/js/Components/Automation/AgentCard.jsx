import AgentInstructionsView from '@/Components/Automation/AgentInstructionsView';
import { RunStatusBadge } from '@/Components/Automation/AgentRunDetailsPanel';
import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import RichContent from '@/Components/RichContent';
import { router } from '@inertiajs/react';

function Badge({ tone, children }) {
    const tones = {
        internet: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
        connection: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
        muted: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
        flows: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200',
    };

    return (
        <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ${tones[tone] ?? tones.muted}`}>
            {children}
        </span>
    );
}

export default function AgentCard({
    agent,
    onViewFlow,
    onEdit,
    onViewDiary,
    onViewFlowUsage,
    highlightForTour = false,
}) {
    const confirm = useConfirm();
    const flowCount = agent.flow_usage_count ?? 0;
    const canDelete = !agent.catalog_key && flowCount === 0;

    const removeAgent = async () => {
        const ok = await confirm({
            title: 'Excluir agente',
            message:
                'O histórico deste cargo será removido. Só é possível quando ele não estiver em nenhum fluxo. Confirma?',
            confirmLabel: 'Excluir agente',
            variant: 'danger',
        });
        if (ok) {
            router.delete(route('automation.agents.destroy', agent.id), {
                preserveScroll: true,
                only: ['agents', 'flash'],
            });
        }
    };

    return (
        <article
            {...(highlightForTour ? { 'data-tour': 'automation-agent-card-sample' } : {})}
            className="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900"
        >
            <header className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-lg font-semibold text-gray-900 dark:text-white">{agent.name}</h2>
                    <p className="text-sm text-gray-500 dark:text-gray-400">{agent.autonomy_label}</p>
                    {agent.paused_by_failures && (
                        <p className="mt-1 text-sm text-rose-600 dark:text-rose-400">Pausado após falhas repetidas.</p>
                    )}
                </div>
                {onViewFlowUsage ? (
                    <button
                        type="button"
                        onClick={() => onViewFlowUsage(agent)}
                        className="shrink-0 rounded-lg border border-gray-200 px-3 py-1.5 text-left text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                        title="Ver em quais fluxos este cargo aparece"
                    >
                        <span className="flex items-center gap-1.5">
                            <Icon name="diagram-project" className="h-3.5 w-3.5 text-indigo-500" />
                            {flowCount === 0 ? 'Sem fluxos' : `${flowCount} fluxo${flowCount === 1 ? '' : 's'}`}
                        </span>
                    </button>
                ) : null}
            </header>

            <AgentInstructionsView instructions={agent.instructions} />

            <div className="flex flex-wrap gap-2">
                {agent.internet_access ? (
                    <Badge tone="internet">
                        {agent.internet_access_reason ?? 'Pesquisa na internet'}
                    </Badge>
                ) : (
                    <Badge tone="muted">Sem internet</Badge>
                )}
                {agent.needs_connection && (
                    <Badge tone="connection">{agent.needs_connection_reason ?? 'Precisa de conexão'}</Badge>
                )}
                {agent.catalog_key && <Badge tone="muted">Pronto</Badge>}
                {flowCount > 0 ? (
                    <Badge tone="flows">
                        Usado em {flowCount} {flowCount === 1 ? 'fluxo' : 'fluxos'}
                    </Badge>
                ) : null}
            </div>

            {agent.recent_runs?.length > 0 && (
                <div className="rounded-xl bg-gray-50 p-3 text-sm dark:bg-gray-800/60">
                    <p className="mb-1 font-medium text-gray-700 dark:text-gray-200">Últimas execuções</p>
                    <ul className="space-y-1 text-gray-600 dark:text-gray-400">
                        {agent.recent_runs.map((run) => (
                            <li key={run.id} className="flex flex-col gap-1">
                                <RunStatusBadge status={run.status} label={run.status_label} />
                                {run.summary ? (
                                    <RichContent text={run.summary} />
                                ) : (
                                    <span>Execução registrada.</span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <footer className="mt-auto flex flex-wrap gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                {onViewFlow && (
                    <button
                        type="button"
                        onClick={onViewFlow}
                        className="inline-flex items-center gap-2 rounded-lg border border-indigo-200 bg-indigo-50/80 px-3 py-2 text-sm font-medium text-indigo-800 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100 dark:hover:bg-indigo-950/60"
                    >
                        <Icon name="diagram-project" className="h-4 w-4" />
                        Ir para Fluxos
                    </button>
                )}
                {onEdit && (
                    <button
                        type="button"
                        onClick={() => onEdit(agent)}
                        className="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                    >
                        <Icon name="pen-to-square" className="h-4 w-4" />
                        Editar cargo
                    </button>
                )}
                {onViewDiary ? (
                    <button
                        type="button"
                        onClick={() => onViewDiary(agent)}
                        className="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                    >
                        <Icon name="clock-rotate-left" className="h-4 w-4" />
                        Ver diário
                    </button>
                ) : null}
                {canDelete && (
                    <button
                        type="button"
                        onClick={() => void removeAgent()}
                        className="inline-flex items-center gap-2 rounded-lg border border-rose-200 px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40"
                    >
                        <Icon name="trash" className="h-4 w-4" />
                        Excluir
                    </button>
                )}
            </footer>
        </article>
    );
}