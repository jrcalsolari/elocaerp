import AgentSteps from '@/Components/Construtor/AgentSteps';
import MarkdownContent from '@/Components/Construtor/MarkdownContent';
import PlanCard from '@/Components/Construtor/PlanCard';
import AiThinkingIndicator from '@/Components/Ai/AiThinkingIndicator';
import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import { useAudioTranscription } from '@/hooks/useAudioTranscription';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { cancelRun, fetchRunStatus, sendChatMessage } from '@/utils/construtorApi';
import { useCallback, useEffect, useRef, useState } from 'react';

const CONFIRM_PLAN_MESSAGE = 'Pode montar a tela.';

const SUGGESTION_ICONS = ['chart-line', 'table-list', 'calendar-days', 'users', 'boxes-stacked', 'file-invoice-dollar'];

const COMPOSER_ICON_BUTTON = 'inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-800 disabled:cursor-not-allowed disabled:opacity-40 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100';

function isAwaitingPlan(message) {
    const metadata = message?.metadata ?? {};

    return message?.role === 'assistant'
        && !metadata.applied
        && (metadata.awaitingConfirmation === true || metadata.mode === 'plan' || Boolean(metadata.planMarkdown));
}

function assistantDisplayText(message) {
    return [message.content, message.metadata?.planMarkdown]
        .filter(Boolean)
        .filter((value, index, items) => index === 0 || !String(items[0]).includes(String(value)))
        .join('\n\n');
}

/** Converte a resposta HTTP do agente no formato de mensagem persistida (igual ao broadcast). */
function messageFromResult(result) {
    return {
        id: result.message_id ?? `assistant-${Date.now()}`,
        role: 'assistant',
        content: result.assistantMessage,
        metadata: {
            applied: result.applied ?? false,
            mode: result.mode ?? null,
            awaitingConfirmation: result.awaitingConfirmation ?? false,
            plan: result.plan ?? null,
            planMarkdown: result.planMarkdown ?? null,
            planPreviewImageUrl: result.planPreviewImageUrl ?? null,
            errors: result.errors ?? [],
            warnings: result.warnings ?? [],
            diff: result.diff ?? [],
            suggestions: result.suggestions ?? [],
            steps: result.steps ?? [],
            fileEntries: result.fileEntries ?? null,
            render_mode: result.render_mode ?? null,
            version_id: result.version_id ?? null,
            run_id: result.run_id ?? null,
        },
    };
}

function DiffSummary({ diff, onOpenVersions }) {
    if (!diff?.length) {
        return null;
    }

    return (
        <button
            type="button"
            onClick={onOpenVersions}
            className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-gray-500 hover:text-indigo-600 dark:text-gray-400"
            title="Ver o que mudou"
        >
            <Icon name="code-compare" />
            {diff.map((file) => (
                <span key={file.path} className="font-mono">
                    {file.path}
                    <span className="ml-1 text-emerald-600">+{file.added}</span>
                    <span className="ml-0.5 text-red-500">−{file.removed}</span>
                </span>
            ))}
        </button>
    );
}

