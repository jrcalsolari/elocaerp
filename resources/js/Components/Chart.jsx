import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { chartColors, highchartsTheme } from '@/config/cockpitTheme';
import { useIsDark } from '@/contexts/ThemeContext';
import { formatMoney } from '@/utils/money';
import { useMemo } from 'react';

const NAMED_COLORS = {
    blue: '#3b82f6',
    indigo: '#6366f1',
    green: '#16a34a',
    emerald: '#10b981',
    red: '#dc2626',
    rose: '#f43f5e',
    amber: '#d97706',
    purple: '#9333ea',
    violet: '#8b5cf6',
};

function numericValue(value) {
    if (Array.isArray(value) || (value != null && typeof value === 'object')) {
        return 0;
    }

    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : 0;
}

function colorAt(index, explicit) {
    if (typeof explicit === 'string' && NAMED_COLORS[explicit]) {
        return NAMED_COLORS[explicit];
    }

    if (typeof explicit === 'string' && explicit.startsWith('#')) {
        return explicit;
    }

    return chartColors[index % chartColors.length];
}

function formatChartValue(value, format = 'number') {
    if (format === 'currency') {
        return formatMoney(value);
    }

    return new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 }).format(numericValue(value));
}

function pointsFromHighchartsData(data, baseLabel, startIndex) {
    if (!Array.isArray(data) || data.length === 0) {
        return [{ label: baseLabel, value: 0, color: colorAt(startIndex) }];
    }

    return data.map((point, index) => {
        const color = colorAt(startIndex + index);

        if (typeof point === 'number' || typeof point === 'string') {
            return {
                label: data.length === 1 ? baseLabel : `${baseLabel} ${index + 1}`,
                value: numericValue(point),
                color,
            };
        }

        if (Array.isArray(point)) {
            return {
                label: String(point[0] ?? `${baseLabel} ${index + 1}`),
                value: numericValue(point[1]),
                color,
            };
        }

        if (point && typeof point === 'object') {
            return {
                label: point.label ?? point.name ?? `${baseLabel} ${index + 1}`,
                value: numericValue(point.y ?? point.value ?? point[1]),
                color: colorAt(startIndex + index, point.color),
            };
        }

        return { label: `${baseLabel} ${index + 1}`, value: 0, color };
    });
}

export function normalizeSeries(series) {
    if (!Array.isArray(series)) {
        return [];
    }

    if (series.length === 0) {
        return [];
    }

    if (typeof series[0] === 'number') {
        return series.map((value, index) => ({
            label: `M${index + 1}`,
            value: numericValue(value),
            color: colorAt(index),
        }));
    }

    const expanded = [];

    series.forEach((item, index) => {
        if (item == null || typeof item !== 'object') {
            return;
        }

        const baseLabel = item.label ?? item.name ?? `Série ${index + 1}`;

        if (Array.isArray(item.data)) {
            expanded.push(...pointsFromHighchartsData(item.data, baseLabel, expanded.length));

            return;
        }

        expanded.push({
            label: baseLabel,
            value: numericValue(item.value ?? item.y ?? item.data),
            color: colorAt(index, item.color),
        });
    });

    return expanded;
}

export function resolveChartType(chartType) {
    if (chartType === 'area' || chartType === 'areaspline') {
        return 'line';
    }

    if (chartType === 'column') {
        return 'bar';
    }

    if (chartType === 'donut' || chartType === 'doughnut') {
        return 'pie';
    }

    if (chartType === 'pie' || chartType === 'bar' || chartType === 'line') {
        return chartType;
    }

    return 'bar';
}

function plotItemsForType(chartType, items) {
    if (chartType === 'line') {
        return items;
    }

    return items.filter((item) => item.value > 0);
}

function ChartShell({ title, height, headerActions, children }) {
    const showHeader = Boolean(title) || headerActions != null;

    return (
        <div className="flex h-full min-h-[20rem] flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-lg ring-1 ring-gray-950/5 dark:border-gray-800 dark:bg-gray-900 dark:ring-white/5">
            {showHeader ? (
                <div className="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-2.5 dark:border-gray-800">
                    {title ? (
                        <h3 className="min-w-0 truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h3>
                    ) : (
                        <span className="min-w-0 flex-1" />
                    )}
                    {headerActions ? (
                        <div className="shrink-0 [&_button]:px-2.5 [&_button]:py-1 [&_button]:text-xs">
                            {headerActions}
                        </div>
                    ) : null}
                </div>
            ) : null}
            <div className="min-h-0 flex-1 p-2" style={{ minHeight: height }}>
                {children}
            </div>
        </div>
    );
}

function EmptyChart({ title, height, headerActions }) {
    return (
        <ChartShell title={title} height={height} headerActions={headerActions}>
            <div className="flex h-full flex-col items-center justify-center gap-1 text-center" style={{ height }}>
                <i className="fa-solid fa-chart-pie text-lg text-gray-400" aria-hidden />
                <p className="text-sm font-medium text-gray-700 dark:text-gray-200">Sem dados para exibir</p>
                <p className="text-xs text-gray-500 dark:text-gray-400">Os valores aparecem quando a API retornar registros.</p>
            </div>
        </ChartShell>
    );
}

