import {
    closeCockpitVoiceSession,
    confirmCockpitVoiceAction,
    fetchCockpitVoiceSession,
    rejectCockpitVoiceAction,
    sendCockpitVoiceTurn,
    startCockpitVoiceSession,
    synthesizeCockpitSpeech,
    transcribeAudio,
} from '@/utils/cockpitVoiceApi';
import { toolLabel } from '@/hooks/cockpitVoiceLabels';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { useCallback, useEffect, useRef, useState } from 'react';

const MIN_TRANSCRIPT_LENGTH = 8;
const FRAGMENT_PATTERN = /^(e|ou|o|a|os|as|um|uma|de|do|da|no|na|em|por|para|com|que|se|mas|mais)\s*$/iu;
const TRAILING_CONNECTOR = /\b(e|ou|de|do|da|no|na|em|por|para|com|que|se|mas|mais)\s*$/iu;

const MERGE_WINDOW_MS = 2800;
const CONFIRM_PATTERN = /^(?:sim|confirmo(?:\s+sim)?|confirmar|ok|pode(?:\s+sim)?|prossiga|cadastrar|salvar)(?:\s+por favor)?$/iu;
const REJECT_PATTERN = /^(n[aã]o|cancelar|cancela|negativo|desistir)$/iu;

function isLikelySpeechFragment(text) {
    const normalized = text.trim();

    if (normalized.length < MIN_TRANSCRIPT_LENGTH) {
        return true;
    }

    if (FRAGMENT_PATTERN.test(normalized)) {
        return true;
    }

    return TRAILING_CONNECTOR.test(normalized);
}

function sleep(ms) {
    return new Promise((resolve) => {
        setTimeout(resolve, ms);
    });
}

function speakWithBrowser(text) {
    return new Promise((resolve, reject) => {
        if (!('speechSynthesis' in window)) {
            reject(new Error('Speech synthesis indisponível'));
            return;
        }

        window.speechSynthesis.cancel();
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = 'pt-BR';
        utterance.onend = resolve;
        utterance.onerror = reject;
        window.speechSynthesis.speak(utterance);
    });
}