export default function ChatPanel({
    pageId,
    initialMessages = [],
    suggestions = [],
    onSchemaChange,
    onPageChange,
    onAssistantMessage,
    onUserMessage,
    onPlanChange,
    onOpenVersions,
    onShowPlanPreview,
    externalPrompt = null,
    selectedElement = null,
    onClearSelection,
}) {
    const [messages, setMessages] = useState(initialMessages);
    const [input, setInput] = useState('');
    const [referenceImage, setReferenceImage] = useState(null);
    const [referenceImagePreview, setReferenceImagePreview] = useState(null);
    const [lightboxImage, setLightboxImage] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [processingMode, setProcessingMode] = useState(null);
    const [progressLabel, setProgressLabel] = useState(null);
    const [liveSteps, setLiveSteps] = useState([]);
    const [adjustingPlan, setAdjustingPlan] = useState(false);
    const [audioError, setAudioError] = useState(null);
    const activeRunRef = useRef(null);
    const waitingQueuedRef = useRef(false);
    const pendingExternalRef = useRef(null);
    const messagesEndRef = useRef(null);
    const textareaRef = useRef(null);

    useEffect(() => {
        messagesEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages, processing, progressLabel, liveSteps.length]);

    const finishProcessing = useCallback(() => {
        setProcessing(false);
        setProcessingMode(null);
        setProgressLabel(null);
        setLiveSteps([]);
        activeRunRef.current = null;
        waitingQueuedRef.current = false;
    }, []);

    const handleAssistantMessage = useCallback((message) => {
        if (!message?.content && !message?.metadata?.planMarkdown && !message?.metadata?.plan) {
            return false;
        }

        let added = false;

        setMessages((current) => {
            if (current.some((item) => item.id === message.id)) {
                return current;
            }

            added = true;

            return [...current, message];
        });

        const metadata = message.metadata ?? {};

        if (metadata.applied) {
            onPageChange?.({
                fileEntries: metadata.fileEntries ?? null,
                render_mode: metadata.render_mode ?? 'codegen',
                schema: message.schema ?? null,
                version_id: metadata.version_id ?? null,
            });
        }

        return added;
    }, [onPageChange]);

    useTenantChannel(
        pageId ? `construtor.${pageId}` : null,
        '.construtor.studio.progress',
        (payload) => {
            if (!payload?.label) {
                return;
            }

            setProgressLabel(String(payload.label));

            if (payload.run_id) {
                activeRunRef.current ??= payload.run_id;

                if (payload.run_id === activeRunRef.current) {
                    setLiveSteps((current) => (current[current.length - 1]?.label === payload.label
                        ? current
                        : [...current, { label: payload.label, tool: payload.tool }]));
                }
            }
        },
    );

    useTenantChannel(
        pageId ? `construtor.${pageId}` : null,
        '.construtor.message.sent',
        (payload) => {
            const message = payload?.message;

            if (message?.role !== 'assistant') {
                return;
            }

            handleAssistantMessage(message);

            if (waitingQueuedRef.current && message.metadata?.run_id === activeRunRef.current) {
                onAssistantMessage?.(message);
                finishProcessing();
            }
        },
    );

    useEffect(() => {
        const last = messages[messages.length - 1];
        onPlanChange?.(isAwaitingPlan(last) ? (last.metadata?.plan ?? null) : null);
    }, [messages, onPlanChange]);

    const resizeComposer = () => {
        const field = textareaRef.current;

        if (!field) {
            return;
        }

        field.style.height = 'auto';
        field.style.height = `${Math.min(Math.max(field.scrollHeight, 72), 180)}px`;
    };

    useEffect(() => {
        resizeComposer();
    }, [input]);

    const submit = async (text, { action = null, external = false } = {}) => {
        const message = text.trim();

        if (!message || processing) {
            return;
        }

        if (!external) {
            onUserMessage?.();
        }

        const element = selectedElement;

        setProcessing(true);
        setProcessingMode(action === 'build' ? 'build' : 'construtor');
        setProgressLabel(null);
        setLiveSteps([]);
        setAudioError(null);
        setAdjustingPlan(false);
        activeRunRef.current = null;
        setMessages((current) => [
            ...current,
            {
                id: `local-${Date.now()}`,
                role: 'user',
                content: message,
                metadata: {
                    referenceImageUrl: referenceImagePreview ?? null,
                    selectedElement: element ?? null,
                },
            },
        ]);
        setInput('');
        onClearSelection?.();

        try {
            const result = await sendChatMessage(pageId, message, referenceImage, { action, selectedElement: element });
            setReferenceImage(null);
            setReferenceImagePreview(null);

            if (result.queued) {
                activeRunRef.current = result.run_id;
                waitingQueuedRef.current = true;

                return;
            }

            if (result.run_id) {
                handleAssistantMessage(messageFromResult(result));
                onAssistantMessage?.(result);
                finishProcessing();

                return;
            }

            handleAssistantMessage(messageFromResult(result));

            if (result.applied && result.schema) {
                onSchemaChange?.(result.schema);
            }

            onAssistantMessage?.(result);
            finishProcessing();
        } catch (error) {
            const fallback = 'Não consegui processar seu pedido agora. Tente novamente em instantes.';
            const content = error instanceof Error && error.message.trim() !== '' ? error.message : fallback;

            setMessages((current) => [
                ...current,
                { id: `assistant-error-${Date.now()}`, role: 'assistant', content },
            ]);
            onAssistantMessage?.(null);
            finishProcessing();
        }
    };

    useEffect(() => {
        if (!externalPrompt?.text) {
            return;
        }

        if (processing) {
            pendingExternalRef.current = externalPrompt;

            return;
        }

        submit(externalPrompt.text, externalPrompt.options ?? {});
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [externalPrompt?.id]);

    useEffect(() => {
        if (processing || !pendingExternalRef.current) {
            return;
        }

        const queued = pendingExternalRef.current;
        pendingExternalRef.current = null;
        submit(queued.text, queued.options ?? {});
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [processing]);

    /** Fila (Lambda): se o broadcast da resposta se perder, consulta o resultado periodicamente. */
    useEffect(() => {
        if (!processing) {
            return undefined;
        }

        const startedAt = Date.now();
        const timer = window.setInterval(async () => {
            const runId = activeRunRef.current;

            if (!waitingQueuedRef.current || !runId) {
                return;
            }

            try {
                const status = await fetchRunStatus(pageId, runId);

                if (status.done && status.message && activeRunRef.current === runId) {
                    handleAssistantMessage(status.message);
                    onAssistantMessage?.(status.message);
                    finishProcessing();
                } else if (!status.busy && Date.now() - startedAt > 60000) {
                    setMessages((current) => [...current, {
                        id: `assistant-lost-${Date.now()}`,
                        role: 'assistant',
                        content: 'Perdi o acompanhamento desse pedido. Recarregue a tela para ver se ele foi concluído.',
                    }]);
                    onAssistantMessage?.(null);
                    finishProcessing();
                }
            } catch {
                // Falha momentânea de rede: tenta de novo no próximo ciclo.
            }
        }, 12000);

        return () => window.clearInterval(timer);
    }, [processing, pageId, handleAssistantMessage, onAssistantMessage, finishProcessing]);

    const cancel = async () => {
        if (!activeRunRef.current) {
            return;
        }

        setProgressLabel('Cancelando…');

        try {
            await cancelRun(pageId, activeRunRef.current);
        } catch {
            // O próximo passo do agente confere o cancelamento; sem ação extra aqui.
        }
    };

    const { recording, transcribing, toggle } = useAudioTranscription({
        onTranscribed: (text) => {
            const transcribed = String(text ?? '').trim();

            if (!transcribed) {
                setAudioError('Não entendi o áudio. Tente de novo.');

                return;
            }

            submit(transcribed);
        },
    });

    const lastMessage = messages[messages.length - 1];
    const showPlanActions = !processing && lastMessage && isAwaitingPlan(lastMessage);
    const thinkingMode = transcribing ? 'transcribe' : (processingMode ?? 'construtor');

    return (
        <div className="flex h-full min-h-0 flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div className="flex shrink-0 items-center justify-between gap-3 border-b border-gray-200/80 px-4 py-3 dark:border-gray-800">
                <div className="flex min-w-0 items-center gap-2.5">
                    <span className="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm shadow-indigo-500/30">
                        <Icon name="wand-magic-sparkles" className="text-xs" />
                        <span className={`absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white dark:border-gray-900 ${processing ? 'animate-pulse bg-amber-400' : 'bg-emerald-500'}`} />
                    </span>
                    <div className="min-w-0">
                        <h2 className="text-sm font-semibold leading-tight text-gray-900 dark:text-gray-100">Assistente do Construtor</h2>
                        <p className="truncate text-[11px] leading-tight text-gray-500 dark:text-gray-400">
                            {processing ? (progressLabel ?? 'Trabalhando na sua tela…') : 'Descreva a tela ou o ajuste'}
                        </p>
                    </div>
                </div>
            </div>

            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-4">
                {messages.length === 0 && (
                    <div className="flex flex-col items-center px-2 pb-2 pt-6 text-center">
                        <span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-lg shadow-indigo-500/30">
                            <Icon name="wand-magic-sparkles" className="text-xl" />
                        </span>
                        <h3 className="mt-4 text-base font-semibold text-gray-900 dark:text-gray-100">O que vamos criar?</h3>
                        <p className="mt-1 max-w-xs text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                            Descreva a tela como explicaria a um colega. Eu proponho um plano com prévia antes de construir.
                        </p>
                        {suggestions.length > 0 && (
                            <div className="mt-5 grid w-full gap-2">
                                {suggestions.map((suggestion, index) => (
                                    <button
                                        key={suggestion}
                                        type="button"
                                        onClick={() => submit(suggestion)}
                                        className="group flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-left text-sm text-gray-700 shadow-sm transition hover:-translate-y-px hover:border-indigo-300 hover:shadow-md dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-200 dark:hover:border-indigo-700"
                                    >
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 transition group-hover:bg-indigo-600 group-hover:text-white dark:bg-indigo-500/10 dark:text-indigo-300">
                                            <Icon name={SUGGESTION_ICONS[index % SUGGESTION_ICONS.length]} className="text-xs" />
                                        </span>
                                        <span className="flex-1">{suggestion}</span>
                                        <Icon name="arrow-right" className="text-xs text-gray-300 transition group-hover:translate-x-0.5 group-hover:text-indigo-500" />
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {messages.map((message, index) => {
                    const isLast = index === messages.length - 1;

                    if (message.role === 'user') {
                        return (
                            <div key={message.id} className="flex flex-col items-end pl-6">
                                <div className="max-w-[92%] rounded-2xl rounded-tr-md bg-gradient-to-br from-indigo-600 to-violet-600 px-4 py-2.5 text-sm text-white shadow-sm">
                                    {message.metadata?.selectedElement && (
                                        <p className="mb-1 inline-flex items-center gap-1 rounded bg-white/15 px-1.5 py-0.5 text-[11px]">
                                            <Icon name="arrow-pointer" />
                                            {message.metadata.selectedElement.text || message.metadata.selectedElement.tag}
                                        </p>
                                    )}
                                    <p className="whitespace-pre-wrap break-words leading-relaxed">{message.content}</p>
                                    {message.metadata?.referenceImageUrl && (
                                        <button
                                            type="button"
                                            className="group relative mt-3 block max-w-full overflow-hidden rounded-md border border-white/20 text-left"
                                            onClick={() => setLightboxImage({ src: message.metadata.referenceImageUrl, alt: 'Referência visual enviada' })}
                                        >
                                            <img src={message.metadata.referenceImageUrl} alt="Referência visual enviada" className="max-h-44 rounded-md object-cover" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        );
                    }

                    const metadata = message.metadata ?? {};

                    return (
                        <div key={message.id} className="flex items-start gap-2.5 pr-2">
                            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm">
                                <Icon name="robot" className="text-sm" />
                            </span>
                            <div className="min-w-0 max-w-[92%] flex-1">
                                <div className="rounded-2xl rounded-tl-md border border-gray-200/80 bg-gray-50 px-4 py-2.5 text-sm text-gray-800 shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                                    <MarkdownContent text={assistantDisplayText(message)} />
                                    {metadata.plan && <PlanCard plan={metadata.plan} onShowPreview={isLast ? onShowPlanPreview : null} />}
                                    {metadata.planPreviewImageUrl && !metadata.plan && (
                                        <button
                                            type="button"
                                            className="mt-3 block w-full overflow-hidden rounded-lg border border-gray-200 text-left dark:border-gray-700"
                                            onClick={() => setLightboxImage({ src: metadata.planPreviewImageUrl, alt: 'Prévia visual planejada' })}
                                        >
                                            <img src={metadata.planPreviewImageUrl} alt="Prévia visual planejada" className="w-full object-cover" />
                                        </button>
                                    )}
                                    <DiffSummary diff={metadata.diff} onOpenVersions={onOpenVersions} />
                                    {metadata.errors?.length > 0 && (
                                        <div className="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-500/10 dark:text-red-300">
                                            <p className="flex items-center gap-1.5 font-medium">
                                                <Icon name="triangle-exclamation" />
                                                O que impediu a alteração
                                            </p>
                                            <ul className="mt-1 list-disc space-y-0.5 pl-5">
                                                {metadata.errors.slice(0, 5).map((error) => (
                                                    <li key={error} className="break-words">{error}</li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                    <AgentSteps steps={metadata.steps ?? []} />
                                </div>
                                {isLast && !processing && metadata.suggestions?.length > 0 && (
                                    <div className="mt-2 flex flex-wrap gap-1.5">
                                        {metadata.suggestions.map((suggestion) => (
                                            <button
                                                key={suggestion}
                                                type="button"
                                                onClick={() => submit(suggestion)}
                                                className="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-white px-2.5 py-1 text-[11px] font-medium text-indigo-700 shadow-sm transition hover:border-indigo-300 hover:bg-indigo-50 dark:border-indigo-800 dark:bg-gray-900 dark:text-indigo-300 dark:hover:bg-indigo-950"
                                            >
                                                <Icon name="wand-magic-sparkles" className="text-[9px]" />
                                                {suggestion}
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    );
                })}

                {showPlanActions && (
                    <div className="ml-10 mr-2 rounded-2xl border border-indigo-200/80 bg-gradient-to-br from-indigo-50 to-violet-50 p-3.5 shadow-sm dark:border-indigo-900 dark:from-indigo-950/50 dark:to-violet-950/30">
                        <p className="flex items-center gap-2 text-xs font-medium text-indigo-900 dark:text-indigo-100">
                            <Icon name="list-check" className="text-indigo-500" />
                            Revise o plano e a prévia ao lado.
                        </p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => submit(CONFIRM_PLAN_MESSAGE, { action: 'build' })}
                                className="inline-flex h-9 items-center gap-2 rounded-lg bg-gradient-to-r from-indigo-600 to-violet-600 px-4 text-sm font-medium text-white shadow-sm shadow-indigo-500/30 transition hover:from-indigo-500 hover:to-violet-500"
                            >
                                <Icon name="hammer" />
                                Montar a tela
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    setAdjustingPlan(true);
                                    textareaRef.current?.focus();
                                }}
                                className="inline-flex h-9 items-center gap-2 rounded-lg border border-indigo-200 bg-white px-3.5 text-sm font-medium text-indigo-700 transition hover:bg-indigo-50 dark:border-indigo-800 dark:bg-gray-900 dark:text-indigo-200 dark:hover:bg-indigo-950"
                            >
                                <Icon name="pen-to-square" />
                                Ajustar plano
                            </button>
                        </div>
                    </div>
                )}

                {(processing || transcribing) && (
                    <div className="space-y-1">
                        <AiThinkingIndicator mode={thinkingMode} label={progressLabel} />
                        {liveSteps.length > 0 && <div className="pl-11"><AgentSteps steps={liveSteps} live /></div>}
                        {processing && (
                            <div className="pl-11">
                                <button
                                    type="button"
                                    onClick={cancel}
                                    className="mt-1 inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-medium text-gray-600 shadow-sm transition hover:border-red-200 hover:bg-red-50 hover:text-red-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-red-900 dark:hover:bg-red-500/10"
                                >
                                    <Icon name="circle-stop" />
                                    Parar geração
                                </button>
                            </div>
                        )}
                    </div>
                )}
                <div ref={messagesEndRef} />
            </div>

            <form
                className="shrink-0 border-t border-gray-200/80 bg-gray-50/60 p-3 dark:border-gray-800 dark:bg-gray-950/40"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit(input);
                }}
            >
                <div className={`overflow-hidden rounded-2xl border bg-white shadow-sm transition focus-within:border-indigo-400 focus-within:ring-4 focus-within:ring-indigo-500/10 dark:bg-gray-800/70 dark:focus-within:border-indigo-500 ${
                    recording ? 'border-red-300 ring-4 ring-red-500/10' : 'border-gray-200 dark:border-gray-700'
                }`}>
                    {(selectedElement || referenceImagePreview) && (
                        <div className="flex flex-wrap gap-1.5 px-3 pt-3">
                            {selectedElement && (
                                <span className="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 py-1 pl-2 pr-1 text-xs text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-200">
                                    <Icon name="arrow-pointer" className="text-[10px]" />
                                    <span className="truncate">Ajustar: <strong>{selectedElement.text || selectedElement.tag}</strong></span>
                                    <button type="button" className="inline-flex h-5 w-5 items-center justify-center rounded text-indigo-500 hover:bg-indigo-100 hover:text-indigo-700 dark:hover:bg-indigo-900" onClick={onClearSelection} aria-label="Remover seleção">
                                        <Icon name="xmark" className="text-[10px]" />
                                    </button>
                                </span>
                            )}
                            {referenceImagePreview && (
                                <span className="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 py-1 pl-1 pr-1 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                    <img src={referenceImagePreview} alt="Prévia da referência" className="h-8 w-8 rounded-md object-cover" />
                                    <span>Referência visual</span>
                                    <button
                                        type="button"
                                        className="inline-flex h-5 w-5 items-center justify-center rounded text-gray-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-500/10"
                                        onClick={() => {
                                            setReferenceImage(null);
                                            setReferenceImagePreview(null);
                                        }}
                                        aria-label="Remover referência visual"
                                    >
                                        <Icon name="xmark" className="text-[10px]" />
                                    </button>
                                </span>
                            )}
                        </div>
                    )}
                    <textarea
                        ref={textareaRef}
                        value={input}
                        onChange={(event) => setInput(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                                event.preventDefault();
                                submit(input);
                            }
                        }}
                        rows={3}
                        placeholder={recording
                            ? 'Ouvindo… clique no microfone para terminar'
                            : transcribing
                              ? 'Transcrevendo áudio…'
                              : adjustingPlan
                                ? 'O que você quer mudar no plano?'
                                : selectedElement
                                  ? 'O que mudar neste elemento?'
                                  : 'Descreva a tela ou o ajuste…'}
                        disabled={processing || transcribing}
                        className="block max-h-44 min-h-[4.5rem] w-full resize-none !border-0 !bg-transparent px-3.5 pt-3 text-sm text-gray-900 !shadow-none placeholder:text-gray-400 focus:!ring-0 disabled:opacity-60 dark:text-gray-100 dark:placeholder:text-gray-500"
                    />
                    <div className="flex items-center justify-between gap-2 px-2 pb-2">
                        <div className="flex items-center gap-0.5">
                            <button
                                type="button"
                                onClick={() => {
                                    setAudioError(null);
                                    toggle();
                                }}
                                disabled={processing || transcribing}
                                className={recording ? 'inline-flex h-8 w-8 animate-pulse items-center justify-center rounded-lg bg-red-500 text-white shadow-sm' : COMPOSER_ICON_BUTTON}
                                title={recording ? 'Parar gravação' : 'Falar o pedido'}
                                aria-label={recording ? 'Parar gravação' : 'Falar o pedido'}
                            >
                                <Icon name={recording ? 'stop' : 'microphone'} />
                            </button>
                            <label
                                className={`${COMPOSER_ICON_BUTTON} cursor-pointer ${processing || transcribing ? 'pointer-events-none opacity-40' : ''}`}
                                title="Anexar referência visual (print, rascunho)"
                                aria-label="Anexar referência visual"
                            >
                                <Icon name="image" />
                                <input
                                    type="file"
                                    className="hidden"
                                    accept="image/*"
                                    disabled={processing || transcribing}
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        event.target.value = '';

                                        if (!file) {
                                            return;
                                        }

                                        setReferenceImage(file);
                                        setReferenceImagePreview(URL.createObjectURL(file));
                                    }}
                                />
                            </label>
                            {input.trim() !== '' && !processing && (
                                <button type="button" onClick={() => setInput('')} className={COMPOSER_ICON_BUTTON} title="Limpar texto" aria-label="Limpar texto">
                                    <Icon name="eraser" />
                                </button>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="hidden text-[11px] text-gray-400 sm:inline">
                                <kbd className="rounded border border-gray-200 bg-gray-50 px-1 font-sans text-[10px] dark:border-gray-700 dark:bg-gray-800">Ctrl</kbd>
                                {' + '}
                                <kbd className="rounded border border-gray-200 bg-gray-50 px-1 font-sans text-[10px] dark:border-gray-700 dark:bg-gray-800">Enter</kbd>
                                {' envia'}
                            </span>
                            <button
                                type="submit"
                                disabled={processing || transcribing || !input.trim()}
                                className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-gradient-to-r from-indigo-600 to-violet-600 px-3 text-xs font-semibold text-white shadow-sm shadow-indigo-500/30 transition hover:from-indigo-500 hover:to-violet-500 disabled:cursor-not-allowed disabled:from-gray-300 disabled:to-gray-300 disabled:shadow-none dark:disabled:from-gray-700 dark:disabled:to-gray-700"
                                title="Enviar (Ctrl+Enter)"
                            >
                                <Icon name={processing ? 'spinner' : 'paper-plane'} className={processing ? 'animate-spin' : ''} />
                                Enviar
                            </button>
                        </div>
                    </div>
                </div>
                {audioError && (
                    <p className="mt-1.5 flex items-center gap-1 text-xs text-red-600 dark:text-red-300">
                        <Icon name="circle-exclamation" />
                        {audioError}
                    </p>
                )}
            </form>

            <Modal show={Boolean(lightboxImage)} onClose={() => setLightboxImage(null)} maxWidth="5xl" usePortal zIndex={260}>
                <div className="relative bg-gray-950 p-3 sm:p-4">
                    <button
                        type="button"
                        className="absolute right-3 top-3 z-10 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20"
                        onClick={() => setLightboxImage(null)}
                        aria-label="Fechar prévia ampliada"
                    >
                        <Icon name="xmark" />
                    </button>
                    {lightboxImage && <img src={lightboxImage.src} alt={lightboxImage.alt} className="max-h-[85vh] w-full rounded-lg object-contain" />}
                </div>
            </Modal>
        </div>
    );
}
