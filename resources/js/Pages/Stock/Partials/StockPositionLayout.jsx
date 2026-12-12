import HighchartsChart from '@/Components/Charts/HighchartsChart';
import Icon from '@/Components/Icon';
import ResizableSplit from '@/Components/ResizableSplit';
import { highchartsTheme } from '@/config/cockpitTheme';
import { useTheme } from '@/contexts/ThemeContext';
import { kpiFilterIsActive } from '@/utils/kpiStatusFilter';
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
    amber: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100',
};

function formatQty(value) {
    if (value == null || Number.isNaN(Number(value))) {
        return '—';
    }

    return Number(value).toLocaleString('pt-BR', { maximumFractionDigits: 2 });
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
            yAxis: { visible: false, min: 0, max: Math.max(0, ...points, 1) },
            plotOptions: {
                column: {
                    pointWidth: 6,
                    borderWidth: 0,
                    borderRadius: 2,
                    animation: false,
                },
                series: { enableMouseTracking: false },
            },
            series: [{ data: points, color }],
        };
    }, [color, seriesKey]);

    if (!values.some((value) => Number(value) > 0)) {
        return null;
    }

    return (
        <div className="h-11 w-[92px] shrink-0" aria-hidden>
            <HighchartsChart options={options} className="h-11" />
        </div>
    );
}

function StockDashboardChart({ chart }) {
    const { isDark } = useTheme();
    const categories = chart?.categories ?? [];
    const series = chart?.series ?? [];
    const signature = `${categories.join('|')}::${series.map((item) => `${item.name}:${(item.data ?? []).join(',')}`).join(';')}`;

    const options = useMemo(() => {
        const theme = highchartsTheme();

        return {
            ...theme,
            chart: { ...theme.chart, height: 260 },
            title: { text: null },
            xAxis: {
                ...theme.xAxis,
                categories,
                labels: {
                    ...theme.xAxis.labels,
                    rotation: categories.length > 4 ? -35 : 0,
                },
            },
            yAxis: { ...theme.yAxis, title: { text: null }, min: 0 },
            tooltip: { ...theme.tooltip, shared: true, formatter: sharedQtyTooltip },
            plotOptions: {
                ...theme.plotOptions,
                column: { borderWidth: 0, borderRadius: 3, minPointLength: 3 },
            },
            series: series.map((item) => ({
                type: item.type || 'column',
                name: item.name,
                data: item.data ?? [],
                color: item.color,
            })),
        };
    }, [categories, isDark, series, signature]);

    return (
        <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <h2 className="font-semibold text-gray-900 dark:text-gray-100">{chart.title}</h2>
            {chart.subtitle ? (
                <p className="text-xs text-gray-500 dark:text-gray-400">{chart.subtitle}</p>
            ) : null}
            {categories.length > 0 ? (
                <HighchartsChart options={options} className="mt-2" />
            ) : (
                <p className="mt-6 flex min-h-52 items-center text-sm text-gray-400">{chart.empty || 'Nada para exibir no período.'}</p>
            )}
        </section>
    );
}

function sharedQtyTooltip() {
    const rows = (this.points ?? []).map((point) => {
        const formatted = Number(point.y ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 });

        return `<span style="color:${point.color}">●</span> ${point.series.name}: <b>${formatted}</b>`;
    });

    return `<span style="font-size:11px">${this.x ?? ''}</span><br/>${rows.join('<br/>')}`;
}

export function StockKpiGrid({ kpis = [], activeQuery = null, onSelect = null }) {
    if (!kpis.length) {
        return null;
    }

    return (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {kpis.map((kpi) => {
                const clickable = Boolean(kpi.filter) && typeof onSelect === 'function';
                const active = clickable && kpiFilterIsActive(activeQuery, kpi.filter, kpis);
                const Tag = clickable ? 'button' : 'article';

                return (
                <Tag
                    key={kpi.key}
                    type={clickable ? 'button' : undefined}
                    onClick={clickable ? () => onSelect(kpi) : undefined}
                    aria-pressed={clickable ? active : undefined}
                    className={`rounded-xl border bg-white p-4 text-left font-normal shadow-sm dark:bg-gray-900 ${
                        active
                            ? 'border-indigo-500 ring-2 ring-indigo-500'
                            : 'border-gray-200 dark:border-gray-800'
                    } ${clickable ? 'cursor-pointer transition hover:border-indigo-300 dark:hover:border-indigo-700' : ''}`}
                >
                    <div className="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                        <span className={`flex h-8 w-8 items-center justify-center rounded-full ${tones[kpi.tone] ?? tones.indigo}`}>
                            <Icon name={kpi.icon} className="text-sm" />
                        </span>
                        {kpi.label}
                    </div>
                    <div className="mt-3 flex items-end justify-between gap-3">
                        <div>
                            <p className="text-xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                {formatQty(kpi.value)}
                            </p>
                            <p className="mt-1 text-xs text-gray-400 dark:text-gray-500">{kpi.hint}</p>
                        </div>
                        <Sparkline values={kpi.sparkline} color={sparkColors[kpi.tone] ?? sparkColors.indigo} />
                    </div>
                </Tag>
                );
            })}
        </div>
    );
}

