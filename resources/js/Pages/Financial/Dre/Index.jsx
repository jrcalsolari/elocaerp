import AppShell from '@/Layouts/AppShell';
import HighchartsChart from '@/Components/Charts/HighchartsChart';
import Icon from '@/Components/Icon';
import ResizableSplit from '@/Components/ResizableSplit';
import { highchartsTheme } from '@/config/cockpitTheme';
import { useTheme } from '@/contexts/ThemeContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useListLoading } from '@/hooks/useListLoading';
import { formatMoney } from '@/utils/money';
import DreListAssistant from '@/Components/Ai/DreListAssistant';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const tones = {
    emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    rose: 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
    sky: 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    indigo: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300',
};

const sparkColors = {
    emerald: '#10b981',
    rose: '#f43f5e',
    sky: '#0ea5e9',
    amber: '#f59e0b',
    indigo: '#6366f1',
};

const insightTones = {
    emerald: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100',
    rose: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100',
    sky: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
};

function formatDelta(value, unit) {
    if (value == null) {
        return '—';
    }

    const sign = value > 0 ? '+' : '';
    const number = Number(value).toLocaleString('pt-BR', {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    });

    return unit === 'points' ? `${sign}${number} p.p.` : `${sign}${number}%`;
}

function deltaClass(value, upIsGood) {
    if (value == null || Math.abs(value) < 0.05) {
        return 'text-gray-400 dark:text-gray-500';
    }

    const favorable = upIsGood ? value > 0 : value < 0;

    return favorable ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400';
}

