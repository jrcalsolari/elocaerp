import Icon from '@/Components/Icon';

function publicFailureMessage(message) {
    const text = String(message ?? '');
    const cut = text.search(/ \(Connection:| \(SQL:/);
    const visible = cut > 0 ? text.slice(0, cut) : text;

    return visible.length > 500 ? `${visible.slice(0, 500)}…` : visible;
}

const VARIANTS = {
    complete: {
        box: 'border-emerald-200 bg-gradient-to-r from-emerald-50 to-teal-50/60 dark:border-emerald-900 dark:from-emerald-950/40 dark:to-teal-950/20',
        icon: 'bg-emerald-500 text-white shadow-emerald-500/30',
        iconName: 'circle-check',
        text: 'text-emerald-900 dark:text-emerald-100',
        track: 'bg-emerald-100 dark:bg-emerald-900/40',
        bar: 'bg-emerald-500',
    },
    failed: {
        box: 'border-rose-200 bg-gradient-to-r from-rose-50 to-red-50/60 dark:border-rose-900 dark:from-rose-950/40 dark:to-red-950/20',
        icon: 'bg-rose-500 text-white shadow-rose-500/30',
        iconName: 'triangle-exclamation',
        text: 'text-rose-900 dark:text-rose-100',
        track: 'bg-rose-100 dark:bg-rose-900/40',
        bar: 'bg-rose-500',
    },
    running: {
        box: 'border-indigo-200 bg-gradient-to-r from-indigo-50 to-violet-50/60 dark:border-indigo-900 dark:from-indigo-950/40 dark:to-violet-950/20',
        icon: 'bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-indigo-500/30',
        iconName: 'spinner',
        text: 'text-indigo-900 dark:text-indigo-100',
        track: 'bg-indigo-100 dark:bg-indigo-900/40',
        bar: 'bg-gradient-to-r from-indigo-500 to-violet-500',
    },
};

export default function ActivationTaskProgressBar({ task, onDismiss = null }) {
    if (!task) {
        return null;
    }

    const isImportComplete = task.type === 'import_commit' && task.status === 'completed';

    if (task.status === 'completed' && task.percent >= 100 && !isImportComplete) {
        return null;
    }

    const done = Number(task.done ?? 0);
    const total = Math.max(1, Number(task.total ?? 1));
    const percent = task.percent ?? Math.round((done / total) * 100);
    const failed = task.status === 'failed';
    const variant = isImportComplete ? VARIANTS.complete : failed ? VARIANTS.failed : VARIANTS.running;
    const running = !isImportComplete && !failed;

    return (
        <div
            className={`mb-3 rounded-xl border px-3.5 py-3 ${variant.box}`}
            role="progressbar"
            aria-valuenow={percent}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-label={task.label ?? 'Progresso'}
        >
            <div className="flex items-start gap-3">
                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg shadow-sm ${variant.icon}`}>
                    <Icon name={variant.iconName} className={`text-xs ${running ? 'animate-spin' : ''}`} />
                </span>
                <div className="min-w-0 flex-1">
                    {isImportComplete && (
                        <p className={`mb-1 text-xs font-medium ${variant.text}`}>
                            A importação foi concluída. Revise o checklist na etapa Resultado ou consulte o Histórico.
                        </p>
                    )}
                    <div className={`mb-1.5 flex items-center justify-between gap-3 text-xs ${variant.text}`}>
                        <span className="truncate font-semibold">{task.label}</span>
                        <span className="shrink-0 tabular-nums">
                            {done.toLocaleString('pt-BR')}/{total.toLocaleString('pt-BR')}
                            <span className="ml-1.5 rounded-md bg-white/70 px-1.5 py-0.5 font-semibold dark:bg-black/20">
                                {percent}%
                            </span>
                        </span>
                    </div>
                    <div className={`h-2 overflow-hidden rounded-full ${variant.track}`}>
                        <div
                            className={`h-full rounded-full transition-all duration-500 ${variant.bar} ${running ? 'animate-pulse' : ''}`}
                            style={{ width: `${Math.min(100, percent)}%` }}
                        />
                    </div>
                    {failed && task.message && (
                        <p className="mt-2 break-words text-xs text-rose-700 dark:text-rose-300">{publicFailureMessage(task.message)}</p>
                    )}
                    {failed && onDismiss && (
                        <>
                            <p className="mt-2 text-xs text-gray-600 dark:text-gray-400">
                                A jornada permanece liberada. Volte às propostas, ajuste o que for preciso e tente de novo — ou dispense este aviso.
                            </p>
                            <button
                                type="button"
                                className="mt-2 text-xs font-medium text-indigo-700 underline underline-offset-2 hover:text-indigo-900 dark:text-indigo-300 dark:hover:text-indigo-100"
                                onClick={onDismiss}
                            >
                                Dispensar aviso e continuar
                            </button>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}
