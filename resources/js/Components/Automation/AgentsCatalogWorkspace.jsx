import AgentCard from '@/Components/Automation/AgentCard';
import Icon from '@/Components/Icon';
import { useEffect, useMemo, useState } from 'react';

const MODULE_TAB_STORAGE = 'automation-agents-module-tab';

function groupCatalogAgents(agents, modules) {
    const knownKeys = new Set(modules.map((m) => m.key));
    const byModule = new Map(modules.map((m) => [m.key, []]));
    const otherAgents = [];

    agents.forEach((agent) => {
        if (!agent.catalog_key) {
            return;
        }
        const key = agent.catalog_module ?? 'outros';
        if (knownKeys.has(key)) {
            byModule.get(key).push(agent);
        } else {
            otherAgents.push(agent);
        }
    });

    const sections = modules
        .map((module) => ({
            module,
            agents: (byModule.get(module.key) ?? []).sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')),
        }))
        .filter((row) => row.agents.length > 0);

    if (otherAgents.length > 0) {
        sections.push({
            module: {
                key: 'outros',
                label: 'Outros',
                icon: 'layer-group',
                description: 'Cargos de catálogo sem módulo definido.',
            },
            agents: otherAgents.sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')),
        });
    }

    return sections;
}

function readStoredModuleTab(validIds) {
    if (typeof window === 'undefined') {
        return validIds[0] ?? 'personalizados';
    }

    const saved = sessionStorage.getItem(MODULE_TAB_STORAGE);

    return saved && validIds.includes(saved) ? saved : validIds[0] ?? 'personalizados';
}

function AgentGrid({ sectionAgents, onViewFlow, onEdit, onViewDiary, onViewFlowUsage }) {
    return (
        <div data-tour="automation-agents-cards" className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {sectionAgents.map((agent, index) => (
                <AgentCard
                    key={agent.id}
                    agent={agent}
                    onViewFlow={onViewFlow}
                    onEdit={onEdit}
                    onViewDiary={onViewDiary}
                    onViewFlowUsage={onViewFlowUsage}
                    highlightForTour={index === 0}
                />
            ))}
        </div>
    );
}

export default function AgentsCatalogWorkspace({
    agents,
    agentCatalogModules,
    focusAgentId = null,
    onViewFlow,
    onEdit,
    onViewDiary,
    onViewFlowUsage,
    onCreateCustom,
}) {
    const customAgents = useMemo(
        () =>
            agents
                .filter((a) => !a.catalog_key)
                .sort((a, b) => a.name.localeCompare(b.name, 'pt-BR')),
        [agents],
    );

    const catalogSections = useMemo(
        () => groupCatalogAgents(agents, agentCatalogModules ?? []),
        [agents, agentCatalogModules],
    );

    const moduleTabs = useMemo(() => {
        const catalog = catalogSections.map(({ module, agents: sectionAgents }) => ({
            id: module.key,
            label: module.label,
            icon: module.icon,
            badge: sectionAgents.length,
        }));

        return [
            ...catalog,
            {
                id: 'personalizados',
                label: 'Personalizados',
                icon: 'wand-magic-sparkles',
                badge: customAgents.length,
            },
        ];
    }, [catalogSections, customAgents.length]);

    const tabIds = useMemo(() => moduleTabs.map((t) => t.id), [moduleTabs]);

    const [activeModuleTab, setActiveModuleTab] = useState(() => readStoredModuleTab(tabIds));

    useEffect(() => {
        if (!tabIds.includes(activeModuleTab)) {
            setActiveModuleTab(tabIds[0] ?? 'personalizados');
        }
    }, [tabIds, activeModuleTab]);

    const changeModuleTab = (id) => {
        setActiveModuleTab(id);
        sessionStorage.setItem(MODULE_TAB_STORAGE, id);
    };

    useEffect(() => {
        if (!focusAgentId) {
            return;
        }

        const agent = agents.find((row) => row.id === focusAgentId);
        if (!agent) {
            return;
        }

        const moduleKey = !agent.catalog_key ? 'personalizados' : (agent.catalog_module ?? 'outros');
        if (!tabIds.includes(moduleKey)) {
            return;
        }

        setActiveModuleTab(moduleKey);
        sessionStorage.setItem(MODULE_TAB_STORAGE, moduleKey);
    }, [focusAgentId, agents, tabIds]);

    if (agents.length === 0) {
        return (
            <div className="flex flex-col items-center rounded-2xl border border-dashed border-gray-300 px-8 py-12 text-center dark:border-gray-600">
                <Icon name="robot" className="h-10 w-10 text-gray-300" />
                <p className="mt-3 text-sm font-semibold text-gray-900 dark:text-white">Nenhum agente ainda</p>
                <button type="button" onClick={onCreateCustom} className="mt-3 text-sm font-medium text-indigo-600 hover:text-indigo-500">
                    Novo agente personalizado
                </button>
            </div>
        );
    }

    const activeCatalog = catalogSections.find(({ module }) => module.key === activeModuleTab);

    const catalogNavTabs = moduleTabs.filter((tab) => tab.id !== 'personalizados');
    const personalizadosTab = moduleTabs.find((tab) => tab.id === 'personalizados');

    return (
        <div className="flex min-h-0 flex-col gap-4 lg:flex-row lg:items-stretch">
            <aside
                data-tour="automation-agents-modules"
                className="flex shrink-0 flex-col lg:w-56 lg:border-r lg:border-gray-200 lg:pr-3 dark:lg:border-gray-800"
                aria-label="Módulos de agentes"
            >
                <p className="mb-2 hidden text-[10px] font-semibold uppercase tracking-wide text-gray-400 lg:block dark:text-gray-500">
                    Catálogo
                </p>
                <nav className="flex flex-row gap-2 overflow-x-auto pb-1 lg:flex-col lg:gap-0.5 lg:overflow-x-visible lg:overflow-y-auto lg:pb-0">
                    {catalogNavTabs.map((tab) => (
                        <ModuleSideNavItem
                            key={tab.id}
                            tab={tab}
                            active={activeModuleTab === tab.id}
                            onClick={() => changeModuleTab(tab.id)}
                        />
                    ))}
                </nav>
                {personalizadosTab ? (
                    <>
                        <div className="my-2 hidden border-t border-gray-200 lg:block dark:border-gray-800" />
                        <p className="mb-2 hidden text-[10px] font-semibold uppercase tracking-wide text-gray-400 lg:block dark:text-gray-500">
                            Sua empresa
                        </p>
                        <nav className="flex flex-row gap-2 overflow-x-auto pb-1 lg:flex-col lg:gap-0.5 lg:overflow-x-visible lg:pb-0">
                            <ModuleSideNavItem
                                tab={personalizadosTab}
                                active={activeModuleTab === personalizadosTab.id}
                                onClick={() => changeModuleTab(personalizadosTab.id)}
                            />
                        </nav>
                    </>
                ) : null}
            </aside>

            <main className="min-w-0 flex-1">
                {activeModuleTab === 'personalizados' ? (
                    <PersonalizadosPanel
                        customAgents={customAgents}
                        onViewFlow={onViewFlow}
                        onEdit={onEdit}
                        onViewDiary={onViewDiary}
                        onViewFlowUsage={onViewFlowUsage}
                        onCreateCustom={onCreateCustom}
                    />
                ) : activeCatalog ? (
                    <CatalogModulePanel
                        module={activeCatalog.module}
                        sectionAgents={activeCatalog.agents}
                        onViewFlow={onViewFlow}
                        onEdit={onEdit}
                        onViewDiary={onViewDiary}
                        onViewFlowUsage={onViewFlowUsage}
                    />
                ) : null}
            </main>
        </div>
    );
}

