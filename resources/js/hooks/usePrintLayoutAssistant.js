import { useTenantChannel } from '@/hooks/useTenantChannel';
import {
    createPrintLayoutStudioConversation,
    fetchPrintLayoutStudioConversations,
    loadPrintLayoutStudioConversation,
    sendPrintLayoutStudioChat,
} from '@/utils/printLayoutStudioAiApi';
import { useCallback, useEffect, useRef, useState } from 'react';

export function usePrintLayoutAssistant({
    layoutId,
    getDesign,
    getSelection,
    onDesignApplied,
}) {
    const [open, setOpen] = useState(false);
    const [conversation, setConversation] = useState(null);
    const [messages, setMessages] = useState([]);
    const [conversations, setConversations] = useState([]);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [loadingHistory, setLoadingHistory] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [processingMode, setProcessingMode] = useState(null);
    const [error, setError] = useState(null);
    const [notice, setNotice] = useState(null);
    const [warnings, setWarnings] = useState([]);
    const bootstrappedRef = useRef(false);

    const applyConversation = useCallback((payload) => {
        if (payload?.conversation) {
            setConversation(payload.conversation);
            setMessages(payload.conversation.messages ?? []);
        }
    }, []);

    const refreshConversations = useCallback(async () => {
        try {
            const data = await fetchPrintLayoutStudioConversations(layoutId);
            setConversations(data.conversations ?? []);
        } catch {
            // Histórico é auxiliar.
        }
    }, [layoutId]);

    const appendMessage = useCallback((payload) => {
        if (! payload?.message) {
            return;
        }

        setMessages((current) => {
            if (current.some((item) => item.id === payload.message.id)) {
                return current;
            }

            return [...current, payload.message];
        });
    }, []);

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.ai.message.sent',
        appendMessage,
    );

    useEffect(() => {
        if (! open) {
            bootstrappedRef.current = false;

            return;
        }

        if (bootstrappedRef.current) {
            refreshConversations();

            return;
        }

        bootstrappedRef.current = true;

        (async () => {
            setLoadingHistory(true);

            try {
                const data = await fetchPrintLayoutStudioConversations(layoutId);
                const list = data.conversations ?? [];
                setConversations(list);

                if (conversation?.id) {
                    return;
                }

                if (list.length > 0) {
                    const loaded = await loadPrintLayoutStudioConversation(layoutId, list[0].id);
                    applyConversation(loaded);
                }
            } catch {
                // Empty state.
            } finally {
                setLoadingHistory(false);
            }
        })();
    }, [open, layoutId, conversation?.id, refreshConversations, applyConversation]);

    const send = async (text) => {
        const message = text.trim();

        if (! message || processing) {
            return;
        }

        setProcessing(true);
        setProcessingMode('message');
        setError(null);
        setNotice(null);
        setWarnings([]);

        setMessages((current) => [
            ...current,
            { id: `local-${Date.now()}`, role: 'user', content: message },
        ]);

        try {
            const selection = getSelection?.() ?? {};
            const result = await sendPrintLayoutStudioChat({
                layoutId,
                message,
                design: getDesign(),
                conversationId: conversation?.id ?? null,
                selectedBlockId: selection.selectedBlockId ?? null,
                activeRegion: selection.activeRegion ?? null,
                activeVariant: selection.activeVariant ?? null,
            });

            applyConversation(result);

            if (result.applied && result.design) {
                onDesignApplied?.(result.design);
                setNotice('Layout atualizado — salve para persistir.');
            }

            const backendWarnings = Array.isArray(result.errors)
                ? result.errors.filter((entry) => typeof entry === 'string' && entry.trim() !== '')
                : [];

            if (backendWarnings.length > 0) {
                setWarnings(backendWarnings);
            }

            if (! result.applied && ! result.assistantMessage?.includes('Não consegui')) {
                setNotice(null);
            }

            await refreshConversations();
        } catch {
            setError('Não foi possível enviar a mensagem. Tente novamente.');
        } finally {
            setProcessing(false);
            setProcessingMode(null);
        }
    };

    const startNewConversation = async () => {
        if (processing) {
            return;
        }

        setProcessing(true);
        setError(null);
        setNotice(null);
        setWarnings([]);

        try {
            const result = await createPrintLayoutStudioConversation(layoutId);
            applyConversation(result);
            await refreshConversations();
            setHistoryOpen(false);
        } catch {
            setError('Não foi possível iniciar uma nova conversa.');
        } finally {
            setProcessing(false);
        }
    };

    const selectConversation = async (conversationId) => {
        if (processing || conversation?.id === conversationId) {
            setHistoryOpen(false);

            return;
        }

        setProcessing(true);
        setError(null);
        setNotice(null);
        setWarnings([]);

        try {
            const result = await loadPrintLayoutStudioConversation(layoutId, conversationId);
            applyConversation(result);
            setHistoryOpen(false);
        } catch {
            setError('Não foi possível carregar a conversa.');
        } finally {
            setProcessing(false);
        }
    };

    return {
        open,
        setOpen,
        conversation,
        messages,
        conversations,
        historyOpen,
        setHistoryOpen,
        loadingHistory,
        processing,
        processingMode,
        error,
        notice,
        warnings,
        clearNotice: () => setNotice(null),
        send,
        startNewConversation,
        selectConversation,
    };
}