export function StockDashboardSide({ dashboard, className = '' }) {
    if (!dashboard) {
        return null;
    }

    return (
        <div className={`space-y-4 ${className}`.trim()}>
            {dashboard.charts ? (
                dashboard.charts.map((chart) => (
                    <StockDashboardChart key={chart.title} chart={chart} />
                ))
            ) : null}
            <div className="grid gap-3">
                {(dashboard.insights ?? []).map((insight) => (
                    <article key={insight.title} className={`rounded-xl border p-3 ${insightTones[insight.tone] ?? insightTones.sky}`}>
                        <h3 className="text-sm font-semibold">{insight.title}</h3>
                        <p className="mt-1 text-xs opacity-80">{insight.body}</p>
                    </article>
                ))}
            </div>
        </div>
    );
}

export default function StockPositionLayout({ dashboard, children, splitStorageKey = 'stock-position' }) {
    const { isDark } = useTheme();
    const warehouses = dashboard?.warehouses ?? { categories: [], available: [], reserved: [] };
    const movements = dashboard?.movements ?? { categories: [], inbound: [], outbound: [] };

    const warehouseOptions = useMemo(() => {
        const theme = highchartsTheme();

        return {
            ...theme,
            chart: { ...theme.chart, type: 'column', height: 260 },
            title: { text: null },
            xAxis: {
                ...theme.xAxis,
                categories: warehouses.categories,
                labels: {
                    ...theme.xAxis.labels,
                    rotation: warehouses.categories.length > 3 ? -35 : 0,
                },
            },
            yAxis: { ...theme.yAxis, title: { text: null }, min: 0 },
            tooltip: { ...theme.tooltip, shared: true, formatter: sharedQtyTooltip },
            plotOptions: {
                ...theme.plotOptions,
                column: {
                    stacking: 'normal',
                    borderWidth: 0,
                    borderRadius: 3,
                    pointPadding: 0.12,
                    minPointLength: 3,
                },
            },
            series: [
                { name: 'Disponível', data: warehouses.available, color: '#10b981' },
                { name: 'Reservado', data: warehouses.reserved, color: '#f59e0b' },
            ],
        };
    }, [warehouses, isDark]);

    const movementOptions = useMemo(() => {
        const theme = highchartsTheme();

        return {
            ...theme,
            chart: { ...theme.chart, height: 260 },
            title: { text: null },
            xAxis: { ...theme.xAxis, categories: movements.categories },
            yAxis: { ...theme.yAxis, title: { text: null }, min: 0 },
            tooltip: { ...theme.tooltip, shared: true, formatter: sharedQtyTooltip },
            plotOptions: {
                ...theme.plotOptions,
                column: { borderWidth: 0, borderRadius: 3 },
            },
            series: [
                { type: 'column', name: 'Entradas', data: movements.inbound, color: '#6366f1' },
                { type: 'spline', name: 'Saídas', data: movements.outbound, color: '#f43f5e' },
            ],
        };
    }, [movements, isDark]);

    const [maximized, setMaximized] = useState(false);

    if (!dashboard) {
        return children;
    }

    const charts = dashboard.charts ? (
        <StockDashboardSide dashboard={dashboard} className="w-full" />
    ) : (
        <div className="space-y-4">
            <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <h2 className="font-semibold text-gray-900 dark:text-gray-100">Posição por depósito</h2>
                <p className="text-xs text-gray-500 dark:text-gray-400">Disponível e reservado</p>
                {warehouses.categories.length > 0 ? (
                    <HighchartsChart options={warehouseOptions} className="mt-2" />
                ) : (
                    <p className="mt-6 text-sm text-gray-400">Nenhum saldo por depósito.</p>
                )}
            </section>
            <section className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <h2 className="font-semibold text-gray-900 dark:text-gray-100">Entradas e saídas</h2>
                <p className="text-xs text-gray-500 dark:text-gray-400">Quantidades movimentadas — 14 dias</p>
                <HighchartsChart options={movementOptions} className="mt-2" />
            </section>
            <div className="grid gap-3">
                {(dashboard.insights ?? []).map((insight) => (
                    <article key={insight.title} className={`rounded-xl border p-3 ${insightTones[insight.tone] ?? insightTones.sky}`}>
                        <h3 className="text-sm font-semibold">{insight.title}</h3>
                        <p className="mt-1 text-xs opacity-80">{insight.body}</p>
                    </article>
                ))}
            </div>
        </div>
    );

    return (
        <div className="space-y-4">
            {!maximized && <StockKpiGrid kpis={dashboard.kpis} />}
            <ResizableSplit
                storageKey={splitStorageKey}
                maximized={maximized}
                onMaximizedChange={setMaximized}
                left={children}
                right={charts}
            />
        </div>
    );
}
