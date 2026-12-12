import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { highchartsTheme } from '@/config/cockpitTheme';
import { useTheme } from '@/contexts/ThemeContext';
import { useMemo } from 'react';

const baseOptions = {
    chart: {
        backgroundColor: 'transparent',
        animation: false,
        spacing: [0, 0, 0, 0],
        margin: [0, 0, 0, 0],
        style: { fontFamily: 'inherit' },
    },
    title: { text: null },
    credits: { enabled: false },
    legend: { enabled: false },
    tooltip: { enabled: false },
    plotOptions: {
        series: {
            animation: false,
            enableMouseTracking: false,
            states: {
                hover: { enabled: false },
                inactive: { opacity: 1 },
            },
        },
    },
};

function numbers(values) {
    return values.map((value) => Number(value) || 0);
}

function withOpacity(hex, opacity) {
    const normalized = String(hex).replace('#', '');
    const r = Number.parseInt(normalized.slice(0, 2), 16);
    const g = Number.parseInt(normalized.slice(2, 4), 16);
    const b = Number.parseInt(normalized.slice(4, 6), 16);

    return `rgba(${r}, ${g}, ${b}, ${opacity})`;
}

function sparkDisplay(values) {
    const points = numbers(values);
    const max = Math.max(...points, 1);
    const floor = max * 0.18;

    return points.map((value) => Math.max(value, floor));
}

function tooltipFormatter() {
    const value = Number(this.y ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 });

    return `<span style="font-size:11px">${this.key ?? ''}</span><br/><b>${value}</b>`;
}

export function SparkBars({ values = [], color = '#34d399' }) {
    const seriesKey = values.join('|');
    const count = values.length;
    const width = Math.max(count, 1) * 8;

    const options = useMemo(() => {
        const display = sparkDisplay(seriesKey ? seriesKey.split('|') : []);

        return {
            ...baseOptions,
            chart: {
                ...baseOptions.chart,
                type: 'column',
                width,
                height: 44,
            },
            xAxis: { visible: false, minPadding: 0, maxPadding: 0 },
            yAxis: {
                visible: false,
                min: 0,
                max: Math.max(...display, 1),
                startOnTick: false,
                endOnTick: false,
            },
            plotOptions: {
                ...baseOptions.plotOptions,
                column: {
                    pointWidth: 5,
                    pointPadding: 0,
                    groupPadding: 0,
                    borderWidth: 0,
                    borderRadius: 3,
                },
            },
            series: [{
                data: display.map((value, index) => ({
                    y: value,
                    color: withOpacity(color, 0.35 + ((index + 1) / display.length) * 0.65),
                })),
            }],
        };
    }, [color, seriesKey, width]);

    if (!count) {
        return null;
    }

    return (
        <div className="pointer-events-none h-11 shrink-0" style={{ width }} aria-hidden>
            <HighchartsChart options={options} className="h-11" />
        </div>
    );
}

const labelStyle = { color: '#94a3b8', fontSize: '10px', fontWeight: '400' };

