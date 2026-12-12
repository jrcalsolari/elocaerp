import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import ActivationTaskProgressBar from '@/Pages/Platform/Activation/Partials/ActivationTaskProgressBar';
import { ICONS } from '@/config/icons';

const STEP_TAB = {
    collect: 'files',
    diagnostico: 'diagnostics',
    propostas: 'proposals',
    confirmacao: 'confirmation',
    historico: 'history',
    resultado: 'readiness',
};

export default function ActivationJourneyBanner({
    journey,
    longRunningTask,
    activeTab,
    onGoToTab,
    onStepNav,
    canVisitStep = () => true,
    readOnly = false,
    onShowFileErrors,
}) {
    if (!journey?.steps?.length) {
        return null;
    }

    const steps = journey.steps;
    const current = steps.find((step) => step.status === 'current') ?? steps[0];
    const currentIndex = Math.max(0, steps.findIndex((step) => step.id === current.id));
    const activeFromTab = steps.find((step) => STEP_TAB[step.id] === activeTab);
    const viewingLabel = activeFromTab?.label ?? current.label;
    const progressPercent = Math.round(((currentIndex + 1) / steps.length) * 100);

    return (
        <section
            className="mb-3 rounded-xl border border-indigo-100 bg-gradient-to-br from-indigo-50/90 via-white to-white px-4 py-3 shadow-sm dark:border-indigo-900/50 dark:from-indigo-950/40 dark:via-gray-950 dark:to-gray-950"
            aria-label="Jornada do implantador"
        >
            <ActivationTaskProgressBar task={longRunningTask} />

            <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded-full bg-indigo-600 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-white">
                            Etapa {currentIndex + 1} de {steps.length}
                        </span>
                        {readOnly && (
                            <span className="rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100">
                                Somente leitura
                            </span>
                        )}
                    </div>
                    <p className="mt-1 text-sm font-semibold text-gray-900 dark:text-gray-100">{viewingLabel}</p>
                    <p className="text-xs text-gray-600 dark:text-gray-300">{current.description}</p>
                </div>

                <div className="flex shrink-0 flex-wrap items-center gap-2">
                    <SecondaryButton
                        type="button"
                        icon={ICONS.chevronLeft}
                        className="!text-xs"
                        disabled={!journey.nav?.can_go_prev}
                        onClick={() => onStepNav?.('prev')}
                    >
                        Anterior
                    </SecondaryButton>
                    <PrimaryButton
                        type="button"
                        icon={ICONS.chevronRight}
                        className="!text-xs"
                        disabled={!journey.nav?.can_go_next}
                        onClick={() => onStepNav?.('next')}
                        title={journey.nav?.next_blockers?.[0]}
                    >
                        Próximo
                    </PrimaryButton>
                </div>
            </div>

            <div className="mt-3" role="progressbar" aria-valuenow={progressPercent} aria-valuemin={0} aria-valuemax={100}>
                <div className="h-1.5 overflow-hidden rounded-full bg-indigo-100 dark:bg-indigo-950">
                    <div
                        className="h-full rounded-full bg-indigo-500 transition-all duration-300 dark:bg-indigo-400"
                        style={{ width: `${progressPercent}%` }}
                    />
                </div>
            </div>

            <ol className="mt-3 grid grid-cols-3 gap-1 sm:grid-cols-6">
                {steps.map((step, index) => {
                    const isCurrent = step.id === current.id;
                    const isDone = step.status === 'done';
                    const locked = !readOnly && !canVisitStep(step.id);
                    const tab = STEP_TAB[step.id];
                    const short = step.label.replace(/^\d+\.\s*/, '');

                    return (
                        <li key={step.id}>
                            <button
                                type="button"
                                disabled={locked}
                                title={
                                    locked ? 'Conclua a etapa anterior para avançar.' : step.description
                                }
                                onClick={() => {
                                    if (!locked && tab) {
                                        onGoToTab?.(tab);
                                    }
                                }}
                                className={`flex w-full flex-col items-center gap-1 rounded-lg border px-1 py-2 text-center transition ${
                                    locked
                                        ? 'cursor-not-allowed border-gray-200 bg-gray-50/80 opacity-50 dark:border-gray-800 dark:bg-gray-900/30'
                                        : isCurrent
                                          ? 'border-indigo-400 bg-white shadow-sm dark:border-indigo-600 dark:bg-indigo-950/60'
                                          : isDone
                                            ? 'border-emerald-200 bg-emerald-50/80 dark:border-emerald-900 dark:bg-emerald-950/30'
                                            : 'border-transparent bg-white/60 hover:border-gray-200 dark:bg-gray-900/40 dark:hover:border-gray-700'
                                }`}
                            >
                                <span
                                    className={`flex h-6 w-6 items-center justify-center rounded-full text-[11px] font-bold ${
                                        isCurrent
                                            ? 'bg-indigo-600 text-white'
                                            : isDone
                                              ? 'bg-emerald-500 text-white'
                                              : 'bg-gray-200 text-gray-600 dark:bg-gray-800 dark:text-gray-300'
                                    }`}
                                >
                                    {isDone ? '✓' : index + 1}
                                </span>
                                <span className="text-[10px] font-medium leading-tight text-gray-700 dark:text-gray-200">
                                    {short}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ol>

            {journey.hint && (
                <p className="mt-3 rounded-lg border border-indigo-100 bg-white/80 px-3 py-2 text-sm text-indigo-900 dark:border-indigo-900/40 dark:bg-indigo-950/20 dark:text-indigo-100">
                    {journey.hint}
                </p>
            )}

            {(journey.current_step === 'diagnostico' &&
                (longRunningTask?.status === 'running' ||
                    journey.nav?.next_blockers?.some((blocker) => /diagnóstico fiscal/i.test(blocker)))) && (
                <p className="mt-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900 dark:border-sky-900/50 dark:bg-sky-950/30 dark:text-sky-100">
                    {longRunningTask?.label
                        ? `${longRunningTask.label} — aguarde a conclusão.`
                        : 'Aguardando diagnóstico fiscal — os painéis atualizam assim que terminar.'}
                </p>
            )}

            {journey.nav?.next_blockers?.length > 0 && !readOnly && (
                <div className="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 dark:border-amber-900/50 dark:bg-amber-950/30">
                    <p className="text-xs font-semibold text-amber-900 dark:text-amber-100">Para avançar</p>
                    <ul className="mt-1 list-inside list-disc text-xs text-amber-800 dark:text-amber-200">
                        {journey.nav.next_blockers.map((blocker) => (
                            <li key={blocker}>{blocker}</li>
                        ))}
                    </ul>
                    {onShowFileErrors &&
                        journey.nav.next_blockers.some((blocker) => /erro/i.test(blocker)) && (
                            <SecondaryButton
                                type="button"
                                icon={ICONS.filter}
                                className="mt-2 !text-xs"
                                onClick={onShowFileErrors}
                            >
                                Ver só erros
                            </SecondaryButton>
                        )}
                </div>
            )}
        </section>
    );
}