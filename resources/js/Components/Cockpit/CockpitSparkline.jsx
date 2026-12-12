import HighchartsChart from '@/Components/Charts/HighchartsChart';
import { useMemo } from 'react';

export default function CockpitSparkline({ data = [], color = '#6366f1', height = 36, className = '' }) {
    const seriesKey = (data ?? []).join('|');

    const options = useMemo(() => {
        const points = seriesKey === '' ? [] : seriesKey.split('|').map((value) => Number(value) || 0);
        const max = Math.max(...points, 1);
        const min = Math.min(...points, 0);

        return {
            chart: {
                type: 'area',
                backgroundColor: 'transparent',
                animation: false,
                height,
                width: 88,
                spacing: [0, 0, 0, 0],
                margin: [2, 0, 2, 0],
            },
            title: { text: null },
            credits: { enabled: false },
            legend: { enabled: false },
            tooltip: { enabled: false },
            xAxis: { visible: false },
            yAxis: {
                visible: false,
                min,
                max,
                startOnTick: false,
                endOnTick: false,
            },
            plotOptions: {
                series: {
                    animation: false,
                    enableMouseTracking: false,
                    states: { hover: { enabled: false }, inactive: { opacity: 1 } },
                },
                area: {
                    lineWidth: 2,
                    marker: { enabled: false },
                    fillOpacity: 0.15,
                },
            },
            series: [{ data: points, color }],
        };
    }, [color, height, seriesKey]);

    if ((data ?? []).length < 2) {
        return null;
    }

    return (
        <div className={`pointer-events-none w-[88px] shrink-0 overflow-visible ${className}`} style={{ height }} aria-hidden>
            <HighchartsChart options={options} />
        </div>
    );
}