function AreaLineChart({ values = [], categories = [], color = '#34d399', filled = true }) {
    const seriesKey = values.join('|');
    const categoryKey = categories.join('|');
    const count = values.length;

    const options = useMemo(() => {
        const theme = highchartsTheme();
        const points = seriesKey ? numbers(seriesKey.split('|')) : [];
        const labels = categoryKey ? categoryKey.split('|') : [];
        const tickPositions = labels.length
            ? [...new Set([0, Math.floor((labels.length - 1) / 2), labels.length - 1])]
            : undefined;

        return {
            ...theme,
            chart: {
                ...theme.chart,
                type: filled ? 'area' : 'line',
                backgroundColor: 'transparent',
                height: 168,
                spacing: [8, 4, 0, 0],
            },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter: tooltipFormatter,
            },
            xAxis: {
                ...theme.xAxis,
                categories: labels,
                lineWidth: 0,
                tickLength: 0,
                tickPositions,
                labels: {
                    enabled: labels.length > 0,
                    style: labelStyle,
                },
            },
            yAxis: {
                ...theme.yAxis,
                title: { text: null },
                min: 0,
                gridLineColor: theme.yAxis.gridLineColor,
                labels: {
                    style: labelStyle,
                    formatter() {
                        return Number(this.value).toLocaleString('pt-BR', { maximumFractionDigits: 0 });
                    },
                },
            },
            plotOptions: {
                ...theme.plotOptions,
                area: {
                    lineWidth: 2.5,
                    marker: { enabled: false },
                    fillColor: {
                        linearGradient: { x1: 0, y1: 0, x2: 0, y2: 1 },
                        stops: [
                            [0, withOpacity(color, 0.35)],
                            [1, withOpacity(color, 0.02)],
                        ],
                    },
                },
                line: {
                    lineWidth: 2.5,
                    marker: { enabled: false },
                },
            },
            series: [{
                data: points,
                color,
                name: '',
            }],
        };
    }, [categoryKey, color, filled, seriesKey]);

    if (count < 2) {
        return <div className="h-28" />;
    }

    return (
        <div className="h-[168px] w-full">
            <HighchartsChart options={options} className="h-[168px] w-full" />
        </div>
    );
}

function ColumnChart({ values = [], categories = [], color = '#60a5fa', colors = null }) {
    const { isDark } = useTheme();
    const seriesKey = values.join('|');
    const categoryKey = categories.join('|');
    const colorKey = colors?.join('|') ?? '';
    const lineColor = isDark ? '#1e293b' : '#f1f5f9';

    const options = useMemo(() => {
        const theme = highchartsTheme();
        const points = numbers(seriesKey ? seriesKey.split('|') : []);
        const labels = categoryKey ? categoryKey.split('|') : [];
        const palette = colorKey ? colorKey.split('|') : null;

        return {
            ...theme,
            chart: {
                ...theme.chart,
                type: 'column',
                backgroundColor: 'transparent',
                height: labels.length ? 168 : 140,
                spacing: [8, 4, 0, 0],
            },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter: tooltipFormatter,
            },
            xAxis: {
                ...theme.xAxis,
                categories: labels,
                lineWidth: 1,
                lineColor,
                tickLength: 0,
                labels: {
                    enabled: labels.length > 0,
                    style: labelStyle,
                },
            },
            yAxis: {
                ...theme.yAxis,
                title: { text: null },
                min: 0,
                labels: {
                    style: labelStyle,
                    formatter() {
                        return Number(this.value).toLocaleString('pt-BR', { maximumFractionDigits: 0 });
                    },
                },
            },
            plotOptions: {
                ...theme.plotOptions,
                column: {
                    pointPadding: 0.12,
                    groupPadding: 0.16,
                    borderWidth: 0,
                    borderRadius: 6,
                    maxPointWidth: 42,
                },
            },
            series: [{
                name: '',
                data: points.map((value, index) => ({
                    y: value,
                    color: palette?.[index] ?? color,
                })),
            }],
        };
    }, [categoryKey, color, colorKey, lineColor, seriesKey]);

    return (
        <div className={categories.length ? 'h-[168px]' : 'h-[140px]'}>
            <HighchartsChart options={options} className="h-full w-full" />
        </div>
    );
}

export function MiniChart({ chart }) {
    if (!chart?.series?.length) {
        return null;
    }

    if (chart.type === 'area') {
        return <AreaLineChart values={chart.series} categories={chart.categories} color={chart.color} />;
    }

    if (chart.type === 'line') {
        return <AreaLineChart values={chart.series} categories={chart.categories} color={chart.color} filled={false} />;
    }

    return (
        <ColumnChart
            values={chart.series}
            categories={chart.categories}
            color={chart.color}
            colors={chart.colors}
        />
    );
}
