import AiAssistantApprovalCard from '@/Components/Ai/AiAssistantApprovalCard';
import CockpitVoiceAttachments from '@/Components/Ai/CockpitVoiceAttachments';
import CockpitVoiceCaptions from '@/Components/Ai/CockpitVoiceCaptions';
import CockpitVoiceOrb from '@/Components/Ai/CockpitVoiceOrb';
import Icon from '@/Components/Icon';
import { THINKING_PHRASES } from '@/hooks/cockpitVoiceLabels';
import { useCockpitVoiceAgent } from '@/hooks/useCockpitVoiceAgent';
import { useVoiceActivity } from '@/hooks/useVoiceActivity';
import { presignUpload } from '@/utils/presignedUpload';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

function ThinkingLine({ label }) {
    const [index, setIndex] = useState(0);

    useEffect(() => {
        const timer = setInterval(() => {
            setIndex((current) => (current + 1) % THINKING_PHRASES.length);
        }, 2400);

        return () => clearInterval(timer);
    }, []);

    return (
        <p className="text-center text-sm font-medium text-indigo-100/90 md:text-base">
            {label || THINKING_PHRASES[index]}
        </p>
    );
}

export default function CockpitVoiceOverlay({ open, autoWelcome = false, onClose }) {
    const [level, setLevel] = useState(0);
    const [textInput, setTextInput] = useState('');
    const [transcribing, setTranscribing] = useState(false);
    const [files, setFiles] = useState([]);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState(null);
    const fileInputRef = useRef(null);

    const attachFiles = async (selected) => {
        const list = Array.from(selected ?? []).slice(0, 5 - files.length);

        if (!list.length) {
            return;
        }

        setUploading(true);
        setUploadError(null);

        try {
            const uploaded = [];

            for (const file of list) {
                uploaded.push(await presignUpload(file));
            }

            setFiles((current) => [...current, ...uploaded]);
        } catch (error) {
            setUploadError(error?.message || 'Não foi possível enviar o arquivo.');
        } finally {
            setUploading(false);

            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
        }
    };
    const agentName = usePage().props.cockpitVoiceAgentName ?? 'Gia';

    const agent = useCockpitVoiceAgent({ open, autoWelcome });
    const handleTranscriptionRef = useRef(agent.handleTranscription);
    handleTranscriptionRef.current = agent.handleTranscription;

    const onUtteranceComplete = useCallback(async (blob) => {
        setTranscribing(true);

        try {
            return await handleTranscriptionRef.current?.(blob);
        } finally {
            setTranscribing(false);
        }
    }, []);

    const vad = useVoiceActivity({
        open,
        listening: agent.phase === 'listening' && !transcribing && !agent.processingApproval,
        onUtteranceComplete,
    });

    const captureMessage = {
        blocked: 'O navegador pausou o áudio. Clique para a Gia começar a ouvir.',
        denied: 'O navegador bloqueou o microfone. Libere o acesso deste site e tente de novo.',
        missing: 'Nenhum microfone foi encontrado neste computador.',
        unsupported: 'Este navegador não conseguiu gravar o microfone.',
    }[vad.captureIssue];

    useEffect(() => {
        if (agent.phase !== 'listening') {
            setLevel(0);
            return undefined;
        }

        vad.setOnLevel((value) => {
            setLevel((current) => (Math.abs(current - value) < 0.005 ? current : value));
        });

        return undefined;
    }, [agent.phase, vad]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                agent.close().then(onClose);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open, agent, onClose]);

    if (!open) {
        return null;
    }

    const orbPhase = agent.phase === 'thinking' || agent.processingApproval ? 'thinking' : agent.phase;
    const showApprovalCard = agent.pendingApprovals.length > 0 && agent.phase === 'confirming';

    return (
        <div className="fixed inset-0 z-[80] flex flex-col bg-slate-950/80 backdrop-blur-md">
            <div className="flex items-center justify-between px-4 py-3 md:px-6">
                <div className="text-sm font-medium text-white/70">{agentName}</div>
                <button
                    type="button"
                    onClick={() => agent.close().then(onClose)}
                    className="inline-flex h-10 w-10 items-center justify-center rounded-full border border-white/15 bg-white/5 text-white/80 transition hover:bg-white/10"
                    aria-label={`Fechar ${agentName}`}
                >
                    <Icon name="xmark" />
                </button>
            </div>

            <div className="flex flex-1 flex-col items-center justify-center gap-8 px-4 pb-8">
                <CockpitVoiceOrb phase={orbPhase} level={level} />

                {captureMessage && (
                    <div className="flex max-w-md flex-col items-center gap-3">
                        <p className="text-center text-sm text-amber-200" role="alert" data-testid="gia-capture-status">
                            {captureMessage}
                        </p>
                        {vad.captureIssue !== 'missing' && (
                            <button
                                type="button"
                                onClick={vad.retryCapture}
                                className="rounded-full bg-indigo-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-400"
                            >
                                {vad.captureIssue === 'blocked' ? 'Ativar microfone' : 'Tentar de novo'}
                            </button>
                        )}
                    </div>
                )}

                {!captureMessage && agent.phase === 'listening' && !transcribing && (
                    <p className="text-center text-sm text-white/60" data-testid="gia-capture-status">
                        Ouvindo. Fale e faça uma pausa para enviar.
                    </p>
                )}

                {(agent.phase === 'thinking' || transcribing) && (
                    <ThinkingLine label={agent.thinkingLabel || (transcribing ? 'Transcrevendo fala…' : '')} />
                )}

                {agent.userText && (
                    <p className="max-w-2xl text-center text-sm text-white/55" data-testid="gia-user-transcript">
                        Você: {agent.userText}
                    </p>
                )}

                {agent.assistantText && (
                    <div data-testid="gia-assistant-transcript" aria-live="polite">
                        <CockpitVoiceCaptions
                            text={agent.assistantText}
                            words={agent.phase === 'speaking' ? agent.words : []}
                            activeWordIndex={agent.phase === 'speaking' ? agent.activeWordIndex : -1}
                        />
                    </div>
                )}

                <CockpitVoiceAttachments
                    attachments={agent.attachments}
                    onShowScreen={() => agent.close().then(onClose)}
                />

                {agent.error && (
                    <p className="text-center text-sm text-rose-300" role="alert">
                        {agent.error}
                    </p>
                )}

                {showApprovalCard && (
                    <div className="w-full max-w-lg px-2">
                        <AiAssistantApprovalCard
                            variant="voice"
                            pendingApprovals={agent.pendingApprovals}
                            processing={agent.processingApproval}
                            onConfirm={agent.confirmPending}
                            onReject={agent.rejectPending}
                        />
                    </div>
                )}
            </div>

            <form
                className="border-t border-white/10 bg-black/20 px-4 py-4 md:px-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    const value = textInput.trim();

                    if ((!value && !files.length) || uploading) {
                        return;
                    }

                    setTextInput('');
                    agent.submitText(value, files);
                    setFiles([]);
                }}
            >
                {(files.length > 0 || uploading || uploadError) && (
                    <div className="mx-auto mb-2 flex max-w-2xl flex-wrap items-center gap-2" data-testid="gia-files">
                        {files.map((file) => (
                            <span key={file.key} className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs text-white/90">
                                <Icon name="paperclip" />
                                {file.name}
                                <button
                                    type="button"
                                    onClick={() => setFiles((current) => current.filter((item) => item.key !== file.key))}
                                    className="text-white/60 hover:text-white"
                                    aria-label={`Remover ${file.name}`}
                                >
                                    <Icon name="xmark" />
                                </button>
                            </span>
                        ))}
                        {uploading && <span className="text-xs text-white/60">Enviando arquivo…</span>}
                        {uploadError && <span className="text-xs text-rose-300" role="alert">{uploadError}</span>}
                    </div>
                )}
                <div className="mx-auto flex max-w-2xl gap-2">
                    <input
                        ref={fileInputRef}
                        type="file"
                        multiple
                        accept=".csv,.tsv,.xlsx,.xlsm,.pdf,.docx,.txt,.json,.xml,.md"
                        className="hidden"
                        onChange={(event) => attachFiles(event.target.files)}
                    />
                    <button
                        type="button"
                        onClick={() => fileInputRef.current?.click()}
                        disabled={uploading || files.length >= 5}
                        className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-white/15 bg-white/5 text-white/80 transition hover:bg-white/10 disabled:opacity-50"
                        aria-label="Anexar arquivo"
                        title="Anexar arquivo (CSV, Excel, PDF, Word, TXT)"
                    >
                        <Icon name="paperclip" />
                    </button>
                    <input
                        type="text"
                        value={textInput}
                        onChange={(event) => setTextInput(event.target.value)}
                        placeholder="Digite se preferir falar por texto…"
                        className="flex-1 rounded-full border border-white/15 bg-white/5 px-4 py-2.5 text-sm text-white placeholder:text-white/40 focus:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-300/70"
                    />
                    <button
                        type="submit"
                        className="rounded-full bg-indigo-500 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-400"
                    >
                        Enviar
                    </button>
                </div>
            </form>
        </div>
    );
}