function LoadingChart({ title, height, headerActions }) {
    return (
        <ChartShell title={title} height={height} headerActions={headerActions}>
            <div className="flex h-full items-end justify-around gap-3 px-6 pb-6" style={{ height }}>
                {[40, 70, 55, 85, 48].map((size, index) => (
                    <div
                        key={index}
                        className="w-full animate-pulse rounded-t-md bg-indigo-100 dark:bg-indigo-950/60"
                        style={{ height: `${size}%` }}
                    />
                ))}
            </div>
        </ChartShell>
    );
}

function buildChartOptions({ chartType, items, format, height, isDark = false }) {
    const theme = highchartsTheme();
    const dataLabelStyle = {
        fontSize: '11px',
        fontWeight: '600',
        textOutline: 'none',
        color: theme.dataLabelColor ?? (isDark ? '#e5e7eb' : '#374151'),
    };
    const points = items.map((item) => ({
        name: item.label,
        y: item.value,
        color: item.color,
    }));
    const tooltipFormatter = function tooltipFormatter() {
        const point = this.point ?? this;
        const value = formatChartValue(point.y ?? this.y, format);
        const name = point.name ?? this.key ?? this.series?.name ?? '';
        const pct = typeof point.percentage === 'number' ? ` · ${point.percentage.toFixed(1)}%` : '';

        return `<span style="font-size:12px">${name}</span><br/><b>${value}</b>${pct}`;
    };
    const axisFormatter = function axisFormatter() {
        return formatChartValue(this.value, format);
    };
    const dataLabelFormatter = function dataLabelFormatter() {
        if (!this.y) {
            return null;
        }

        return formatChartValue(this.y, format);
    };

    const base = {
        ...theme,
        chart: {
            ...theme.chart,
            height,
            spacing: chartType === 'pie' ? [20, 28, 12, 28] : [12, 12, 8, 8],
        },
        title: { ...theme.title, text: null },
        credits: { enabled: false },
        colors: chartColors,
        tooltip: {
            ...theme.tooltip,
            useHTML: true,
            formatter: tooltipFormatter,
        },
    };

    if (chartType === 'pie') {
        const fewSlices = items.length <= 2;

        return {
            ...base,
            chart: { ...base.chart, type: 'pie' },
            legend: {
                ...theme.legend,
                enabled: items.length > 1,
                align: 'center',
                verticalAlign: 'bottom',
                layout: 'horizontal',
                itemMarginBottom: 4,
                padding: 8,
            },
            plotOptions: {
                pie: {
                    innerSize: '62%',
                    borderWidth: 0,
                    allowPointSelect: true,
                    cursor: 'pointer',
                    showInLegend: items.length > 1,
                    dataLabels: {
                        enabled: true,
                        distance: fewSlices ? 8 : 18,
                        connectorWidth: fewSlices ? 0 : 1,
                        connectorPadding: 6,
                        connectorColor: theme.connectorColor,
                        crop: false,
                        overflow: 'allow',
                        style: dataLabelStyle,
                        formatter() {
                            if (!this.y) {
                                return null;
                            }

                            return `${this.point.name}<br/>${formatChartValue(this.y, format)}`;
                        },
                    },
                },
            },
            series: [{ type: 'pie', name: 'Total', data: points }],
        };
    }

    const cartesianType = chartType === 'line'
        ? 'areaspline'
        : (items.length > 6 ? 'bar' : 'column');

    return {
        ...base,
        chart: { ...base.chart, type: cartesianType },
        xAxis: {
            ...theme.xAxis,
            categories: items.map((item) => item.label),
            title: { text: null },
        },
        yAxis: {
            ...theme.yAxis,
            title: { text: null },
            labels: {
                ...theme.yAxis.labels,
                formatter: axisFormatter,
            },
        },
        legend: { enabled: false },
        plotOptions: {
            column: {
                borderRadius: 6,
                groupPadding: 0.18,
                pointPadding: 0.08,
                maxPointWidth: 56,
                dataLabels: {
                    enabled: items.length <= 8,
                    formatter: dataLabelFormatter,
                    style: dataLabelStyle,
                },
            },
            bar: {
                borderRadius: 6,
                groupPadding: 0.12,
                pointPadding: 0.08,
                dataLabels: {
                    enabled: true,
                    formatter: dataLabelFormatter,
                    style: dataLabelStyle,
                },
            },
            areaspline: {
                fillOpacity: 0.16,
                lineWidth: 2.5,
                marker: { enabled: items.length < 12, radius: 4 },
            },
            series: { animation: { duration: 700 } },
        },
        series: [{
            type: cartesianType,
            name: 'Valor',
            colorByPoint: cartesianType !== 'areaspline',
            data: points,
        }],
    };
}

