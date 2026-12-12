import {
    confirmAiAction,
    createAiConversation,
    fetchAiConversations,
    loadAiConversation,
    fetchAiCapabilityOptions,
    fetchAiTools,
    openAiTool,
    rejectAiAction,
    runAiCapability,
    sendAiMessage,
} from '@/utils/aiApi';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const EMPTY_PENDING_APPROVALS = [];
const EMPTY_CAPABILITIES = { featured: [], all: [] };

function resolveContext(context) {
    return typeof context === 'function' ? context() : context;
}

export function useAiAssistant({ context: contextProp, onUiActions, initialConversation = null }) {
    // Contexto pode ser função recriada a cada render: estabiliza por conteúdo para não refazer requisições.
    const resolvedContextNow = resolveContext(contextProp);
    const contextKey = JSON.stringify(resolvedContextNow ?? null);
    const latestContextRef = useRef(resolvedContextNow);
    latestContextRef.current = resolvedContextNow;
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const context = useMemo(() => () => latestContextRef.current, [contextKey]);
    const [open, setOpen] = useState(false);
    const [conversation, setConversation] = useState(initialConversation);
    const [messages, setMessages] = useState(initialConversation?.messages ?? []);
    const [conversations, setConversations] = useState([]);
    const [historyOpen, setHistoryOpen] = useState(false);
    const [loadingHistory, setLoadingHistory] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [processingMode, setProcessingMode] = useState(null);
    const [error, setError] = useState(null);
    const [agent, setAgent] = useState(null);
    const [capabilities, setCapabilities] = useState(EMPTY_CAPABILITIES);
    const [runningCapability, setRunningCapability] = useState(null);
    const [savedTools, setSavedTools] = useState([]);
    const [streamingText, setStreamingText] = useState('');
    const streamIdRef = useRef(null);
    // Trechos só valem durante o turno: um trecho atrasado não reabre rascunho depois da resposta final.
    const processingRef = useRef(false);

    useEffect(() => {
        processingRef.current = processing;
    }, [processing]);
    const [openedTools, setOpenedTools] = useState([]);
    const bootstrappedRef = useRef(false);
    const userActedRef = useRef(false);

    const pendingApprovals = conversation?.pending_approvals ?? EMPTY_PENDING_APPROVALS;

    const applyConversation = useCallback((payload, uiActions = []) => {
        streamIdRef.current = null;
        setStreamingText('');

        if (payload?.conversation) {
            setConversation(payload.conversation);
            setMessages(payload.conversation.messages ?? []);
        }

        const actions = uiActions.length > 0 ? uiActions : payload?.ui_actions ?? [];

        if (actions.length > 0) {
            onUiActions?.(actions);
        }
    }, [onUiActions]);

    const refreshConversations = useCallback(async () => {
        try {
            const data = await fetchAiConversations(resolveContext(context));
            setConversations(data.conversations ?? []);

            if (data.agent !== undefined) {
                setAgent(data.agent);
            }

            if (data.capabilities !== undefined) {
                setCapabilities(data.capabilities ?? EMPTY_CAPABILITIES);
            }
        } catch {
            // Histórico é auxiliar — não bloqueia o chat.
        }
    }, [context]);

    const handleRealtimeMessage = useCallback((payload) => {
        if (! payload?.message) {
            return;
        }

        setMessages((current) => {
            if (current.some((item) => item.id === payload.message.id)) {
                return current;
            }

            return [...current, payload.message];
        });

        if (payload.message.role === 'assistant') {
            processingRef.current = false;
            streamIdRef.current = null;
            setStreamingText('');
            setProcessing(false);
            setProcessingMode(null);
            setRunningCapability(null);

            const uiActions = payload.message.metadata?.ui_actions ?? [];

            if (uiActions.length > 0) {
                onUiActions?.(uiActions);
            }

            if (payload.pending_approvals !== undefined) {
                setConversation((current) =>
                    current
                        ? { ...current, pending_approvals: payload.pending_approvals }
                        : current,
                );
            }
        }
    }, [onUiActions]);

    // Resposta sendo escrita: trechos agrupados pelo servidor; "reset" começa um rascunho novo.
    const handleRealtimeDelta = useCallback((payload) => {
        if (! payload?.delta || ! processingRef.current) {
            return;
        }

        const restart = payload.reset || streamIdRef.current !== payload.stream_id;
        streamIdRef.current = payload.stream_id;
        setStreamingText((current) => (restart ? payload.delta : current + payload.delta));
    }, []);

    const handleRealtimeFailure = useCallback((payload) => {
        processingRef.current = false;
        streamIdRef.current = null;
        setStreamingText('');
        setProcessing(false);
        setProcessingMode(null);
        setRunningCapability(null);
        setError(payload?.error ?? 'Não foi possível concluir. Tente novamente.');
    }, []);

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.ai.message.sent',
        handleRealtimeMessage,
    );

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.ai.message.delta',
        handleRealtimeDelta,
    );

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.ai.turn.failed',
        handleRealtimeFailure,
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
                const data = await fetchAiConversations(resolveContext(context));
                const list = data.conversations ?? [];
                setConversations(list);
                setAgent(data.agent ?? null);
                setCapabilities(data.capabilities ?? EMPTY_CAPABILITIES);

                if (conversation?.id || initialConversation?.id || userActedRef.current) {
                    return;
                }

                if (list.length > 0) {
                    const loaded = await loadAiConversation(list[0].id);
                    applyConversation(loaded);
                }
            } catch {
                // Mantém empty state se falhar.
            } finally {
                setLoadingHistory(false);
            }
        })();
    }, [open, context, conversation?.id, initialConversation?.id, refreshConversations, applyConversation]);

    /**
     * Garante a conversa antes do 1º turno: assim o canal dela já está ouvindo quando a resposta começa a ser escrita.
     */
    const ensureConversation = async () => {
        if (conversation?.id) {
            return conversation.id;
        }

        try {
            const result = await createAiConversation(resolveContext(context), { reuse: true });
            applyConversation(result);

            return result?.conversation?.id ?? null;
        } catch {
            return null;
        }
    };

    const send = async (text, options = {}) => {
        const message = text.trim();
        const uiHidden = Boolean(options.uiHidden);

        if (! message || processing) {
            return;
        }

        userActedRef.current = true;
        setProcessing(true);
        streamIdRef.current = null;
        setStreamingText('');
        setProcessingMode('message');
        setError(null);

        const conversationId = await ensureConversation();

        if (! uiHidden) {
            setMessages((current) => [
                ...current,
                { id: `local-${Date.now()}`, role: 'user', content: message },
            ]);
        }

        try {
            const result = await sendAiMessage({
                message,
                conversationId,
                context: resolveContext(context),
                uiHidden,
            });

            applyConversation(result);
            await refreshConversations();

            if (! result.pending) {
                setProcessing(false);
                setProcessingMode(null);
            }
        } catch (err) {
            setError('Não foi possível enviar a mensagem. Tente novamente.');
            setProcessing(false);
            setProcessingMode(null);
        }
    };

    /**
     * Executa uma ferramenta da barra do copiloto (intenção estruturada, não prompt digitado).
     */
    const runCapability = async (capability, input = {}) => {
        if (! capability?.key || processing) {
            return;
        }

        userActedRef.current = true;
        setProcessing(true);
        streamIdRef.current = null;
        setStreamingText('');
        setProcessingMode('capability');
        setRunningCapability(capability.key);
        setError(null);

        const conversationId = await ensureConversation();

        setMessages((current) => [
            ...current,
            {
                id: `local-${Date.now()}`,
                role: 'user',
                content: input.question ? `${capability.label}: ${input.question}` : capability.label,
                metadata: { capability: { key: capability.key, label: capability.label, icon: capability.icon, input } },
            },
        ]);

        try {
            const result = await runAiCapability({
                capability: capability.key,
                conversationId,
                context: resolveContext(context),
                input,
            });

            applyConversation(result);
            await refreshConversations();

            if (! result.pending) {
                setProcessing(false);
                setProcessingMode(null);
                setRunningCapability(null);
            }
        } catch (err) {
            const status = err?.response?.status;
            const serverMessage = err?.response?.data?.message;

            setError(status === 403 || status === 422
                ? (serverMessage || 'Esta ferramenta não está disponível neste contexto.')
                : 'Não foi possível executar a ferramenta. Tente novamente.');
            setMessages((current) => current.filter((item) => ! String(item.id).startsWith('local-')));
            setProcessing(false);
            setProcessingMode(null);
            setRunningCapability(null);
        }
    };

    const refreshSavedTools = useCallback(async () => {
        try {
            setSavedTools(await fetchAiTools());
        } catch {
            setSavedTools([]);
        }
    }, []);

    /**
     * Abre uma ferramenta salva: o servidor valida a definição e refaz as consultas com as permissões de quem abre.
     * Fica só nesta tela (não vira mensagem da conversa nem chamada à IA).
     */
    const openSavedTool = useCallback(async (toolId) => {
        setError(null);

        try {
            const block = await openAiTool(toolId);
            setOpenedTools((current) => [
                ...current,
                {
                    id: `local-tool-${toolId}-${Date.now()}`,
                    role: 'assistant',
                    content: `Ferramenta aberta: **${block.title}**. Ajuste os valores à vontade.`,
                    metadata: { blocks: [block] },
                    created_at: new Date().toISOString(),
                },
            ]);
        } catch (err) {
            setError(err?.response?.data?.message || 'Não foi possível abrir a ferramenta.');
        }
    }, []);

    // Ferramentas abertas pertencem à conversa em que foram abertas.
    useEffect(() => {
        setOpenedTools([]);
    }, [conversation?.id]);

    const visibleMessages = useMemo(() => {
        if (openedTools.length === 0) {
            return messages;
        }

        return [...messages, ...openedTools]
            .map((message, order) => ({ message, order }))
            .sort((a, b) => {
                const timeA = a.message.created_at ? Date.parse(a.message.created_at) : Number.MAX_SAFE_INTEGER;
                const timeB = b.message.created_at ? Date.parse(b.message.created_at) : Number.MAX_SAFE_INTEGER;

                return timeA === timeB ? a.order - b.order : timeA - timeB;
            })
            .map(({ message }) => message);
    }, [messages, openedTools]);

    const loadCapabilityOptions = useCallback(
        (capabilityKey) => fetchAiCapabilityOptions(capabilityKey, resolveContext(context)),
        [context],
    );

    const confirm = async () => {
        if (! conversation?.id || processing) {
            return;
        }

        setProcessing(true);
        streamIdRef.current = null;
        setStreamingText('');
        setProcessingMode('confirm');
        setError(null);

        try {
            const result = await confirmAiAction(conversation.id);
            applyConversation(result);
            await refreshConversations();

            if (! result.pending) {
                setProcessing(false);
                setProcessingMode(null);
            }
        } catch (err) {
            setError('Não foi possível confirmar a ação.');
            setProcessing(false);
            setProcessingMode(null);
        }
    };

    const reject = async () => {
        if (! conversation?.id || processing) {
            return;
        }

        setProcessing(true);
        streamIdRef.current = null;
        setStreamingText('');

        try {
            const result = await rejectAiAction(conversation.id);
            applyConversation(result);
            await refreshConversations();

            if (! result.pending) {
                setProcessing(false);
                setProcessingMode(null);
            }
        } catch (err) {
            setProcessing(false);
            setProcessingMode(null);
        }
    };

    const startNewConversation = async () => {
        if (processing) {
            return;
        }

        userActedRef.current = true;
        setProcessing(true);
        streamIdRef.current = null;
        setStreamingText('');
        setError(null);

        try {
            const result = await createAiConversation(resolveContext(context));
            applyConversation(result);
            await refreshConversations();
            setHistoryOpen(false);
        } catch (err) {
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
        streamIdRef.current = null;
        setStreamingText('');
        setError(null);

        try {
            const result = await loadAiConversation(conversationId);
            applyConversation(result);
            setHistoryOpen(false);
        } catch (err) {
            setError('Não foi possível carregar a conversa.');
        } finally {
            setProcessing(false);
        }
    };

    return {
        open,
        setOpen,
        conversation,
        messages: visibleMessages,
        streamingText: processing ? streamingText : '',
        conversations,
        historyOpen,
        setHistoryOpen,
        loadingHistory,
        processing,
        processingMode,
        error,
        agent,
        agentSuggestions: Array.isArray(agent?.suggestions) ? agent.suggestions : [],
        capabilities,
        runningCapability,
        runCapability,
        loadCapabilityOptions,
        savedTools,
        refreshSavedTools,
        openSavedTool,
        pendingApprovals,
        send,
        confirm,
        reject,
        startNewConversation,
        selectConversation,
        refreshConversations,
    };
}
