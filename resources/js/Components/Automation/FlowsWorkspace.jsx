import FlowEditor from '@/Components/Automation/FlowEditor';
import FlowTriggerEditModal from '@/Components/Automation/FlowTriggerEditModal';
import { useTriggerCatalog } from '@/Components/Automation/TriggerCatalogContext';
import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import { describeTriggerConfig } from '@/config/automationLabels';
import {
    ASYNC_RUN_POLL_MAX,
    ASYNC_RUN_POLL_MS,
    asyncManualRunSettled,
    auditFlowManualRunSettled,
    collectAgentIdsForFlow,
    collectAuditRunIdsForFlow,
    collectRecentRunIds,
    mergeRunIdSets,
} from '@/utils/automationAsyncRunPoll';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

export default function FlowsWorkspace({
    flows,
    agents,
    connections,
    flowConditionSchema,
    filterShortcuts = [],
    selectedFlowId,
    onSelectFlow,
    onGoToAgents,
    onCreateFlow,
}) {
    const selected = flows.find((f) => f.id === selectedFlowId) ?? flows[0];
    const [editorMeta, setEditorMeta] = useState({ stepCount: null, dirty: false });
    const [editTriggerOpen, setEditTriggerOpen] = useState(false);
    const openTriggerEditor = () => setEditTriggerOpen(true);

    if (!flows.length) {
        return (
            <div className="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-12 text-center dark:border-gray-600 dark:bg-gray-900/40">
                <Icon name="diagram-project" className="mx-auto h-10 w-10 text-gray-300" />
                <p className="mt-3 text-sm font-medium text-gray-800 dark:text-gray-200">Nenhum fluxo ainda</p>
                <p className="mt-1 text-sm text-gray-500">Crie agentes na aba Agentes e monte o gatilho aqui.</p>
                <button
                    type="button"
                    onClick={onCreateFlow ?? onGoToAgents}
                    className="mt-4 text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                >
                    Novo fluxo
                </button>
            </div>
        );
    }

    return (
        <div className="grid h-[calc(100dvh-12rem)] max-h-full min-h-0 min-w-0 gap-6 overflow-hidden sm:h-[calc(100dvh-11rem)] lg:grid-cols-[minmax(260px,300px)_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]">
            <aside
                data-tour-automation-flows-picker
                className="flex min-h-0 flex-col gap-3 overflow-hidden rounded-2xl border border-gray-200 bg-white/90 p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900/90"
            >
                <p className="shrink-0 px-2 text-xs font-medium text-gray-500 dark:text-gray-400">Escolha o fluxo</p>
                <ul className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto overscroll-contain pr-0.5">
                    {flows.map((flow) => {
                        const active = flow.id === selected?.id;

                        return (
                            <li key={flow.id}>
                                <button
                                    type="button"
                                    onClick={() => onSelectFlow(flow.id)}
                                    className={`flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-left transition ${
                                        active
                                            ? 'bg-indigo-50 ring-1 ring-indigo-200 dark:bg-indigo-950/40 dark:ring-indigo-800'
                                            : 'hover:bg-gray-50 dark:hover:bg-gray-800/60'
                                    }`}
                                >
                                    <span
                                        className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${flow.enabled ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-600'}`}
                                    />
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium text-gray-900 dark:text-white">{flow.name}</span>
                                        <span className="block truncate text-xs text-gray-500 dark:text-gray-400">
                                            <FlowTriggerLine triggerConfig={flow.trigger_config} />
                                        </span>
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            </aside>

            <div className="flex min-h-0 min-w-0 max-h-full flex-1 flex-col gap-2 overflow-hidden">
                <TriggerSummary flow={selected} editorMeta={editorMeta} onEditTrigger={openTriggerEditor} />
                {selected ? (
                    <FlowEditor
                        flow={selected}
                        agents={agents}
                        flows={flows}
                        connections={connections}
                        flowConditionSchema={flowConditionSchema}
                        filterShortcuts={filterShortcuts}
                        onMetaChange={setEditorMeta}
                        onEditTrigger={openTriggerEditor}
                    />
                ) : null}
            </div>

            <FlowTriggerEditModal
                show={editTriggerOpen}
                flow={selected}
                onClose={() => setEditTriggerOpen(false)}
            />
        </div>
    );
}

function FlowTriggerLine({ triggerConfig }) {
    const { eventLabels } = useTriggerCatalog();

    return describeTriggerConfig(triggerConfig, eventLabels);
}

function TriggerSummary({ flow, editorMeta, onEditTrigger }) {
    const { eventLabels } = useTriggerCatalog();
    const confirm = useConfirm();
    const { agentDiary, agents, automationAudit, automationWorkspace } = usePage().props;
    const syncManualRuns = automationWorkspace?.syncManualRuns !== false;
    const pollTimerRef = useRef(null);
    const pollBaselineRunIdsRef = useRef(new Set());
    const pollAgentIdsRef = useRef(new Set());
    const pollFlowIdRef = useRef(null);
    const pollAttemptRef = useRef(0);
    const trigger = describeTriggerConfig(flow?.trigger_config, eventLabels);
    const savedCount = flow?.flow_graph?.nodes?.length ?? 0;
    const blockCount = editorMeta?.stepCount ?? savedCount;
    const [running, setRunning] = useState(false);
    const [awaitingAsyncResult, setAwaitingAsyncResult] = useState(false);
    const runReloadKeys = useMemo(() => {
        const keys = ['agents', 'automationAudit', 'flash'];

        if (agentDiary) {
            keys.push('agentDiary');
        }

        return keys;
    }, [agentDiary]);

    const stopAsyncRunPoll = () => {
        if (pollTimerRef.current !== null) {
            window.clearInterval(pollTimerRef.current);
            pollTimerRef.current = null;
        }

        setAwaitingAsyncResult(false);
    };

    const pollOnce = () => {
        pollAttemptRef.current += 1;
        router.reload({
            preserveScroll: true,
            only: runReloadKeys,
            onSuccess: (page) => {
                const nextAgents = page?.props?.agents ?? [];
                const nextAudit = page?.props?.automationAudit ?? null;
                const baseline = pollBaselineRunIdsRef.current;
                const flowId = pollFlowIdRef.current;

                if (
                    asyncManualRunSettled(nextAgents, pollAgentIdsRef.current, baseline)
                    || auditFlowManualRunSettled(nextAudit, flowId, baseline)
                ) {
                    stopAsyncRunPoll();
                }
            },
            onFinish: () => {
                if (pollAttemptRef.current >= ASYNC_RUN_POLL_MAX) {
                    stopAsyncRunPoll();
                }
            },
        });
    };

    const startAsyncRunPoll = () => {
        stopAsyncRunPoll();
        setAwaitingAsyncResult(true);
        pollAttemptRef.current = 0;
        pollOnce();
        pollTimerRef.current = window.setInterval(pollOnce, ASYNC_RUN_POLL_MS);
    };

    useEffect(() => () => stopAsyncRunPoll(), []);

    const runNow = async () => {
        if (!flow?.id || running || awaitingAsyncResult) {
            return;
        }

        const accepted = await confirm({
            title: 'Executar este fluxo agora?',
            message: editorMeta?.dirty
                ? 'Roda o fluxo salvo, sem esperar o horário. Alterações ainda não salvas não entram. O agendamento permanece igual.'
                : 'Roda o fluxo agora, sem esperar o horário. O agendamento permanece igual.',
            confirmLabel: 'Executar agora',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        setRunning(true);
        stopAsyncRunPoll();

        const agentIds = collectAgentIdsForFlow(flow);
        pollAgentIdsRef.current = agentIds;
        pollFlowIdRef.current = flow.id;
        pollBaselineRunIdsRef.current = mergeRunIdSets(
            collectRecentRunIds(agents, agentIds),
            collectAuditRunIdsForFlow(automationAudit, flow.id),
        );

        router.post(route('automation.flows.run', flow.id), {}, {
            preserveScroll: true,
            only: runReloadKeys,
            onSuccess: (page) => {
                const message = page?.props?.flash?.success;
                const startedAsync =
                    !syncManualRuns
                    && typeof message === 'string'
                    && message.includes('Execução iniciada');

                if (startedAsync) {
                    const afterEnqueueAgents = page?.props?.agents ?? agents;
                    const afterEnqueueAudit = page?.props?.automationAudit ?? automationAudit;
                    pollBaselineRunIdsRef.current = mergeRunIdSets(
                        collectRecentRunIds(afterEnqueueAgents, agentIds),
                        collectAuditRunIdsForFlow(afterEnqueueAudit, flow.id),
                    );
                    startAsyncRunPoll();
                }
            },
            onFinish: () => setRunning(false),
        });
    };

    return (
        <div
            data-tour="automation-flow-status"
            className="flex shrink-0 flex-wrap items-center gap-2 text-xs text-gray-600 dark:text-gray-300"
        >
            <p className="min-w-0 flex-1">
                <span className="font-semibold text-gray-900 dark:text-white">{flow?.name}</span>
                <span className="mx-1.5 text-gray-400">·</span>
                {trigger}
                <span className="mx-1.5 text-gray-400">·</span>
                {flow?.enabled ? 'Ligado' : 'Desligado'}
            {blockCount > 0 ? (
                <>
                    <span className="mx-1.5 text-gray-400">·</span>
                    {blockCount} {blockCount === 1 ? 'passo' : 'passos'}
                </>
            ) : null}
            {editorMeta?.dirty ? (
                <>
                    <span className="mx-1.5 text-gray-400">·</span>
                    <span className="font-medium text-amber-700 dark:text-amber-300">Alterações não salvas</span>
                </>
            ) : null}
            </p>
            {flow?.id ? (
                <button
                    type="button"
                    onClick={runNow}
                    disabled={running || awaitingAsyncResult}
                    className="shrink-0 rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                >
                    {running ? 'Executando…' : awaitingAsyncResult ? 'Aguardando fila…' : 'Executar agora'}
                </button>
            ) : null}
            {onEditTrigger ? (
                <button
                    type="button"
                    onClick={onEditTrigger}
                    className="shrink-0 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-950 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-50"
                >
                    Editar gatilho
                </button>
            ) : null}
        </div>
    );
}