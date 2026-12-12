import { FLOW_NODE_CATALOG } from '@/config/flowNodeCatalog';

const NODE_WIDTH = 240;
const NODE_HEIGHT = 88;
const GRID_Y = 148;
const CANVAS_PAD = 48;
/** Deslocamento horizontal do ramo "Não" em relação ao "Sim". */
const BRANCH_OFFSET_X = 200;
/** Largura interna padrão do canvas vertical (sem forçar scroll horizontal). */
const DEFAULT_CANVAS_WIDTH = NODE_WIDTH + CANVAS_PAD * 2;

export function laneCenterX(canvasWidth = DEFAULT_CANVAS_WIDTH) {
    return Math.max(CANVAS_PAD, Math.round((canvasWidth - NODE_WIDTH) / 2));
}

export function defaultFlowGraph() {
    const laneX = laneCenterX();

    return {
        nodes: [
            { id: 'when-1', type: 'when', label: 'Gatilho', position: { x: laneX, y: CANVAS_PAD } },
            { id: 'if-1', type: 'if', label: 'Condição', position: { x: laneX, y: CANVAS_PAD + GRID_Y }, filter: { missing_data: true } },
            { id: 'agent-1', type: 'agent', label: 'Executar agente', position: { x: laneX, y: CANVAS_PAD + GRID_Y * 2 } },
        ],
        edges: [
            { from: 'when-1', to: 'if-1' },
            { from: 'if-1', to: 'agent-1' },
        ],
    };
}

function isLegacyBackendStack(nodes) {
    const legacyX = nodes.every((n) => Math.round(Number(n.position?.x ?? -1)) === 120);

    if (!legacyX) {
        return false;
    }

    return nodes.every((n, index) => Math.abs(Number(n.position?.y ?? -1) - (40 + index * 140)) < 2);
}

function nodesLayoutBroken(nodes) {
    const ys = nodes.map((n) => Number(n.position?.y ?? 0));
    const xs = nodes.map((n) => Number(n.position?.x ?? 0));

    if (Math.min(...ys) < 0 || Math.min(...xs) < -32) {
        return true;
    }

    if (nodes.length > 1) {
        const spread = Math.max(...ys) - Math.min(...ys);
        const expected = (nodes.length - 1) * GRID_Y;

        if (spread > expected + GRID_Y) {
            return true;
        }
    }

    return false;
}

export function needsAutoLayout(nodes) {
    if (!nodes?.length) {
        return false;
    }

    const missing = nodes.some((n) => n.position?.x == null || n.position?.y == null);
    const allOrigin = nodes.every((n) => (n.position?.x ?? 0) === 0 && (n.position?.y ?? 0) === 0);
    const keys = nodes.map((n) => `${n.position?.x ?? '∅'},${n.position?.y ?? '∅'}`);

    return (
        missing ||
        allOrigin ||
        new Set(keys).size < nodes.length ||
        isLegacyBackendStack(nodes) ||
        nodesLayoutBroken(nodes)
    );
}

export function canvasDimensions(nodes) {
    const pad = CANVAS_PAD;
    let width = DEFAULT_CANVAS_WIDTH;
    let height = Math.max(420, CANVAS_PAD * 2 + NODE_HEIGHT);

    for (const node of nodes ?? []) {
        const x = node.position?.x ?? laneCenterX(width);
        const y = node.position?.y ?? CANVAS_PAD;
        width = Math.max(width, x + NODE_WIDTH + pad);
        height = Math.max(height, y + NODE_HEIGHT + pad + 24);
    }

    return { width, height };
}

export function normalizeGraph(graph) {
    const edges = Array.isArray(graph?.edges) ? graph.edges : [];
    let nodes = (Array.isArray(graph?.nodes) ? graph.nodes : []).map((node, index) => ({
        ...node,
        position: node.position ?? {
            x: laneCenterX(),
            y: CANVAS_PAD + index * GRID_Y,
        },
    }));

    if (needsAutoLayout(nodes)) {
        nodes = autoLayoutVertical(nodes, edges);
    }

    return { nodes, edges };
}

