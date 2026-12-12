import Icon from '@/Components/Icon';
import FlowConditionEditor from '@/Components/Automation/FlowConditionEditor';
import FlowStepForm, { IfBranchStatus } from '@/Components/Automation/FlowStepForm';
import { useTriggerCatalog } from '@/Components/Automation/TriggerCatalogContext';
import { describeFilterConfig, describeTriggerConfig, resolveFlowNode } from '@/config/automationLabels';
import { FLOW_NODE_CATALOG } from '@/config/flowNodeCatalog';
import { canAddNode, createNode, laneCenterX } from '@/utils/flowGraph';
import { useMemo, useState } from 'react';

export default function FlowRulesView({
    automation,
    nodes,
    edges,
    setNodes,
    setEdges,
    onAppendEdge,
    onAddBranchStep,
    selectedId,
    setSelectedId,
    flowConditionSchema,
    filterShortcuts = [],
    agents = [],
    flows = [],
    context,
    preview = false,
    connectionActions = [],
    onChangeNode,
    onDeleteNode,
    onUpdateEdgeBranch,
    onRemoveEdge,
    triggerHint,
    onEditTrigger,
}) {
    const { eventLabels } = useTriggerCatalog();
    const whenNode = nodes.find((n) => n.type === 'when');
    const ifNode = nodes.find((n) => n.type === 'if');
    const actions = nodes.filter((n) => !['when', 'if'].includes(n.type));
    const currentIf = nodes.find((n) => n.type === 'if') ?? ifNode;

    const ensureBaseNodes = () => {
        let next = [...nodes];
        if (!whenNode) {
            const w = createNode('when', next);
            w.position = { x: laneCenterX(), y: 80 };
            next.push(w);
        }
        if (!ifNode) {
            const i = createNode('if', next);
            i.position = { x: laneCenterX(), y: 220 };
            next.push(i);
        }
        if (next.length !== nodes.length) {
            setNodes(next);
            const wId = next.find((n) => n.type === 'when')?.id;
            const iId = next.find((n) => n.type === 'if')?.id;
            const actionIds = next.filter((n) => !['when', 'if'].includes(n.type)).map((n) => n.id);
            const chain = [wId, iId, ...actionIds].filter(Boolean);
            const newEdges = [];
            for (let j = 0; j < chain.length - 1; j++) {
                newEdges.push({ from: chain[j], to: chain[j + 1] });
            }
            setEdges(newEdges);
        }
    };

    const updateIf = (patch) => {
        ensureBaseNodes();
        setNodes((prev) => prev.map((n) => (n.type === 'if' ? { ...n, ...patch } : n)));
    };

    const addAction = (type) => {
        if (!canAddNode(type, nodes)) {
            return;
        }
        const node = createNode(type, nodes);
        node.position = { x: laneCenterX(), y: 360 + actions.length * 140 };
        setNodes((prev) => [...prev, node]);
        const ifId = nodes.find((n) => n.type === 'if')?.id ?? ifNode?.id;
        const last = actions
            .filter((a) => !edges.some((e) => e.to === a.id && nodes.find((p) => p.id === e.from)?.type === 'if'))
            .at(-1);
        const from = last?.id ?? ifId;
        if (from) {
            const edge = { from, to: node.id };
            if (from === ifId) {
                edge.branch = 'yes';
            }
            if (onAppendEdge) {
                onAppendEdge(edge);
            } else {
                setEdges((prev) => [...prev, edge]);
            }
        }
        setSelectedId(node.id);
    };

    const toggleSelect = (id) => {
        setSelectedId((current) => (current === id ? null : id));
    };

    const orphanActions = actions.filter((action) => {
        return !edges.some((e) => e.to === action.id && nodes.find((p) => p.id === e.from)?.type === 'if');
    });

    const stepEditorProps = {
        nodes,
        edges,
        actions: connectionActions,
        agents,
        flows,
        onUpdateEdgeBranch,
        onRemoveEdge,
    };

    const branchTargets = (branch) => {
        if (!currentIf) {
            return [];
        }

        const rootIds = edges
            .filter((edge) => {
                if (edge.from !== currentIf.id) {
                    return false;
                }

                return branch === 'no' ? edge.branch === 'no' : (edge.branch ?? 'yes') === 'yes';
            })
            .map((edge) => edge.to);

        const ordered = [];
        const visited = new Set();

        const walk = (nodeId) => {
            if (!nodeId || visited.has(nodeId)) {
                return;
            }

            visited.add(nodeId);
            const node = nodes.find((n) => n.id === nodeId);
            if (!node || node.type === 'when' || node.type === 'if') {
                return;
            }

            ordered.push(node);
            edges
                .filter((e) => e.from === nodeId && (e.branch ?? 'yes') !== 'no')
                .forEach((e) => walk(e.to));
        };

        rootIds.forEach((id) => walk(id));

        return ordered;
    };

    const appendBranchStep = (branch, type) => {
        const chain = branchTargets(branch);
        const fromId = chain.at(-1)?.id ?? currentIf?.id;
        const branchHint = chain.length === 0 ? branch : undefined;

        onAddBranchStep?.(fromId, type, branchHint);
    };

    const conditionSummary = useMemo(() => {
        if (!currentIf) {
            return 'Defina quando o fluxo segue adiante';
        }

        const { condition, filter } = currentIf;
        if (condition?.tql?.trim()) {
            const tql = condition.tql.trim();

            return tql.length > 96 ? `${tql.slice(0, 96)}…` : tql;
        }

        return describeFilterConfig({ mode: condition?.mode ?? 'preset', ...filter });
    }, [currentIf]);

    const triggerLabel = describeTriggerConfig(automation?.trigger_config, eventLabels) ?? triggerHint;

    return (
        <div className="mx-auto w-full min-w-0 max-w-5xl py-2">
            <p className="mb-4 text-center text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                Leia de cima para baixo — cada etapa alimenta a próxima
            </p>

            <ol className="space-y-0">
                <TimelineStep step={1} title="Gatilho" icon="bolt" accent="amber" subtitle={triggerLabel}>
                    <MotionPanel className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200/60 bg-gradient-to-br from-amber-50/90 to-white px-4 py-3 dark:border-amber-900/50 dark:from-amber-950/25 dark:to-gray-900">
                        <p className="text-sm leading-relaxed text-gray-800 dark:text-gray-200">{triggerLabel}</p>
                        {onEditTrigger && !preview ? (
                            <button
                                type="button"
                                onClick={onEditTrigger}
                                className="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-amber-100 px-3 py-1.5 text-xs font-semibold text-amber-950 hover:bg-amber-200 dark:bg-amber-900/40 dark:text-amber-50 dark:hover:bg-amber-900/60"
                            >
                                <Icon name="pen-to-square" className="h-3.5 w-3.5" />
                                Ajustar agenda
                            </button>
                        ) : null}
                    </MotionPanel>
                </TimelineStep>

                <TimelineStep step={2} title="Condição" icon="filter" accent="sky" subtitle={conditionSummary}>
                    {currentIf ? (
                        <div className="space-y-4">
                            <IfBranchStatus node={currentIf} edges={edges} />

                            <MotionPanel className="rounded-xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900/90">
                                <FlowConditionEditor
                                    node={currentIf}
                                    flowConditionSchema={flowConditionSchema}
                                    filterShortcuts={filterShortcuts}
                                    onChange={(patch) => updateIf(patch)}
                                    showBranchHint={false}
                                />
                            </MotionPanel>

                            <div className="grid gap-4 lg:grid-cols-2">
                                <BranchColumn
                                    branch="yes"
                                    targets={branchTargets('yes')}
                                    nodes={nodes}
                                    context={context}
                                    selectedId={selectedId}
                                    onToggleSelect={toggleSelect}
                                    preview={preview}
                                    onAdd={(type) => appendBranchStep('yes', type)}
                                    stepEditorProps={stepEditorProps}
                                    onChangeNode={onChangeNode}
                                    onDeleteNode={onDeleteNode}
                                />
                                <BranchColumn
                                    branch="no"
                                    targets={branchTargets('no')}
                                    nodes={nodes}
                                    context={context}
                                    selectedId={selectedId}
                                    onToggleSelect={toggleSelect}
                                    preview={preview}
                                    onAdd={(type) => appendBranchStep('no', type)}
                                    stepEditorProps={stepEditorProps}
                                    onChangeNode={onChangeNode}
                                    onDeleteNode={onDeleteNode}
                                />
                            </div>
                        </div>
                    ) : (
                        <button
                            type="button"
                            className="rounded-lg border border-dashed border-indigo-300 px-4 py-3 text-sm font-medium text-indigo-600 hover:bg-indigo-50 dark:border-indigo-800 dark:text-indigo-400 dark:hover:bg-indigo-950/30"
                            onClick={ensureBaseNodes}
                        >
                            Adicionar bloco de condição
                        </button>
                    )}
                </TimelineStep>

                {!preview && (
                    <ExtraSequenceStep
                        orphanActions={orphanActions}
                        nodes={nodes}
                        context={context}
                        selectedId={selectedId}
                        onToggleSelect={toggleSelect}
                        stepEditorProps={stepEditorProps}
                        onChangeNode={onChangeNode}
                        onDeleteNode={onDeleteNode}
                        onAddAction={addAction}
                    />
                )}
            </ol>
        </div>
    );
}

