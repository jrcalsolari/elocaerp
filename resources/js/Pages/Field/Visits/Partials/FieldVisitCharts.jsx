import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { useHighchartsTheme } from '@/hooks/useHighchartsTheme';
import { memo, useMemo } from 'react';

function Panel({ title, subtitle, children }) {
    return (
        <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <h3 className="text-sm font-semibold text-slate-900 dark:text-white">{title}</h3>
            <p className="mt-0.5 text-xs text-slate-400">{subtitle}</p>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function FieldVisitCharts({ charts = {} }) {
    const daily = charts.daily ?? { categories: [], scheduled: [] };
    const status = charts.status ?? [];
    const agenda = charts.agenda ?? [];
    const theme = useHighchartsTheme();

    const dailyOptions = useMemo(() => ({
        ...theme,
        chart: { ...theme.chart, type: 'areaspline', height: 220, backgroundColor: 'transparent' },
        title: { text: null },
        credits: { enabled: false },
        legend: { enabled: false },
        xAxis: { ...theme.xAxis, categories: daily.categories, tickInterval: 2 },
        yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false },
        plotOptions: {
            areaspline: {
                fillOpacity: 0.18,
                lineWidth: 2,
                marker: { enabled: false },
            },
        },
        tooltip: { shared: true },
        series: [{
            name: 'Agendadas',
            data: daily.scheduled,
            color: '#38bdf8',
        }],
    }), [daily, theme]);

    const agendaOptions = useMemo(() => ({
        ...theme,
        chart: { ...theme.chart, type: 'column', height: 220, backgroundColor: 'transparent' },
        title: { text: null },
        credits: { enabled: false },
        legend: { enabled: false },
        xAxis: { ...theme.xAxis, categories: agenda.map((item) => item.name) },
        yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false },
        plotOptions: { column: { borderRadius: 4 } },
        series: [{
            name: 'Visitas',
            data: agenda.map((item) => item.count),
            color: '#818cf8',
        }],
    }), [agenda, theme]);

    const statusOptions = useMemo(() => ({
        ...theme,
        chart: { ...theme.chart, type: 'bar', height: 220, backgroundColor: 'transparent' },
        title: { text: null },
        credits: { enabled: false },
        legend: { enabled: false },
        xAxis: { ...theme.xAxis, categories: status.map((item) => item.name), labels: { style: { fontSize: '11px' } } },
        yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false },
        plotOptions: { bar: { borderRadius: 4 } },
        series: [{
            name: 'Abertas',
            data: status.map((item) => item.count),
            color: '#34d399',
        }],
    }), [status, theme]);

    const hasDaily = (daily.scheduled ?? []).some((value) => Number(value) > 0);
    const hasAgenda = agenda.some((item) => Number(item.count) > 0);
    const hasStatus = status.some((item) => Number(item.count) > 0);

    if (!hasDaily && !hasAgenda && !hasStatus) {
        return null;
    }

    return (
        <div className="mb-4 grid gap-4 lg:grid-cols-3">
            {hasDaily && (
                <Panel title="Agendamentos" subtitle="Últimos 14 dias (filtros aplicados)">
                    <HighchartsChart options={dailyOptions} />
                </Panel>
            )}
            {hasAgenda && (
                <Panel title="Agenda aberta" subtitle="Distribuição por prazo">
                    <HighchartsChart options={agendaOptions} />
                </Panel>
            )}
            {hasStatus && (
                <Panel title="Situação" subtitle="Visitas não encerradas">
                    <HighchartsChart options={statusOptions} />
                </Panel>
            )}
        </div>
    );
}

export default memo(FieldVisitCharts);
