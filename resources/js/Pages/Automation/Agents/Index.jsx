import AgentCreateModal from '@/Components/Automation/AgentCreateModal';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import AgentDiaryModal from '@/Components/Automation/AgentDiaryModal';
import AgentFlowUsageModal from '@/Components/Automation/AgentFlowUsageModal';
import AgentsCatalogWorkspace from '@/Components/Automation/AgentsCatalogWorkspace';
import AgentEditModal from '@/Components/Automation/AgentEditModal';
import ConnectionCreateModal from '@/Components/Automation/ConnectionCreateModal';
import ConnectionsWorkspace from '@/Components/Automation/ConnectionsWorkspace';
import FlowCreateModal from '@/Components/Automation/FlowCreateModal';
import FlowsWorkspace from '@/Components/Automation/FlowsWorkspace';
import AuditWorkspace from '@/Components/Automation/AuditWorkspace';
import ShortcutsWorkspace from '@/Components/Automation/ShortcutsWorkspace';
import { TriggerCatalogProvider } from '@/Components/Automation/TriggerCatalogContext';
import ListPageHeader from '@/Components/ListPageHeader';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import AppShell from '@/Layouts/AppShell';
import { Head, router, usePage } from '@inertiajs/react';
import { AUTOMATION_WORKSPACE_TAB_EVENT } from '@/tours/automationWorkspaceTab';
import { useCallback, useEffect, useState } from 'react';

const TABS = [
    { id: 'agents', label: 'Agentes', icon: 'robot' },
    { id: 'flows', label: 'Fluxos', icon: 'diagram-project' },
    { id: 'shortcuts', label: 'Construtor de atalhos', icon: 'filter' },
    { id: 'connections', label: 'Conexões', icon: 'plug' },
    { id: 'audit', label: 'Auditoria', icon: 'clipboard-list' },
];

const TAB_STORAGE_KEY = 'automation-agents-workspace-tab';
const FLOW_STORAGE_KEY = 'automation-agents-selected-flow';

function readInitialFlowId(flowList) {
    if (typeof window === 'undefined') {
        return flowList[0]?.id ?? null;
    }

    const saved = sessionStorage.getItem(FLOW_STORAGE_KEY);
    if (saved && flowList.some((flow) => flow.id === saved)) {
        return saved;
    }

    return flowList[0]?.id ?? null;
}

function resolveFlowIdFromFlash(flash, flowList, agentList) {
    const direct = flash?.automation_flow_id;
    if (direct && flowList.some((flow) => flow.id === direct)) {
        return direct;
    }

    const agentId = flash?.automation_flow_agent_id;
    if (!agentId) {
        return null;
    }

    const owned = flowList.find((flow) => flow.agent_id === agentId);
    if (owned) {
        return owned.id;
    }

    const agent = agentList.find((row) => row.id === agentId);
    const automationId = agent?.automation?.id;
    if (automationId && flowList.some((flow) => flow.id === automationId)) {
        return automationId;
    }

    return null;
}

function isValidTab(id) {
    return TABS.some((tab) => tab.id === id);
}

function readInitialTab() {
    if (typeof window === 'undefined') {
        return 'agents';
    }

    const params = new URLSearchParams(window.location.search);
    const fromUrl = params.get('tab');
    if (fromUrl && isValidTab(fromUrl)) {
        sessionStorage.setItem(TAB_STORAGE_KEY, fromUrl);

        return fromUrl;
    }

    if (params.has('diary_agent')) {
        sessionStorage.setItem(TAB_STORAGE_KEY, 'agents');

        return 'agents';
    }

    const hasAuditParams =
        params.has('audit_from')
        || params.has('audit_to')
        || params.has('audit_run')
        || params.has('audit_flow')
        || params.has('audit_agent')
        || params.has('audit_q')
        || params.has('audit_status');

    if (hasAuditParams) {
        sessionStorage.setItem(TAB_STORAGE_KEY, 'audit');

        return 'audit';
    }

    const saved = sessionStorage.getItem(TAB_STORAGE_KEY);

    return saved && isValidTab(saved) ? saved : 'agents';
}