function TimelineStep({ step, title, icon, accent, subtitle, children }) {
    const accentRing = {
        amber: 'bg-amber-100 text-amber-900 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-100 dark:ring-amber-900',
        sky: 'bg-sky-100 text-sky-900 ring-sky-200 dark:bg-sky-950/50 dark:text-sky-100 dark:ring-sky-900',
        indigo: 'bg-indigo-100 text-indigo-900 ring-indigo-200 dark:bg-indigo-950/50 dark:text-indigo-100 dark:ring-indigo-900',
    }[accent];

    return (
        <li className="relative flex gap-3 overflow-visible pb-10 last:pb-0 sm:gap-4">
            <div className="flex w-9 shrink-0 flex-col items-center">
                <span className={`flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold ring-2 ring-inset ${accentRing}`}>
                    {step}
                </span>
                <span className="mt-2 min-h-[2rem] w-0.5 flex-1 bg-gradient-to-b from-gray-200 via-gray-200/60 to-transparent dark:from-gray-700 dark:via-gray-800/80" aria-hidden />
            </div>
            <MotionPanel className="min-w-0 flex-1 pt-0.5">
                <header className="mb-3">
                    <h3 className="flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-white">
                        <Icon name={icon} className="h-4 w-4 text-indigo-600" />
                        {title}
                    </h3>
                    {subtitle ? (
                        <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">{subtitle}</p>
                    ) : null}
                </header>
                {children}
            </MotionPanel>
        </li>
    );
}