/**
 * Séries múltiplas sobre as mesmas categorias (ex.: entradas e saídas por mês).
 *
 * @param {string[]} categories
 * @param {Array<{ label?: string, name?: string, data?: unknown[], color?: string }>} series
 * @returns {Array<{ label: string, values: number[], color: string }>|null}
 */
export function normalizeMultiSeries(categories, series) {
    if (!Array.isArray(categories) || categories.length === 0 || !Array.isArray(series) || series.length === 0) {
        return null;
    }

    if (!series.every((item) => item && typeof item === 'object' && Array.isArray(item.data))) {
        return null;
    }

    return series.map((item, index) => ({
        label: String(item.label ?? item.name ?? `Série ${index + 1}`),
        values: categories.map((_, position) => {
            const point = item.data[position];

            return numericValue(point && typeof point === 'object' ? (point.y ?? point.value) : point);
        }),
        color: colorAt(index, item.color),
    }));
}

function buildMultiSeriesOptions({ chartType, categories, groups, format, height }) {
    const theme = highchartsTheme();
    const cartesianType = chartType === 'line' ? 'spline' : 'column';

    return {
        ...theme,
        chart: { ...theme.chart, type: cartesianType, height, spacing: [12, 12, 8, 8] },
        title: { ...theme.title, text: null },
        credits: { enabled: false },
        colors: groups.map((group) => group.color),
        xAxis: { ...theme.xAxis, categories, title: { text: null } },
        yAxis: {
            ...theme.yAxis,
            title: { text: null },
            labels: {
                ...theme.yAxis.labels,
                formatter() {
                    return formatChartValue(this.value, format);
                },
            },
        },
        legend: { ...theme.legend, enabled: true, align: 'center', verticalAlign: 'bottom' },
        tooltip: {
            ...theme.tooltip,
            shared: true,
            useHTML: true,
            formatter() {
                const rows = (this.points ?? []).map((point) => (
                    `<span style="color:${point.color}">●</span> ${point.series.name}: <b>${formatChartValue(point.y, format)}</b>`
                ));

                return `<span style="font-size:12px">${this.x ?? this.key ?? ''}</span><br/>${rows.join('<br/>')}`;
            },
        },
        plotOptions: {
            column: { borderRadius: 4, groupPadding: 0.16, pointPadding: 0.06, maxPointWidth: 40 },
            spline: { lineWidth: 2.5, marker: { enabled: categories.length < 16, radius: 3 } },
            series: { animation: { duration: 700 } },
        },
        series: groups.map((group) => ({ type: cartesianType, name: group.label, color: group.color, data: group.values })),
    };
}

/**
 * Gráfico do kit (Highcharts).
 *
 * - Série única: `series=[{ label, value }]` — bar só plota valores positivos; use line para saldos negativos.
 * - Várias séries nas mesmas categorias: `categories={['jan', 'fev']}` e
 *   `series=[{ label: 'Entradas', data: [10, 20] }, { label: 'Saídas', data: [5, 8] }]`
 *   (chartType bar → colunas agrupadas, line → linhas; aceita valores negativos).
 *
 * @param {{ chartType?: 'bar'|'line'|'pie', title?: string, series?: Array<object>, categories?: string[],
 *   format?: 'number'|'currency', height?: number, loading?: boolean, headerActions?: import('react').ReactNode }} props
 */
export function Chart({
    chartType = 'bar',
    title,
    series = [],
    categories = null,
    format = 'number',
    height = 320,
    loading = false,
    headerActions = null,
}) {
    const isDark = useIsDark();
    const resolvedType = resolveChartType(chartType);
    const groups = resolvedType === 'pie' ? null : normalizeMultiSeries(categories, series);
    const items = groups ? [] : plotItemsForType(resolvedType, normalizeSeries(series));
    const dataKey = JSON.stringify(groups ?? items);
    const categoriesKey = JSON.stringify(categories ?? []);
    const hasValues = groups
        ? groups.some((group) => group.values.some((value) => value !== 0))
        : items.some((item) => (resolvedType === 'line' ? item.value !== 0 : item.value > 0));
    const chartHeight = resolvedType === 'pie' ? Math.max(height, 360) : height;
    const options = useMemo(
        () => (groups
            ? buildMultiSeriesOptions({
                chartType: resolvedType,
                categories: JSON.parse(categoriesKey).map(String),
                groups: JSON.parse(dataKey),
                format,
                height: chartHeight,
            })
            : buildChartOptions({
                chartType: resolvedType,
                items: JSON.parse(dataKey),
                format,
                height: chartHeight,
                isDark,
            })),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [resolvedType, format, chartHeight, dataKey, categoriesKey, isDark, Boolean(groups)],
    );

    if (loading) {
        return <LoadingChart title={title} height={chartHeight} headerActions={headerActions} />;
    }

    if ((!groups && items.length === 0) || !hasValues) {
        return <EmptyChart title={title} height={chartHeight} headerActions={headerActions} />;
    }

    return (
        <ChartShell title={title} height={chartHeight} headerActions={headerActions}>
            <HighchartsChart options={options} className="h-full w-full" />
        </ChartShell>
    );
}

export default Chart;