export default function Index({
    agents,
    agentCatalogModules = [],
    connections,
    autonomyOptions,
    flowConditionSchema,
    filterShortcuts = [],
    flows = [],
    filterScopeOptions = [],
    triggerEventGroups = [],
    triggerEventLabels = {},
    agentDiary = null,
    automationAudit = null,
}) {
    const [tab, setTabState] = useState(readInitialTab);
    const [diaryLoading, setDiaryLoading] = useState(false);
    const [flowUsageAgent, setFlowUsageAgent] = useState(null);
    const [showCreateAgent, setShowCreateAgent] = useState(false);
    const [showCreateConnection, setShowCreateConnection] = useState(false);
    const [editingAgent, setEditingAgent] = useState(null);
    const [flowId, setFlowIdState] = useState(() => readInitialFlowId(flows));
    const [diaryFocusAgentId, setDiaryFocusAgentId] = useState(null);
    const [showCreateFlow, setShowCreateFlow] = useState(false);
    const [showCreateShortcut, setShowCreateShortcut] = useState(false);
    const { flash, errors } = usePage().props;

    const setFlowId = useCallback((id) => {
        setFlowIdState(id);
        if (typeof window !== 'undefined' && id) {
            sessionStorage.setItem(FLOW_STORAGE_KEY, id);
        }
    }, []);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }

        const params = new URLSearchParams(window.location.search);
        if (!params.has('tab')) {
            return;
        }

        params.delete('tab');
        const qs = params.toString();
        const url = qs ? `${route('automation.agents.index')}?${qs}` : route('automation.agents.index');
        window.history.replaceState({}, '', url);
    }, []);

    useEffect(() => {
        const preferred = flash?.automation_agents_tab;
        if (preferred && isValidTab(preferred)) {
            setTabState(preferred);
            sessionStorage.setItem(TAB_STORAGE_KEY, preferred);
        }
    }, [flash?.automation_agents_tab]);

    useEffect(() => {
        if (!flows.length) {
            setFlowIdState(null);

            return;
        }

        if (flowId && flows.some((flow) => flow.id === flowId)) {
            return;
        }

        setFlowId(readInitialFlowId(flows));
    }, [flows, flowId, setFlowId]);

    useEffect(() => {
        const preferredFlowId = resolveFlowIdFromFlash(flash, flows, agents);
        if (preferredFlowId) {
            setFlowId(preferredFlowId);
        }
    }, [flash?.automation_flow_id, flash?.automation_flow_agent_id, flows, agents, setFlowId]);

    useEffect(() => {
        if (agentDiary?.agent?.id) {
            setDiaryFocusAgentId(agentDiary.agent.id);
        }
    }, [agentDiary?.agent?.id]);

    const changeTab = (id) => {
        setTabState(id);
        sessionStorage.setItem(TAB_STORAGE_KEY, id);
        if (id !== 'shortcuts') {
            setShowCreateShortcut(false);
        }

        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            if (!params.has('tab')) {
                return;
            }

            params.delete('tab');
            const qs = params.toString();
            const url = qs ? `${route('automation.agents.index')}?${qs}` : route('automation.agents.index');
            window.history.replaceState({}, '', url);
        }
    };

    useEffect(() => {
        const onTourTab = (event) => {
            const id = event?.detail;
            if (typeof id === 'string' && isValidTab(id)) {
                changeTab(id);
            }
        };

        window.addEventListener(AUTOMATION_WORKSPACE_TAB_EVENT, onTourTab);

        return () => window.removeEventListener(AUTOMATION_WORKSPACE_TAB_EVENT, onTourTab);
    }, []);

    const openDiary = (agent) => {
        changeTab('agents');
        setDiaryFocusAgentId(agent.id);
        setDiaryLoading(true);
        router.get(
            route('automation.agents.index'),
            { diary_agent: agent.id },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['agentDiary'],
                onFinish: () => setDiaryLoading(false),
            },
        );
    };

    const closeDiary = () => {
        setDiaryLoading(false);
        setDiaryFocusAgentId(null);

        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            params.delete('diary_agent');
            const qs = params.toString();
            const url = qs ? `${route('automation.agents.index')}?${qs}` : route('automation.agents.index');
            window.history.replaceState({}, '', url);
        }

        router.get(
            route('automation.agents.index'),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: ['agentDiary'],
                replace: true,
            },
        );
    };

    const showDiaryModal = diaryLoading || Boolean(agentDiary);

    const openFlowFromUsage = (flowId) => {
        setFlowUsageAgent(null);
        if (flows.some((f) => f.id === flowId)) {
            setFlowId(flowId);
        }
        changeTab('flows');
    };

    const headerActions =
        tab === 'connections' ? (
            <PrimaryButton type="button" icon="plus" onClick={() => setShowCreateConnection(true)}>
                Nova conexão
            </PrimaryButton>
        ) : tab === 'agents' ? (
            <PrimaryButton type="button" icon="plus" onClick={() => setShowCreateAgent(true)}>
                Agente personalizado
            </PrimaryButton>
        ) : tab === 'flows' ? (
            <PrimaryButton type="button" icon="plus" onClick={() => setShowCreateFlow(true)}>
                Novo fluxo
            </PrimaryButton>
        ) : tab === 'shortcuts' ? (
            <PrimaryButton type="button" icon="plus" onClick={() => setShowCreateShortcut(true)}>
                Novo atalho
            </PrimaryButton>
        ) : null;

    const headerLeading =
        tab === 'shortcuts' ? (
            <p className="text-sm text-gray-600 dark:text-gray-400">
                {filterShortcuts.length === 0
                    ? ''
                    : `${filterShortcuts.length} atalho${filterShortcuts.length === 1 ? '' : 's'} salvos`}
            </p>
        ) : null;

    return (
        <TriggerCatalogProvider eventGroups={triggerEventGroups} eventLabels={triggerEventLabels}>
        <AppShell
            fillMain={tab === 'flows' || tab === 'audit'}
            header={
                <ListPageHeader
                    showSearch={false}
                    leading={headerLeading}
                    actions={headerActions}
                />
            }
        >
            <Head title="Central de agentes" />

            {(errors?.agent || errors?.delete) && (
                <p className="mb-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-sm text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100">
                    {errors.agent || errors.delete}
                </p>
            )}

            <div
                data-tour-surface="screen"
                className={tab === 'flows' || tab === 'audit' ? 'flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden' : undefined}
            >
                <ModuleTabsShell
                    tabs={TABS}
                    activeTab={tab}
                    onTabChange={changeTab}
                    tabsDataTour="tour-tabs"
                    className={tab === 'flows' || tab === 'audit' ? 'flex min-h-0 min-w-0 flex-1 flex-col' : undefined}
                    contentClassName={
                        tab === 'flows' || tab === 'audit'
                            ? 'flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden pt-3'
                            : undefined
                    }
                >
                    {tab === 'agents' && (
                        <AgentsCatalogWorkspace
                            agents={agents}
                            agentCatalogModules={agentCatalogModules}
                            focusAgentId={agentDiary?.agent?.id ?? diaryFocusAgentId}
                            onViewFlow={() => changeTab('flows')}
                            onEdit={(a) => setEditingAgent(a)}
                            onViewDiary={openDiary}
                            onViewFlowUsage={(agent) => setFlowUsageAgent(agent)}
                            onCreateCustom={() => setShowCreateAgent(true)}
                        />
                    )}

                    {tab === 'flows' && (
                        <FlowsWorkspace
                            flows={flows}
                            agents={agents}
                            connections={connections}
                            flowConditionSchema={flowConditionSchema}
                            filterShortcuts={filterShortcuts}
                            selectedFlowId={flowId}
                            onSelectFlow={setFlowId}
                            onGoToAgents={() => changeTab('agents')}
                            onCreateFlow={() => setShowCreateFlow(true)}
                        />
                    )}

                    {tab === 'shortcuts' && (
                        <ShortcutsWorkspace
                            filterShortcuts={filterShortcuts}
                            flowConditionSchema={flowConditionSchema}
                            filterScopeOptions={filterScopeOptions}
                            showForm={showCreateShortcut}
                            onOpenForm={() => setShowCreateShortcut(true)}
                            onCloseForm={() => setShowCreateShortcut(false)}
                        />
                    )}

                    {tab === 'connections' && (
                        <ConnectionsWorkspace connections={connections} onCreate={() => setShowCreateConnection(true)} />
                    )}

                    {tab === 'audit' && (
                        <AuditWorkspace automationAudit={automationAudit} flows={flows} agents={agents} />
                    )}
                </ModuleTabsShell>
            </div>

            <AgentCreateModal show={showCreateAgent} onClose={() => setShowCreateAgent(false)} autonomyOptions={autonomyOptions} />
            <AgentEditModal
                show={Boolean(editingAgent)}
                agent={editingAgent}
                onClose={() => setEditingAgent(null)}
                autonomyOptions={autonomyOptions}
            />
            <ConnectionCreateModal show={showCreateConnection} onClose={() => setShowCreateConnection(false)} />
            <FlowCreateModal show={showCreateFlow} onClose={() => setShowCreateFlow(false)} />
            <AgentDiaryModal show={showDiaryModal} loading={diaryLoading && !agentDiary} diary={agentDiary} onClose={closeDiary} />
            <AgentFlowUsageModal
                show={Boolean(flowUsageAgent)}
                agent={flowUsageAgent}
                onClose={() => setFlowUsageAgent(null)}
                onOpenFlow={openFlowFromUsage}
            />
            <SpecListAssistant
                route="automation.agents.index"
                entityType="automation_agent"
                title="Assistente da Central de Agentes"
                subtitle="Crie agentes e fluxos descrevendo o que precisa"
                suggestions={['Crie um agente que avise títulos vencidos todo dia às 8h', 'Quais fluxos estão desligados?', 'Mude o fluxo de cobrança para rodar às segundas']}
                emptyHint="Descreva a rotina que quer automatizar; eu preparo o agente e o fluxo para sua confirmação (nascem desligados)."
                onReloadList={() => router.reload({ preserveScroll: true })}
            />
        </AppShell>
        </TriggerCatalogProvider>
    );
}