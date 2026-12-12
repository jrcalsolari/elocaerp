import { formatMoney } from '@/utils/money';

function formatWidgetValue(widget) {
    if (widget.format === 'money') {
        return formatMoney(widget.value ?? 0);
    }

    return Number(widget.value ?? 0).toLocaleString('pt-BR');
}

const priorityTones = {
    red: 'border-red-200 bg-red-50 text-red-900 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-100',
    amber: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100',
    sky: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900/50 dark:bg-sky-950/40 dark:text-sky-100',
};

const priorityOrder = { red: 0, amber: 1, sky: 2, green: 3, gray: 4 };

export default function CockpitPriorityStrip({ widgets = [], onWidgetClick }) {
    const priorities = widgets
        .filter((widget) => widget.drilldownScope && (widget.count > 0 || widget.value > 0))
        .sort((left, right) => {
            const toneDiff = (priorityOrder[left.tone] ?? 9) - (priorityOrder[right.tone] ?? 9);

            if (toneDiff !== 0) {
                return toneDiff;
            }

            return Number(right.value ?? 0) - Number(left.value ?? 0);
        })
        .slice(0, 3);

    if (!priorities.length) {
        return null;
    }

    return (
        <section className="rounded-2xl border border-indigo-200/70 bg-white/90 p-4 shadow-sm dark:border-indigo-900/40 dark:bg-gray-900/80">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">
                        Prioridades do dia
                    </p>
                    <p className="text-sm text-gray-600 dark:text-gray-300">
                        Ações sugeridas com base nos indicadores abaixo.
                    </p>
                </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                {priorities.map((widget) => (
                    <button
                        key={widget.key}
                        type="button"
                        onClick={(event) => onWidgetClick?.(widget, event)}
                        className={`rounded-xl border px-4 py-3 text-left transition hover:shadow-md ${priorityTones[widget.tone] ?? priorityTones.sky}`}
                    >
                        <p className="text-xs font-medium uppercase tracking-wide opacity-80">{widget.label}</p>
                        <p className="mt-1 text-lg font-semibold tabular-nums">{formatWidgetValue(widget)}</p>
                        {widget.count != null ? (
                            <p className="mt-1 text-xs opacity-80">{widget.count} registro(s)</p>
                        ) : null}
                        <span className="mt-2 inline-flex text-xs font-medium underline">Abrir lista</span>
                    </button>
                ))}
            </div>
        </section>
    );
}
