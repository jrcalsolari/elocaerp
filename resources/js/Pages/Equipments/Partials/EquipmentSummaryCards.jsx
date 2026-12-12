import { SparkBars } from '@/Components/Cockpit/CockpitMiniCharts';

const tones = {
    blue: { icon: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-300', spark: '#60a5fa' },
    emerald: { icon: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300', spark: '#34d399' },
    amber: { icon: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300', spark: '#fbbf24' },
    sky: { icon: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300', spark: '#38bdf8' },
    orange: { icon: 'bg-orange-100 text-orange-600 dark:bg-orange-950 dark:text-orange-300', spark: '#fb923c' },
    rose: { icon: 'bg-rose-100 text-rose-500 dark:bg-rose-950 dark:text-rose-300', spark: '#fb7185' },
};

const cards = [
    { key: 'total', label: 'Total cadastrados', icon: 'boxes-stacked', tone: 'blue' },
    { key: 'available', label: 'Disponíveis', icon: 'circle-check', tone: 'emerald' },
    { key: 'reserved', label: 'Reservados', icon: 'calendar-check', tone: 'amber' },
    { key: 'in_use', label: 'Em uso', icon: 'play', tone: 'sky' },
    { key: 'maintenance', label: 'Em manutenção', icon: 'wrench', tone: 'orange', invertDelta: true },
    { key: 'unavailable', label: 'Indisponíveis', icon: 'ban', tone: 'rose', invertDelta: true },
];

function Delta({ value, invert = false }) {
    if (value == null || Number.isNaN(Number(value))) {
        return null;
    }

    const number = Number(value);

    if (number === 0) {
        return <span className="text-xs font-medium text-slate-400">0%</span>;
    }

    const up = number > 0;
    const favorable = invert ? !up : up;

    return (
        <span className={`inline-flex items-center gap-1 text-xs font-semibold ${favorable ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}`}>
            <i className={`fa-solid fa-arrow-${up ? 'up' : 'down'} text-[9px]`} aria-hidden />
            {up ? '+' : ''}
            {number.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}
            %
        </span>
    );
}

export default function EquipmentSummaryCards({ summary = {}, filters = {}, onApply }) {
    const activeCard = filters.summary_card ?? null;

    return (
        <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            {cards.map((card) => {
                const data = summary[card.key] ?? { count: 0 };
                const trend = summary.trends?.[card.key] ?? {};
                const palette = tones[card.tone];
                const active = activeCard === card.key;
                const count = Number(data.count ?? 0);

                return (
                    <button
                        key={card.key}
                        type="button"
                        onClick={() => onApply?.(card.key)}
                        className={`flex items-center justify-between gap-3 rounded-2xl border bg-white p-4 text-left shadow-sm shadow-slate-200/60 transition hover:-translate-y-0.5 hover:shadow-md dark:bg-slate-900 dark:shadow-none ${
                            active
                                ? 'border-indigo-400 ring-2 ring-indigo-500 dark:border-indigo-500'
                                : 'border-slate-200/80 dark:border-slate-800'
                        }`}
                    >
                        <div className="min-w-0">
                            <div className="flex items-center gap-2.5">
                                <span className={`inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm ${palette.icon}`}>
                                    <i className={`fa-solid fa-${card.icon}`} aria-hidden />
                                </span>
                                <p className="text-sm font-medium leading-snug text-slate-500 dark:text-slate-400">{card.label}</p>
                            </div>
                            <p className="mt-3 text-3xl font-semibold leading-none tracking-tight text-slate-900 tabular-nums dark:text-white">
                                {count.toLocaleString('pt-BR')}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                                <Delta value={trend.delta} invert={card.invertDelta} />
                                {trend.delta != null && (
                                    <span className="text-xs text-slate-400">em relação ao mês anterior</span>
                                )}
                            </div>
                        </div>
                        <SparkBars values={trend.series ?? []} color={palette.spark} />
                    </button>
                );
            })}
        </div>
    );
}