export function createNodeId(type) {
    return `${type}-${crypto.randomUUID().slice(0, 8)}`;
}

export function createNode(type, nodes) {
    const meta = FLOW_NODE_CATALOG.find((n) => n.type === type);
    const id = createNodeId(type);
    const maxY = nodes.reduce((acc, n) => Math.max(acc, n.position?.y ?? 0), 64);

    const base = {
        id,
        type,
        label: meta?.label ?? 'Bloco',
        position: { x: laneCenterX(), y: maxY + GRID_Y },
    };

    if (type === 'if') {
        base.filter = { missing_data: true };
        base.condition = { mode: 'preset', tql: '', scope: 'commercial_document' };
    }

    if (type === 'notify') {
        base.notify = { audience: 'owner', message: '' };
    }

    return base;
}

export function autoLayoutVertical(nodes, edges) {
    const byId = Object.fromEntries(nodes.map((n) => [n.id, n]));
    const positions = {};
    const when = nodes.find((n) => n.type === 'when') ?? nodes[0];
    const baseX = laneCenterX();
    const placed = new Set();

    const placeTree = (nodeId, x, y) => {
        if (!nodeId || placed.has(nodeId) || !byId[nodeId]) {
            return y;
        }

        placed.add(nodeId);
        positions[nodeId] = { x, y };
        let maxY = y;

        const node = byId[nodeId];
        const outgoing = edges.filter((e) => e.from === nodeId);

        if (node.type === 'if') {
            const yesEdge = outgoing.find((e) => (e.branch ?? 'yes') === 'yes') ?? outgoing[0];
            const noEdge = outgoing.find((e) => e.branch === 'no');

            if (yesEdge?.to) {
                maxY = Math.max(maxY, placeTree(yesEdge.to, x, y + GRID_Y));
            }
            if (noEdge?.to) {
                maxY = Math.max(maxY, placeTree(noEdge.to, x + BRANCH_OFFSET_X, y + GRID_Y));
            }

            return maxY;
        }

        const linear = outgoing.filter((e) => (e.branch ?? 'yes') !== 'no');
        for (const edge of linear) {
            if (edge.to) {
                maxY = Math.max(maxY, placeTree(edge.to, x, y + GRID_Y));
            }
        }

        return maxY;
    };

    if (when) {
        placeTree(when.id, baseX, CANVAS_PAD);
    }

    let fallbackY = CANVAS_PAD;
    for (const node of nodes) {
        if (!positions[node.id]) {
            positions[node.id] = { x: baseX, y: fallbackY };
            fallbackY += GRID_Y;
        }
    }

    return nodes.map((node) => ({
        ...node,
        position: positions[node.id] ?? { x: baseX, y: CANVAS_PAD },
    }));
}

function topologicalOrder(nodes, edges) {
    const byId = Object.fromEntries(nodes.map((n) => [n.id, n]));
    const incoming = {};
    edges.forEach((e) => {
        incoming[e.to] = (incoming[e.to] ?? 0) + 1;
    });

    const roots = nodes.filter((n) => !incoming[n.id]);
    const start = roots.find((n) => n.type === 'when') ?? roots[0] ?? nodes[0];

    const order = [];
    const seen = new Set();
    const walk = (id) => {
        if (!id || seen.has(id)) {
            return;
        }
        seen.add(id);
        if (byId[id]) {
            order.push(byId[id]);
        }
        edges.filter((e) => e.from === id).forEach((e) => walk(e.to));
    };

    if (start) {
        walk(start.id);
    }

    nodes.forEach((n) => {
        if (!seen.has(n.id)) {
            order.push(n);
        }
    });

    return order;
}

export function nodeCenter(node) {
    const x = (node.position?.x ?? 0) + NODE_WIDTH / 2;
    const y = (node.position?.y ?? 0) + NODE_HEIGHT;

    return { x, y, top: { x, y: node.position?.y ?? 0 } };
}

export function edgeKey(edge) {
    return `${edge.from}:${edge.to}:${edge.branch ?? 'yes'}`;
}

export function edgeBranchLabel(branch) {
    if (branch === 'no') {
        return 'Não';
    }

    if (branch === 'yes') {
        return 'Sim';
    }

    return null;
}

