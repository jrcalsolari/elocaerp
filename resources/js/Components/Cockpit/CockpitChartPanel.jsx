import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { highchartsTheme } from '@/config/cockpitTheme';
import { useIsDark } from '@/contexts/ThemeContext';
import { useMemo } from 'react';

const cardColors = ['#3b82f6', '#34d399', '#a78bfa', '#fb7185', '#38bdf8', '#fbbf24'];

function buildOptions(chart) {
    const theme = highchartsTheme();
    const height = chart.height ?? 320;
    const valuePrefix = chart.valuePrefix ?? (chart.type === 'gauge' ? '' : 'R$ ');

    const base = {
        ...theme,
        chart: {
            ...theme.chart,
            type: chart.type === 'donut' ? 'pie' : chart.type,
            backgroundColor: 'transparent',
            height,
        },
        title: { ...theme.title, text: null },
        colors: cardColors,
    };

    if (chart.type === 'pie' || chart.type === 'donut') {
        const series = chart.series?.[0] ?? {};
        return {
            ...base,
            tooltip: { ...theme.tooltip, pointFormat: '{point.name}: <b>{point.y}</b>' },
            plotOptions: {
                pie: {
                    innerSize: chart.type === 'donut' ? '58%' : undefined,
                    borderWidth: 0,
                    dataLabels: {
                        enabled: true,
                        style: {
                            fontSize: '11px',
                            fontWeight: '600',
                            textOutline: 'none',
                            color: theme.dataLabelColor,
                        },
                        connectorColor: theme.connectorColor,
                    },
                },
            },
            series: [{
                ...series,
                type: 'pie',
            }],
        };
    }

    if (chart.type === 'gauge') {
        const value = Number(chart.value ?? 0);
        return {
            ...base,
            chart: { ...base.chart, type: 'solidgauge' },
            pane: {
                center: ['50%', '72%'],
                size: '100%',
                startAngle: -90,
                endAngle: 90,
                background: {
                    innerRadius: '60%',
                    outerRadius: '100%',
                    shape: 'arc',
                    backgroundColor: 'transparent',
                },
            },
            yAxis: {
                min: 0,
                max: 100,
                lineWidth: 0,
                tickWidth: 0,
                minorTickInterval: null,
                labels: { enabled: false },
            },
            plotOptions: {
                solidgauge: {
                    dataLabels: {
                        enabled: true,
                        borderWidth: 0,
                        y: -18,
                        format: '<div style="text-align:center"><span style="font-size:22px;font-weight:700">{y}%</span></div>',
                        useHTML: true,
                    },
                },
            },
            series: [{
                name: chart.title,
                data: [value],
                dataLabels: { format: '{y}%' },
            }],
        };
    }

    return {
        ...base,
        xAxis: {
            ...theme.xAxis,
            categories: chart.categories ?? [],
            labels: {
                ...theme.xAxis.labels,
                style: { ...(theme.xAxis.labels?.style ?? {}), color: '#94a3b8', fontSize: '10px' },
            },
        },
        yAxis: {
            ...theme.yAxis,
            title: { ...theme.yAxis.title, text: chart.yAxisTitle ?? null },
            labels: {
                ...theme.yAxis.labels,
                style: { ...(theme.yAxis.labels?.style ?? {}), color: '#94a3b8', fontSize: '10px' },
                formatter() {
                    if (chart.type === 'areaspline' || chart.valuePrefix === '') {
                        return Number(this.value).toLocaleString('pt-BR');
                    }

                    return `${valuePrefix}${Number(this.value).toLocaleString('pt-BR')}`;
                },
            },
        },
        legend: { ...theme.legend, enabled: (chart.series?.length ?? 0) > 1 },
        tooltip: {
            ...theme.tooltip,
            shared: chart.type === 'column',
            valuePrefix,
            valueDecimals: chart.valueDecimals ?? 2,
        },
        plotOptions: {
            column: { borderRadius: 6, groupPadding: 0.12, borderWidth: 0 },
            bar: { borderRadius: 6, groupPadding: 0.08, borderWidth: 0 },
            areaspline: { fillOpacity: 0.28, lineWidth: 2.5, marker: { enabled: false } },
            area: { fillOpacity: 0.28, lineWidth: 2.5, marker: { enabled: false } },
            line: { lineWidth: 2.5, marker: { enabled: false } },
            series: { animation: { duration: 700 } },
        },
        series: chart.series ?? [],
    };
}

function hasChartData(chart) {
    if (chart.type === 'gauge') {
        return chart.value != null;
    }

    return (chart.series ?? []).some((series) =>
        (series.data ?? []).some((value) => {
            if (typeof value === 'object' && value !== null) {
                return Number(value.y ?? 0) !== 0;
            }

            return Number(value ?? 0) !== 0;
        }),
    );
}

export default function CockpitChartPanel({ chart }) {
    const isDark = useIsDark();
    const options = useMemo(() => buildOptions(chart), [chart, isDark]);
    const hasData = hasChartData(chart);
    const colSpan = chart.colSpan === 2 ? 'lg:col-span-2' : '';

    return (
        <div
            className={`overflow-hidden rounded-2xl border border-gray-200/80 bg-white shadow-lg ring-1 ring-gray-950/5 dark:border-gray-800 dark:bg-gray-900 dark:ring-white/5 ${colSpan}`}
        >
            <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                    {chart.title}
                </h4>
                {chart.subtitle && (
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {chart.subtitle}
                    </p>
                )}
            </div>
            <div className="p-3">
                {hasData || !chart.emptyMessage ? (
                    <HighchartsChart options={options} />
                ) : (
                    <div
                        className="flex flex-col items-center justify-center gap-1 text-sm text-gray-500"
                        style={{ height: chart.height ?? 320 }}
                    >
                        <p className="font-medium text-gray-700 dark:text-gray-200">{chart.title}</p>
                        <p>{chart.emptyMessage}</p>
                    </div>
                )}
            </div>
        </div>
    );
}
