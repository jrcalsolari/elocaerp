import FlowConditionEditor from '@/Components/Automation/FlowConditionEditor';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { FLOW_NODE_CATALOG, NOTIFY_AUDIENCES } from '@/config/flowNodeCatalog';
import { edgeBranchLabel } from '@/utils/flowGraph';

export const FLOW_INSPECTOR_HINTS = {
    if: 'Avalia cada registro disparado pelo gatilho. Use atalhos, presets ou monte a condição por campos.',
    agent: 'Executa o cargo de IA neste registro. Com um bloco Se acima, costuma ficar no ramo Sim.',
    connection: 'Chama uma ação HTTP da aba Conexões. Escolha a ação mapeada e teste a credencial antes de ativar o cargo.',
    notify: 'Envia alerta in-app ao público escolhido, sem alterar dados no ERP.',
};

export function IfBranchStatus({ node, edges }) {
    const outgoing = edges.filter((edge) => edge.from === node.id);
    const hasYes = outgoing.some((edge) => (edge.branch ?? 'yes') === 'yes');
    const hasNo = outgoing.some((edge) => edge.branch === 'no');

    if (hasYes && hasNo) {
        return null;
    }

    const messages = [];
    if (!hasYes) {
        messages.push('Falta ligar a saída Sim a um passo (obrigatório para salvar).');
    }
    if (!hasNo) {
        messages.push('Saída Não sem destino — registros que falharem na condição não seguirão o fluxo.');
    }

    return (
        <div
            className={`rounded-lg border px-3 py-2 text-[11px] leading-relaxed ${
                !hasYes
                    ? 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100'
                    : 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100'
            }`}
        >
            <ul className="list-inside list-disc space-y-0.5">
                {messages.map((message) => (
                    <li key={message}>{message}</li>
                ))}
            </ul>
        </div>
    );
}

