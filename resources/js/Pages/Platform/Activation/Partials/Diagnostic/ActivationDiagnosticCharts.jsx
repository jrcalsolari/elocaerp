import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { chartColors, highchartsTheme } from '@/config/cockpitTheme';
import { useTheme } from '@/contexts/ThemeContext';
import { useMemo } from 'react';

function formatMoneyBr(value) {
    return Number(value ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function formatCountBr(value) {
    return Number(value ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 0 });
}

function moneyTooltipFormatter() {
    const label = this.key ?? this.point?.name ?? '';

    return `<span style="font-size:11px;opacity:0.85">${label}</span><br/><b>${formatMoneyBr(this.y)}</b>`;
}

function countTooltipFormatter() {
    const label = this.key ?? this.point?.name ?? '';

    return `<span style="font-size:11px;opacity:0.85">${label}</span><br/><b>${formatCountBr(this.y)}</b>`;
}

export function ActivationDiagnosticChartPanel({ title, subtitle, children, className = '' }) {
    return (
        <section
            className={`rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/50 dark:border-slate-800 dark:bg-slate-900/80 dark:shadow-none ${className}`}
        >
            {title && <h4 className="text-sm font-semibold text-slate-900 dark:text-white">{title}</h4>}
            {subtitle && <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{subtitle}</p>}
            <div className="mt-3 min-h-[240px] w-full">{children}</div>
        </section>
    );
}

function useThemedBase(height = 260) {
    const { isDark } = useTheme();

    return useMemo(() => {
        const theme = highchartsTheme();

        return {
            theme,
            isDark,
            base: {
                ...theme,
                chart: { ...theme.chart, backgroundColor: 'transparent', height },
                title: { text: null },
                credits: { enabled: false },
            },
        };
    }, [height, isDark]);
}

export function DiagnosticDonutChart({
    categories = [],
    data = [],
    title,
    subtitle = 'Distribuição no lote',
    valueType = 'count',
}) {
    const { base, theme } = useThemedBase(280);
    const hasData = (data ?? []).some((v) => Number(v) > 0);

    const options = useMemo(() => {
        const points = categories.map((name, index) => ({
            name,
            y: Number(data[index] ?? 0),
            color: chartColors[index % chartColors.length],
        }));

        return {
            ...base,
            tooltip: {
                ...theme.tooltip,
                formatter: valueType === 'money' ? moneyTooltipFormatter : countTooltipFormatter,
            },
            plotOptions: {
                ...theme.plotOptions,
                pie: {
                    allowPointSelect: true,
                    cursor: 'pointer',
                    borderWidth: 0,
                    innerSize: '56%',
                    dataLabels: {
                        enabled: true,
                        format: '<b>{point.name}</b><br>{point.percentage:.1f}%',
                        style: { fontSize: '10px', fontWeight: '500', textOutline: 'none' },
                        distance: 14,
                    },
                    showInLegend: false,
                },
            },
            series: [{ type: 'pie', name: title ?? 'Série', data: points }],
        };
    }, [base, categories, data, theme, title, valueType]);

    if (!hasData) {
        return (
            <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
                <p className="py-16 text-center text-sm text-slate-500">Sem dados no lote.</p>
            </ActivationDiagnosticChartPanel>
        );
    }

    return (
        <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
            <HighchartsChart options={options} className="h-[280px] w-full" />
        </ActivationDiagnosticChartPanel>
    );
}

export function DiagnosticColumnChart({
    categories = [],
    data = [],
    title,
    subtitle,
    valueType = 'count',
    color = chartColors[0],
    colorByPoint = true,
}) {
    const { base, theme } = useThemedBase(280);
    const hasData = (data ?? []).some((v) => Number(v) > 0);

    const options = useMemo(() => {
        const seriesData = colorByPoint
            ? categories.map((cat, index) => ({
                  name: cat,
                  y: Number(data[index] ?? 0),
                  color: chartColors[index % chartColors.length],
              }))
            : (data ?? []).map((y) => Number(y));

        return {
            ...base,
            xAxis: { ...theme.xAxis, categories, crosshair: true },
            yAxis: {
                ...theme.yAxis,
                title: { text: null },
                min: 0,
                labels: {
                    ...theme.yAxis.labels,
                    formatter() {
                        return valueType === 'money'
                            ? formatMoneyBr(this.value).replace('R$', 'R$ ')
                            : formatCountBr(this.value);
                    },
                },
            },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter: valueType === 'money' ? moneyTooltipFormatter : countTooltipFormatter,
            },
            plotOptions: {
                ...theme.plotOptions,
                column: {
                    borderRadius: 6,
                    borderWidth: 0,
                    pointPadding: 0.12,
                    groupPadding: 0.14,
                },
            },
            series: [
                {
                    type: 'column',
                    name: title ?? '',
                    data: seriesData,
                    color: colorByPoint ? undefined : color,
                    colorByPoint,
                },
            ],
        };
    }, [base, categories, color, colorByPoint, data, theme, title, valueType]);

    if (!hasData) {
        return (
            <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
                <p className="py-16 text-center text-sm text-slate-500">Sem dados no lote.</p>
            </ActivationDiagnosticChartPanel>
        );
    }

    return (
        <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
            <HighchartsChart options={options} className="h-[280px] w-full" />
        </ActivationDiagnosticChartPanel>
    );
}

