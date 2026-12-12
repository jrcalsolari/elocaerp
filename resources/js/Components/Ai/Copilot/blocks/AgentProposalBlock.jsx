import Icon from '@/Components/Icon';
import { resolveTabMeta } from '@/config/routeTabs';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { router } from '@inertiajs/react';

const CLASSIFICATION_STYLE = {
    monitor: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-200 dark:ring-sky-800',
    alert: 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:ring-amber-800',
    correct_with_approval: 'bg-indigo-50 text-indigo-700 ring-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-200 dark:ring-indigo-800',
    prevent: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-200 dark:ring-emerald-800',
};

const WEEKDAYS = ['', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'];

function describeTrigger(flow) {
    if (flow.kind === 'once') {
        return 'Uma vez, logo após a confirmação';
    }

    const trigger = flow.trigger ?? {};
    const parts = [];

    if (trigger.daily_at) {
        parts.push(`Todo dia às ${trigger.daily_at}`);
    }

    if (Array.isArray(trigger.weekly_days) && trigger.weekly_days.length > 0) {
        parts.push(`${trigger.weekly_days.map((day) => WEEKDAYS[day] ?? day).join(', ')}${trigger.weekly_time ? ` às ${trigger.weekly_time}` : ''}`);
    }

    if (trigger.poll_minutes) {
        parts.push(`A cada ${trigger.poll_minutes} min`);
    }

    if (flow.events?.length > 0) {
        parts.push(`Quando acontecer: ${flow.events.join(', ')}`);
    }

    if (trigger.cron) {
        parts.push(`Agenda ${trigger.cron}`);
    }

    return parts.join(' · ') || 'Recorrente';
}

/**
 * Proposta de agente da Central (delegar / nunca mais). Só informa: a criação depende do cartão de confirmação
 * e tudo nasce desligado.
 */
export default function AgentProposalBlock({ block }) {
    const { openTab } = useWorkspaceTabs();
    const agent = block.agent ?? {};
    const flow = block.flow ?? {};

    const openCentral = () => {
        const meta = resolveTabMeta('automation.agents.index');
        openTab({ route: 'automation.agents.index', title: meta.title, icon: meta.icon });
        router.visit(route('automation.agents.index'), { preserveState: false });
    };

    return (
        <article className="space-y-3 rounded-xl border border-violet-200 bg-gradient-to-br from-white to-violet-50/60 p-3 shadow-sm dark:border-violet-900 dark:from-gray-900 dark:to-violet-950/30">
            <div className="flex items-start gap-2.5">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-violet-500 to-indigo-600 text-white shadow-sm">
                    <Icon name="robot" className="text-sm" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-[10px] font-semibold uppercase tracking-wider text-violet-600 dark:text-violet-300">
                        {block.mode === 'reuse' ? 'Reaproveitar agente da Central' : 'Novo agente na Central'}
                    </p>
                    <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{agent.name}</h4>
                    <p className="mt-0.5 text-xs text-gray-600 dark:text-gray-300">{block.summary}</p>
                </div>
                <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ${CLASSIFICATION_STYLE[block.classification] ?? CLASSIFICATION_STYLE.monitor}`}>
                    {block.classification_label}
                </span>
            </div>

            <dl className="grid grid-cols-2 gap-2 text-xs">
                <div className="rounded-lg bg-white/80 px-2.5 py-1.5 dark:bg-gray-900/60">
                    <dt className="text-[10px] font-medium uppercase tracking-wide text-gray-400">Autonomia</dt>
                    <dd className="text-gray-800 dark:text-gray-100">{agent.autonomy_label}</dd>
                </div>
                <div className="rounded-lg bg-white/80 px-2.5 py-1.5 dark:bg-gray-900/60">
                    <dt className="text-[10px] font-medium uppercase tracking-wide text-gray-400">Quando roda</dt>
                    <dd className="text-gray-800 dark:text-gray-100">{describeTrigger(flow)}</dd>
                </div>
                <div className="col-span-2 rounded-lg bg-white/80 px-2.5 py-1.5 dark:bg-gray-900/60">
                    <dt className="text-[10px] font-medium uppercase tracking-wide text-gray-400">Fluxo</dt>
                    <dd className="text-gray-800 dark:text-gray-100">
                        {flow.name}
                        {agent.internet_access && <span className="ml-1.5 text-[10px] text-sky-600">· usa internet</span>}
                    </dd>
                </div>
            </dl>

            {agent.instructions && (
                <details className="rounded-lg bg-white/80 px-2.5 py-1.5 text-xs dark:bg-gray-900/60">
                    <summary className="cursor-pointer text-[11px] font-medium text-violet-700 dark:text-violet-300">Ver instruções do agente</summary>
                    <p className="mt-1 whitespace-pre-line text-gray-700 dark:text-gray-200">{agent.instructions}</p>
                </details>
            )}

            {block.approval_actions?.length > 0 && (
                <div>
                    <p className="text-[11px] font-semibold text-gray-500">Pede sua aprovação antes de</p>
                    <ul className="list-inside list-disc text-xs text-gray-600 dark:text-gray-300">
                        {block.approval_actions.map((item) => <li key={item}>{item}</li>)}
                    </ul>
                </div>
            )}

            {block.limitations?.length > 0 && (
                <div className="rounded-lg bg-amber-50/80 px-2.5 py-1.5 dark:bg-amber-950/30">
                    <p className="text-[11px] font-semibold text-amber-800 dark:text-amber-200">O que este agente não faz</p>
                    <ul className="list-inside list-disc text-xs text-amber-900/80 dark:text-amber-100/80">
                        {block.limitations.map((item) => <li key={item}>{item}</li>)}
                    </ul>
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-[10px] text-gray-500">Nasce desligado · nada é criado sem a sua confirmação.</p>
                <button
                    type="button"
                    onClick={openCentral}
                    className="inline-flex items-center gap-1 rounded-lg border border-violet-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-violet-700 transition hover:border-violet-400 hover:bg-violet-50 dark:border-violet-800 dark:bg-gray-900 dark:text-violet-200"
                >
                    <Icon name="arrow-up-right-from-square" className="text-[9px]" />
                    Abrir na Central
                </button>
            </div>
        </article>
    );
}
