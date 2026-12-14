import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    WORKSPACE_MODAL_QUEUED_EVENT,
    consumeQueuedWorkspaceModal,
} from '@/utils/pendingWorkspaceModal';
import {
    consumeLegacyWorkspaceQuery,
    reloadModalProps,
    reloadListData,
} from '@/utils/workspacePartialVisit';

export { reloadModalProps, reloadListData };

/**
 * Modal no contexto da aba (estado local). URL visível = só path (vue-router-tab).
 */
export function useWorkspaceModal() {
    const flashModal = usePage().props.flash?.workspace_modal ?? null;
    const flashHandled = useRef(false);
    const [modal, setModal] = useState(null);
    const listRouteRef = useRef(typeof route === 'function' ? route().current() : null);

    const openModal = useCallback((type, recordId = null) => {
        setModal({ type, recordId });
    }, []);

    const closeModal = useCallback(() => {
        setModal(null);
    }, []);

    const applyModalPayload = useCallback((payload) => {
        if (!payload?.type) {
            return false;
        }

        openModal(payload.type, payload.recordId ?? null);

        reloadModalProps(
            {
                _modal: payload.type,
                ...(payload.recordId != null ? { _record: payload.recordId } : {}),
                ...(payload.data && typeof payload.data === 'object' ? payload.data : {}),
            },
            payload.reloadOnly ?? ['modalProps'],
        );

        return true;
    }, [openModal]);

    const tryApplyQueuedModal = useCallback(() => {
        const current = typeof route === 'function' ? route().current() : null;

        if (!current) {
            return;
        }

        const queued = consumeQueuedWorkspaceModal(current);

        if (!queued) {
            return;
        }

        applyModalPayload(queued);
    }, [applyModalPayload]);

    useEffect(() => {
        if (flashHandled.current || !flashModal?.type) {
            return;
        }

        flashHandled.current = true;
        applyModalPayload(flashModal);
    }, [applyModalPayload, flashModal]);

    useEffect(() => {
        const applyLegacyFromAddressBar = () => {
            const fromSearch = consumeLegacyWorkspaceQuery();

            if (!fromSearch) {
                return;
            }

            setModal((current) => {
                if (
                    current?.type === fromSearch.type
                    && String(current?.recordId ?? '') === String(fromSearch.recordId ?? '')
                ) {
                    return current;
                }

                return fromSearch;
            });

            if (fromSearch.recordId) {
                reloadModalProps(
                    { _modal: fromSearch.type, _record: fromSearch.recordId },
                    ['modalProps'],
                );
            } else {
                reloadModalProps({ _modal: fromSearch.type }, ['modalProps']);
            }
        };

        applyLegacyFromAddressBar();
        const unsubscribe = router.on('navigate', applyLegacyFromAddressBar);

        return unsubscribe;
    }, []);

    useEffect(() => {
        tryApplyQueuedModal();
    }, [tryApplyQueuedModal]);

    useEffect(() => {
        const onQueued = () => {
            tryApplyQueuedModal();
        };

        window.addEventListener(WORKSPACE_MODAL_QUEUED_EVENT, onQueued);

        return () => window.removeEventListener(WORKSPACE_MODAL_QUEUED_EVENT, onQueued);
    }, [tryApplyQueuedModal]);

    useEffect(() => {
        const unsubscribe = router.on('success', () => {
            const current = typeof route === 'function' ? route().current() : null;

            if (current && listRouteRef.current && current !== listRouteRef.current) {
                setModal(null);
            }

            tryApplyQueuedModal();
        });

        return unsubscribe;
    }, [tryApplyQueuedModal]);

    return {
        modal,
        openModal,
        closeModal,
        isOpen: modal !== null,
    };
}

/**
 * QA2-X-003: mantém as últimas props prontas do overlay aberto. Um 422 no salvar redireciona para a listagem
 * sem `_modal`/`_record` (o `modalProps` volta null), e o overlay de edição ficava preso em "Carregando dados...",
 * sem mostrar o erro e perdendo o que foi digitado. Enquanto o mesmo modal (tipo + registro) estiver aberto,
 * as props anteriores continuam valendo; o formulário não é remontado e exibe os erros da resposta.
 */
export function useStickyModalProps(modal, modalProps, recordKey = 'record') {
    const cacheRef = useRef(null);
    const modalKey = modal?.type ? `${modal.type}|${modal.recordId ?? ''}` : null;

    if (modalKey === null) {
        cacheRef.current = null;

        return modalProps;
    }

    if (modalRecordReady(modal, modalProps, recordKey)) {
        cacheRef.current = { key: modalKey, props: modalProps };

        return modalProps;
    }

    // Telas que mesclam props fixas do form (`{ ...formProps, ...modalProps }`) recebem um objeto sem o registro,
    // não `null`: qualquer resposta sem o registro do mesmo modal mantém as props anteriores.
    if (cacheRef.current?.key === modalKey) {
        return cacheRef.current.props;
    }

    return modalProps;
}

/**
 * Garante que props assíncronas do modal correspondem ao registro aberto.
 */
export function modalRecordReady(modal, modalProps, recordKey = 'partner') {
    if (!modal?.type || !modalProps) {
        return false;
    }

    if (modal.type === 'create' || modal.recordId == null) {
        return true;
    }

    if (modal.type === 'duplicate') {
        if (!Object.prototype.hasOwnProperty.call(modalProps, 'duplicateSourceId')) {
            return false;
        }

        return String(modalProps.duplicateSourceId ?? '') === String(modal.recordId);
    }

    const record = resolveModalRecord(modalProps, recordKey);
    const candidateId = record?.id ?? record?.uuid ?? null;

    if (!candidateId) {
        return false;
    }

    return String(candidateId) === String(modal.recordId);
}

function resolveModalRecord(modalProps, recordKey) {
    const named = modalProps?.[recordKey];

    if (named && typeof named === 'object') {
        return named;
    }

    if (recordKey !== 'record' && modalProps?.record && typeof modalProps.record === 'object') {
        return modalProps.record;
    }

    return null;
}