function BranchColumn({
    branch,
    targets,
    nodes,
    context,
    selectedId,
    onToggleSelect,
    preview,
    onAdd,
    stepEditorProps,
    onChangeNode,
    onDeleteNode,
}) {
    const isYes = branch === 'yes';

    return (
        <section
            className={`flex min-h-[8rem] flex-col rounded-2xl border p-3 shadow-sm ${
                isYes
                    ? 'border-emerald-200/80 bg-emerald-50/30 dark:border-emerald-900/60 dark:bg-emerald-950/15'
                    : 'border-gray-200/80 bg-gray-50/50 dark:border-gray-700 dark:bg-gray-800/30'
            }`}
        >
            <header className="mb-3 flex items-center justify-between gap-2">
                <span
                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-bold tracking-wide ${
                        isYes
                            ? 'bg-emerald-600 text-white'
                            : 'bg-gray-500 text-white dark:bg-gray-600'
                    }`}
                >
                    {isYes ? 'SIM' : 'NÃO'}
                </span>
                <span className="text-[11px] text-gray-500 dark:text-gray-400">
                    {isYes ? 'Quando a condição passar' : 'Opcional — se não passar'}
                </span>
            </header>

            {targets.length === 0 ? (
                <p className="mb-3 flex-1 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                    {isYes ? 'Obrigatório: escolha o que fazer quando der certo.' : 'Nenhum passo — registros ignorados.'}
                </p>
            ) : (
                <ul className="mb-3 space-y-2">
                    {targets.map((action, index) => (
                        <ActionRow
                            key={action.id}
                            index={index + 1}
                            action={action}
                            context={context}
                            selected={selectedId === action.id}
                            onToggleSelect={onToggleSelect}
                            stepEditorProps={stepEditorProps}
                            onChangeNode={onChangeNode}
                            onDeleteNode={onDeleteNode}
                            preview={preview}
                        />
                    ))}
                </ul>
            )}

            {!preview ? (
                <AddStepMenu
                    nodes={nodes}
                    onAdd={onAdd}
                    hint={targets.length > 0 ? 'Adiciona mais um passo na sequência deste ramo.' : undefined}
                />
            ) : null}
        </section>
    );
}

function ExtraSequenceStep({
    orphanActions,
    nodes,
    context,
    selectedId,
    onToggleSelect,
    stepEditorProps,
    onChangeNode,
    onDeleteNode,
    onAddAction,
}) {
    const [open, setOpen] = useState(orphanActions.length > 0);

    return (
        <li className="relative flex gap-4">
            <MotionPanel className="flex w-9 shrink-0 justify-center">
                <span className="flex h-9 w-9 items-center justify-center rounded-full bg-gray-100 text-sm font-bold text-gray-500 ring-2 ring-gray-200 dark:bg-gray-800 dark:text-gray-400 dark:ring-gray-700">
                    +
                </span>
            </MotionPanel>
            <MotionPanel className="min-w-0 flex-1 rounded-2xl border border-dashed border-gray-300 bg-white/50 p-4 dark:border-gray-600 dark:bg-gray-900/40">
                <button
                    type="button"
                    onClick={() => setOpen((v) => !v)}
                    className="flex w-full items-center justify-between gap-2 text-left"
                    aria-expanded={open}
                >
                    <span>
                        <span className="text-sm font-semibold text-gray-900 dark:text-white">Sequência extra</span>
                        <span className="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">
                            Só se precisar de passos fora dos ramos Sim/Não
                        </span>
                    </span>
                    <Icon name={open ? 'chevron-up' : 'chevron-down'} className="h-4 w-4 text-gray-400" />
                </button>

                {open ? (
                    <MotionPanel className="mt-4 space-y-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                        {orphanActions.length === 0 ? (
                            <p className="text-xs text-gray-500">Nenhum passo aqui — tudo está nos ramos acima.</p>
                        ) : (
                            <ul className="space-y-2">
                                {orphanActions.map((action, index) => (
                                    <ActionRow
                                        key={action.id}
                                        index={index + 1}
                                        action={action}
                                        context={context}
                                        selected={selectedId === action.id}
                                        onToggleSelect={onToggleSelect}
                                        stepEditorProps={stepEditorProps}
                                        onChangeNode={onChangeNode}
                                        onDeleteNode={onDeleteNode}
                                        preview={false}
                                    />
                                ))}
                            </ul>
                        )}
                        <AddStepMenu nodes={nodes} onAdd={onAddAction} />
                    </MotionPanel>
                ) : null}
            </MotionPanel>
        </li>
    );
}

function AddStepMenu({ nodes, onAdd, hint }) {
    const types = ['agent', 'connection', 'notify'];

    return (
        <div className="space-y-2">
            {hint ? <p className="text-[11px] text-gray-500 dark:text-gray-400">{hint}</p> : null}
            <div className="flex flex-wrap gap-2">
            {types.map((type) => {
                const meta = FLOW_NODE_CATALOG.find((c) => c.type === type);
                const disabled = false;

                return (
                    <button
                        key={type}
                        type="button"
                        disabled={disabled || !canAddNode(type, nodes)}
                        onClick={() => onAdd?.(type)}
                        className="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-gray-200 transition hover:ring-indigo-300 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-gray-900 dark:text-gray-200 dark:ring-gray-600 dark:hover:ring-indigo-700"
                    >
                        <Icon name={meta?.icon ?? 'plus'} className="h-3.5 w-3.5 text-indigo-600" />
                        {meta?.label}
                    </button>
                );
            })}
            </div>
        </div>
    );
}

function ActionRow({
    action,
    context,
    selected,
    onToggleSelect,
    index,
    stepEditorProps,
    onChangeNode,
    onDeleteNode,
    preview = false,
}) {
    const meta = FLOW_NODE_CATALOG.find((c) => c.type === action.type);
    const resolved = resolveFlowNode(action, context);

    return (
        <li className="list-none">
            <button
                type="button"
                onClick={() => onToggleSelect?.(action.id)}
                aria-expanded={selected}
                className={`group flex w-full items-center gap-2.5 rounded-xl border px-3 py-2.5 text-left shadow-sm transition ${
                    selected
                        ? 'border-indigo-400 bg-white ring-2 ring-indigo-200/80 dark:border-indigo-600 dark:bg-gray-900 dark:ring-indigo-900/50'
                        : 'border-gray-200/90 bg-white hover:border-indigo-200 dark:border-gray-600 dark:bg-gray-900/80 dark:hover:border-indigo-800'
                }`}
            >
                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-gray-100 text-[11px] font-bold text-gray-500 dark:bg-gray-800">
                    {index}
                </span>
                <Icon name={meta?.icon ?? 'circle'} className="h-4 w-4 shrink-0 text-indigo-600" />
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium text-gray-900 dark:text-white">
                        {action.label || resolved.title}
                    </span>
                    {resolved.subtitle ? (
                        <span className="block truncate text-[11px] text-gray-500 dark:text-gray-400">{resolved.subtitle}</span>
                    ) : null}
                </span>
                {!preview ? (
                    <Icon
                        name={selected ? 'chevron-up' : 'chevron-down'}
                        className="h-4 w-4 shrink-0 text-gray-400 group-hover:text-indigo-600"
                    />
                ) : null}
            </button>
            {selected && !preview && stepEditorProps && onChangeNode ? (
                <MotionPanel className="mt-2 rounded-xl border border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-950/50">
                    <MotionPanel className="border-b border-gray-200/80 bg-white px-3 py-2 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                        Configuração do passo
                    </MotionPanel>
                    <MotionPanel className="p-3">
                        <FlowStepForm
                            node={action}
                            {...stepEditorProps}
                            flowConditionSchema={null}
                            onChange={(patch) => onChangeNode(action.id, patch)}
                            onDelete={onDeleteNode ? () => onDeleteNode(action.id) : undefined}
                            variant="inline"
                            showEmptyState={false}
                        />
                    </MotionPanel>
                </MotionPanel>
            ) : null}
        </li>
    );
}

function MotionPanel({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}