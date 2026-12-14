import { inertiaWorkspaceVisit } from '@/utils/workspacePartialVisit';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';

function newIdempotencyKey() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

/**
 * Painel de situação de um registro (transições disponíveis + histórico), carregado sob demanda
 * pela prop compartilhada `statusPanel` e executado pela rota genérica status-transitions.store.
 */
export function useStatusPanel(entityType, recordId) {
    const shared = usePage().props.statusPanel ?? null;
    const panel = shared && shared.entity_type === entityType && String(shared.record_id) === String(recordId) ? shared : null;
    const [loading, setLoading] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const load = useCallback(() => {
        if (!entityType || !recordId) {
            return;
        }

        setLoading(true);
        const started = inertiaWorkspaceVisit(
            { _status_entity: entityType, _status_record: recordId },
            ['statusPanel'],
            { async: true, onFinish: () => setLoading(false) },
        );

        if (!started) {
            setLoading(false);
        }
    }, [entityType, recordId]);

    const transition = useCallback((option, payload = {}, { onSuccess, onError } = {}) => {
        setSubmitting(true);
        router.post(
            route('status-transitions.store'),
            {
                entity_type: entityType,
                record_id: recordId,
                to: option.to.id,
                transition_id: option.id ?? null,
                comment: payload.comment || null,
                fields: payload.fields ?? {},
            },
            {
                preserveScroll: true,
                preserveState: true,
                headers: { 'Idempotency-Key': newIdempotencyKey() },
                onSuccess: () => onSuccess?.(),
                onError: (errors) => onError?.(errors),
                onFinish: () => setSubmitting(false),
            },
        );
    }, [entityType, recordId]);

    return { panel, loading, submitting, load, transition };
}

/** Precisa de diálogo (comentário, campos, confirmação)? */
export function transitionNeedsDialog(option) {
    return Boolean(option?.requires_comment || option?.requires_confirmation || option?.missing_fields?.length);
}