function ModuleSideNavItem({ tab, active, onClick }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-current={active ? 'true' : undefined}
            className={`flex min-w-[9.5rem] shrink-0 items-center gap-2 rounded-lg px-3 py-2.5 text-left text-sm transition lg:min-w-0 lg:w-full ${
                active
                    ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-500/20 dark:bg-indigo-500'
                    : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800'
            }`}
        >
            <Icon
                name={tab.icon}
                className={`h-4 w-4 shrink-0 ${active ? 'text-white' : 'text-gray-500 dark:text-gray-400'}`}
            />
            <span className="min-w-0 flex-1 truncate font-medium">{tab.label}</span>
            <span
                className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums ${
                    active
                        ? 'bg-white/20 text-white'
                        : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'
                }`}
            >
                {tab.badge}
            </span>
        </button>
    );
}

function CatalogModulePanel({ module, sectionAgents, onViewFlow, onEdit, onViewDiary, onViewFlowUsage }) {
    return (
        <div className="space-y-4">
            <ModuleIntro module={module} count={sectionAgents.length} />
            <AgentGrid
                sectionAgents={sectionAgents}
                onViewFlow={onViewFlow}
                onEdit={onEdit}
                onViewDiary={onViewDiary}
                onViewFlowUsage={onViewFlowUsage}
            />
        </div>
    );
}

function PersonalizadosPanel({ customAgents, onViewFlow, onEdit, onViewDiary, onViewFlowUsage, onCreateCustom }) {
    return (
        <div className="space-y-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <ModuleIntro
                    module={{
                        icon: 'wand-magic-sparkles',
                        label: 'Personalizados',
                        description: 'Cargos criados pela sua empresa, fora do catálogo padrão.',
                    }}
                    count={customAgents.length}
                />
                <button
                    type="button"
                    onClick={onCreateCustom}
                    className="shrink-0 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-500"
                >
                    Novo agente personalizado
                </button>
            </div>
            {customAgents.length === 0 ? (
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    Nenhum cargo personalizado ainda. Escolha um módulo à esquerda ou crie um para missões específicas.
                </p>
            ) : (
                <AgentGrid
                    sectionAgents={customAgents}
                    onViewFlow={onViewFlow}
                    onEdit={onEdit}
                    onViewDiary={onViewDiary}
                    onViewFlowUsage={onViewFlowUsage}
                />
            )}
        </div>
    );
}

function ModuleIntro({ module, count }) {
    return (
        <div className="flex items-start gap-3">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200">
                <Icon name={module.icon} className="h-5 w-5" />
            </span>
            <div>
                <h2 className="text-base font-semibold text-gray-900 dark:text-white">
                    {module.label}
                    <span className="ml-2 text-sm font-normal text-gray-500 dark:text-gray-400">
                        ({count} {count === 1 ? 'cargo' : 'cargos'})
                    </span>
                </h2>
                {module.description ? (
                    <p className="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{module.description}</p>
                ) : null}
            </div>
        </div>
    );
}