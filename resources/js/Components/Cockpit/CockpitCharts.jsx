import CockpitChartPanel from '@/Components/Cockpit/CockpitChartPanel';

export default function CockpitCharts({ charts = [] }) {
    if (!charts.length) {
        return null;
    }

    const gridClass = charts.some((chart) => chart.colSpan === 2)
        ? 'grid gap-4 lg:grid-cols-3'
        : 'grid gap-4 lg:grid-cols-2';

    return (
        <div className={gridClass}>
            {charts.map((chart) => (
                <CockpitChartPanel key={chart.id} chart={chart} />
            ))}
        </div>
    );
}