export function useCockpitVoiceAgent({ open, autoWelcome = false }) {
    const [conversation, setConversation] = useState(null);
    const [phase, setPhase] = useState('idle');
    const [assistantText, setAssistantText] = useState('');
    const [userText, setUserText] = useState('');
    const [thinkingLabel, setThinkingLabel] = useState('');
    const [words, setWords] = useState([]);
    const [activeWordIndex, setActiveWordIndex] = useState(-1);
    const [error, setError] = useState(null);
    const [processingApproval, setProcessingApproval] = useState(false);
    const [attachments, setAttachments] = useState([]);
    const audioRef = useRef(null);
    const streamTextRef = useRef('');
    const bootstrappedRef = useRef(false);
    const welcomeTriggeredRef = useRef(false);
    const phaseRef = useRef('idle');
    const pendingTranscriptRef = useRef('');
    const mergeTimerRef = useRef(null);
    const speakingLockRef = useRef(false);
    const handledAssistantMessageIdsRef = useRef(new Set());
    const pollAbortRef = useRef(null);
    const playSpeechRef = useRef(async () => {});

    useEffect(() => {
        phaseRef.current = phase;
    }, [phase]);

    const stopAudio = useCallback(() => {
        if (audioRef.current) {
            audioRef.current.pause();
            audioRef.current.src = '';
            audioRef.current = null;
        }
    }, []);

    const clearCaption = useCallback(() => {
        setAssistantText('');
        setAttachments([]);
        setWords([]);
        setActiveWordIndex(-1);
    }, []);

    const clearPendingTranscript = useCallback(() => {
        pendingTranscriptRef.current = '';
        if (mergeTimerRef.current) {
            clearTimeout(mergeTimerRef.current);
            mergeTimerRef.current = null;
        }
    }, []);

    const playSpeech = useCallback(async (text, { nextPhase = 'listening' } = {}) => {
        const spoken = text?.trim();

        if (!spoken || speakingLockRef.current) {
            if (!spoken) {
                setError('A Gia não retornou uma resposta. Tente novamente.');
            }

            return;
        }

        speakingLockRef.current = true;
        stopAudio();
        setPhase('speaking');
        setError(null);
        setAssistantText(spoken);
        setWords([]);
        setActiveWordIndex(-1);

        try {
            const payload = await synthesizeCockpitSpeech(spoken);
            const captionText = payload?.spoken_text ?? spoken;

            setAssistantText(captionText);

            if (payload?.audio_base64) {
                const audio = new Audio(`data:${payload.mime ?? 'audio/mpeg'};base64,${payload.audio_base64}`);
                audioRef.current = audio;

                const timedWords = payload.words ?? [];
                setWords(timedWords);
                setActiveWordIndex(-1);

                audio.ontimeupdate = () => {
                    const current = audio.currentTime;
                    const index = timedWords.findIndex((word) => current >= word.start && current <= word.end);

                    if (index >= 0) {
                        setActiveWordIndex(index);
                    }
                };

                await audio.play();

                await Promise.race([
                    new Promise((resolve) => {
                        audio.onended = resolve;
                        audio.onerror = resolve;
                    }),
                    sleep(Math.max(15000, captionText.length * 120)),
                ]);
            } else {
                await speakWithBrowser(captionText);
            }
        } catch {
            try {
                setAssistantText(spoken);
                await speakWithBrowser(spoken);
            } catch {
                setError('Não foi possível reproduzir a voz da Gia. A transcrição permanece abaixo.');
            }
        } finally {
            speakingLockRef.current = false;
            stopAudio();
            setPhase(nextPhase);
        }
    }, [stopAudio]);

    playSpeechRef.current = playSpeech;

    const applyConversation = useCallback((payload) => {
        if (payload?.conversation) {
            setConversation(payload.conversation);
        }
    }, []);

    const pendingApprovals = conversation?.pending_approvals ?? [];

    const handleAssistantMessage = useCallback(async (payload) => {
        if (payload?.message?.role !== 'assistant') {
            return;
        }

        const messageId = payload?.message?.id;
        if (messageId && handledAssistantMessageIdsRef.current.has(messageId)) {
            return;
        }

        if (messageId) {
            handledAssistantMessageIdsRef.current.add(messageId);
        }

        if (pollAbortRef.current) {
            pollAbortRef.current.aborted = true;
        }

        let sessionData = null;

        if (payload?.conversation) {
            applyConversation(payload);
            sessionData = payload;
        } else if (conversation?.id) {
            try {
                sessionData = await fetchCockpitVoiceSession(conversation.id);
                applyConversation(sessionData);
            } catch {
                // ignore
            }
        }

        const pending = sessionData?.conversation?.pending_approvals ?? [];
        const content = payload?.message?.content ?? streamTextRef.current;

        const requiresConfirmation = payload?.message?.metadata?.confirmation_only
            || payload?.message?.actions?.requires_confirmation
            || pending.length > 0;

        if (!content) {
            setError('A Gia não retornou uma resposta. Tente novamente.');
            setPhase(requiresConfirmation ? 'confirming' : 'listening');
            return;
        }

        setAssistantText(content);
        setAttachments((payload?.message?.metadata?.attachments ?? []).map((item) => ({ ...item, messageId })));

        await playSpeechRef.current(content, {
            nextPhase: requiresConfirmation ? 'confirming' : 'listening',
        });
    }, [applyConversation, conversation?.id]);

    const stableAssistantHandler = useCallback((payload) => {
        handleAssistantMessage(payload);
    }, [handleAssistantMessage]);

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.ai.message.sent',
        stableAssistantHandler,
    );

    const handleTextDelta = useCallback((payload) => {
        streamTextRef.current += payload.delta ?? '';

        if (streamTextRef.current.trim()) {
            setAssistantText(streamTextRef.current);
        }
    }, []);

    const handleToolCall = useCallback((payload) => {
        setThinkingLabel(toolLabel(payload.tool_name));
    }, []);

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.text_delta',
        handleTextDelta,
    );

    useTenantChannel(
        conversation?.uuid ? `ai.${conversation.uuid}` : null,
        '.tool_call',
        handleToolCall,
    );

    const beginSession = useCallback(async (withWelcome = false) => {
        setError(null);
        streamTextRef.current = '';

        try {
            const data = await startCockpitVoiceSession();
            setConversation(data.conversation);

            if (withWelcome) {
                const welcome = await sendCockpitVoiceTurn({
                    conversationId: data.conversation.id,
                    kind: 'welcome',
                });

                const welcomeMessage = welcome.conversation?.messages?.at(-1);
                if (welcomeMessage?.id) {
                    handledAssistantMessageIdsRef.current.add(welcomeMessage.id);
                }

                await playSpeech(welcome.text);
            } else {
                setPhase('listening');
            }
        } catch {
            setError('Não foi possível iniciar a assistente.');
            setPhase('idle');
        }
    }, [playSpeech]);

    const close = useCallback(async () => {
        stopAudio();
        clearPendingTranscript();
        if (pollAbortRef.current) {
            pollAbortRef.current.aborted = true;
        }
        handledAssistantMessageIdsRef.current.clear();

        if (conversation?.id) {
            try {
                await closeCockpitVoiceSession(conversation.id);
            } catch {
                // ignore
            }
        }

        setConversation(null);
        setPhase('idle');
        setUserText('');
        clearCaption();
        bootstrappedRef.current = false;
        welcomeTriggeredRef.current = false;
    }, [clearCaption, clearPendingTranscript, conversation?.id, stopAudio]);

    const pollForAssistantReply = useCallback(async (conversationId) => {
        const token = { aborted: false };
        pollAbortRef.current = token;

        for (let attempt = 0; attempt < 45; attempt += 1) {
            if (token.aborted || phaseRef.current !== 'thinking') {
                return;
            }

            await sleep(1000);

            try {
                const data = await fetchCockpitVoiceSession(conversationId);
                applyConversation(data);

                const messages = data?.conversation?.messages ?? [];
                const last = messages[messages.length - 1];

                if (last?.role === 'assistant' && !handledAssistantMessageIdsRef.current.has(last.id)) {
                    await handleAssistantMessage({ message: last, conversation: data.conversation });
                    return;
                }
            } catch {
                // continua tentando
            }
        }

        if (!token.aborted && phaseRef.current === 'thinking') {
            setError('A Gia demorou para responder. Tente novamente.');
            setPhase('listening');
        }
    }, [applyConversation, handleAssistantMessage]);

    const confirmPending = useCallback(async () => {
        if (!conversation?.id || processingApproval) {
            return;
        }

        setProcessingApproval(true);
        setPhase('thinking');
        setThinkingLabel('Executando ação confirmada');
        setError(null);
        clearPendingTranscript();

        try {
            const result = await confirmCockpitVoiceAction(conversation.id);
            applyConversation(result);

            const messages = result?.conversation?.messages ?? [];
            const last = messages[messages.length - 1];

            if (last?.role === 'assistant' && last.content) {
                if (last.id) {
                    handledAssistantMessageIdsRef.current.add(last.id);
                }

                await playSpeech(last.content);
            } else {
                setPhase('listening');
            }
        } catch {
            setError('Não foi possível confirmar a ação.');
            setPhase('confirming');
        } finally {
            setProcessingApproval(false);
        }
    }, [applyConversation, clearPendingTranscript, conversation?.id, playSpeech, processingApproval]);

    const rejectPending = useCallback(async () => {
        if (!conversation?.id || processingApproval) {
            return;
        }

        setProcessingApproval(true);
        setPhase('thinking');
        setThinkingLabel('Cancelando ação');
        setError(null);
        clearPendingTranscript();

        try {
            const result = await rejectCockpitVoiceAction(conversation.id);
            applyConversation(result);

            const messages = result?.conversation?.messages ?? [];
            const last = messages[messages.length - 1];

            if (last?.role === 'assistant' && last.content) {
                if (last.id) {
                    handledAssistantMessageIdsRef.current.add(last.id);
                }

                await playSpeech(last.content);
            } else {
                setPhase('listening');
            }
        } catch {
            setError('Não foi possível cancelar a ação.');
            setPhase('confirming');
        } finally {
            setProcessingApproval(false);
        }
    }, [applyConversation, clearPendingTranscript, conversation?.id, playSpeech, processingApproval]);

    const submitText = useCallback(async (message, files = []) => {
        const hasFiles = files.length > 0;

        if (!conversation?.id || (!message?.trim() && !hasFiles) || phase === 'thinking' || phase === 'speaking' || processingApproval) {
            return;
        }

        const normalized = (message ?? '').trim().toLowerCase();
        const hasPending = (conversation?.pending_approvals ?? []).length > 0;

        if (hasPending) {
            if (CONFIRM_PATTERN.test(normalized)) {
                await confirmPending();
                return;
            }

            if (REJECT_PATTERN.test(normalized)) {
                await rejectPending();
                return;
            }

            setError('Há uma ação pendente. Confirme ou cancele antes de continuar.');
            setPhase('confirming');
            return;
        }

        setPhase('thinking');
        setThinkingLabel('Analisando seu pedido');
        setUserText([(message ?? '').trim(), ...files.map((file) => `📎 ${file.name}`)].filter(Boolean).join('  '));
        clearCaption();
        streamTextRef.current = '';
        setError(null);

        try {
            await sendCockpitVoiceTurn({
                conversationId: conversation.id,
                kind: 'user',
                message,
                files,
            });

            pollForAssistantReply(conversation.id);
        } catch (error) {
            const pendingBlocked = String(error?.response?.data?.message ?? '').includes('pendente');

            if (pendingBlocked && conversation?.id) {
                try {
                    const data = await fetchCockpitVoiceSession(conversation.id);
                    applyConversation(data);
                } catch {
                    // ignore
                }

                setError('Há uma ação pendente. Confirme ou cancele antes de continuar.');
                setPhase('confirming');
                return;
            }

            setError('Não foi possível enviar sua mensagem.');
            setPhase('listening');
        }
    }, [
        applyConversation,
        clearCaption,
        confirmPending,
        conversation?.id,
        conversation?.pending_approvals,
        phase,
        pollForAssistantReply,
        processingApproval,
        rejectPending,
    ]);

    const flushPendingTranscript = useCallback(async () => {
        const merged = pendingTranscriptRef.current.trim();
        clearPendingTranscript();

        if (!merged) {
            return;
        }

        if (merged.length >= MIN_TRANSCRIPT_LENGTH || !isLikelySpeechFragment(merged)) {
            await submitText(merged);
        }
    }, [clearPendingTranscript, submitText]);

    const queueTranscript = useCallback((text) => {
        setThinkingLabel('Aguardando você completar a frase…');
        pendingTranscriptRef.current = [pendingTranscriptRef.current, text].filter(Boolean).join(' ').trim();

        if (mergeTimerRef.current) {
            clearTimeout(mergeTimerRef.current);
        }

        if (!isLikelySpeechFragment(pendingTranscriptRef.current)) {
            const merged = pendingTranscriptRef.current;
            clearPendingTranscript();
            submitText(merged);
            return false;
        }

        mergeTimerRef.current = setTimeout(() => {
            flushPendingTranscript();
        }, MERGE_WINDOW_MS);

        return true;
    }, [clearPendingTranscript, flushPendingTranscript, submitText]);

    const handleTranscription = useCallback(async (blob) => {
        setThinkingLabel('Transcrevendo fala');

        try {
            const result = await transcribeAudio(blob);
            const text = result?.text?.trim();

            if (!text) {
                return true;
            }

            if (isLikelySpeechFragment(text)) {
                return queueTranscript(text);
            }

            const merged = [pendingTranscriptRef.current, text].filter(Boolean).join(' ').trim();
            clearPendingTranscript();
            await submitText(merged);
            return false;
        } catch {
            setError('Não foi possível transcrever o áudio.');
            return true;
        }
    }, [clearPendingTranscript, queueTranscript, submitText]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        if (bootstrappedRef.current) {
            return undefined;
        }

        bootstrappedRef.current = true;
        beginSession(autoWelcome && !welcomeTriggeredRef.current);

        if (autoWelcome) {
            welcomeTriggeredRef.current = true;
        }

        return undefined;
    }, [open, autoWelcome, beginSession]);

    return {
        conversation,
        phase,
        assistantText,
        userText,
        thinkingLabel,
        words,
        activeWordIndex,
        error,
        pendingApprovals,
        processingApproval,
        attachments,
        submitText,
        confirmPending,
        rejectPending,
        handleTranscription,
        close,
        reopen: () => beginSession(false),
    };
}