function FlowNodeConnections({ node, nodes, edges, onUpdateEdgeBranch, onRemoveEdge, compact = false }) {
    const outgoing = edges.filter((e) => e.from === node?.id);
    const incoming = edges.filter((e) => e.to === node?.id);

    if (!node || (outgoing.length === 0 && incoming.length === 0)) {
        return null;
    }

    const labelFor = (targetId) => {
        const target = nodes.find((n) => n.id === targetId);

        return target?.label || target?.type || targetId;
    };

    const updateBranch = (edge, branch) => {
        const next = { from: edge.from, to: edge.to };
        if (branch === 'no' || branch === 'yes') {
            next.branch = branch;
        }
        onUpdateEdgeBranch(edge, next);
    };

    return (
        <div
            className={`space-y-2 rounded-xl border border-gray-200 bg-gray-50/80 dark:border-gray-700 dark:bg-gray-800/40 ${
                compact ? 'p-2' : 'p-3'
            }`}
        >
            <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Ligações</p>
            {outgoing.length > 0 && (
                <ul className="space-y-2 text-xs">
                    {outgoing.map((edge) => (
                        <li
                            key={`${edge.from}-${edge.to}-${edge.branch ?? 'yes'}`}
                            className="flex flex-wrap items-center gap-2 rounded-lg border border-gray-200 bg-white px-2 py-1.5 dark:border-gray-600 dark:bg-gray-900"
                        >
                            <span className="min-w-0 flex-1 truncate text-gray-800 dark:text-gray-100">
                                → {labelFor(edge.to)}
                                {node.type === 'if' && (
                                    <span className="ml-1 text-gray-400">({edgeBranchLabel(edge.branch ?? 'yes')})</span>
                                )}
                            </span>
                            {node.type === 'if' ? (
                                <select
                                    className="rounded border border-gray-200 bg-white px-1 py-0.5 text-[11px] dark:border-gray-600 dark:bg-gray-900"
                                    value={edge.branch ?? 'yes'}
                                    onChange={(e) => updateBranch(edge, e.target.value)}
                                >
                                    <option value="yes">Sim</option>
                                    <option value="no">Não</option>
                                </select>
                            ) : null}
                            <button
                                type="button"
                                title="Remover ligação"
                                onClick={() => onRemoveEdge(edge)}
                                className="rounded px-1.5 py-0.5 text-[10px] font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40"
                            >
                                Remover
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {incoming.length > 0 && (
                <p className="text-[11px] text-gray-500">Entradas: {incoming.map((e) => labelFor(e.from)).join(', ')}</p>
            )}
        </div>
    );
}

/**
 * Formulário de um passo do fluxo — usado inline (estilo Jira) ou no painel lateral (modo Lista).
 */
export default function FlowStepForm({
    node,
    nodes,
    edges,
    actions,
    flowConditionSchema,
    filterShortcuts = [],
    agents = [],
    flows = [],
    onChange,
    onUpdateEdgeBranch,
    onRemoveEdge,
    onDelete,
    triggerHint,
    onEditTrigger,
    variant = 'sidebar',
    showEmptyState = true,
}) {
    if (!node) {
        if (!showEmptyState) {
            return null;
        }

        return (
            <div className="space-y-3 text-sm text-gray-500 dark:text-gray-400">
                <p className="font-medium text-gray-800 dark:text-gray-200">Nenhum passo selecionado</p>
                <p className="text-xs">Expanda um passo no fluxo para editar título, conexão ou aviso.</p>
            </div>
        );
    }

    const meta = FLOW_NODE_CATALOG.find((m) => m.type === node.type);
    const compact = variant === 'inline';

    return (
        <div className={compact ? 'space-y-3' : 'space-y-4'}>
            {!compact && (
                <MotionDiv>
                    <p className="text-xs font-semibold text-gray-500">{meta?.label}</p>
                </MotionDiv>
            )}

            <MotionDiv>
                <InputLabel value="Título no fluxo" />
                <TextInput
                    className={`mt-1 w-full text-sm ${compact ? 'text-xs' : ''}`}
                    value={node.label ?? ''}
                    onChange={(e) => onChange({ label: e.target.value })}
                />
            </MotionDiv>

            {FLOW_INSPECTOR_HINTS[node.type] && (
                <p className="rounded-lg border border-gray-100 bg-gray-50/90 px-3 py-2 text-[11px] leading-relaxed text-gray-600 dark:border-gray-800 dark:bg-gray-800/50 dark:text-gray-300">
                    {FLOW_INSPECTOR_HINTS[node.type]}
                </p>
            )}

            {node.type === 'when' && (
                <MotionDiv className="rounded-xl border border-amber-200/80 bg-amber-50/80 p-3 text-xs text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                    <p className="font-semibold">Gatilho atual</p>
                    <p className="mt-1">{triggerHint}</p>
                    {onEditTrigger ? (
                        <button
                            type="button"
                            onClick={onEditTrigger}
                            className="mt-2 rounded-lg bg-amber-100 px-2.5 py-1 text-[11px] font-semibold text-amber-950 hover:bg-amber-200 dark:bg-amber-900/50 dark:text-amber-50"
                        >
                            Editar gatilho e agenda
                        </button>
                    ) : (
                        <p className="mt-2 text-[11px] opacity-80">O gatilho é configurado ao criar o fluxo (nome e agenda).</p>
                    )}
                </MotionDiv>
            )}

            {node.type === 'if' && !compact && (
                <>
                    <IfBranchStatus node={node} edges={edges} />
                    <FlowConditionEditor
                        node={node}
                        flowConditionSchema={flowConditionSchema}
                        filterShortcuts={filterShortcuts}
                        connectionActions={actions}
                        onChange={onChange}
                    />
                </>
            )}

            {node.type === 'agent' && (
                <MotionDiv>
                    <InputLabel value="Cargo (agente)" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={node.agent_id ?? ''}
                        onChange={(e) => onChange({ agent_id: e.target.value || null })}
                    >
                        <option value="">Escolher agente…</option>
                        {agents.map((agent) => (
                            <option key={agent.id} value={agent.id}>
                                {agent.name}
                            </option>
                        ))}
                    </select>
                </MotionDiv>
            )}

            {node.type === 'flow' && (
                <MotionDiv>
                    <InputLabel value="Fluxo a executar" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={node.target_flow_id ?? ''}
                        onChange={(e) => onChange({ target_flow_id: e.target.value || null })}
                    >
                        <option value="">Escolher fluxo…</option>
                        {flows.map((flow) => (
                            <option key={flow.id} value={flow.id}>
                                {flow.name}
                            </option>
                        ))}
                    </select>
                </MotionDiv>
            )}

            {node.type === 'connection' && (
                <MotionDiv>
                    <InputLabel value="Ação da conexão" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={node.connection_action_id ?? ''}
                        onChange={(e) => onChange({ connection_action_id: e.target.value || null })}
                    >
                        <option value="">Escolher…</option>
                        {actions.map((action) => (
                            <option key={action.id} value={action.id}>
                                {action.label}
                            </option>
                        ))}
                    </select>
                </MotionDiv>
            )}

            {node.type === 'notify' && (
                <MotionDiv className="space-y-2">
                    <InputLabel value="Quem avisar" />
                    <select
                        className="w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={node.notify?.audience ?? 'owner'}
                        onChange={(e) => onChange({ notify: { ...node.notify, audience: e.target.value } })}
                    >
                        {NOTIFY_AUDIENCES.map((opt) => (
                            <option key={opt.value} value={opt.value}>
                                {opt.label}
                            </option>
                        ))}
                    </select>
                    <InputLabel value="Mensagem (opcional)" />
                    <textarea
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        rows={3}
                        value={node.notify?.message ?? ''}
                        onChange={(e) => onChange({ notify: { ...node.notify, message: e.target.value } })}
                    />
                </MotionDiv>
            )}

            {onUpdateEdgeBranch && onRemoveEdge && (
                <FlowNodeConnections
                    node={node}
                    nodes={nodes}
                    edges={edges}
                    onUpdateEdgeBranch={onUpdateEdgeBranch}
                    onRemoveEdge={onRemoveEdge}
                    compact={compact}
                />
            )}

            {node.type !== 'when' && onDelete && (
                <MotionDiv className="border-t border-gray-100 pt-3 dark:border-gray-800">
                    <button
                        type="button"
                        onClick={onDelete}
                        className="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700 dark:border-red-900 dark:text-red-300"
                    >
                        Remover este passo
                    </button>
                </MotionDiv>
            )}
        </div>
    );
}

function MotionDiv({ children, className = '' }) {
    return <div className={className}>{children}</div>;
}