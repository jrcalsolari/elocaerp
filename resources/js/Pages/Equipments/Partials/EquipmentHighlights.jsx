const alerts = {
    low_availability: {
        icon: 'triangle-exclamation',
        tone: 'border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300',
        badge: 'bg-rose-500',
    },
    upcoming_maintenance: {
        icon: 'wrench',
        tone: 'border-amber-200 bg-amber-50 text-amber-600 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-300',
        badge: 'bg-amber-500',
    },
    critical_stock: {
        icon: 'box-open',
        tone: 'border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300',
        badge: 'bg-rose-500',
    },
};

export default function EquipmentHighlights({ highlights = {}, onShowMaintenance }) {
    const items = highlights.alerts ?? [];
    const period = highlights.period ?? [];

    return (
        <aside className="w-full shrink-0 space-y-4 xl:w-80">
            <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
                <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
                    <i className="fa-solid fa-triangle-exclamation text-rose-500" aria-hidden />
                    Alertas e destaques
                </h3>
                <div className="mt-3 space-y-3">
                    {items.map((item) => {
                        const palette = alerts[item.key] ?? alerts.low_availability;

                        return (
                            <article key={item.key} className={`rounded-xl border p-3 ${palette.tone}`}>
                                <div className="flex items-start justify-between gap-3">
                                    <p className="flex items-center gap-2 text-sm font-semibold">
                                        <i className={`fa-solid fa-${palette.icon}`} aria-hidden />
                                        {item.title}
                                    </p>
                                    <span className={`inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1.5 text-xs font-semibold text-white ${palette.badge}`}>
                                        {Number(item.count ?? 0).toLocaleString('pt-BR')}
                                    </span>
                                </div>
                                <p className="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">{item.message}</p>
                                {item.key === 'upcoming_maintenance' && Number(item.count) > 0 && (
                                    <button
                                        type="button"
                                        onClick={onShowMaintenance}
                                        className="mt-2 text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-300"
                                    >
                                        Ver itens
                                    </button>
                                )}
                            </article>
                        );
                    })}
                </div>
            </section>

            <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
                <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
                    <i className="fa-solid fa-chart-column text-indigo-500" aria-hidden />
                    Resumo do período
                </h3>
                <dl className="mt-3 space-y-2">
                    {period.map((item) => (
                        <div key={item.label} className="flex items-center justify-between gap-3 text-sm">
                            <dt className="text-slate-500 dark:text-slate-400">{item.label}</dt>
                            <dd className="font-semibold tabular-nums text-slate-900 dark:text-white">{item.value}</dd>
                        </div>
                    ))}
                </dl>
            </section>
        </aside>
    );
}
