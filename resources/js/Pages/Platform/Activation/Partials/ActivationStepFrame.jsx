import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';

/**
 * Quadro comum: frase → faixa de status → superfície → navegação.
 */
export default function ActivationStepFrame({
    phrase,
    status = null,
    children,
    readOnly = false,
    canGoPrev = false,
    canGoNext = false,
    nextBlockers = [],
    onStepNav,
    footerActions = null,
}) {
    const blocked = nextBlockers.length > 0 && !readOnly;

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-3">
            {phrase && (
                <div className="flex items-start gap-3 rounded-xl border border-indigo-100 bg-gradient-to-r from-indigo-50/80 via-white to-violet-50/40 px-4 py-3 dark:border-indigo-900/40 dark:from-indigo-950/40 dark:via-gray-900 dark:to-violet-950/20">
                    <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-white text-indigo-600 shadow-sm ring-1 ring-indigo-100 dark:bg-indigo-950 dark:text-indigo-300 dark:ring-indigo-900">
                        <Icon name="wand-magic-sparkles" className="text-xs" />
                    </span>
                    <p className="text-sm leading-relaxed text-gray-700 dark:text-gray-200">{phrase}</p>
                </div>
            )}

            {status}

            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto pb-1">{children}</div>

            <footer className="sticky bottom-0 z-10 -mx-4 border-t border-gray-100 bg-white/90 px-4 py-3 backdrop-blur-md dark:border-gray-800 dark:bg-gray-900/90">
                {blocked && (
                    <div className="mb-3 flex items-start gap-2.5 rounded-xl border border-amber-200/80 bg-amber-50/80 px-3 py-2.5 dark:border-amber-900/50 dark:bg-amber-950/30">
                        <Icon name="circle-info" className="mt-0.5 text-sm text-amber-500" />
                        <div className="min-w-0">
                            <p className="text-xs font-semibold text-amber-900 dark:text-amber-100">Para avançar</p>
                            <ul className="mt-1 space-y-0.5 text-xs text-amber-800 dark:text-amber-200">
                                {nextBlockers.map((blocker) => (
                                    <li key={blocker} className="flex gap-1.5">
                                        <span aria-hidden className="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-amber-500" />
                                        <span>{blocker}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap gap-2">{footerActions}</div>
                    <div className="ml-auto flex flex-wrap items-center gap-2">
                        <SecondaryButton
                            type="button"
                            icon={ICONS.chevronLeft}
                            disabled={!canGoPrev}
                            onClick={() => onStepNav?.('prev')}
                        >
                            Anterior
                        </SecondaryButton>
                        <PrimaryButton
                            type="button"
                            icon={ICONS.chevronRight}
                            disabled={!canGoNext}
                            onClick={() => onStepNav?.('next')}
                            title={nextBlockers[0]}
                        >
                            Próximo
                        </PrimaryButton>
                    </div>
                </div>
            </footer>
        </div>
    );
}
