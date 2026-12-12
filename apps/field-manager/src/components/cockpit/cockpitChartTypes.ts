export type CockpitChartSeries = {
  name?: string;
  data?: Array<number | { name?: string; y?: number }>;
  colorByPoint?: boolean;
};

export type CockpitChartModel = {
  id: string;
  type?: string;
  title: string;
  categories?: string[];
  series?: CockpitChartSeries[];
  height?: number;
  emptyMessage?: string;
  value?: number;
  valuePrefix?: string;
  subtitle?: string;
};

export type ParsedPointSeries = {
  name: string;
  values: number[];
};

export type ParsedNameValue = { name: string; value: number };

export function parseCategorySeries(chart: CockpitChartModel): ParsedPointSeries[] {
  const series = chart.series ?? [];
  return series.map((row, index) => {
    const data = row.data ?? [];
    const values =
      typeof data[0] === 'number'
        ? data.map((v) => Number(v))
        : (data as { y?: number }[]).map((point) => Number(point.y ?? 0));
    return { name: row.name ?? `Série ${index + 1}`, values };
  });
}

export function parseDonutSeries(chart: CockpitChartModel): ParsedNameValue[] {
  const data = chart.series?.[0]?.data ?? [];
  if (data.length === 0) {
    return [];
  }
  if (typeof data[0] === 'number') {
    return (chart.categories ?? []).map((name, index) => ({
      name,
      value: Number(data[index] ?? 0),
    }));
  }
  return (data as { name?: string; y?: number }[]).map((point) => ({
    name: point.name ?? '—',
    value: Number(point.y ?? 0),
  }));
}

export function chartHasData(chart: CockpitChartModel): boolean {
  if (chart.type === 'gauge') {
    return chart.value != null;
  }
  if (chart.type === 'donut') {
    return parseDonutSeries(chart).some((row) => row.value > 0);
  }
  const parsed = parseCategorySeries(chart);
  return parsed.some((series) => series.values.some((value) => value > 0));
}
