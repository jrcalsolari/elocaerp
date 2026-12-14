import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const edgeKey = (fromId, toId) => `${fromId}>${toId}`;

/** Rascunho editável do fluxo de um módulo (lista de transições ativas) + gravação em lote. */
export function useWorkflowDraft(workflow) {
    const initial = useMemo(() => {
        const map = {};
        (workflow?.transitions ?? [])
            .filter((transition) => transition.is_active && transition.from_id)
            .forEach((transition) => {
                map[edgeKey(transition.from_id, transition.to_id)] = { ...transition };
            });

        return map;
    }, [workflow]);

    const [edges, setEdges] = useState(initial);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState({});

    useEffect(() => {
        setEdges(initial);
        setErrors({});
    }, [initial]);

    const unsupportedReason = (fromId, toId) => workflow?.unsupported?.[edgeKey(fromId, toId)] ?? null;
    const edge = (fromId, toId) => edges[edgeKey(fromId, toId)] ?? null;

    const toggle = (fromId, toId, enabled) => {
        setEdges((current) => {
            const next = { ...current };
            const key = edgeKey(fromId, toId);

            if (enabled) {
                const previous = (workflow?.transitions ?? []).find((transition) => transition.from_id === fromId && transition.to_id === toId);
                next[key] = { ...(previous ?? {}), from_id: fromId, to_id: toId, is_active: true };
            } else {
                delete next[key];
            }

            return next;
        });
    };

    const update = (fromId, toId, patch) => {
        setEdges((current) => ({
            ...current,
            [edgeKey(fromId, toId)]: { ...current[edgeKey(fromId, toId)], ...patch },
        }));
    };

    const dirty = JSON.stringify(edges) !== JSON.stringify(initial);

    const save = (onSuccess) => {
        setProcessing(true);
        router.put(
            route('settings.statuses.workflow.update'),
            {
                entity_type: workflow.entity_type,
                transitions: Object.values(edges).map((item) => ({
                    from_id: item.from_id,
                    to_id: item.to_id,
                    label: item.label || null,
                    required_permission: item.required_permission || null,
                    required_fields: item.required_fields ?? [],
                    condition_tql: item.condition_tql || null,
                    requires_comment: Boolean(item.requires_comment),
                    requires_confirmation: Boolean(item.requires_confirmation),
                    is_active: true,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (bag) => setErrors(bag),
                onSuccess: () => {
                    setErrors({});
                    onSuccess?.();
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const reset = () => {
        setEdges(initial);
        setErrors({});
    };

    return { edges, edge, toggle, update, unsupportedReason, save, reset, dirty, processing, errors };
}
