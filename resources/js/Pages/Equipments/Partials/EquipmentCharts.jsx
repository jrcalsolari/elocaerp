import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { highchartsTheme } from '@/config/cockpitTheme';
import { useMemo } from 'react';

const seriesColors = {
    available: '#34d399',
    in_use: '#38bdf8',
    reserved: '#fbbf24',
    maintenance: '#fb7185',
    unavailable: '#94a3b8',
};

function heatColor(value) {
    if (value >= 80) {
        return 'bg-rose-500';
    }

    if (value >= 50) {
        return 'bg-amber-400';
    }

    if (value >= 20) {
        return 'bg-sky-400';
    }

    if (value > 0) {
        return 'bg-emerald-300';
    }

    return 'bg-slate-200 dark:bg-slate-700';
}

function Panel({ title, subtitle, children }) {
    return (
        <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <h3 className="text-sm font-semibold text-slate-900 dark:text-white">{title}</h3>
            <p className="mt-0.5 text-xs text-slate-400">{subtitle}</p>
            <div className="mt-3">{children}</div>
        </section>
    );
}

export default function EquipmentCharts({ charts = {} }) {
    const daily = charts.daily ?? { categories: [], available: [], in_use: [], reserved: [], maintenance: [] };
    const categories = charts.categories ?? [];
    const branches = charts.branches ?? [];
    const theme = highchartsTheme();

    const dailyOptions = useMemo(() => ({
        ...theme,
        chart: { ...theme.chart, type: 'areaspline', height: 220, backgroundColor: 'transparent' },
        title: { text: null },
        credits: { enabled: false },
        legend: { enabled: true, itemStyle: { fontSize: '11px', fontWeight: '500' } },
        xAxis: { ...theme.xAxis, categories: daily.categories, tickInterval: 4 },
        yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false },
        plotOptions: {
            areaspline: {
                fillOpacity: 0.18,
                lineWidth: 2,
                marker: { enabled: false },
            },
        },
        tooltip: { shared: true },
        series: [
            { name: 'Disponíveis', data: daily.available, color: seriesColors.available },
            { name: 'Em uso', data: daily.in_use, color: seriesColors.in_use },
            { name: 'Reservados', data: daily.reserved, color: seriesColors.reserved },
            { name: 'Manutenção', data: daily.maintenance, color: seriesColors.maintenance },
        ],
    }), [daily, theme]);

    const categoryOptions = useMemo(() => ({
        ...theme,
        chart: { ...theme.chart, type: 'column', height: 220, backgroundColor: 'transparent' },
        title: { text: null },
        credits: { enabled: false },
        legend: { enabled: true, itemStyle: { fontSize: '11px', fontWeight: '500' } },
        xAxis: { ...theme.xAxis, categories: categories.map((item) => item.name) },
        yAxis: { ...theme.yAxis, title: { text: null }, min: 0, allowDecimals: false, stackLabels: { enabled: false } },
        plotOptions: { column: { stacking: 'normal', borderRadius: 3 } },
        tooltip: { shared: true },
        series: [
            { name: 'Disponíveis', data: categories.map((item) => item.available), color: seriesColors.available },
            { name: 'Em uso', data: categories.map((item) => item.in_use), color: seriesColors.in_use },
            { name: 'Reservados', data: categories.map((item) => item.reserved), color: seriesColors.reserved },
            { name: 'Manutenção', data: categories.map((item) => item.maintenance), color: seriesColors.maintenance },
            { name: 'Indisponíveis', data: categories.map((item) => item.unavailable), color: seriesColors.unavailable },
        ],
    }), [categories, theme]);

    return (
        <div className="mb-4 grid gap-3 xl:grid-cols-3">
            <Panel title="Disponibilidade por dia" subtitle="Equipamentos livres, em uso, reservados e em manutenção nos últimos 30 dias.">
                <HighchartsChart options={dailyOptions} />
            </Panel>
            <Panel title="Disponibilidade por categoria" subtitle="Distribuição da frota por categoria e situação.">
                <HighchartsChart options={categoryOptions} />
            </Panel>
            <Panel title="Utilização por filial" subtitle="Percentual da frota comprometida em cada dia.">
                {branches.length === 0 ? (
                    <p className="py-8 text-center text-sm text-slate-400">Nenhuma filial com equipamentos.</p>
                ) : (
                    <div className="space-y-2">
                        {branches.map((branch) => (
                            <div key={branch.name} className="grid grid-cols-[5.5rem_1fr] items-center gap-2">
                                <p className="truncate text-xs text-slate-500">{branch.name}</p>
                                <div className="flex h-5 gap-px">
                                    {branch.days.map((value, index) => (
                                        <span
                                            key={`${branch.name}-${index}`}
                                            title={`${value}%`}
                                            className={`h-full min-w-0 flex-1 rounded-[2px] ${heatColor(value)}`}
                                        />
                                    ))}
                                </div>
                            </div>
                        ))}
                        <div className="flex items-center justify-end gap-2 pt-1 text-[10px] text-slate-400">
                            <span>0%</span>
                            <span className="h-2 w-16 rounded-full bg-gradient-to-r from-slate-200 via-sky-400 to-rose-500" />
                            <span>100%</span>
                        </div>
                    </div>
                )}
            </Panel>
        </div>
    );
}
