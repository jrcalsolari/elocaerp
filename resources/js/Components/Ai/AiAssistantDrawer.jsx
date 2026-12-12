import AiChatMessage from '@/Components/Ai/AiChatMessage';
import AiConversationHistoryPanel from '@/Components/Ai/AiConversationHistoryPanel';
import AiMarkdown from '@/Components/Ai/AiMarkdown';
import AiThinkingIndicator from '@/Components/Ai/AiThinkingIndicator';
import CopilotToolCards from '@/Components/Ai/Copilot/CopilotToolCards';
import CopilotToolMenu from '@/Components/Ai/Copilot/CopilotToolMenu';
import { CopilotActionsContext } from '@/Components/Ai/Copilot/blocks/CopilotActionsContext';
import CopilotResultBlocks from '@/Components/Ai/Copilot/blocks/CopilotResultBlocks';
import Icon from '@/Components/Icon';
import { useAudioTranscription } from '@/hooks/useAudioTranscription';
import { partnerRoles } from '@/config/partnerRoles';
import { formatCep, formatDocument, formatPhone, digitsOnly } from '@/utils/formErrors';
import { isAiMessageHiddenFromUi } from '@/utils/aiMessages';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const SCROLL_PIN_THRESHOLD = 80;

function approvalLabels(pending) {
    const tool = pending?.tool ?? '';

    if (pending?.action_label) {
        return {
            title: pending.action_label,
            confirm: pending.confirm_label ?? 'Confirmar',
            message: pending.message ?? null,
        };
    }

    const map = {
        CreatePartnerTool: { title: 'Cadastrar parceiro', confirm: 'Cadastrar' },
        UpdatePartnerTool: { title: 'Alterar parceiro', confirm: 'Salvar' },
        DeletePartnerTool: { title: 'Excluir parceiro', confirm: 'Excluir' },
        create_partner: { title: 'Cadastrar parceiro', confirm: 'Cadastrar' },
        update_partner: { title: 'Alterar parceiro', confirm: 'Salvar' },
        delete_partner: { title: 'Excluir parceiro', confirm: 'Excluir' },
    };

    return map[tool] ?? { title: 'Confirmar ação', confirm: 'Confirmar' };
}

function sourceLabel(source) {
    return {
        receitaws: 'ReceitaWS',
        viacep: 'ViaCEP',
        usuario: 'Usuário',
        usuário: 'Usuário',
        tela: 'Tela',
        agente: 'Assistente',
        internet: 'Internet',
        cadastro: 'Cadastro',
    }[source] ?? source;
}

function formatBrazilianPreviewScalar(label, value) {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return null;
    }

    const text = String(value);
    const normalizedLabel = String(label ?? '').toLowerCase();
    const digitCount = digitsOnly(text).length;

    if (normalizedLabel.includes('cpf') || normalizedLabel.includes('cnpj') || normalizedLabel.includes('documento')) {
        return formatDocument(text, digitCount > 11 ? 'pj' : 'pf');
    }

    if (normalizedLabel.includes('telefone') || normalizedLabel.includes('whatsapp')) {
        return formatPhone(text);
    }

    if (normalizedLabel.includes('cep')) {
        return formatCep(text);
    }

    const looksLikeDate = /^\d{1,4}[/-]\d{1,2}[/-]\d{1,4}$/.test(text.trim());

    // Só aplica máscara a valores que são só números (com pontuação de documento), nunca a datas ou frases.
    if (/^[\d.\-/\s()]+$/.test(text) && !looksLikeDate) {
        if (digitCount === 8) {
            return formatCep(text);
        }
        if (digitCount === 11 && !normalizedLabel.includes('telefone')) {
            return formatDocument(text, 'pf');
        }
        if (digitCount === 14) {
            return formatDocument(text, 'pj');
        }
        if (digitCount >= 10 && digitCount <= 11) {
            return formatPhone(text);
        }
    }

    return null;
}

function formatPreviewValue(value, label = '') {
    if (value === null || value === undefined) {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sim' : 'Não';
    }

    if (typeof value === 'number') {
        return String(value);
    }

    if (typeof value === 'string') {
        return formatBrazilianPreviewScalar(label, value) ?? value;
    }

    if (Array.isArray(value)) {
        return value.map((item, index) => {
            if (typeof item === 'object' && item !== null) {
                return `#${index + 1}: ${formatPreviewValue(item)}`;
            }

            return String(item);
        }).join('\n');
    }

    if (typeof value === 'object') {
        return Object.entries(value)
            .map(([key, item]) => `${key}: ${formatPreviewValue(item)}`)
            .join('; ');
    }

    return String(value);
}

