import Icon from '@/Components/Icon';
import { FLOW_NODE_CATALOG } from '@/config/flowNodeCatalog';
import { describeTriggerConfig, resolveFlowNode } from '@/config/automationLabels';
import { canAddNode, edgeBranchLabel } from '@/utils/flowGraph';

function sortForDisplay(nodes) {
    return [...nodes].sort((a, b) => {
        const dy = (a.position?.y ?? 0) - (b.position?.y ?? 0);
        if (Math.abs(dy) > 1) {
            return dy;
        }

        return (a.position?.x ?? 0) - (b.position?.x ?? 0);
    });
}

export default function FlowStepList({
    nodes,
    edges,
    automation,
    context,
    selectedId,
    preview,
    onSelect,
    onAddAfter,
}) {
    const ordered = sortForDisplay(nodes);
    const whenNode = nodes.find((n) => n.type === 'when');

    const childSteps = (parentId, branch = null) =>
        edges
            .filter((edge) => {
                if (edge.from !== parentId) {
                    return false;
                }
                if (branch === 'yes') {
                    return (edge.branch ?? 'yes') === 'yes';
                }
                if (branch === 'no') {
                    return edge.branch === 'no';
                }

                return true;
            })
            .map((edge) => nodes.find((n) => n.id === edge.to))
            .filter(Boolean);

    const renderStep = (node, { indent = false, branchLabel = null } = {}) => {
        const meta = FLOW_NODE_CATALOG.find((c) => c.type === node.type);
        const resolved = resolveFlowNode(node, context);
        const selected = selectedId === node.id;
        const triggerLabel = node.type === 'when' ? describeTriggerConfig(automation?.trigger_config) : null;

        return (
            <li key={`${node.id}-${branchLabel ?? 'main'}`} className={indent ? 'ml-4 border-l-2 border-gray-200 pl-4 dark:border-gray-700' : ''}>
                <button
                    type="button"
                    disabled={preview}
                    onClick={() => onSelect(node.id)}
                    className={`flex w-full items-start gap-3 rounded-xl border px-3 py-2.5 text-left text-sm transition ${
                        selected
                            ? 'border-indigo-400 bg-indigo-50/90 ring-1 ring-indigo-200 dark:border-indigo-600 dark:bg-indigo-950/40 dark:ring-indigo-800'
                            : 'border-gray-200 bg-white hover:border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-gray-600'
                    }`}
                >
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                        <Icon name={meta?.icon ?? resolved.icon} className="h-4 w-4" />
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="font-semibold text-gray-900 dark:text-white">
                                {meta?.label ?? node.type}
                            </span>
                            {branchLabel ? (
                                <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                    {branchLabel}
                                </span>
                            ) : null}
                        </span>
                        <span className="mt-0.5 block truncate text-xs text-gray-600 dark:text-gray-300">
                            {node.label || resolved.title}
                        </span>
                        {(triggerLabel ?? resolved.subtitle) && (
                            <span className="mt-0.5 block line-clamp-2 text-[11px] text-gray-500 dark:text-gray-400">
                                {triggerLabel ?? resolved.subtitle}
                            </span>
                        )}
                    </span>
                </button>
            </li>
        );
    };

    const addButtons = (fromId, branch) => (
        <div className="mt-2 flex flex-wrap gap-1.5">
            {['agent', 'connection', 'notify'].map((type) => {
                const meta = FLOW_NODE_CATALOG.find((c) => c.type === type);
                const disabled = type === 'agent' && nodes.some((n) => n.type === 'agent');

                return (
                    <button
                        key={`${fromId}-${branch ?? 'x'}-${type}`}
                        type="button"
                        disabled={preview || disabled || !canAddNode(type, nodes)}
                        onClick={() => onAddAfter(fromId, type, branch)}
                        className="inline-flex items-center gap-1 rounded-lg border border-dashed border-gray-300 px-2 py-1 text-[11px] font-medium text-gray-700 hover:border-indigo-400 disabled:opacity-40 dark:border-gray-600 dark:text-gray-200"
                    >
                        <Icon name={meta?.icon} className="h-3 w-3" />
                        + {meta?.label}
                    </button>
                );
            })}
        </div>
    );

    return (
        <div className="mx-auto w-full max-w-2xl space-y-3 py-1">
            <p className="text-[11px] text-gray-500 dark:text-gray-400">
                Ordem de execução de cima para baixo. Clique em um passo para configurar à direita (ou abaixo no celular).
            </p>

            <ol className="space-y-2">
                {whenNode ? renderStep(whenNode) : null}

                {ordered
                    .filter((n) => n.type === 'if')
                    .map((ifNode) => (
                        <li key={ifNode.id} className="space-y-2">
                            {renderStep(ifNode)}
                            <GraphSection
                                title={`Se passar (${edgeBranchLabel('yes')})`}
                                steps={childSteps(ifNode.id, 'yes').map((node) => renderStep(node, { indent: true, branchLabel: 'Sim' }))}
                                footer={!preview ? addButtons(ifNode.id, 'yes') : null}
                            />
                            <GraphSection
                                title={`Se não passar (${edgeBranchLabel('no')})`}
                                steps={childSteps(ifNode.id, 'no').map((node) => renderStep(node, { indent: true, branchLabel: 'Não' }))}
                                footer={!preview ? addButtons(ifNode.id, 'no') : null}
                                muted
                            />
                        </li>
                    ))}

                {ordered
                    .filter((n) => !['when', 'if'].includes(n.type))
                    .filter((n) => {
                        const linkedAsBranch = edges.some(
                            (e) => e.to === n.id && nodes.find((p) => p.id === e.from)?.type === 'if',
                        );

                        return !linkedAsBranch;
                    })
                    .map((node) => renderStep(node))}
            </ol>
        </div>
    );
}

function GraphSection({ title, steps, footer, muted = false }) {
    return (
        <MotionSection
            className={`rounded-xl border px-3 py-2 ${muted ? 'border-gray-100 bg-gray-50/80 dark:border-gray-800 dark:bg-gray-900/50' : 'border-sky-100 bg-sky-50/50 dark:border-sky-900 dark:bg-sky-950/20'}`}
        >
            <p className="text-[11px] font-semibold text-gray-600 dark:text-gray-300">{title}</p>
            {steps.length > 0 ? <ul className="mt-2 space-y-2">{steps}</ul> : <p className="mt-1 text-[11px] text-gray-500">Nenhum passo neste ramo.</p>}
            {footer}
        </MotionSection>
    );
}

function MotionSection({ className, children }) {
    return <div className={className}>{children}</div>;
}