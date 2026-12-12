import Icon from '@/Components/Icon';
import { COPILOT_HOTKEY_LABEL } from '@/utils/copilotIntro';
import { useEffect, useRef, useState } from 'react';

const AUTO_DISMISS_MS = 10000;

/**
 * Balão chamativo apresentado na 1ª visita de cada tela, apontando para o botão do copiloto.
 */
export default function CopilotIntroCallout({
    title,
    description,
    suggestions = [],
    onTry,
    onPickSuggestion,
    onDismiss,
}) {
    const [leaving, setLeaving] = useState(false);
    const [hovered, setHovered] = useState(false);
    const remainingRef = useRef(AUTO_DISMISS_MS);
    const startedAtRef = useRef(Date.now());

    const close = (callback) => {
        if (leaving) {
            return;
        }

        setLeaving(true);
        window.setTimeout(() => callback?.(), 200);
    };

    useEffect(() => {
        if (hovered || leaving) {
            return undefined;
        }

        startedAtRef.current = Date.now();
        const timer = window.setTimeout(() => close(onDismiss), remainingRef.current);

        return () => {
            window.clearTimeout(timer);
            remainingRef.current = Math.max(1500, remainingRef.current - (Date.now() - startedAtRef.current));
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [hovered, leaving]);

    const preview = suggestions.slice(0, 2);

    return (
        <div
            role="dialog"
            aria-label="Conheça o copiloto"
            onMouseEnter={() => setHovered(true)}
            onMouseLeave={() => setHovered(false)}
            className={`pointer-events-auto absolute bottom-[4.75rem] right-[3.25rem] w-[19rem] origin-bottom-right sm:w-80 ${
                leaving ? 'copilot-animate-callout-out' : 'copilot-animate-callout-in'
            }`}
        >
            <div className="copilot-gradient-border rounded-2xl shadow-2xl shadow-indigo-500/25">
                <div className="relative overflow-hidden rounded-2xl bg-white/95 p-4 backdrop-blur-xl dark:bg-gray-900/95">
                    <span aria-hidden className="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-gradient-to-br from-indigo-400/30 to-fuchsia-400/30 blur-2xl" />

                    <button
                        type="button"
                        onClick={() => close(onDismiss)}
                        className="absolute right-2 top-2 rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                        aria-label="Fechar apresentação do copiloto"
                    >
                        <Icon name="xmark" className="text-xs" />
                    </button>

                    <div className="flex items-start gap-3 pr-5">
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-white shadow-lg shadow-violet-500/30">
                            <Icon name="wand-magic-sparkles" className="copilot-animate-sparkle" />
                        </span>
                        <div className="min-w-0">
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-violet-500 dark:text-violet-300">
                                Novo por aqui?
                            </p>
                            <p className="copilot-shimmer-text copilot-animate-shimmer text-base font-bold leading-tight">
                                Conheça seu Copiloto IA
                            </p>
                        </div>
                    </div>

                    <p className="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                        {description ?? (
                            <>
                                O <strong className="font-semibold text-gray-900 dark:text-white">{title}</strong> entende linguagem natural:
                                peça consultas, filtros e cadastros sem sair desta tela.
                            </>
                        )}
                    </p>

                    {preview.length > 0 && (
                        <div className="mt-3 space-y-1.5">
                            {preview.map((suggestion) => (
                                <button
                                    key={suggestion}
                                    type="button"
                                    onClick={() => close(() => onPickSuggestion?.(suggestion))}
                                    className="group flex w-full items-center gap-2 rounded-xl border border-indigo-100 bg-indigo-50/70 px-3 py-2 text-left text-xs text-indigo-900 transition hover:border-indigo-300 hover:bg-indigo-100 dark:border-indigo-900/70 dark:bg-indigo-950/40 dark:text-indigo-100 dark:hover:bg-indigo-900/60"
                                >
                                    <Icon name="comment-dots" className="shrink-0 text-indigo-400" />
                                    <span className="line-clamp-2 flex-1">{suggestion}</span>
                                    <Icon name="arrow-right" className="shrink-0 text-[10px] opacity-0 transition group-hover:translate-x-0.5 group-hover:opacity-100" />
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="mt-4 flex items-center justify-between gap-2">
                        <span className="text-[11px] text-gray-400 dark:text-gray-500">
                            Atalho{' '}
                            <kbd className="rounded-md border border-gray-200 bg-gray-50 px-1.5 py-0.5 font-sans text-[10px] font-semibold text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                {COPILOT_HOTKEY_LABEL}
                            </kbd>
                        </span>
                        <button
                            type="button"
                            onClick={() => close(onTry)}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-indigo-600 via-violet-600 to-fuchsia-600 px-3.5 py-2 text-xs font-semibold text-white shadow-md shadow-violet-500/30 transition hover:brightness-110"
                        >
                            Experimentar
                            <Icon name="arrow-right" className="text-[10px]" />
                        </button>
                    </div>
                </div>
            </div>

            {/* Seta curva apontando para o botão do copiloto. */}
            <svg
                aria-hidden
                viewBox="0 0 60 60"
                className="copilot-animate-arrow absolute -bottom-12 -right-11 h-14 w-14 text-violet-500 drop-shadow dark:text-violet-400"
                fill="none"
            >
                <path d="M8 6 C 14 30, 30 44, 48 48" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeDasharray="1 7" />
                <path d="M38 52 L 50 49 L 44 38" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
        </div>
    );
}
