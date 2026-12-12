import Highcharts from 'highcharts/esm/highcharts.js';
import 'highcharts/esm/highcharts-more.js';
import 'highcharts/esm/modules/solid-gauge.js';
import { useEffect, useRef } from 'react';

export default function HighchartsChart({ options, className = '' }) {
    const containerRef = useRef(null);
    const chartRef = useRef(null);

    useEffect(() => {
        if (!containerRef.current) {
            return undefined;
        }

        const chart = Highcharts.chart(containerRef.current, options);
        chartRef.current = chart;

        let frame = 0;
        const observer = new ResizeObserver(() => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                chart.reflow();
            });
        });
        observer.observe(containerRef.current);

        return () => {
            cancelAnimationFrame(frame);
            observer.disconnect();
            chart.destroy();
            chartRef.current = null;
        };
    }, [options]);

    return <div ref={containerRef} className={className} />;
}
