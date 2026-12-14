import CopilotIntroCallout from '@/Components/Ai/CopilotIntroCallout';
import Icon from '@/Components/Icon';
import {
    COPILOT_HOTKEY_LABEL,
    hasSeenCopilotIntro,
    isElementVisible,
    isProductTourRunning,
    markCopilotIntroSeen,
} from '@/utils/copilotIntro';
import { forwardRef, useEffect, useState } from 'react';

const INTRO_DELAY_MS = 600;

/**
 * Botão flutuante do copiloto + apresentação animada na 1ª visita de cada tela.
 */
const CopilotLauncher = forwardRef(function CopilotLauncher({
    screenKey,
    open,
    processing = false,
    unread = false,
    tooltip,
    title,
    introDescription = null,
    suggestions = [],
    onOpen,
    onPickSuggestion,
    dataTour = null,
    elevated = false,
}, ref) {
    const [firstVisit] = useState(() => ! hasSeenCopilotIntro(screenKey));
    const [showIntro, setShowIntro] = useState(false);

    useEffect(() => {
        if (! firstVisit) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            if (open || isProductTourRunning() || ! isElementVisible(ref?.current)) {
                return;
            }

            setShowIntro(true);
        }, INTRO_DELAY_MS);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [firstVisit]);

    const dismissIntro = () => {
        setShowIntro(false);
        markCopilotIntroSeen(screenKey);
    };

    useEffect(() => {
        if (open && showIntro) {
            dismissIntro();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const handleOpen = () => {
        if (showIntro) {
            dismissIntro();
        }

        onOpen?.();
    };

    // QA2-X-007: com um overlay aberto o botão fica acima dele, mas sobe acima do rodapé do modal
    // (Salvar/Atualizar ficam no canto inferior direito) para nunca cobrir uma ação.
    return (
        <div
            ref={ref}
            className={`fixed right-6 ${elevated ? 'bottom-24 z-[210]' : 'bottom-6 z-40'} transition duration-300 ${open ? 'pointer-events-none scale-90 opacity-0' : 'opacity-100'}`}
            {...(dataTour ? { 'data-tour': dataTour } : {})}
        >
            {showIntro && (
                <CopilotIntroCallout
                    title={title}
                    description={introDescription}
                    suggestions={suggestions}
                    onDismiss={dismissIntro}
                    onTry={() => {
                        dismissIntro();
                        onOpen?.();
                    }}
                    onPickSuggestion={(suggestion) => {
                        dismissIntro();
                        onPickSuggestion?.(suggestion);
                    }}
                />
            )}

            <div className={firstVisit ? 'copilot-animate-pop-in' : 'copilot-animate-soft-pulse'}>
                <button
                    type="button"
                    onClick={handleOpen}
                    aria-label={`${tooltip} (${COPILOT_HOTKEY_LABEL})`}
                    className="group relative flex h-14 w-14 items-center justify-center rounded-full focus:outline-none focus-visible:ring-4 focus-visible:ring-violet-400/60"
                >
                    {showIntro && (
                        <>
                            <span aria-hidden className="copilot-animate-halo absolute inset-0 rounded-full bg-violet-500/50" />
                            <span aria-hidden className="copilot-animate-halo absolute inset-0 rounded-full bg-fuchsia-500/40 [animation-delay:0.8s]" />
                        </>
                    )}

                    <span aria-hidden className="absolute -inset-2 rounded-full bg-gradient-to-br from-indigo-500/40 via-violet-500/30 to-fuchsia-500/40 opacity-60 blur-lg transition duration-300 group-hover:opacity-100" />

                    <span aria-hidden className="absolute inset-0 overflow-hidden rounded-full">
                        <span className={`copilot-orbit-ring absolute -inset-3 ${processing ? 'copilot-animate-orbit-fast' : 'copilot-animate-orbit'}`} />
                    </span>

                    <span className="relative flex h-[3.15rem] w-[3.15rem] items-center justify-center rounded-full bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 text-white shadow-lg shadow-violet-600/40 transition duration-300 group-hover:scale-105 group-active:scale-95">
                        <span aria-hidden className="absolute inset-x-2 top-1 h-4 rounded-full bg-white/25 blur-[2px]" />
                        <Icon name="wand-magic-sparkles" className={`relative text-lg ${processing ? 'animate-pulse' : 'transition duration-300 group-hover:rotate-12'}`} />
                    </span>

                    {(processing || unread) && (
                        <span className="absolute -right-0.5 -top-0.5 flex h-5 min-w-[1.25rem] items-center justify-center rounded-full border-2 border-white bg-emerald-500 px-1 text-[10px] font-bold text-white shadow dark:border-gray-900">
                            {processing ? <span className="h-1.5 w-1.5 animate-ping rounded-full bg-white" /> : '1'}
                        </span>
                    )}

                    {! showIntro && (
                        <span className="pointer-events-none absolute right-full mr-3 hidden items-center gap-2 whitespace-nowrap rounded-xl border border-white/10 bg-gray-900/90 px-3 py-1.5 text-xs font-medium text-white shadow-xl backdrop-blur group-hover:flex group-focus-visible:flex dark:bg-gray-800/90">
                            {processing ? 'Trabalhando na sua solicitação…' : tooltip}
                            <kbd className="rounded border border-white/20 bg-white/10 px-1 font-sans text-[10px] text-white/80">{COPILOT_HOTKEY_LABEL}</kbd>
                        </span>
                    )}
                </button>
            </div>
        </div>
    );
});

export default CopilotLauncher;
