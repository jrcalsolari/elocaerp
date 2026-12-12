import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { highchartsTheme } from '@/config/cockpitTheme';
import { formatMoney } from '@/utils/money';
import { useMemo } from 'react';

function compactNumber(value) {
    const abs = Math.abs(value);

    if (abs >= 1_000_000) {
        return `${(value / 1_000_000).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} mi`;
    }

    if (abs >= 1_000) {
        return `${(value / 1_000).toLocaleString('pt-BR', { maximumFractionDigits: 0 })} mil`;
    }

    return value.toLocaleString('pt-BR', { maximumFractionDigits: 0 });
}

function moneyTooltip() {
    return {
        shared: true,
        pointFormatter() {
            return `<span style="color:${this.color}">●</span> ${this.series.name}: <b>${formatMoney(this.y)}</b><br/>`;
        },
    };
}

function baseOptions(height) {
    const theme = highchartsTheme();

    return {
        ...theme,
        chart: {
            ...theme.chart,
            backgroundColor: 'transparent',
            height,
            spacing: [8, 8, 8, 8],
        },
        title: { text: null },
        credits: { enabled: false },
        legend: {
            ...theme.legend,
            align: 'center',
            verticalAlign: 'top',
        },
        yAxis: {
            ...theme.yAxis,
            title: { text: null },
            labels: {
                ...theme.yAxis.labels,
                formatter() {
                    return compactNumber(this.value);
                },
            },
        },
        tooltip: {
            ...theme.tooltip,
            ...moneyTooltip(),
        },
    };
}

export function DailyBalanceChart({ daily }) {
    const options = useMemo(() => {
        const theme = baseOptions(250);

        return {
            ...theme,
            xAxis: {
                ...theme.xAxis,
                categories: daily?.categories ?? [],
                tickInterval: Math.max(1, Math.ceil((daily?.categories?.length ?? 1) / 6)),
            },
            plotOptions: {
                areaspline: {
                    fillColor: {
                        linearGradient: { x1: 0, y1: 0, x2: 0, y2: 1 },
                        stops: [
                            [0, 'rgba(59, 130, 246, 0.28)'],
                            [1, 'rgba(59, 130, 246, 0.02)'],
                        ],
                    },
                    marker: { enabled: false, radius: 3 },
                    lineWidth: 2,
                },
                spline: {
                    marker: { enabled: false },
                    lineWidth: 1.5,
                },
            },
            series: [
                { type: 'areaspline', name: 'Saldo', data: daily?.balance ?? [], color: '#3b82f6' },
                { type: 'spline', name: 'Entradas', data: daily?.inflow ?? [], color: '#22c55e' },
                { type: 'spline', name: 'Saídas', data: daily?.outflow ?? [], color: '#f43f5e' },
            ],
        };
    }, [daily]);

    return <HighchartsChart options={options} />;
}

export function WeeklyFlowChart({ weekly }) {
    const options = useMemo(() => {
        const theme = baseOptions(250);
        const categories = (weekly?.categories ?? []).map((label, index) => (
            weekly?.ranges?.[index] ? `${label}<br/><span style="font-size:10px">${weekly.ranges[index]}</span>` : label
        ));

        return {
            ...theme,
            xAxis: {
                ...theme.xAxis,
                categories,
                labels: {
                    ...theme.xAxis?.labels,
                    useHTML: true,
                },
            },
            plotOptions: {
                column: {
                    borderWidth: 0,
                    borderRadius: 4,
                    groupPadding: 0.16,
                    pointPadding: 0.06,
                },
            },
            series: [
                { type: 'column', name: 'Entradas', data: weekly?.inflow ?? [], color: '#22c55e' },
                { type: 'column', name: 'Saídas', data: weekly?.outflow ?? [], color: '#fb7185' },
            ],
        };
    }, [weekly]);

    return <HighchartsChart options={options} />;
}

export function ProjectionChart({ projection }) {
    const options = useMemo(() => {
        const theme = baseOptions(250);
        const low = projection?.low ?? [];
        const high = projection?.high ?? [];

        return {
            ...theme,
            xAxis: {
                ...theme.xAxis,
                categories: projection?.categories ?? [],
                tickInterval: 7,
            },
            plotOptions: {
                arearange: {
                    lineWidth: 0,
                    marker: { enabled: false },
                    enableMouseTracking: false,
                },
                line: {
                    marker: { enabled: false },
                },
            },
            series: [
                {
                    type: 'arearange',
                    name: 'Faixa de variação',
                    data: low.map((value, index) => [value, high[index]]),
                    color: 'rgba(59, 130, 246, 0.18)',
                },
                {
                    type: 'line',
                    name: 'Saldo projetado',
                    data: projection?.balance ?? [],
                    color: '#3b82f6',
                    dashStyle: 'ShortDash',
                    lineWidth: 2,
                },
                {
                    type: 'line',
                    name: 'Limite de alerta',
                    data: (projection?.categories ?? []).map(() => projection?.alert ?? 0),
                    color: '#ef4444',
                    dashStyle: 'Dash',
                    lineWidth: 1.5,
                },
            ],
        };
    }, [projection]);

    return <HighchartsChart options={options} />;
}