function suggestionsForContext(context) {
    if (context?.print_layout_id) {
        return [
            'Modernize este layout e deixe com cara profissional',
            'Versão compacta, com menos espaço em branco',
            'Reorganize: logo à esquerda e dados da empresa à direita',
            'Aplique visual clássico com tipografia serifada',
        ];
    }

    const role = context?.partner_role;

    if (role === 'clients') {
        return [
            'Cadastrar cliente pelo CNPJ',
            'Quantas locações tem o cliente X?',
            'Filtrar clientes inativos',
        ];
    }

    if (role === 'suppliers') {
        return [
            'Cadastrar fornecedor pelo CNPJ',
            'Quantas compras tem o fornecedor Y?',
        ];
    }

    if (role === 'leads') {
        return ['Cadastrar lead com nome e telefone'];
    }

    return [
        'Buscar parceiro pelo nome',
        'Cadastrar parceiro consultando CNPJ',
        'Filtrar parceiros inativos',
    ];
}

const SUGGESTION_ICONS = ['magnifying-glass-chart', 'filter', 'circle-plus', 'chart-simple', 'list-check', 'lightbulb'];

function suggestionIcon(suggestion, index) {
    const text = String(suggestion).toLowerCase();

    if (/^(cadastr|cri|adicion|registr|lanc|lanç|inclu)/.test(text)) {
        return 'circle-plus';
    }
    if (/(filtr|mostr|list)/.test(text)) {
        return 'filter';
    }
    if (/(quant|total|soma|qual|quais|resum|anális|analis)/.test(text)) {
        return 'chart-simple';
    }
    if (/(busc|procur|encontr|consult)/.test(text)) {
        return 'magnifying-glass';
    }

    return SUGGESTION_ICONS[index % SUGGESTION_ICONS.length];
}

function firstName(name) {
    return String(name ?? '').trim().split(/\s+/)[0] ?? '';
}

const CLOSE_ANIMATION_MS = 200;
const MAX_INPUT_HEIGHT = 168;