export function suggestEdgeBranch(fromNode, edges) {
    if (fromNode?.type !== 'if') {
        return undefined;
    }

    const outgoing = edges.filter((e) => e.from === fromNode.id);
    const hasYes = outgoing.some((e) => (e.branch ?? 'yes') === 'yes');
    if (!hasYes) {
        return 'yes';
    }

    const hasNo = outgoing.some((e) => e.branch === 'no');

    return hasNo ? 'yes' : 'no';
}

export function normalizeEdges(edges) {
    return (edges ?? []).map((edge) => {
        const branch = edge.branch === 'no' ? 'no' : edge.branch === 'yes' ? 'yes' : undefined;

        return branch ? { ...edge, branch } : { from: edge.from, to: edge.to };
    });
}

export function edgeBezier(fromNode, toNode) {
    const fromPos = fromNode.position ?? { x: laneCenterX(), y: CANVAS_PAD };
    const toPos = toNode.position ?? { x: laneCenterX(), y: CANVAS_PAD };
    const x1 = fromPos.x + NODE_WIDTH / 2;
    const y1 = fromPos.y + NODE_HEIGHT;
    const x2 = toPos.x + NODE_WIDTH / 2;
    const y2 = toPos.y;
    const mid = (y1 + y2) / 2;

    return `M ${x1} ${y1} C ${x1} ${mid}, ${x2} ${mid}, ${x2} ${y2}`;
}

export function canAddNode(type, nodes) {
    const meta = FLOW_NODE_CATALOG.find((n) => n.type === type);
    if (meta?.singleton && nodes.some((n) => n.type === type)) {
        return false;
    }

    return true;
}

/**
 * @returns {{ errors: string[], warnings: string[] }}
 */
export function validateFlowGraph(nodes, edges) {
    const errors = [];
    const warnings = [];
    const list = nodes ?? [];
    const edgeList = edges ?? [];

    list
        .filter((node) => node.type === 'if')
        .forEach((ifNode) => {
            const outgoing = edgeList.filter((edge) => edge.from === ifNode.id);
            const label = ifNode.label?.trim() || 'Condição';
            const hasYes = outgoing.some((edge) => (edge.branch ?? 'yes') === 'yes');
            const hasNo = outgoing.some((edge) => edge.branch === 'no');

            if (!hasYes) {
                errors.push(`O bloco "${label}" precisa de uma ligação na saída Sim.`);
            }

            if (!hasNo) {
                warnings.push(
                    `O bloco "${label}" não tem saída Não — quando a condição falhar, o fluxo para nesse registro.`,
                );
            }
        });

    list
        .filter((node) => node.type === 'connection')
        .forEach((connectionNode) => {
            if (!connectionNode.connection_action_id) {
                const label = connectionNode.label?.trim() || 'Conexão';
                errors.push(`O bloco "${label}" precisa escolher uma ação de API no inspetor.`);
            }
        });

    list
        .filter((node) => node.type === 'agent')
        .forEach((agentNode) => {
            if (!agentNode.agent_id) {
                const label = agentNode.label?.trim() || 'Agente';
                errors.push(`O bloco "${label}" precisa escolher um cargo (agente).`);
            }
        });

    list
        .filter((node) => node.type === 'flow')
        .forEach((flowNode) => {
            if (!flowNode.target_flow_id) {
                const label = flowNode.label?.trim() || 'Subfluxo';
                errors.push(`O bloco "${label}" precisa escolher um fluxo de destino.`);
            }
        });

    return { errors, warnings };
}

export function connectionActionsList(connections) {
    const list = [];
    (connections ?? []).forEach((connection) => {
        (connection.actions ?? []).forEach((action) => {
            list.push({
                id: action.id,
                label: `${connection.name} — ${action.name}`,
                connectionName: connection.name,
                method: action.http_method,
                path: action.path,
                purpose: action.purpose ?? null,
            });
        });
    });

    return list;
}

export { NODE_WIDTH, NODE_HEIGHT, CANVAS_PAD, DEFAULT_CANVAS_WIDTH, BRANCH_OFFSET_X };
