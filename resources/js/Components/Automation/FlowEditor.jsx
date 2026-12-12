import InputLabel from '@/Components/InputLabel';
import FlowRulesView from '@/Components/Automation/FlowRulesView';
import FlowTriggerEditModal from '@/Components/Automation/FlowTriggerEditModal';
import FlowStepForm from '@/Components/Automation/FlowStepForm';
import FlowStepList from '@/Components/Automation/FlowStepList';
import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import TextInput from '@/Components/TextInput';
import { FLOW_NODE_CATALOG } from '@/config/flowNodeCatalog';
import { describeTriggerConfig, resolveFlowNode } from '@/config/automationLabels';
import {
    CANVAS_PAD,
    NODE_HEIGHT,
    NODE_WIDTH,
    autoLayoutVertical,
    canAddNode,
    canvasDimensions,
    connectionActionsList,
    createNode,
    defaultFlowGraph,
    edgeBezier,
    normalizeGraph,
    suggestEdgeBranch,
    edgeBranchLabel,
    edgeKey,
    validateFlowGraph,
} from '@/utils/flowGraph';
import { router } from '@inertiajs/react';
import { forwardRef, useCallback, useEffect, useMemo, useRef, useState } from 'react';

function cloneEdge(edge) {
    const next = { from: edge.from, to: edge.to };
    if (edge.branch === 'no' || edge.branch === 'yes') {
        next.branch = edge.branch;
    }

    return next;
}

function cloneNode(node) {
    return JSON.parse(JSON.stringify(node));
}

const FLOW_LAYOUT_KEY = 'automation-flow-editor-layout';

function flowEditorSnapshot(nodes, edges, name) {
    return JSON.stringify({
        nodes: nodes ?? [],
        edges: edges ?? [],
        name: name ?? '',
    });
}