function formatStatementValue(value, polarity, kind) {
    if (kind === 'margin') {
        return value == null
            ? '—'
            : `${Number(value).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
    }

    const amount = formatMoney(Math.abs(Number(value) || 0));

    if (polarity === 'out') {
        return Number(value) > 0 ? `(${amount})` : amount;
    }

    if (Number(value) < 0) {
        return `(${amount})`;
    }

    return amount;
}

function Sparkline({ values = [], color = '#10b981' }) {
    const seriesKey = values.join('|');
    const options = useMemo(() => {
        const points = seriesKey ? seriesKey.split('|').map((value) => Number(value) || 0) : [];

        return {
            chart: {
                type: 'column',
                backgroundColor: 'transparent',
                height: 46,
                width: 96,
                spacing: [2, 0, 0, 0],
                margin: [2, 0, 0, 0],
                animation: false,
            },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            tooltip: { enabled: false },
            xAxis: { visible: false },
            yAxis: { visible: false, min: Math.min(0, ...points, 0), max: Math.max(0, ...points, 1) },
            plotOptions: {
                column: {
                    pointPadding: 0.08,
                    groupPadding: 0.08,
                    borderWidth: 0,
                    borderRadius: 2,
                    animation: false,
                },
                series: { enableMouseTracking: false },
            },
            series: [{ data: points, color }],
        };
    }, [color, seriesKey]);

    return (
        <div className="h-11 w-[92px] shrink-0" aria-hidden>
            <HighchartsChart options={options} className="h-11" />
        </div>
    );
}

function moneyTooltip() {
    const value = Number(this.y ?? this.point?.amount ?? 0);
    const formatted = Math.abs(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    return `<span style="font-size:11px">${this.key ?? this.point?.category ?? ''}</span><br/><b>${value < 0 ? `(${formatted})` : formatted}</b>`;
}

export default function Index({ dashboard }) {
    const { loading } = useListLoading(['dashboard']);
    const { isDark } = useTheme();
    const [expanded, setExpanded] = useState(() => new Set(
        (dashboard.statement ?? [])
            .filter((row) => row.children?.length)
            .map((row) => row.id),
    ));
    const [maximized, setMaximized] = useState(false);

    const apply = (patch) => {
        reloadListData({
            month: dashboard.month,
            compare: dashboard.compare,
            ...patch,
        }, ['dashboard']);
    };

    const toggle = (id) => {
        setExpanded((current) => {
            const next = new Set(current);
            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });
    };

    const trendOptions = useMemo(() => {
        const theme = highchartsTheme();

        return {
            ...theme,
            chart: { ...theme.chart, height: 260 },
            title: { text: null },
            xAxis: { ...theme.xAxis, categories: dashboard.trend.categories },
            yAxis: { ...theme.yAxis, title: { text: null } },
            tooltip: { ...theme.tooltip, shared: true, formatter: moneyTooltip },
            series: [
                { type: 'column', name: 'Receita líquida', data: dashboard.trend.net_revenue, color: '#6366f1' },
                { type: 'spline', name: 'EBITDA', data: dashboard.trend.ebitda, color: '#10b981' },
                { type: 'spline', name: 'Lucro líquido', data: dashboard.trend.net_income, color: '#0ea5e9' },
            ],
        };
    }, [dashboard.trend, isDark]);

    const waterfallOptions = useMemo(() => {
        const theme = highchartsTheme();

        return {
            ...theme,
            chart: { ...theme.chart, type: 'columnrange', height: 260 },
            title: { text: null },
            xAxis: {
                ...theme.xAxis,
                categories: dashboard.waterfall.map((step) => step.label),
            },
            yAxis: { ...theme.yAxis, title: { text: null } },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter() {
                    const amount = Number(this.point.amount ?? 0);
                    const formatted = Math.abs(amount).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

                    return `<span style="font-size:11px">${this.key}</span><br/><b>${amount < 0 ? `(${formatted})` : formatted}</b>`;
                },
            },
            plotOptions: {
                columnrange: {
                    borderWidth: 0,
                    borderRadius: 4,
                    pointPadding: 0.15,
                },
            },
            series: [{
                name: 'Formação',
                data: dashboard.waterfall.map((step) => ({
                    low: step.low,
                    high: step.high,
                    amount: step.amount,
                    color: step.total ? '#10b981' : (step.amount < 0 ? '#fb7185' : '#6366f1'),
                })),
            }],
        };
    }, [dashboard.waterfall, isDark]);

    return (
        <>
            <Head title="DRE" />
            <AppShell>
                <div className={`space-y-4 ${loading ? 'opacity-70' : ''}`}>
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="sr-only" htmlFor="dre-month">Período</label>
                            <select
                                id="dre-month"
                                value={dashboard.month}
                                onChange={(event) => apply({ month: event.target.value })}
                                className="rounded-full border-gray-300 bg-white py-2 pl-3 pr-8 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            >
                                {dashboard.months.map((option) => (
                                    <option key={option.value} value={option.value}>{option.label}</option>
                                ))}
                            </select>
                            {[
                                { id: 'previous_month', label: 'Mês anterior' },
                                { id: 'previous_year', label: 'Mesmo mês ano anterior' },
                            ].map((option) => (
                                <button
                                    key={option.id}
                                    type="button"
                                    onClick={() => apply({ compare: option.id })}
                                    className={`rounded-full px-3 py-2 text-sm ${
                                        dashboard.compare === option.id
                                            ? 'bg-indigo-600 text-white'
                                            : 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-200 dark:ring-gray-700'
                                    }`}
                                >
                                    {option.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {!maximized && (
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {dashboard.kpis.map((kpi) => (
                                <article key={kpi.key} className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                    <div className="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                                        <span className={`flex h-8 w-8 items-center justify-center rounded-full ${tones[kpi.tone] ?? tones.indigo}`}>
                                            <Icon name={kpi.icon} className="text-sm" />
                                        </span>
                                        {kpi.label}
                                    </div>
                                    <div className="mt-3 flex items-end justify-between gap-3">
                                        <div>
                                            <p className="text-xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                                {formatMoney(kpi.value)}
                                            </p>
                                            <p className={`mt-1 text-xs font-medium ${deltaClass(kpi.delta, kpi.up_is_good)}`}>
                                                {kpi.delta == null && Number(kpi.value) !== 0 ? 'novo' : formatDelta(kpi.delta, 'percent')}
                                                <span className="font-normal text-gray-400"> vs {dashboard.compare_label}</span>
                                            </p>
                                        </div>
                                        <Sparkline values={kpi.sparkline} color={sparkColors[kpi.tone] ?? sparkColors.indigo} />
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}

                    <ResizableSplit
                        storageKey="financial-dre"
                        maximized={maximized}
                        onMaximizedChange={setMaximized}
                        left={(
                        <section className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900" data-tour="tour-table">
                            <header className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                                <h2 className="font-semibold text-gray-900 dark:text-gray-100">DRE — demonstrativo de resultados</h2>
                            </header>
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead className="bg-gray-50 text-xs text-gray-500 dark:bg-gray-800/80 dark:text-gray-400">
                                        <tr>
                                            <th className="px-4 py-2 text-left font-medium">Conta</th>
                                            <th className="px-4 py-2 text-right font-medium">{dashboard.column_current}</th>
                                            <th className="px-4 py-2 text-right font-medium">{dashboard.column_previous}</th>
                                            <th className="px-4 py-2 text-right font-medium">Var. %</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {dashboard.statement.map((row) => (
                                            <StatementBlock
                                                key={row.id}
                                                row={row}
                                                open={expanded.has(row.id)}
                                                onToggle={() => toggle(row.id)}
                                            />
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        )}
                        right={(
                        <div className="space-y-4">
                            <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                <h2 className="font-semibold text-gray-900 dark:text-gray-100">Evolução do resultado</h2>
                                <p className="text-xs text-gray-500 dark:text-gray-400">Receita líquida, EBITDA e lucro líquido — 12 meses</p>
                                <HighchartsChart options={trendOptions} className="mt-2" />
                            </section>
                            <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                <h2 className="font-semibold text-gray-900 dark:text-gray-100">Formação do lucro líquido</h2>
                                <p className="text-xs text-gray-500 dark:text-gray-400">Da receita bruta até o lucro do mês</p>
                                <HighchartsChart options={waterfallOptions} className="mt-2" />
                            </section>
                            <div className="grid gap-3">
                                {dashboard.insights.map((insight) => (
                                    <article key={insight.title} className={`rounded-xl border p-3 ${insightTones[insight.tone] ?? insightTones.sky}`}>
                                        <h3 className="text-sm font-semibold">{insight.title}</h3>
                                        <p className="mt-1 text-xs opacity-80">{insight.body}</p>
                                    </article>
                                ))}
                            </div>
                        </div>
                        )}
                    />
                </div>
            </AppShell>

            <DreListAssistant
                month={dashboard.month}
                compare={dashboard.compare}
                onApplyDashboardFilters={(patch) => apply(patch)}
            />
        </>
    );
}

function StatementBlock({ row, open, onToggle }) {
    const strong = row.kind === 'subtotal' || row.kind === 'result';
    const muted = row.kind === 'margin';
    const hasChildren = row.children?.length > 0;

    return (
        <>
            <tr className={strong ? 'bg-gray-50/80 dark:bg-gray-800/40' : undefined}>
                <td className={`px-4 py-2 ${muted ? 'text-xs text-gray-500 dark:text-gray-400' : 'text-gray-800 dark:text-gray-100'} ${strong ? 'font-semibold' : ''}`}>
                    {hasChildren ? (
                        <button type="button" onClick={onToggle} className="inline-flex items-center gap-2 text-left">
                            <Icon name={open ? 'chevron-down' : 'chevron-right'} className="text-[10px] text-gray-400" />
                            {row.label}
                        </button>
                    ) : (
                        <span className={muted ? '' : 'pl-5'}>{row.label}</span>
                    )}
                </td>
                <ValueCells row={row} />
            </tr>
            {open && row.children.map((child) => (
                <tr key={`${row.id}-${child.label}`} className="text-gray-500 dark:text-gray-400">
                    <td className="px-4 py-1.5 pl-11 text-xs">{child.label}</td>
                    <ValueCells row={{ ...child, polarity: row.polarity, kind: 'child', delta_unit: 'percent' }} />
                </tr>
            ))}
        </>
    );
}

function ValueCells({ row }) {
    return (
        <>
            <td className={`px-4 py-2 text-right tabular-nums ${row.kind === 'margin' ? 'text-xs' : ''}`}>
                {formatStatementValue(row.current, row.polarity, row.kind)}
            </td>
            <td className={`px-4 py-2 text-right tabular-nums text-gray-500 dark:text-gray-400 ${row.kind === 'margin' ? 'text-xs' : ''}`}>
                {formatStatementValue(row.previous, row.polarity, row.kind)}
            </td>
            <td className={`px-4 py-2 text-right text-xs font-medium tabular-nums ${deltaClass(row.delta, row.up_is_good)}`}>
                {formatDelta(row.delta, row.delta_unit)}
            </td>
        </>
    );
}
