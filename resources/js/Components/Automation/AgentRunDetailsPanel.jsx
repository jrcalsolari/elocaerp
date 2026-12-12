import MarkdownContent from '@/Components/Construtor/MarkdownContent';
import Icon from '@/Components/Icon';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { formatDateTime } from '@/utils/datetime';
import { openWorkspaceListModal } from '@/utils/workspacePartialVisit';
import { router } from '@inertiajs/react';

export function RunStatusBadge({ status, label }) {
    const tones = {
        completed: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200',
        failed: 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-200',
        running: 'bg-amber-100 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
        skipped: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
    };

    return (
        <span
            className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${tones[status] ?? tones.skipped}`}
        >
            {label}
        </span>
    );
}

export function formatRunDuration(seconds) {
    if (seconds == null || Number.isNaN(seconds)) {
        return null;
    }

    if (seconds < 60) {
        return `${seconds}s`;
    }

    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    return rest > 0 ? `${minutes}min ${rest}s` : `${minutes}min`;
}

function EvaluationMetaBlock({ meta }) {
    if (!meta || Object.keys(meta).length === 0) {
        return null;
    }

    const lines = [];

    if (meta.condition_passed === false) {
        lines.push('A condição do fluxo não foi atendida (ramo sem passos).');
    }
    if (meta.condition_passed === true && meta.flow_branch) {
        lines.push(`Ramo ${meta.flow_branch === 'yes' ? 'Sim' : 'Não'} do diagrama.`);
    }
    if (meta.original_idempotency_key) {
        lines.push('Chave de idempotência já processada neste fluxo.');
    }

    if (lines.length === 0) {
        return null;
    }

    return (
        <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            <ul className="list-inside list-disc space-y-0.5">
                {lines.map((line) => (
                    <li key={line}>{line}</li>
                ))}
            </ul>
        </div>
    );
}

function SubjectLinkButton({ subjectLink }) {
    const { openTab } = useWorkspaceTabs();

    if (!subjectLink?.record_id) {
        return null;
    }

    const open = () => {
        if (subjectLink.link_mode === 'route') {
            router.visit(route(subjectLink.route_name, subjectLink.record_id));

            return;
        }

        openTab({ route: subjectLink.route_name, title: subjectLink.label, icon: 'file' });
        openWorkspaceListModal({
            routeName: subjectLink.route_name,
            type: subjectLink.modal_type,
            recordId: subjectLink.record_id,
        });
    };

    return (
        <button
            type="button"
            onClick={open}
            className="inline-flex items-center gap-1.5 text-sm font-medium text-indigo-700 hover:text-indigo-600 dark:text-indigo-300 dark:hover:text-indigo-200"
        >
            <Icon name="arrow-up-right-from-square" className="h-3.5 w-3.5" />
            {subjectLink.label}
        </button>
    );
}

export default function AgentRunDetailsPanel({ run, showChildRuns = true }) {
    if (!run) {
        return (
            <div className="flex flex-col items-center justify-center gap-2 py-16 text-center text-sm text-gray-500 dark:text-gray-400">
                <Icon name="clipboard-list" className="h-10 w-10 text-gray-300" />
                Selecione um evento na lista para ver o detalhe.
            </div>
        );
    }

    const hasSteps = Array.isArray(run.steps_log) && run.steps_log.length > 0;
    const hasContext = run.context && Object.keys(run.context).length > 0;
    const children = showChildRuns ? (run.child_runs ?? []) : [];

    return (
        <div className="space-y-4 text-sm">
            <header className="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-3 dark:border-gray-800">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <RunStatusBadge status={run.status} label={run.status_label} />
                        {run.skip_reason_label ? (
                            <span className="text-xs text-gray-500 dark:text-gray-400">{run.skip_reason_label}</span>
                        ) : null}
                    </div>
                    {run.summary ? (
                        <MarkdownContent
                            text={run.summary}
                            className="mt-2 font-medium text-gray-900 dark:text-white"
                        />
                    ) : (
                        <p className="mt-2 font-medium text-gray-900 dark:text-white">Sem resumo.</p>
                    )}
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {formatDateTime(run.started_at ?? run.created_at)}
                        {run.automation_name ? ` · ${run.automation_name}` : ''}
                    </p>
                </div>
            </header>

            {run.error_message ? (
                <p className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100">
                    {run.error_message}
                </p>
            ) : null}

            <EvaluationMetaBlock meta={run.evaluation_meta} />

            <dl className="grid gap-2 sm:grid-cols-2">
                <div>
                    <dt className="text-xs font-medium uppercase tracking-wide text-gray-400">Gatilho</dt>
                    <dd className="text-gray-800 dark:text-gray-100">{run.trigger_label}</dd>
                </div>
                {run.agent_name ? (
                    <div>
                        <dt className="text-xs font-medium uppercase tracking-wide text-gray-400">Cargo</dt>
                        <dd className="text-gray-800 dark:text-gray-100">{run.agent_name}</dd>
                    </div>
                ) : null}
                {run.duration_seconds != null ? (
                    <div>
                        <dt className="text-xs font-medium uppercase tracking-wide text-gray-400">Duração</dt>
                        <dd className="text-gray-800 dark:text-gray-100">{formatRunDuration(run.duration_seconds)}</dd>
                    </div>
                ) : null}
                {run.subject_link ? (
                    <div className="sm:col-span-2">
                        <dt className="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">Registro</dt>
                        <dd>
                            <SubjectLinkButton subjectLink={run.subject_link} />
                        </dd>
                    </div>
                ) : null}
            </dl>

            {hasSteps ? (
                <div>
                    <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        Linha do tempo
                    </p>
                    <ol className="list-decimal space-y-2 pl-5 text-gray-700 dark:text-gray-300">
                        {run.steps_log.map((step, index) => (
                            <li key={`${run.id}-step-${index}`} className="leading-snug">
                                {step}
                            </li>
                        ))}
                    </ol>
                </div>
            ) : null}

            {children.length > 0 ? (
                <div>
                    <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        Subfluxos
                    </p>
                    <ul className="space-y-2">
                        {children.map((child) => (
                            <li
                                key={child.id}
                                className="rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <RunStatusBadge status={child.status} label={child.status_label} />
                                    <span className="text-xs text-gray-500">{child.automation_name}</span>
                                </div>
                                <MarkdownContent text={child.summary} className="mt-1 text-gray-800 dark:text-gray-200" />
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}

            {hasContext ? (
                <details className="rounded-lg border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/60">
                    <summary className="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-300">
                        Contexto técnico (JSON)
                    </summary>
                    <pre className="max-h-48 overflow-auto border-t border-gray-200 px-3 py-2 text-xs text-gray-700 dark:border-gray-700 dark:text-gray-300">
                        {JSON.stringify(run.context, null, 2)}
                    </pre>
                </details>
            ) : null}
        </div>
    );
}