export function DiagnosticBarChart({
    categories = [],
    data = [],
    title,
    subtitle,
    valueType = 'money',
}) {
    const { base, theme } = useThemedBase(Math.max(260, categories.length * 28));
    const hasData = (data ?? []).some((v) => Number(v) > 0);

    const options = useMemo(() => {
        const seriesData = categories.map((cat, index) => ({
            name: cat,
            y: Number(data[index] ?? 0),
            color: chartColors[index % chartColors.length],
        }));

        return {
            ...base,
            chart: { ...base.chart, type: 'bar' },
            xAxis: {
                ...theme.xAxis,
                categories,
                labels: { ...theme.xAxis.labels, style: { fontSize: '10px' } },
            },
            yAxis: {
                ...theme.yAxis,
                title: { text: null },
                min: 0,
                labels: {
                    ...theme.yAxis.labels,
                    formatter() {
                        return valueType === 'money' ? formatMoneyBr(this.value) : formatCountBr(this.value);
                    },
                },
            },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter: valueType === 'money' ? moneyTooltipFormatter : countTooltipFormatter,
            },
            plotOptions: {
                ...theme.plotOptions,
                bar: { borderRadius: 4, borderWidth: 0, pointPadding: 0.1, groupPadding: 0.12 },
            },
            series: [{ type: 'bar', name: title ?? '', data: seriesData, colorByPoint: true }],
        };
    }, [base, categories, data, theme, title, valueType]);

    if (!hasData) {
        return (
            <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
                <p className="py-16 text-center text-sm text-slate-500">Sem dados no lote.</p>
            </ActivationDiagnosticChartPanel>
        );
    }

    return (
        <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
            <HighchartsChart options={options} className="min-h-[260px] w-full" />
        </ActivationDiagnosticChartPanel>
    );
}

/** Composição de valores — columnrange em estilo waterfall (igual DRE). */
export function DiagnosticCompositionChart({ categories = [], data = [], title, subtitle }) {
    const { base, theme } = useThemedBase(300);
    const hasData = (data ?? []).some((v) => Number(v) !== 0);

    const options = useMemo(() => {
        let running = 0;
        const points = categories.map((label, index) => {
            const amount = Number(data[index] ?? 0);
            const low = running;
            running += amount;
            const high = running;

            return {
                low: Math.min(low, high),
                high: Math.max(low, high),
                amount,
                color: amount < 0 ? '#fb7185' : chartColors[index % chartColors.length],
            };
        });

        return {
            ...base,
            chart: { ...base.chart, type: 'columnrange', height: 300 },
            xAxis: { ...theme.xAxis, categories },
            yAxis: {
                ...theme.yAxis,
                title: { text: null },
                labels: {
                    ...theme.yAxis.labels,
                    formatter() {
                        return formatMoneyBr(this.value);
                    },
                },
            },
            legend: { enabled: false },
            tooltip: {
                ...theme.tooltip,
                formatter() {
                    const amount = Number(this.point?.amount ?? 0);
                    const formatted = formatMoneyBr(Math.abs(amount));

                    return `<span style="font-size:11px;opacity:0.85">${this.key}</span><br/><b>${amount < 0 ? `−${formatted}` : formatted}</b>`;
                },
            },
            plotOptions: {
                columnrange: {
                    borderWidth: 0,
                    borderRadius: 5,
                    pointPadding: 0.18,
                },
            },
            series: [{ name: title ?? 'Composição', data: points }],
        };
    }, [base, categories, data, theme, title]);

    if (!hasData) {
        return (
            <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
                <p className="py-16 text-center text-sm text-slate-500">Sem dados de composição no lote.</p>
            </ActivationDiagnosticChartPanel>
        );
    }

    return (
        <ActivationDiagnosticChartPanel title={title} subtitle={subtitle ?? 'Soma acumulada dos componentes (valores do XML)'}>
            <HighchartsChart options={options} className="h-[300px] w-full" />
        </ActivationDiagnosticChartPanel>
    );
}

const SEVERITY_COLORS = ['#f87171', '#fbbf24', '#60a5fa', '#94a3b8'];

export function DiagnosticSeverityChart({ categories = [], data = [], title, subtitle }) {
    const { base, theme } = useThemedBase(260);
    const hasData = (data ?? []).some((v) => Number(v) > 0);

    const options = useMemo(() => {
        const seriesData = categories.map((cat, index) => ({
            name: cat,
            y: Number(data[index] ?? 0),
            color: SEVERITY_COLORS[index % SEVERITY_COLORS.length],
        }));

        return {
            ...base,
            xAxis: { ...theme.xAxis, categories, crosshair: true },
            yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false },
            legend: { enabled: false },
            tooltip: { ...theme.tooltip, formatter: countTooltipFormatter },
            plotOptions: {
                ...theme.plotOptions,
                column: { borderRadius: 6, borderWidth: 0 },
            },
            series: [{ type: 'column', name: title ?? 'Achados', data: seriesData, colorByPoint: true }],
        };
    }, [base, categories, data, theme, title]);

    if (!hasData) {
        return null;
    }

    return (
        <ActivationDiagnosticChartPanel title={title} subtitle={subtitle}>
            <HighchartsChart options={options} className="h-[260px] w-full" />
        </ActivationDiagnosticChartPanel>
    );
}