import Icon from '@/Components/Icon';

function ReadinessRing({ percent, ready }) {
    const radius = 26;
    const circumference = 2 * Math.PI * radius;
    const offset = circumference - (percent / 100) * circumference;

    return (
        <div className="relative h-16 w-16 shrink-0">
            <svg viewBox="0 0 64 64" className="h-16 w-16 -rotate-90">
                <circle cx="32" cy="32" r={radius} strokeWidth="6" className="fill-none stroke-gray-100 dark:stroke-gray-800" />
                <circle
                    cx="32"
                    cy="32"
                    r={radius}
                    strokeWidth="6"
                    strokeLinecap="round"
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    className={`fill-none transition-all duration-700 ${ready ? 'stroke-emerald-500' : 'stroke-indigo-500'}`}
                />
            </svg>
            <span className="absolute inset-0 flex items-center justify-center text-sm font-bold tabular-nums text-gray-900 dark:text-gray-100">
                {percent}%
            </span>
        </div>
    );
}

export default function ActivationReadinessTab({ readiness }) {
    if (!readiness) {
        return null;
    }

    const items = readiness.items.filter((item) => {
        if ((item.key === 'rental' || item.key === 'stock') && !item.required) {
            return false;
        }

        return true;
    });

    const doneCount = items.filter((item) => item.done).length;
    const percent = items.length > 0 ? Math.round((doneCount / items.length) * 100) : 0;
    const ready = Boolean(readiness.ready);

    return (
        <div className="space-y-4">
            <div
                className={`flex flex-wrap items-center gap-4 rounded-2xl border p-4 ${
                    ready
                        ? 'border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-teal-50/50 dark:border-emerald-900 dark:from-emerald-950/40 dark:via-gray-900 dark:to-teal-950/20'
                        : 'border-indigo-100 bg-gradient-to-br from-indigo-50 via-white to-violet-50/50 dark:border-indigo-900/50 dark:from-indigo-950/40 dark:via-gray-900 dark:to-violet-950/20'
                }`}
            >
                <ReadinessRing percent={percent} ready={ready} />
                <div className="min-w-0 flex-1">
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Checklist de prontidão
                    </p>
                    <p className="mt-0.5 text-base font-semibold text-gray-900 dark:text-gray-100">
                        {ready ? 'Implantação liberada' : `${doneCount} de ${items.length} itens concluídos`}
                    </p>
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                        {ready
                            ? 'Todos os requisitos obrigatórios foram atendidos.'
                            : 'Conclua os itens pendentes para liberar a implantação histórica.'}
                    </p>
                </div>
            </div>

            <ul className="grid gap-2 md:grid-cols-2">
                {items.map((item) => (
                    <li
                        key={item.key}
                        className={`flex items-start gap-3 rounded-xl border px-3.5 py-3 text-sm transition ${
                            item.done
                                ? 'border-gray-200/80 bg-white dark:border-gray-800 dark:bg-gray-900'
                                : 'border-amber-200 bg-amber-50/60 dark:border-amber-900/50 dark:bg-amber-950/20'
                        }`}
                    >
                        <span
                            className={`mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${
                                item.done
                                    ? 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300'
                                    : 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300'
                            }`}
                        >
                            <Icon name={item.done ? 'check' : 'hourglass-half'} className="text-xs" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="font-medium text-gray-900 dark:text-gray-100">{item.label}</p>
                            {!item.done && item.detail && (
                                <p className="mt-0.5 text-xs text-gray-600 dark:text-gray-400">{item.detail}</p>
                            )}
                        </div>
                        <span
                            className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide ${
                                item.done
                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200'
                                    : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-200'
                            }`}
                        >
                            {item.done ? 'OK' : 'Pendente'}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