export default function FlowEditor({
    flow,
    agents = [],
    flows = [],
    connections,
    flowConditionSchema,
    filterShortcuts = [],
    onFlowNameChange,
    onMetaChange,
    onEditTrigger,
}) {
    const initial = useMemo(
        () => normalizeGraph(flow?.flow_graph?.nodes?.length ? flow.flow_graph : defaultFlowGraph()),
        [flow?.id],
    );

    const [flowName, setFlowName] = useState(flow?.name ?? 'Fluxo');
    const [nodes, setNodes] = useState(initial.nodes);
    const [edges, setEdges] = useState(initial.edges ?? []);
    const [selectedId, setSelectedId] = useState(null);
    const [selectedEdgeKey, setSelectedEdgeKey] = useState(null);
    const [connectFrom, setConnectFrom] = useState(null);
    const [preview, setPreview] = useState(false);
    const [editTriggerOpen, setEditTriggerOpen] = useState(false);
    const openTriggerEditor = onEditTrigger ?? (() => setEditTriggerOpen(true));
    const [editorLayout, setEditorLayoutState] = useState(() => {
        if (typeof window === 'undefined') {
            return 'rules';
        }

        const saved = sessionStorage.getItem(FLOW_LAYOUT_KEY);
        if (saved === 'canvas' || saved === 'steps') {
            return 'steps';
        }

        return 'rules';
    });

    const setEditorLayout = useCallback((layout) => {
        setEditorLayoutState(layout);
        sessionStorage.setItem(FLOW_LAYOUT_KEY, layout);
    }, []);
    const [saving, setSaving] = useState(false);
    const [saveFeedback, setSaveFeedback] = useState(null);
    const confirm = useConfirm();
    const dragRef = useRef(null);
    const panDragRef = useRef(null);
    const undoStackRef = useRef([]);
    const redoStackRef = useRef([]);
    const spacePanRef = useRef(false);
    const canvasRef = useRef(null);
    const [canvasView, setCanvasView] = useState({ zoom: 1, panX: 0, panY: 0 });
    const [spacePanActive, setSpacePanActive] = useState(false);
    const [dirty, setDirty] = useState(false);
    const baselineRef = useRef('');
    const editorLiveRef = useRef({ nodes, edges, flowName });
    editorLiveRef.current = { nodes, edges, flowName };

    const pushUndoEntry = useCallback((entry) => {
        undoStackRef.current.push(entry);
        redoStackRef.current = [];
        if (undoStackRef.current.length > 50) {
            undoStackRef.current.shift();
        }
    }, []);

    const applyHistoryItem = useCallback((item, mode) => {
        const undo = mode === 'undo';

        switch (item.type) {
            case 'move': {
                const position = undo
                    ? (item.before ?? item.position)
                    : (item.after ?? item.before ?? item.position);
                setNodes((prev) =>
                    prev.map((n) => (n.id === item.nodeId ? { ...n, position: { ...position } } : n)),
                );
                break;
            }
            case 'edgeRemove':
                if (undo) {
                    setEdges((prev) => prev.filter((e) => edgeKey(e) !== edgeKey(item.edge)));
                } else {
                    setEdges((prev) =>
                        prev.some((e) => edgeKey(e) === edgeKey(item.edge))
                            ? prev
                            : [...prev, cloneEdge(item.edge)],
                    );
                }
                break;
            case 'edgeAdd':
                if (undo) {
                    setEdges((prev) =>
                        prev.some((e) => edgeKey(e) === edgeKey(item.edge))
                            ? prev
                            : [...prev, cloneEdge(item.edge)],
                    );
                } else {
                    setEdges((prev) => prev.filter((e) => edgeKey(e) !== edgeKey(item.edge)));
                }
                break;
            case 'edgeReplace':
                if (undo) {
                    setEdges((prev) => {
                        const filtered = prev.filter((e) => edgeKey(e) !== edgeKey(item.after));
                        if (filtered.some((e) => edgeKey(e) === edgeKey(item.before))) {
                            return filtered;
                        }

                        return [...filtered, cloneEdge(item.before)];
                    });
                } else {
                    setEdges((prev) => {
                        const filtered = prev.filter((e) => edgeKey(e) !== edgeKey(item.before));
                        if (filtered.some((e) => edgeKey(e) === edgeKey(item.after))) {
                            return filtered;
                        }

                        return [...filtered, cloneEdge(item.after)];
                    });
                }
                break;
            case 'nodeRemove':
                if (undo) {
                    setNodes((prev) =>
                        prev.some((n) => n.id === item.node.id) ? prev : [...prev, cloneNode(item.node)],
                    );
                    setEdges((prev) => {
                        let next = [...prev];
                        item.edges.forEach((edge) => {
                            if (!next.some((e) => edgeKey(e) === edgeKey(edge))) {
                                next.push(cloneEdge(edge));
                            }
                        });

                        return next;
                    });
                } else {
                    setNodes((prev) => prev.filter((n) => n.id !== item.node.id));
                    setEdges((prev) =>
                        prev.filter((e) => e.from !== item.node.id && e.to !== item.node.id),
                    );
                }
                break;
            case 'nodeAdd':
                if (undo) {
                    setNodes((prev) => prev.filter((n) => n.id !== item.node.id));
                } else {
                    setNodes((prev) =>
                        prev.some((n) => n.id === item.node.id) ? prev : [...prev, cloneNode(item.node)],
                    );
                }
                break;
            case 'layoutSnapshot': {
                const snapshot = undo ? item.before : item.after;
                setNodes((prev) =>
                    prev.map((n) => {
                        const snap = snapshot.find((s) => s.id === n.id);
                        if (!snap) {
                            return n;
                        }

                        return { ...n, position: { ...snap.position } };
                    }),
                );
                break;
            }
            default:
                break;
        }
    }, []);

    const performUndo = useCallback(() => {
        const item = undoStackRef.current.pop();
        if (!item) {
            return;
        }

        applyHistoryItem(item, 'undo');
        redoStackRef.current.push(item);
        if (redoStackRef.current.length > 50) {
            redoStackRef.current.shift();
        }
    }, [applyHistoryItem]);

    const performRedo = useCallback(() => {
        const item = redoStackRef.current.pop();
        if (!item) {
            return;
        }

        applyHistoryItem(item, 'redo');
        undoStackRef.current.push(item);
    }, [applyHistoryItem]);

    const removeEdgeWithUndo = useCallback(
        (edge) => {
            pushUndoEntry({ type: 'edgeAdd', edge: cloneEdge(edge) });
            setEdges((prev) => prev.filter((e) => edgeKey(e) !== edgeKey(edge)));
        },
        [pushUndoEntry],
    );

    const addEdgeWithUndo = useCallback(
        (edge) => {
            const copy = cloneEdge(edge);
            pushUndoEntry({ type: 'edgeRemove', edge: copy });
            setEdges((prev) => [...prev, copy]);
        },
        [pushUndoEntry],
    );

    const updateEdgeWithUndo = useCallback(
        (before, after) => {
            pushUndoEntry({ type: 'edgeReplace', before: cloneEdge(before), after: cloneEdge(after) });
            setEdges((prev) => prev.map((e) => (edgeKey(e) === edgeKey(before) ? cloneEdge(after) : e)));
        },
        [pushUndoEntry],
    );

    useEffect(() => {
        const graph = normalizeGraph(flow?.flow_graph?.nodes?.length ? flow.flow_graph : defaultFlowGraph());
        const name = flow?.name ?? 'Fluxo';
        const { nodes: liveNodes, edges: liveEdges, flowName: liveName } = editorLiveRef.current;
        const serverSnapshot = flowEditorSnapshot(graph.nodes, graph.edges ?? [], name);
        const localSnapshot = flowEditorSnapshot(liveNodes, liveEdges, liveName);

        if (serverSnapshot === localSnapshot) {
            return;
        }

        const isDirty = localSnapshot !== baselineRef.current;
        if (isDirty && serverSnapshot === baselineRef.current) {
            return;
        }

        setNodes(graph.nodes);
        setEdges(graph.edges ?? []);
        setFlowName(name);
        baselineRef.current = serverSnapshot;
        setDirty(false);
        onMetaChange?.({ stepCount: graph.nodes.length, dirty: false });
        setSelectedId(null);
        setSelectedEdgeKey(null);
        setConnectFrom(null);
        undoStackRef.current = [];
        redoStackRef.current = [];

        requestAnimationFrame(() => {
            const el = canvasRef.current;
            const layoutNodes = graph.nodes;
            if (!el || !layoutNodes.length) {
                return;
            }

            const minY = Math.min(...layoutNodes.map((n) => n.position?.y ?? CANVAS_PAD));
            const maxY = Math.max(...layoutNodes.map((n) => (n.position?.y ?? CANVAS_PAD) + NODE_HEIGHT));
            const pad = 16;
            const top = Math.max(0, minY - pad);
            const bottom = maxY + pad;
            const span = bottom - top;

            if (span <= el.clientHeight) {
                el.scrollTop = Math.max(0, top - (el.clientHeight - span) / 2);
            } else {
                el.scrollTop = Math.max(0, bottom - el.clientHeight);
            }
        });
    }, [flow?.id, flow?.flow_graph, flow?.name, onMetaChange]);

    useEffect(() => {
        const nextDirty = flowEditorSnapshot(nodes, edges, flowName) !== baselineRef.current;
        setDirty(nextDirty);
        onMetaChange?.({ stepCount: nodes.length, dirty: nextDirty });
    }, [nodes, edges, flowName, onMetaChange]);

    useEffect(() => {
        if (preview) {
            return undefined;
        }

        const isEditableTarget = (target) => {
            const tag = target?.tagName?.toLowerCase();

            return tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable;
        };

        const onKeyDown = (event) => {
            if (isEditableTarget(event.target)) {
                return;
            }

            if (event.code === 'Space' && !spacePanRef.current) {
                spacePanRef.current = true;
                setSpacePanActive(true);
                event.preventDefault();
            }

            if ((event.key === 'Delete' || event.key === 'Backspace') && selectedEdgeKey) {
                event.preventDefault();
                const edge = edges.find((e) => edgeKey(e) === selectedEdgeKey);
                if (edge) {
                    removeEdgeWithUndo(edge);
                }
                setSelectedEdgeKey(null);
            }

            if ((event.ctrlKey || event.metaKey) && event.key === 'z' && !event.shiftKey) {
                event.preventDefault();
                performUndo();
            }

            if (
                (event.ctrlKey || event.metaKey) &&
                (event.key === 'y' || (event.key === 'z' && event.shiftKey) || (event.key === 'Z' && event.shiftKey))
            ) {
                event.preventDefault();
                performRedo();
            }
        };

        const onKeyUp = (event) => {
            if (event.code === 'Space') {
                spacePanRef.current = false;
                setSpacePanActive(false);
                panDragRef.current = null;
            }
        };

        window.addEventListener('keydown', onKeyDown);
        window.addEventListener('keyup', onKeyUp);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('keyup', onKeyUp);
        };
    }, [preview, selectedEdgeKey, edges, removeEdgeWithUndo, performUndo, performRedo]);

    const clampZoom = (value) => Math.min(1.6, Math.max(0.55, value));

    const onCanvasPanStart = (event) => {
        if (preview) {
            return;
        }
        if (
            event.button === 1 ||
            (spacePanRef.current && event.button === 0) ||
            ((event.altKey || event.shiftKey) && event.button === 0)
        ) {
            panDragRef.current = {
                startX: event.clientX,
                startY: event.clientY,
                originPanX: canvasView.panX,
                originPanY: canvasView.panY,
            };
            event.preventDefault();
        }
    };

    const onCanvasWheel = (event) => {
        if (!event.ctrlKey && !event.metaKey) {
            return;
        }
        event.preventDefault();
        const delta = event.deltaY > 0 ? -0.08 : 0.08;
        setCanvasView((view) => ({ ...view, zoom: clampZoom(view.zoom + delta) }));
    };

    const selectEdge = (key) => {
        setSelectedEdgeKey(key);
        setSelectedId(null);
        setConnectFrom(null);
    };

    const selected = nodes.find((n) => n.id === selectedId) ?? null;
    const selectedEdge = edges.find((edge) => edgeKey(edge) === selectedEdgeKey) ?? null;
    const actions = useMemo(() => connectionActionsList(connections), [connections]);
    const commercialSchema = flowConditionSchema?.commercial_document;
    const financialSchema = flowConditionSchema?.financial_title;
    const canvasSize = useMemo(() => canvasDimensions(nodes), [nodes]);
    const context = { flow, automation: { ...flow, trigger_config: flow?.trigger_config, filter_config: null } };

    const updateNode = useCallback((id, patch) => {
        setNodes((prev) => prev.map((n) => (n.id === id ? { ...n, ...patch } : n)));
    }, []);

    const addBlock = (type) => {
        if (!canAddNode(type, nodes)) {
            return;
        }
        const node = createNode(type, nodes);
        pushUndoEntry({ type: 'nodeAdd', node: cloneNode(node) });
        setNodes((prev) => [...prev, node]);
        setSelectedId(node.id);
    };

    const addAfter = useCallback(
        (fromId, type, branch) => {
            if (preview || !canAddNode(type, nodes)) {
                return;
            }

            const node = createNode(type, nodes);
            pushUndoEntry({ type: 'nodeAdd', node: cloneNode(node) });
            setNodes((prev) => [...prev, node]);

            const edge = { from: fromId, to: node.id };
            if (branch === 'yes' || branch === 'no') {
                edge.branch = branch;
            }
            addEdgeWithUndo(edge);
            setSelectedId(node.id);
            setSelectedEdgeKey(null);
        },
        [preview, nodes, pushUndoEntry, addEdgeWithUndo],
    );

    const removeNode = useCallback(
        (id) => {
            const nodeId = id ?? selectedId;
            if (!nodeId) {
                return;
            }
            const node = nodes.find((n) => n.id === nodeId);
            if (!node || node.type === 'when') {
                return;
            }

            const removedEdges = edges.filter((e) => e.from === nodeId || e.to === nodeId);
            pushUndoEntry({
                type: 'nodeRemove',
                node: cloneNode(node),
                edges: removedEdges.map(cloneEdge),
            });

            setNodes((prev) => prev.filter((n) => n.id !== nodeId));
            setEdges((prev) => prev.filter((e) => e.from !== nodeId && e.to !== nodeId));
            setSelectedId((current) => (current === nodeId ? null : current));
            setConnectFrom(null);
        },
        [selectedId, nodes, edges, pushUndoEntry],
    );

    const tryConnect = (targetId) => {
        if (!connectFrom?.nodeId || connectFrom.nodeId === targetId) {
            setConnectFrom(null);
            return;
        }
        const fromNode = nodes.find((n) => n.id === connectFrom.nodeId);
        const branch = connectFrom.branch ?? suggestEdgeBranch(fromNode, edges);
        const exists = edges.some(
            (e) =>
                e.from === connectFrom.nodeId &&
                e.to === targetId &&
                (e.branch ?? 'yes') === (branch ?? 'yes'),
        );
        if (!exists) {
            const edge = { from: connectFrom.nodeId, to: targetId };
            if (branch === 'no' || branch === 'yes') {
                edge.branch = branch;
            }
            addEdgeWithUndo(edge);
        }
        setConnectFrom(null);
        setSelectedId(targetId);
    };

    const beginConnect = (nodeId, branch) => {
        const node = nodes.find((n) => n.id === nodeId);
        setConnectFrom({
            nodeId,
            branch: branch ?? suggestEdgeBranch(node, edges),
        });
        setSelectedId(nodeId);
    };

    const startDrag = (event, nodeId) => {
        if (preview || spacePanRef.current) {
            return;
        }
        const node = nodes.find((n) => n.id === nodeId);
        if (!node) {
            return;
        }
        dragRef.current = {
            nodeId,
            startX: event.clientX,
            startY: event.clientY,
            originX: node.position?.x ?? 0,
            originY: node.position?.y ?? 0,
        };
        setSelectedId(nodeId);
    };

    const onCanvasPointerMove = (event) => {
        const pan = panDragRef.current;
        if (pan) {
            setCanvasView((view) => ({
                ...view,
                panX: pan.originPanX + (event.clientX - pan.startX),
                panY: pan.originPanY + (event.clientY - pan.startY),
            }));

            return;
        }

        const drag = dragRef.current;
        if (!drag) {
            return;
        }
        const scale = canvasView.zoom;
        const dx = (event.clientX - drag.startX) / scale;
        const dy = (event.clientY - drag.startY) / scale;
        updateNode(drag.nodeId, {
            position: { x: drag.originX + dx, y: drag.originY + dy },
        });
    };

    const endDrag = () => {
        const drag = dragRef.current;
        if (drag) {
            const node = nodes.find((n) => n.id === drag.nodeId);
            const px = node?.position?.x ?? 0;
            const py = node?.position?.y ?? 0;
            if (Math.abs(px - drag.originX) > 1 || Math.abs(py - drag.originY) > 1) {
                pushUndoEntry({
                    type: 'move',
                    nodeId: drag.nodeId,
                    before: { x: drag.originX, y: drag.originY },
                    after: { x: px, y: py },
                });
            }
        }
        dragRef.current = null;
        panDragRef.current = null;
    };

    const save = async () => {
        const { errors, warnings } = validateFlowGraph(nodes, edges);
        if (errors.length > 0) {
            setSaveFeedback({ type: 'error', messages: errors });

            return;
        }

        setSaveFeedback(null);

        if (warnings.length > 0) {
            const proceed = await confirm({
                title: 'Avisos no fluxo',
                message: warnings.join('\n\n'),
                confirmLabel: 'Salvar assim mesmo',
                cancelLabel: 'Voltar e ajustar',
                variant: 'primary',
            });
            if (!proceed) {
                setSaveFeedback({ type: 'warning', messages: warnings });

                return;
            }
        }

        setSaving(true);
        router.put(
            route('automation.flows.update', flow.id),
            {
                name: flowName,
                flow_graph: { nodes, edges },
            },
            {
                preserveScroll: true,
                only: ['flows', 'flash'],
                onSuccess: () => {
                    baselineRef.current = flowEditorSnapshot(nodes, edges, flowName);
                    setDirty(false);
                    onMetaChange?.({ stepCount: nodes.length, dirty: false });
                    setSaveFeedback(null);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const resetFlow = async () => {
        const ok = await confirm({
            title: 'Restaurar fluxo padrão',
            message:
                'O desenho atual será substituído pelo modelo inicial (gatilho → condição → agente). Alterações não salvas serão perdidas. Confirma?',
            confirmLabel: 'Restaurar',
            variant: 'danger',
        });
        if (!ok) {
            return;
        }

        router.post(route('automation.flows.reset', flow.id), {}, {
            preserveScroll: true,
            only: ['flows', 'agents', 'flash'],
        });
    };

    const applyAutoLayout = () => {
        const before = nodes.map((n) => ({
            id: n.id,
            position: { x: n.position?.x ?? 0, y: n.position?.y ?? 0 },
        }));
        const next = autoLayoutVertical(nodes, edges);
        const after = next.map((n) => ({
            id: n.id,
            position: { x: n.position?.x ?? 0, y: n.position?.y ?? 0 },
        }));
        const changed = before.some((snap) => {
            const target = after.find((entry) => entry.id === snap.id);
            if (!target) {
                return false;
            }

            return (
                Math.abs(target.position.x - snap.position.x) > 1 ||
                Math.abs(target.position.y - snap.position.y) > 1
            );
        });

        if (changed) {
            pushUndoEntry({ type: 'layoutSnapshot', before, after });
        }

        setNodes(next);
    };

    useEffect(() => {
        onFlowNameChange?.(flowName);
    }, [flowName, onFlowNameChange]);

    return (
        <div
            data-tour-automation-flow-canvas
            className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200/70 bg-white/95 px-4 py-3 backdrop-blur-sm dark:border-gray-700 dark:bg-gray-900/95">
                <div className="min-w-0 flex-1">
                    <TextInput
                        className="max-w-md text-sm font-semibold"
                        value={flowName}
                        onChange={(e) => setFlowName(e.target.value)}
                        disabled={preview}
                    />
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {preview
                            ? 'Somente leitura — volte em Editar para mudar o fluxo.'
                            : editorLayout === 'rules'
                              ? 'Linha do tempo: gatilho → condição → ramos Sim/Não. Clique no passo para editar.'
                              : 'Visão em lista da mesma automação — útil para revisar a ordem dos passos.'}
                    </p>
                </div>
                <FlowToolbar
                    preview={preview}
                    saving={saving}
                    dirty={dirty}
                    layout={editorLayout}
                    onLayoutChange={(layout) => {
                        setEditorLayout(layout);
                        if (layout === 'steps') {
                            applyAutoLayout();
                        }
                    }}
                    onPreview={() => setPreview((v) => !v)}
                    onSave={() => {
                        void save();
                    }}
                    onResetFlow={() => {
                        void resetFlow();
                    }}
                    onEditTrigger={!preview ? openTriggerEditor : undefined}
                />
            </header>

            {saveFeedback && (
                <MotionDiv
                    className={`border-b px-4 py-2 text-xs ${
                        saveFeedback.type === 'error'
                            ? 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100'
                            : 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100'
                    }`}
                    role="alert"
                >
                    <ul className="list-inside list-disc space-y-0.5">
                        {saveFeedback.messages.map((message) => (
                            <li key={message}>{message}</li>
                        ))}
                    </ul>
                </MotionDiv>
            )}

            <div className="flex min-h-0 min-w-0 flex-1 flex-col lg:flex-row">
                <div className="min-h-0 min-w-0 flex-1 overflow-x-hidden overflow-y-auto px-4 py-3 sm:px-5">
                    {editorLayout === 'rules' ? (
                        <FlowRulesView
                            automation={flow}
                            agents={agents}
                            flows={flows}
                            nodes={nodes}
                            edges={edges}
                            setNodes={setNodes}
                            setEdges={setEdges}
                            onAppendEdge={addEdgeWithUndo}
                            onAddBranchStep={addAfter}
                            selectedId={selectedId}
                            setSelectedId={setSelectedId}
                            flowConditionSchema={flowConditionSchema}
                            filterShortcuts={filterShortcuts}
                            context={context}
                            preview={preview}
                            connectionActions={actions}
                            onChangeNode={updateNode}
                            onDeleteNode={removeNode}
                            onUpdateEdgeBranch={updateEdgeWithUndo}
                            onRemoveEdge={removeEdgeWithUndo}
                            triggerHint={describeTriggerConfig(flow?.trigger_config)}
                            onEditTrigger={!preview ? openTriggerEditor : undefined}
                        />
                    ) : (
                        <FlowStepList
                            nodes={nodes}
                            edges={edges}
                            automation={flow}
                            context={context}
                            selectedId={selectedId}
                            preview={preview}
                            onSelect={(id) => {
                                setSelectedId(id);
                                setSelectedEdgeKey(null);
                            }}
                            onAddAfter={addAfter}
                        />
                    )}
                </div>

                {!preview && editorLayout === 'steps' && (
                    <aside className="w-full shrink-0 border-t border-gray-200 bg-gray-50/95 p-4 dark:border-gray-700 dark:bg-gray-900/95 lg:max-w-sm lg:border-l lg:border-t-0 xl:w-80">
                        <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                            {selected ? 'Configurar passo' : 'Detalhe'}
                        </p>
                        {selectedEdge ? (
                            <FlowEdgeInspector
                                edge={selectedEdge}
                                nodes={nodes}
                                onUpdateEdgeBranch={updateEdgeWithUndo}
                                onRemoveEdge={removeEdgeWithUndo}
                                onClose={() => setSelectedEdgeKey(null)}
                            />
                        ) : (
                            <FlowStepForm
                                node={selected}
                                nodes={nodes}
                                edges={edges}
                                actions={actions}
                                flowConditionSchema={flowConditionSchema}
                                filterShortcuts={filterShortcuts}
                                agents={agents}
                                flows={flows}
                                onChange={(patch) => selected && updateNode(selected.id, patch)}
                                onUpdateEdgeBranch={updateEdgeWithUndo}
                                onRemoveEdge={removeEdgeWithUndo}
                                onDelete={() => removeNode(selected?.id)}
                                triggerHint={describeTriggerConfig(flow?.trigger_config)}
                                onEditTrigger={!preview ? openTriggerEditor : undefined}
                                variant="sidebar"
                            />
                        )}
                    </aside>
                )}
            </div>

            {!onEditTrigger && (
                <FlowTriggerEditModal show={editTriggerOpen} flow={flow} onClose={() => setEditTriggerOpen(false)} />
            )}
        </div>
    );
}

function FlowToolbar({ preview, saving, dirty, layout, onLayoutChange, onPreview, onSave, onResetFlow, onEditTrigger }) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            {dirty && !preview ? (
                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/50 dark:text-amber-100">
                    Não salvo
                </span>
            ) : null}
            <nav className="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-600 dark:bg-gray-800">
                <button
                    type="button"
                    className={`rounded-md px-2.5 py-1 text-xs font-medium ${layout === 'rules' ? 'bg-white shadow dark:bg-gray-900' : ''}`}
                    onClick={() => onLayoutChange('rules')}
                >
                    Passo a passo
                </button>
                <button
                    type="button"
                    className={`rounded-md px-2.5 py-1 text-xs font-medium ${layout === 'steps' ? 'bg-white shadow dark:bg-gray-900' : ''}`}
                    onClick={() => onLayoutChange('steps')}
                >
                    Lista
                </button>
            </nav>
            <button
                type="button"
                onClick={onPreview}
                className="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 dark:border-gray-600 dark:text-gray-200"
            >
                {preview ? 'Editar' : 'Visualizar'}
            </button>
            {onEditTrigger && !preview ? (
                <button
                    type="button"
                    onClick={onEditTrigger}
                    className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-950 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-50"
                >
                    Gatilho
                </button>
            ) : null}
            <button
                type="button"
                disabled={preview}
                onClick={onResetFlow}
                className="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
            >
                Restaurar padrão
            </button>
            <button
                type="button"
                disabled={saving || preview}
                onClick={onSave}
                className="rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
            >
                {saving ? 'Salvando…' : 'Salvar fluxo'}
            </button>
        </div>
    );
}

const motionCanvas = forwardRef(function MotionCanvas(
    { children, minHeight = 380, panCursor, onPointerMove, onPointerUp, onPointerLeave, onPointerDown, onWheel, onClick },
    ref,
) {
    return (
        <div
            ref={ref}
            className={`relative min-w-0 flex-1 overflow-auto bg-[radial-gradient(circle_at_1px_1px,rgb(148_163_184/0.35)_1px,transparent_0)] bg-[length:22px_22px] p-4 dark:bg-[radial-gradient(circle_at_1px_1px,rgb(71_85_105/0.45)_1px,transparent_0)] ${panCursor === 'grab' ? 'cursor-grab' : panCursor === 'grabbing' ? 'cursor-grabbing' : ''}`}
            style={{ minHeight }}
            onPointerMove={onPointerMove}
            onPointerUp={onPointerUp}
            onPointerLeave={onPointerLeave}
            onPointerDown={onPointerDown}
            onWheel={onWheel}
            onClick={onClick}
        >
            {children}
        </div>
    );
});

const MotionDiv = ({ className, children, ...rest }) => (
    <div className={className} {...rest}>
        {children}
    </div>
);

function FlowEdgeInspector({ edge, nodes, onUpdateEdgeBranch, onRemoveEdge, onClose }) {
    const from = nodes.find((n) => n.id === edge.from);
    const to = nodes.find((n) => n.id === edge.to);
    const branch = edge.branch ?? 'yes';

    const setBranch = (value) => {
        const next = { from: edge.from, to: edge.to };
        if (value === 'yes' || value === 'no') {
            next.branch = value;
        }
        onUpdateEdgeBranch(edge, next);
    };

    const remove = () => {
        onRemoveEdge(edge);
        onClose();
    };

    return (
        <MotionDiv className="space-y-4 text-sm">
            <div>
                <p className="font-medium text-gray-800 dark:text-gray-200">Ligação</p>
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    De <strong>{from?.label ?? from?.type}</strong> para <strong>{to?.label ?? to?.type}</strong>
                </p>
            </div>

            {from?.type === 'if' && (
                <div>
                    <InputLabel value="Ramificação" />
                    <select
                        className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-xs dark:border-gray-600 dark:bg-gray-900"
                        value={branch}
                        onChange={(e) => setBranch(e.target.value)}
                    >
                        <option value="yes">Sim (condição atendida)</option>
                        <option value="no">Não (condição não atendida)</option>
                    </select>
                </div>
            )}

            <p className="text-[11px] text-gray-500">
                Delete remove a ligação. Ctrl+Z e Ctrl+Shift+Z desfazem e refazem criar, remover ou trocar ramo.
            </p>

            <div className="flex flex-wrap gap-2 border-t border-gray-100 pt-3 dark:border-gray-800">
                <button
                    type="button"
                    onClick={remove}
                    className="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-medium text-rose-700 dark:border-rose-900 dark:text-rose-300"
                >
                    Remover ligação
                </button>
                <button
                    type="button"
                    onClick={onClose}
                    className="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium dark:border-gray-600"
                >
                    Fechar
                </button>
            </div>
        </MotionDiv>
    );
}

function FlowNodeCard({ node, resolved, selected, connecting, preview, triggerLabel, onSelect, onPointerDown, onConnect }) {
    const isIf = node.type === 'if';
    const x = node.position?.x ?? 0;
    const y = node.position?.y ?? 0;

    return (
        <article
            role="button"
            tabIndex={0}
            onKeyDown={(e) => e.key === 'Enter' && onSelect()}
            onClick={(e) => {
                e.stopPropagation();
                onSelect();
            }}
            onPointerDown={(e) => {
                e.stopPropagation();
                onPointerDown(e);
            }}
            className={`absolute flex gap-3 rounded-2xl border bg-white/95 p-3 shadow-md backdrop-blur-sm transition dark:bg-gray-900/95 ${
                selected ? 'border-indigo-500 ring-2 ring-indigo-200 dark:ring-indigo-800' : 'border-gray-200 dark:border-gray-700'
            } ${connecting ? 'ring-2 ring-amber-300' : ''}`}
            style={{ width: NODE_WIDTH, minHeight: NODE_HEIGHT, left: x, top: y, cursor: preview ? 'default' : 'grab' }}
        >
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                <Icon name={resolved.icon} className="h-5 w-5" />
            </span>
            <MotionDiv className="min-w-0 flex-1 text-left">
                <p className="text-[10px] font-semibold uppercase tracking-wide text-gray-500">{resolved.label}</p>
                <p className="truncate text-sm font-semibold text-gray-900 dark:text-white">{node.label || resolved.title}</p>
                <p className="mt-0.5 line-clamp-2 text-xs text-gray-600 dark:text-gray-300">
                    {triggerLabel ?? resolved.subtitle ?? '—'}
                </p>
            </MotionDiv>
            <span className="absolute -left-2 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-white bg-gray-400 shadow dark:border-gray-900" title="Entrada" />
            {!preview && (
                <>
                    {isIf ? (
                        <>
                            <button
                                type="button"
                                title="Saída Sim"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onConnect(node.id, 'yes');
                                }}
                                className="absolute -bottom-3 left-[28%] h-6 min-w-[2rem] -translate-x-1/2 rounded-full border border-emerald-300 bg-emerald-50 px-1 text-[9px] font-bold text-emerald-800 shadow dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100"
                            >
                                Sim
                            </button>
                            <button
                                type="button"
                                title="Saída Não"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onConnect(node.id, 'no');
                                }}
                                className="absolute -bottom-3 left-[72%] h-6 min-w-[2rem] -translate-x-1/2 rounded-full border border-rose-300 bg-rose-50 px-1 text-[9px] font-bold text-rose-800 shadow dark:border-rose-800 dark:bg-rose-950 dark:text-rose-100"
                            >
                                Não
                            </button>
                        </>
                    ) : (
                        <button
                            type="button"
                            title="Ligar saída"
                            onClick={(e) => {
                                e.stopPropagation();
                                onConnect(node.id);
                            }}
                            className="absolute -right-2 top-1/2 h-4 w-4 -translate-y-1/2 rounded-full border-2 border-indigo-400 bg-indigo-600 shadow"
                        />
                    )}
                    <button
                        type="button"
                        title="Ligar abaixo"
                        onClick={(e) => {
                            e.stopPropagation();
                            onConnect(node.id);
                        }}
                        className="absolute -bottom-3 left-1/2 h-6 w-6 -translate-x-1/2 rounded-full border border-indigo-300 bg-white text-indigo-600 shadow dark:border-indigo-700 dark:bg-gray-900 lg:hidden"
                    >
                        ↓
                    </button>
                </>
            )}
        </article>
    );
}