export default function AiAssistantDrawer({
    open,
    onClose,
    messages,
    conversationId = null,
    conversations = [],
    historyOpen = false,
    loadingHistory = false,
    onToggleHistory,
    onNewConversation,
    onSelectConversation,
    processing,
    processingMode,
    error,
    notice = null,
    warnings = [],
    pendingApprovals,
    onSend,
    onConfirm,
    onReject,
    context,
    title = 'Assistente IA',
    subtitle = null,
    suggestions: suggestionsProp = null,
    emptyHint = null,
    zIndexClass = 'z-[70]',
    capabilities = null,
    runningCapability = null,
    onRunCapability = null,
    loadCapabilityOptions = null,
    savedTools = [],
    streamingText = '',
    onRefreshSavedTools = null,
    onOpenSavedTool = null,
}) {
    const userName = firstName(usePage().props?.auth?.user?.name);
    const bottomRef = useRef(null);
    const inputRef = useRef(null);
    const scrollRef = useRef(null);
    const isPinnedToBottomRef = useRef(true);
    const prevMessageCountRef = useRef(messages.length);
    const prevConversationIdRef = useRef(conversationId);
    const prevProcessingRef = useRef(processing);
    const prevTranscribingRef = useRef(false);
    const pending = pendingApprovals ?? [];
    const prevPendingCountRef = useRef(pending.length);
    const [rendered, setRendered] = useState(open);
    const [closing, setClosing] = useState(false);
    const [draft, setDraft] = useState('');
    const [showScrollButton, setShowScrollButton] = useState(false);
    const [suggestionsVisible, setSuggestionsVisible] = useState(true);
    const [expanded, setExpanded] = useState(false);
    const [toolMenu, setToolMenu] = useState({ open: false, tool: null });
    const hasTools = Boolean(onRunCapability) && (capabilities?.all ?? []).some((tool) => tool.available);
    const slashQuery = hasTools && /^\/[^\n]*$/.test(draft) ? draft.slice(1) : null;
    const toolMenuOpen = toolMenu.open || slashQuery !== null;
    const blockActions = useMemo(() => {
        const available = new Map((capabilities?.all ?? []).filter((tool) => tool.available).map((tool) => [tool.key, tool]));

        return {
            busy: processing,
            conversationId,
            canSaveTools: Boolean(capabilities?.saved_tools?.can_create),
            canShareTools: Boolean(capabilities?.saved_tools?.can_share),
            onToolsChanged: onRefreshSavedTools,
            canRun: (key) => Boolean(onRunCapability) && available.has(key),
            run: (key, input = {}) => {
                const tool = available.get(key);

                if (tool && onRunCapability && ! processing) {
                    onRunCapability(tool, input);
                }
            },
        };
    }, [capabilities, onRunCapability, processing, conversationId, onRefreshSavedTools]);

    const savedToolsEnabled = Boolean(capabilities?.saved_tools?.enabled && onOpenSavedTool);

    useEffect(() => {
        if (toolMenuOpen && savedToolsEnabled) {
            onRefreshSavedTools?.();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [toolMenuOpen, savedToolsEnabled]);

    useEffect(() => {
        if (open) {
            setRendered(true);
            setClosing(false);

            return undefined;
        }

        if (! rendered) {
            return undefined;
        }

        setClosing(true);
        const timer = window.setTimeout(() => {
            setRendered(false);
            setClosing(false);
        }, CLOSE_ANIMATION_MS);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const scrollToBottom = useCallback((behavior = 'smooth') => {
        const container = scrollRef.current;

        if (! container) {
            return;
        }

        container.scrollTo({
            top: container.scrollHeight,
            behavior,
        });
    }, []);

    const syncPinnedState = useCallback(() => {
        const container = scrollRef.current;

        if (! container) {
            return;
        }

        const distanceFromBottom = container.scrollHeight - container.scrollTop - container.clientHeight;
        isPinnedToBottomRef.current = distanceFromBottom <= SCROLL_PIN_THRESHOLD;
        setShowScrollButton(! isPinnedToBottomRef.current);
    }, []);

    const resizeInput = useCallback(() => {
        const input = inputRef.current;

        if (! input) {
            return;
        }

        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, MAX_INPUT_HEIGHT)}px`;
    }, []);

    const sendMessage = useCallback((text) => {
        isPinnedToBottomRef.current = true;
        setShowScrollButton(false);
        onSend?.(text);
    }, [onSend]);

    const { recording, transcribing, toggle } = useAudioTranscription({
        onTranscribed: sendMessage,
    });

    const suggestions = useMemo(
        () => (Array.isArray(suggestionsProp) && suggestionsProp.length > 0
            ? suggestionsProp
            : suggestionsForContext(context)),
        [suggestionsProp, context],
    );
    const emptyStateHint = emptyHint
        ?? (context?.print_layout_id
            ? 'Descreva o ajuste no layout. As mudanças aparecem no canvas — salve para persistir.'
            : 'Peça cadastros, consultas ou filtros em linguagem natural — ou use uma ferramenta pronta.');
    const showEmptyState = messages.length === 0 && ! processing;
    const thinkingMode = transcribing ? 'transcribe' : (runningCapability ?? processingMode ?? 'message');
    const busy = processing || transcribing;

    const submitDraft = () => {
        const value = draft.trim();

        if (! value || busy) {
            return;
        }

        sendMessage(value);
        setDraft('');
        requestAnimationFrame(resizeInput);
    };

    useEffect(() => {
        resizeInput();
    }, [draft, resizeInput]);

    useEffect(() => {
        if (! open) {
            return undefined;
        }

        const handleEscape = (event) => {
            if (event.key === 'Escape' && ! event.defaultPrevented) {
                onClose?.();
            }
        };

        window.addEventListener('keydown', handleEscape);

        return () => window.removeEventListener('keydown', handleEscape);
    }, [open, onClose]);

    useEffect(() => {
        if (! open) {
            return;
        }

        requestAnimationFrame(() => inputRef.current?.focus());
        isPinnedToBottomRef.current = true;
        requestAnimationFrame(() => scrollToBottom('auto'));
    }, [open, scrollToBottom]);

    useEffect(() => {
        if (! open) {
            prevMessageCountRef.current = messages.length;
            prevConversationIdRef.current = conversationId;
            prevProcessingRef.current = processing;
            prevTranscribingRef.current = transcribing;
            prevPendingCountRef.current = pending.length;

            return;
        }

        const conversationChanged = prevConversationIdRef.current !== conversationId;

        if (conversationChanged) {
            prevConversationIdRef.current = conversationId;
            prevMessageCountRef.current = messages.length;
            prevProcessingRef.current = processing;
            prevTranscribingRef.current = transcribing;
            prevPendingCountRef.current = pending.length;
            isPinnedToBottomRef.current = true;
            requestAnimationFrame(() => scrollToBottom('auto'));

            return;
        }

        const hasNewMessages = messages.length > prevMessageCountRef.current;
        const processingChanged = processing !== prevProcessingRef.current;
        const transcribingChanged = transcribing !== prevTranscribingRef.current;
        const pendingChanged = pending.length !== prevPendingCountRef.current;

        prevMessageCountRef.current = messages.length;
        prevProcessingRef.current = processing;
        prevTranscribingRef.current = transcribing;
        prevPendingCountRef.current = pending.length;

        const contentChanged = hasNewMessages || processingChanged || transcribingChanged || pendingChanged;

        if (contentChanged && isPinnedToBottomRef.current) {
            requestAnimationFrame(() => scrollToBottom('smooth'));
        } else if (hasNewMessages) {
            setShowScrollButton(true);
        }
    }, [
        open,
        conversationId,
        messages,
        processing,
        transcribing,
        pending.length,
        scrollToBottom,
    ]);

    if (! rendered) {
        return null;
    }

    const preview = pending[0]?.preview ?? [];
    const approval = pending.length > 0 ? approvalLabels(pending[0]) : null;
    const roleLabel = context?.partner_role
        ? partnerRoles.find((r) => r.kind === context.partner_role)?.labelSingular
        : null;
    const statusLabel = processing
        ? 'Trabalhando na sua solicitação…'
        : subtitle
            ?? (roleLabel
                ? `Contexto: ${roleLabel}`
                : context?.print_layout_id
                    ? 'Ajustes no layout de impressão'
                    : 'Pronto para ajudar nesta tela');

    return (
        <div className={`fixed inset-0 ${zIndexClass} flex justify-end`}>
            <button
                type="button"
                className={`absolute inset-0 bg-gray-950/40 backdrop-blur-sm ${closing ? 'copilot-animate-fade-out' : 'copilot-animate-fade-in'}`}
                aria-label="Fechar assistente"
                onClick={onClose}
            />
            <aside
                role="dialog"
                aria-label={title}
                className={`relative flex h-full w-full ${expanded ? 'max-w-full' : 'max-w-3xl'} flex-col transition-[max-width] duration-300 ease-out overflow-hidden border-l border-white/40 bg-gradient-to-b from-indigo-50/80 via-gray-50 to-gray-50 shadow-2xl shadow-indigo-950/20 dark:border-gray-800 dark:from-indigo-950/40 dark:via-gray-950 dark:to-gray-950 ${
                    closing ? 'copilot-animate-drawer-out' : 'copilot-animate-drawer-in'
                }`}
            >
                <header className="relative shrink-0 overflow-hidden border-b border-indigo-100/80 bg-white/70 px-4 py-3 backdrop-blur-xl dark:border-gray-800 dark:bg-gray-900/70">
                    <span aria-hidden className="pointer-events-none absolute -left-10 -top-16 h-32 w-48 rounded-full bg-gradient-to-br from-indigo-400/25 via-violet-400/20 to-fuchsia-400/20 blur-3xl" />
                    <div className="relative flex items-center justify-between gap-2">
                        <div className="flex min-w-0 items-center gap-3">
                            <span className="relative flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl text-white shadow-lg shadow-violet-500/30">
                                <span aria-hidden className={`copilot-orbit-ring absolute -inset-3 ${processing ? 'copilot-animate-orbit-fast' : 'copilot-animate-orbit'}`} />
                                <span className="relative flex h-[2.15rem] w-[2.15rem] items-center justify-center rounded-[0.6rem] bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600">
                                    <Icon name="wand-magic-sparkles" className="text-sm" />
                                </span>
                            </span>
                            <div className="min-w-0">
                                <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h2>
                                <p className="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                    <span className="relative flex h-2 w-2 shrink-0">
                                        {processing && <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-400 opacity-75" />}
                                        <span className={`relative inline-flex h-2 w-2 rounded-full ${processing ? 'bg-amber-500' : 'bg-emerald-500'}`} />
                                    </span>
                                    <span className="truncate">{statusLabel}</span>
                                </p>
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-0.5">
                            <HeaderButton
                                icon={expanded ? 'down-left-and-up-right-to-center' : 'up-right-and-down-left-from-center'}
                                label={expanded ? 'Restaurar tamanho' : 'Maximizar (tela inteira)'}
                                onClick={() => setExpanded((value) => ! value)}
                                active={expanded}
                            />
                            <HeaderButton icon="clock-rotate-left" label="Histórico de conversas" onClick={onToggleHistory} disabled={processing} active={historyOpen} />
                            <HeaderButton icon="pen-to-square" label="Nova conversa" onClick={onNewConversation} disabled={processing} />
                            <HeaderButton icon="xmark" label={`Fechar (Esc)`} onClick={onClose} />
                        </div>
                    </div>
                </header>

                <AiConversationHistoryPanel
                    open={historyOpen}
                    conversations={conversations}
                    activeConversationId={conversationId}
                    loading={loadingHistory}
                    onClose={() => onToggleHistory?.(false)}
                    onSelect={onSelectConversation}
                    onNewConversation={onNewConversation}
                />

                <div className={`relative min-h-0 flex-1 ${historyOpen ? 'hidden' : 'flex flex-col'}`}>
                    <div
                        ref={scrollRef}
                        onScroll={syncPinnedState}
                        className={`min-h-0 flex-1 space-y-4 overflow-y-auto py-5 ${expanded ? 'px-[max(1rem,calc((100%-56rem)/2))]' : 'px-4'}`}
                    >
                        {showEmptyState && (
                            <div className="copilot-animate-bubble-in">
                                <div className="flex flex-col items-center px-2 pb-2 pt-4 text-center">
                                    <span className="relative flex h-14 w-14 items-center justify-center overflow-hidden rounded-2xl text-white shadow-xl shadow-violet-500/30">
                                        <span aria-hidden className="copilot-orbit-ring copilot-animate-orbit absolute -inset-4" />
                                        <span className="relative flex h-[3.1rem] w-[3.1rem] items-center justify-center rounded-[0.9rem] bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600">
                                            <Icon name="wand-magic-sparkles" className="copilot-animate-sparkle text-xl" />
                                        </span>
                                    </span>
                                    <h3 className="mt-4 text-lg font-bold text-gray-900 dark:text-white">
                                        {userName ? <>Olá, {userName} <span aria-hidden>👋</span></> : <>Olá! <span aria-hidden>👋</span></>}
                                    </h3>
                                    <p className="copilot-shimmer-text copilot-animate-shimmer text-sm font-semibold">
                                        Como posso ajudar hoje?
                                    </p>
                                    <p className="mt-2 max-w-xs text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                                        {emptyStateHint}
                                    </p>
                                </div>

                                {hasTools && (
                                    <CopilotToolCards
                                        capabilities={capabilities}
                                        disabled={busy}
                                        onSelect={(tool) => (tool.interaction !== 'instant' && tool.has_options
                                            ? setToolMenu({ open: true, tool })
                                            : onRunCapability(tool, {}))}
                                        onShowAll={() => setToolMenu({ open: true, tool: null })}
                                    />
                                )}

                                {suggestions.length > 0 && (
                                    <div className="mt-4 grid gap-2">
                                        <p className="px-1 text-[11px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                            Experimente pedir
                                        </p>
                                        {suggestions.map((suggestion, index) => (
                                            <button
                                                key={suggestion}
                                                type="button"
                                                onClick={() => sendMessage(suggestion)}
                                                disabled={busy}
                                                style={{ animationDelay: `${80 + index * 60}ms` }}
                                                className="copilot-animate-bubble-in group flex items-center gap-3 rounded-2xl border border-gray-200/80 bg-white/90 px-3 py-2.5 text-left text-sm text-gray-700 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md hover:shadow-indigo-500/10 disabled:opacity-50 dark:border-gray-700/80 dark:bg-gray-900/80 dark:text-gray-200 dark:hover:border-indigo-700"
                                            >
                                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-50 to-violet-100 text-indigo-600 transition group-hover:from-indigo-500 group-hover:to-violet-600 group-hover:text-white dark:from-indigo-950 dark:to-violet-950 dark:text-indigo-300">
                                                    <Icon name={suggestionIcon(suggestion, index)} className="text-xs" />
                                                </span>
                                                <span className="min-w-0 flex-1 leading-snug">{suggestion}</span>
                                                <Icon name="arrow-right" className="shrink-0 text-xs text-gray-300 transition group-hover:translate-x-0.5 group-hover:text-indigo-500" />
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}

                        <CopilotActionsContext.Provider value={blockActions}>
                            {messages.map((message) => {
                                // Registro técnico das ações confirmadas: vai para o modelo, não para a tela.
                                if (isAiMessageHiddenFromUi(message)) {
                                    return null;
                                }

                                const isConfirmationOnly = message.metadata?.confirmation_only && pending.length > 0;

                                if (isConfirmationOnly) {
                                    // O texto vira o cartão de confirmação; os blocos (ex.: proposta) seguem visíveis para decidir.
                                    return (message.metadata?.blocks?.length ?? 0) > 0
                                        ? <CopilotResultBlocks key={message.id} blocks={message.metadata.blocks} messageId={message.id} />
                                        : null;
                                }

                                return <AiChatMessage key={message.id} message={message} />;
                            })}
                        </CopilotActionsContext.Provider>

                        {busy && streamingText !== '' && (
                            <div className="copilot-animate-bubble-in flex items-start gap-2.5 pr-6" aria-live="polite">
                                <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-white shadow-md shadow-violet-500/25">
                                    <Icon name="wand-magic-sparkles" className="text-xs" />
                                </span>
                                <div className="min-w-0 max-w-[90%] rounded-2xl rounded-tl-md border border-gray-200/70 bg-white px-4 py-3 text-sm text-gray-800 shadow-sm dark:border-gray-700/70 dark:bg-gray-800/90 dark:text-gray-100">
                                    <AiMarkdown content={streamingText} />
                                    <span className="ml-0.5 inline-block h-3.5 w-1.5 animate-pulse rounded-sm bg-violet-500 align-middle" aria-hidden />
                                </div>
                            </div>
                        )}

                        {busy && streamingText === '' && (
                            <AiThinkingIndicator mode={thinkingMode} />
                        )}

                        {pending.length > 0 && ! processing && (
                            <div className="copilot-animate-bubble-in overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-lg shadow-amber-500/10 ring-1 ring-amber-500/5 dark:border-amber-800/80 dark:bg-gray-900">
                                <div className="border-b border-amber-100 bg-gradient-to-r from-amber-50 to-orange-50 px-4 py-3 dark:border-amber-900 dark:from-amber-950/50 dark:to-orange-950/30">
                                    <div className="flex items-center gap-2.5">
                                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm shadow-amber-500/30">
                                            <Icon name="shield-halved" className="text-xs" />
                                        </span>
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold text-amber-950 dark:text-amber-100">
                                                {approval?.title ?? 'Confirmar ação'}
                                            </p>
                                            <p className="text-xs text-amber-800/80 dark:text-amber-200/80">
                                                {approval?.message ?? pending[0]?.message ?? 'Revise os dados antes de confirmar.'}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                {preview.length > 0 && (
                                    <div className="max-h-56 overflow-y-auto px-4 py-2">
                                        <dl className="divide-y divide-gray-100 dark:divide-gray-800">
                                            {preview.map((row, index) => (
                                                <div key={`${row.label}-${index}`} className="grid grid-cols-[minmax(0,38%)_1fr_auto] gap-2 py-2 text-xs">
                                                    <dt className="font-medium text-gray-500 dark:text-gray-400">{row.label}</dt>
                                                    <dd className="whitespace-pre-wrap text-gray-900 dark:text-gray-100">{formatPreviewValue(row.value, row.label)}</dd>
                                                    <dd className="text-right">
                                                        {row.source && (
                                                            <span className="rounded-full bg-gray-100 px-1.5 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                                                {sourceLabel(row.source)}
                                                            </span>
                                                        )}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </div>
                                )}

                                <div className="flex gap-2 border-t border-amber-100 bg-amber-50/40 px-4 py-3 dark:border-amber-900 dark:bg-amber-950/20">
                                    <button
                                        type="button"
                                        onClick={onConfirm}
                                        disabled={processing}
                                        className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 px-3 py-2 text-sm font-semibold text-white shadow-sm shadow-amber-500/30 transition hover:brightness-105 disabled:opacity-50"
                                    >
                                        <Icon name="check" className="text-xs" />
                                        {approval?.confirm ?? 'Confirmar'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={onReject}
                                        disabled={processing}
                                        className="rounded-xl border border-amber-200 bg-white px-3 py-2 text-sm font-medium text-amber-900 transition hover:bg-amber-50 disabled:opacity-50 dark:border-amber-800 dark:bg-gray-900 dark:text-amber-100"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </div>
                        )}

                        {notice && (
                            <div className="copilot-animate-bubble-in flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">
                                <Icon name="circle-check" className="mt-0.5 shrink-0" />
                                <span>{notice}</span>
                            </div>
                        )}

                        {warnings.length > 0 && (
                            <div className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                <Icon name="triangle-exclamation" className="mt-0.5 shrink-0" />
                                <ul className="list-inside list-disc space-y-1">
                                    {warnings.map((warning) => (
                                        <li key={warning}>{warning}</li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {error && (
                            <div className="copilot-animate-bubble-in flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                                <Icon name="circle-exclamation" className="mt-0.5 shrink-0" />
                                <span>{error}</span>
                            </div>
                        )}

                        <div ref={bottomRef} />
                    </div>

                    {showScrollButton && (
                        <button
                            type="button"
                            onClick={() => {
                                isPinnedToBottomRef.current = true;
                                setShowScrollButton(false);
                                scrollToBottom('smooth');
                            }}
                            className="copilot-animate-bubble-in absolute bottom-3 left-1/2 inline-flex -translate-x-1/2 items-center gap-1.5 rounded-full border border-indigo-200 bg-white/95 px-3 py-1.5 text-xs font-medium text-indigo-700 shadow-lg backdrop-blur transition hover:bg-indigo-50 dark:border-indigo-800 dark:bg-gray-900/95 dark:text-indigo-200"
                        >
                            <Icon name="arrow-down" className="text-[10px]" />
                            Ir para o fim
                        </button>
                    )}
                </div>

                <footer className={`relative shrink-0 border-t border-gray-200/70 bg-white/80 pb-3 pt-2 ${expanded ? 'px-[max(0.75rem,calc((100%-56rem)/2))]' : 'px-3'} backdrop-blur-xl dark:border-gray-800 dark:bg-gray-900/80 ${historyOpen ? 'hidden' : ''}`}>
                    {! showEmptyState && suggestions.length > 0 && suggestionsVisible && (
                        <div className="copilot-scrollbar-none -mx-3 mb-2 flex gap-1.5 overflow-x-auto px-3">
                            {suggestions.map((suggestion) => (
                                <button
                                    key={suggestion}
                                    type="button"
                                    onClick={() => sendMessage(suggestion)}
                                    disabled={busy}
                                    title={suggestion}
                                    className="max-w-[16rem] shrink-0 truncate rounded-full border border-indigo-100 bg-indigo-50/80 px-3 py-1 text-[11px] font-medium text-indigo-700 transition hover:border-indigo-300 hover:bg-indigo-100 disabled:opacity-50 dark:border-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200 dark:hover:bg-indigo-900"
                                >
                                    {suggestion}
                                </button>
                            ))}
                        </div>
                    )}

                    {hasTools && (
                        <CopilotToolMenu
                            open={toolMenuOpen && ! busy}
                            query={slashQuery ?? ''}
                            capabilities={capabilities}
                            initialTool={toolMenu.tool}
                            disabled={busy}
                            loadOptions={loadCapabilityOptions}
                            savedTools={savedToolsEnabled ? savedTools : []}
                            onOpenSavedTool={(toolId) => {
                                setToolMenu({ open: false, tool: null });
                                setDraft((current) => (/^\/[^\n]*$/.test(current) ? '' : current));
                                isPinnedToBottomRef.current = true;
                                onOpenSavedTool?.(toolId);
                            }}
                            onClose={() => {
                                setToolMenu({ open: false, tool: null });

                                if (slashQuery !== null) {
                                    setDraft('');
                                }

                                requestAnimationFrame(() => inputRef.current?.focus());
                            }}
                            onRun={(tool, input) => {
                                setToolMenu({ open: false, tool: null });
                                setDraft((current) => (/^\/[^\n]*$/.test(current) ? '' : current));
                                isPinnedToBottomRef.current = true;
                                setShowScrollButton(false);
                                onRunCapability(tool, input);
                            }}
                        />
                    )}

                    <form
                        className="flex items-end gap-1.5 rounded-2xl border border-gray-200 bg-white p-1.5 shadow-sm transition focus-within:border-indigo-400 focus-within:ring-4 focus-within:ring-indigo-500/10 dark:border-gray-700 dark:bg-gray-800"
                        onSubmit={(event) => {
                            event.preventDefault();
                            submitDraft();
                        }}
                    >
                        {hasTools && (
                            <button
                                type="button"
                                onClick={() => setToolMenu((current) => ({ open: ! current.open, tool: null }))}
                                disabled={busy}
                                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition disabled:opacity-50 ${
                                    toolMenuOpen
                                        ? 'bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 text-white shadow-md shadow-violet-500/30'
                                        : 'text-violet-600 hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-950/50'
                                }`}
                                title="Ferramentas inteligentes ( / )"
                                aria-label="Ferramentas inteligentes"
                                aria-expanded={toolMenuOpen}
                            >
                                <Icon name="wand-magic-sparkles" className="text-sm" />
                            </button>
                        )}
                        {! showEmptyState && suggestions.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setSuggestionsVisible((value) => ! value)}
                                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition ${
                                    suggestionsVisible
                                        ? 'bg-violet-100 text-violet-600 dark:bg-violet-900/50 dark:text-violet-300'
                                        : 'text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700'
                                }`}
                                title={suggestionsVisible ? 'Ocultar sugestões' : 'Mostrar sugestões'}
                                aria-label={suggestionsVisible ? 'Ocultar sugestões' : 'Mostrar sugestões'}
                            >
                                <Icon name="lightbulb" className="text-sm" />
                            </button>
                        )}
                        <textarea
                            ref={inputRef}
                            rows={1}
                            value={draft}
                            onChange={(event) => setDraft(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter' && ! event.shiftKey && ! event.nativeEvent.isComposing) {
                                    event.preventDefault();
                                    submitDraft();
                                }
                            }}
                            placeholder={
                                transcribing
                                    ? 'Transcrevendo áudio…'
                                    : processing
                                        ? 'Aguarde a resposta…'
                                        : hasTools ? 'Pergunte algo ou digite / para ferramentas' : 'Pergunte ou peça algo…'
                            }
                            disabled={busy}
                            className="max-h-[168px] min-h-[36px] flex-1 resize-none border-0 bg-transparent px-2 py-2 text-sm leading-5 text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 disabled:opacity-60 dark:bg-transparent dark:text-gray-100"
                        />
                        <button
                            type="button"
                            onClick={toggle}
                            disabled={processing || transcribing}
                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition ${
                                recording
                                    ? 'animate-pulse bg-red-500 text-white shadow-md shadow-red-500/30'
                                    : 'text-gray-500 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-50 dark:text-gray-400 dark:hover:bg-gray-700'
                            }`}
                            title={recording ? 'Parar gravação' : 'Falar'}
                            aria-label={recording ? 'Parar gravação' : 'Falar'}
                        >
                            <Icon name={recording ? 'stop' : 'microphone'} />
                        </button>
                        <button
                            type="submit"
                            disabled={busy || ! draft.trim()}
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 text-white shadow-md shadow-violet-500/30 transition hover:brightness-110 disabled:from-gray-300 disabled:via-gray-300 disabled:to-gray-300 disabled:shadow-none dark:disabled:from-gray-700 dark:disabled:via-gray-700 dark:disabled:to-gray-700"
                            title="Enviar (Enter)"
                            aria-label="Enviar"
                        >
                            {processing
                                ? <Icon name="spinner" className="animate-spin text-sm" />
                                : <Icon name="arrow-up" className="text-sm" />}
                        </button>
                    </form>
                    <p className="mt-1.5 px-1 text-center text-[10px] text-gray-400 dark:text-gray-500">
                        <kbd className="font-sans font-semibold">Enter</kbd> envia · <kbd className="font-sans font-semibold">Shift + Enter</kbd> quebra linha{hasTools ? <> · <kbd className="font-sans font-semibold">/</kbd> ferramentas</> : null} · ações sensíveis pedem sua confirmação
                    </p>
                </footer>
            </aside>
        </div>
    );
}

function HeaderButton({ icon, label, onClick, disabled = false, active = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            className={`rounded-lg p-2 transition disabled:opacity-50 ${
                active
                    ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-200'
                    : 'text-gray-500 hover:bg-gray-100 hover:text-gray-800 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100'
            }`}
            title={label}
            aria-label={label}
        >
            <Icon name={icon} />
        </button>
    );
}
