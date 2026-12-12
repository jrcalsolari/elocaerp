import Icon from '@/Components/Icon';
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

const STEP_ICON = {
    collect: 'file-import',
    diagnostico: 'stethoscope',
    propostas: 'list-check',
    confirmacao: 'file-signature',
    historico: 'clock-rotate-left',
    resultado: 'flag-checkered',
};

function stepVisual({ isActive, isDone, locked }) {
    if (isActive) {
        return {
            bubble: 'bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-500/30 ring-4 ring-indigo-100 dark:ring-indigo-950',
            label: 'text-indigo-700 dark:text-indigo-200',
        };
    }

    if (isDone) {
        return {
            bubble: 'bg-emerald-500 text-white shadow-sm shadow-emerald-500/30',
            label: 'text-gray-700 dark:text-gray-200',
        };
    }

    if (locked) {
        return {
            bubble: 'border border-dashed border-gray-300 bg-white text-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-600',
            label: 'text-gray-400 dark:text-gray-600',
        };
    }

    return {
        bubble: 'border border-gray-200 bg-white text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400',
        label: 'text-gray-600 dark:text-gray-300',
    };
}

export default function ActivationJourneyStepper({
    journey,
    longRunningTask,
    activeTab,
    onGoToTab,
    canVisitStep = () => true,
    readOnly = false,
    isImported = false,
    onOpenProjectSummary,
    pendingProposalsCount = 0,
}) {
    if (!journey?.steps?.length) {
        return null;
    }

    const steps = journey.steps;
    const current = steps.find((step) => step.status === 'current') ?? steps[0];
    const currentIndex = Math.max(0, steps.findIndex((step) => step.id === current.id));
    const doneCount = steps.filter((step) => step.status === 'done').length;
    const progressPercent = Math.round(((currentIndex + 1) / steps.length) * 100);
    const connectorPercent = steps.length > 1 ? (currentIndex / (steps.length - 1)) * 100 : 100;

    return (
        <header data-tour="activation-journey" className="mb-4 space-y-4 border-b border-gray-100 pb-4 dark:border-gray-800">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                        <Icon name="route" className="text-[10px] text-indigo-500" />
                        Etapa {currentIndex + 1} de {steps.length}
                        <span className="font-normal normal-case tracking-normal text-gray-400">· {progressPercent}%</span>
                    </span>
                    {isImported && (
                        <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-100">
                            <Icon name="circle-check" className="text-[10px]" />
                            Importado no ERP
                        </span>
                    )}
                    {readOnly && !isImported && (
                        <span className="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100">
                            <Icon name="lock" className="text-[10px]" />
                            Somente leitura
                        </span>
                    )}
                    {pendingProposalsCount > 0 && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white shadow-sm shadow-indigo-500/30">
                            <span className="relative flex h-1.5 w-1.5">
                                <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-white/70" />
                                <span className="relative inline-flex h-1.5 w-1.5 rounded-full bg-white" />
                            </span>
                            {pendingProposalsCount.toLocaleString('pt-BR')} pendente{pendingProposalsCount === 1 ? '' : 's'}
                        </span>
                    )}
                </div>
                {onOpenProjectSummary && (
                    <SecondaryButton type="button" icon={ICONS.folder} className="!text-xs" onClick={onOpenProjectSummary}>
                        Resumo do projeto
                    </SecondaryButton>
                )}
            </div>

            <ActivationTaskProgressBar task={longRunningTask} />

            <nav aria-label="Etapas da implantação" className="relative">
                <div
                    aria-hidden
                    className="absolute top-[22px] hidden h-0.5 rounded-full bg-gray-200 sm:block dark:bg-gray-800"
                    style={{ left: `calc(100% / ${steps.length * 2})`, right: `calc(100% / ${steps.length * 2})` }}
                >
                    <div
                        className="h-full rounded-full bg-gradient-to-r from-emerald-500 via-indigo-500 to-violet-500 transition-all duration-500"
                        style={{ width: `${connectorPercent}%` }}
                    />
                </div>

                <ol
                    className="relative grid gap-2 sm:gap-1"
                    style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}
                    role="progressbar"
                    aria-valuenow={progressPercent}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label={`${doneCount} de ${steps.length} etapas concluídas`}
                >
                    {steps.map((step, index) => {
                        const tab = STEP_TAB[step.id];
                        const isActive = tab === activeTab;
                        const isDone = step.status === 'done';
                        const isCurrent = step.status === 'current';
                        const locked = !readOnly && !canVisitStep(step.id);
                        const short = step.label.replace(/^\d+\.\s*/, '');
                        const visual = stepVisual({ isActive, isDone, locked });

                        return (
                            <li key={step.id} className="min-w-0">
                                <button
                                    type="button"
                                    disabled={locked}
                                    aria-current={isActive ? 'step' : undefined}
                                    title={locked ? 'Conclua a etapa anterior.' : step.description}
                                    onClick={() => {
                                        if (!locked && tab) {
                                            onGoToTab?.(tab);
                                        }
                                    }}
                                    className={`group flex w-full flex-col items-center gap-1.5 rounded-xl px-1 py-1 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 ${
                                        locked ? 'cursor-not-allowed' : 'hover:-translate-y-0.5'
                                    }`}
                                >
                                    <span
                                        className={`relative flex h-9 w-9 items-center justify-center rounded-full text-xs font-bold transition ${visual.bubble}`}
                                    >
                                        {isDone && !isActive ? (
                                            <Icon name="check" className="text-xs" />
                                        ) : (
                                            <Icon name={STEP_ICON[step.id] ?? 'circle'} className="text-xs" />
                                        )}
                                        {isCurrent && !isActive && (
                                            <span className="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-indigo-500 dark:border-gray-900" />
                                        )}
                                    </span>
                                    <span className="hidden w-full flex-col sm:flex">
                                        <span className="text-[10px] font-medium uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                            {String(index + 1).padStart(2, '0')}
                                        </span>
                                        <span className={`truncate text-xs font-semibold ${visual.label}`}>{short}</span>
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ol>
            </nav>
        </header>
    );
}
