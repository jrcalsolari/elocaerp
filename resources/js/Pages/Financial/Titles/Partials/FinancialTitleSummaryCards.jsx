import { SparkBars } from '@/Components/Cockpit/CockpitMiniCharts';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { formatMoney } from '@/utils/money';

const settledLabels = {
    receivable: 'Recebidos',
    payable: 'Pagos',
};

const tones = {
    blue: { icon: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-300', spark: '#60a5fa' },
    amber: { icon: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300', spark: '#fbbf24' },
    rose: { icon: 'bg-rose-100 text-rose-500 dark:bg-rose-950 dark:text-rose-300', spark: '#fb7185' },
    sky: { icon: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300', spark: '#38bdf8' },
    emerald: { icon: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300', spark: '#34d399' },
};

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

export default function FinancialTitleSummaryCards({
    summary = {},
    filters = {},
    listOnly = ['items', 'filters', 'summary'],
    direction = 'receivable',
}) {
    const cards = [
        {
            key: 'open',
            label: direction === 'payable' ? 'Total a pagar' : 'Total a receber',
            icon: 'dollar-sign',
            tone: 'blue',
        },
        { key: 'due_today', label: 'Vencendo hoje', icon: 'calendar-day', tone: 'amber' },
        { key: 'overdue', label: 'Vencidos', icon: 'triangle-exclamation', tone: 'rose', invertDelta: true },
        { key: 'upcoming', label: 'A vencer', icon: 'clock', tone: 'sky' },
        {
            key: 'received',
            label: settledLabels[direction] ?? 'Liquidados',
            icon: 'circle-check',
            tone: 'emerald',
        },
    ];

    const activeCard = filters.summary_card ?? null;

    const applyCard = (key) => {
        reloadListData(
            {
                ...filters,
                summary_card: activeCard === key ? null : key,
                page: 1,
            },
            listOnly,
        );
    };

    return (
        <div className="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-tour="tour-summary-cards">
            {cards.map((card) => {
                const data = summary[card.key] ?? { count: 0, total: 0 };
                const trend = summary.trends?.[card.key] ?? {};
                const palette = tones[card.tone];
                const active = activeCard === card.key;
                const count = Number(data.count ?? 0);

                return (
                    <button
                        key={card.key}
                        type="button"
                        onClick={() => applyCard(card.key)}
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
                            <p className="mt-3 text-xl font-semibold leading-none tracking-tight text-slate-900 tabular-nums dark:text-white">
                                {formatMoney(data.total)}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                                <Delta value={trend.delta} invert={card.invertDelta} />
                                {trend.delta != null && (
                                    <span className="text-xs text-slate-400">vs. 4 sem. anteriores</span>
                                )}
                                <span className="text-xs text-slate-400">
                                    {count.toLocaleString('pt-BR')}
                                    {' '}
                                    {count === 1 ? 'título' : 'títulos'}
                                </span>
                            </div>
                        </div>
                        <SparkBars values={trend.series ?? []} color={palette.spark} />
                    </button>
                );
            })}
        </div>
    );
}
