import { useMemo, type ReactNode } from 'react';
import { Text, View, useWindowDimensions } from 'react-native';
import Svg, { Circle, G, Line, Path, Rect, Text as SvgText } from 'react-native-svg';
import { GlassListCard } from '../../../../field-shared/components/GlassListCard';
import { colors, radius, spacing, typography } from '../../../../field-shared/theme/tokens';
import { formatAxisNumber, formatBrl, shortenCategory } from './cockpitFormat';
import {
  type CockpitChartModel,
  chartHasData,
  parseCategorySeries,
  parseDonutSeries,
} from './cockpitChartTypes';

const SERIES_COLORS = [colors.primary, colors.success, '#8B5CF6', colors.warning, '#0EA5E9'];

type Props = {
  chart: CockpitChartModel;
  valueAsMoney?: boolean;
};

function ChartLegend({ labels, colors: palette }: { labels: string[]; colors: string[] }) {
  if (labels.length <= 1) {
    return null;
  }
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.sm }}>
      {labels.map((label, index) => (
        <View key={label} style={{ flexDirection: 'row', alignItems: 'center', gap: 6 }}>
          <View style={{ width: 10, height: 10, borderRadius: 2, backgroundColor: palette[index % palette.length] }} />
          <Text style={{ ...typography.caption, color: colors.textSecondary }}>{label}</Text>
        </View>
      ))}
    </View>
  );
}

function ColumnChartBody({
  width,
  height,
  categories,
  series,
  horizontal,
  valueAsMoney,
}: {
  width: number;
  height: number;
  categories: string[];
  series: { name: string; values: number[] }[];
  horizontal?: boolean;
  valueAsMoney?: boolean;
}) {
  const padding = { top: 12, right: 8, bottom: horizontal ? 12 : 36, left: horizontal ? 72 : 44 };
  const innerW = width - padding.left - padding.right;
  const innerH = height - padding.top - padding.bottom;
  const allValues = series.flatMap((s) => s.values);
  const max = Math.max(1, ...allValues);

  if (horizontal) {
    const rowH = innerH / Math.max(categories.length, 1);
    const barH = Math.min(18, rowH * 0.55);
    return (
      <Svg width={width} height={height}>
        {categories.map((cat, rowIndex) => {
          const value = series[0]?.values[rowIndex] ?? 0;
          const barW = (value / max) * innerW;
          const y = padding.top + rowIndex * rowH + (rowH - barH) / 2;
          return (
            <G key={`${cat}-${rowIndex}`}>
              <SvgText
                x={padding.left - 6}
                y={y + barH / 2 + 4}
                fontSize={10}
                fill={colors.textSecondary}
                textAnchor="end"
              >
                {shortenCategory(cat, 10)}
              </SvgText>
              <Rect x={padding.left} y={y} width={Math.max(value > 0 ? 4 : 0, barW)} height={barH} rx={4} fill={SERIES_COLORS[0]} />
              <SvgText x={padding.left + barW + 6} y={y + barH / 2 + 4} fontSize={10} fill={colors.text} fontWeight="600">
                {valueAsMoney ? formatBrl(value, true) : formatAxisNumber(value)}
              </SvgText>
            </G>
          );
        })}
      </Svg>
    );
  }

  const count = categories.length;
  const groupW = innerW / Math.max(count, 1);
  const seriesCount = series.length;
  const barW = Math.min(14, (groupW / seriesCount) * 0.75);

  return (
    <Svg width={width} height={height}>
      {[0, 0.25, 0.5, 0.75, 1].map((tick) => {
        const y = padding.top + innerH * (1 - tick);
        const value = max * tick;
        return (
          <G key={tick}>
            <Line x1={padding.left} y1={y} x2={padding.left + innerW} y2={y} stroke={colors.borderSubtle} strokeWidth={1} />
            <SvgText x={padding.left - 4} y={y + 3} fontSize={9} fill={colors.textMuted} textAnchor="end">
              {valueAsMoney ? formatAxisNumber(value) : formatAxisNumber(value)}
            </SvgText>
          </G>
        );
      })}
      {categories.map((cat, catIndex) => {
        const groupX = padding.left + catIndex * groupW + groupW / 2;
        return (
          <G key={`${cat}-${catIndex}`}>
            {series.map((s, sIndex) => {
              const value = s.values[catIndex] ?? 0;
              const barH = (value / max) * innerH;
              const x = groupX - (seriesCount * barW) / 2 + sIndex * barW;
              const y = padding.top + innerH - barH;
              return (
                <Rect
                  key={`${s.name}-${catIndex}`}
                  x={x}
                  y={y}
                  width={barW - 2}
                  height={Math.max(value > 0 ? 2 : 0, barH)}
                  rx={3}
                  fill={SERIES_COLORS[sIndex % SERIES_COLORS.length]}
                />
              );
            })}
            <SvgText
              x={groupX}
              y={height - 8}
              fontSize={9}
              fill={colors.textMuted}
              textAnchor="middle"
            >
              {shortenCategory(cat, 6)}
            </SvgText>
          </G>
        );
      })}
    </Svg>
  );
}

function AreaLineChartBody({
  width,
  height,
  categories,
  series,
  valueAsMoney,
}: {
  width: number;
  height: number;
  categories: string[];
  series: { name: string; values: number[] }[];
  valueAsMoney?: boolean;
}) {
  const padding = { top: 12, right: 8, bottom: 28, left: 44 };
  const innerW = width - padding.left - padding.right;
  const innerH = height - padding.top - padding.bottom;
  const allValues = series.flatMap((s) => s.values);
  const max = Math.max(1, ...allValues);
  const stepX = innerW / Math.max(categories.length - 1, 1);

  const buildPath = (values: number[], closed: boolean) => {
    const points = values.map((value, index) => {
      const x = padding.left + index * stepX;
      const y = padding.top + innerH - (value / max) * innerH;
      return { x, y };
    });
    if (points.length === 0) {
      return '';
    }
    let d = `M ${points[0].x} ${points[0].y}`;
    for (let i = 1; i < points.length; i += 1) {
      d += ` L ${points[i].x} ${points[i].y}`;
    }
    if (closed) {
      d += ` L ${points[points.length - 1].x} ${padding.top + innerH}`;
      d += ` L ${points[0].x} ${padding.top + innerH} Z`;
    }
    return d;
  };

  return (
    <Svg width={width} height={height}>
      <Line
        x1={padding.left}
        y1={padding.top + innerH}
        x2={padding.left + innerW}
        y2={padding.top + innerH}
        stroke={colors.border}
        strokeWidth={1}
      />
      {series.map((s, index) => {
        const color = SERIES_COLORS[index % SERIES_COLORS.length];
        const fillOpacity = 0.18;
        return (
          <G key={s.name}>
            <Path d={buildPath(s.values, true)} fill={color} opacity={fillOpacity} />
            <Path d={buildPath(s.values, false)} stroke={color} strokeWidth={2} fill="none" />
          </G>
        );
      })}
      {[0, 0.5, 1].map((tick) => {
        const y = padding.top + innerH * (1 - tick);
        return (
          <SvgText key={tick} x={padding.left - 4} y={y + 3} fontSize={9} fill={colors.textMuted} textAnchor="end">
            {valueAsMoney ? formatAxisNumber(max * tick) : formatAxisNumber(max * tick)}
          </SvgText>
        );
      })}
      {categories.length > 0 ? (
        <>
          <SvgText x={padding.left} y={height - 6} fontSize={9} fill={colors.textMuted}>
            {shortenCategory(categories[0], 8)}
          </SvgText>
          <SvgText x={padding.left + innerW} y={height - 6} fontSize={9} fill={colors.textMuted} textAnchor="end">
            {shortenCategory(categories[categories.length - 1], 8)}
          </SvgText>
        </>
      ) : null}
    </Svg>
  );
}

function DonutChartBody({ width, height, slices }: { width: number; height: number; slices: { name: string; value: number }[] }) {
  const total = slices.reduce((sum, row) => sum + row.value, 0);
  const cx = width / 2;
  const cy = height / 2 - 8;
  const outerR = Math.min(width, height) * 0.32;
  const innerR = outerR * 0.58;
  let startAngle = -Math.PI / 2;

  const polar = (angle: number, r: number) => ({
    x: cx + r * Math.cos(angle),
    y: cy + r * Math.sin(angle),
  });

  const arcs = slices.map((slice, index) => {
    const angle = total > 0 ? (slice.value / total) * Math.PI * 2 : 0;
    const endAngle = startAngle + angle;
    const large = angle > Math.PI ? 1 : 0;
    const color = SERIES_COLORS[index % SERIES_COLORS.length];
    const outerStart = polar(startAngle, outerR);
    const outerEnd = polar(endAngle, outerR);
    const innerEnd = polar(endAngle, innerR);
    const innerStart = polar(startAngle, innerR);
    const d =
      angle <= 0
        ? ''
        : `M ${outerStart.x} ${outerStart.y} A ${outerR} ${outerR} 0 ${large} 1 ${outerEnd.x} ${outerEnd.y} L ${innerEnd.x} ${innerEnd.y} A ${innerR} ${innerR} 0 ${large} 0 ${innerStart.x} ${innerStart.y} Z`;
    startAngle = endAngle;
    return { d, color, slice };
  });

  return (
    <View>
      <Svg width={width} height={height - 40}>
        {arcs.map(({ d, color, slice }) =>
          d ? <Path key={slice.name} d={d} fill={color} /> : null,
        )}
        <SvgText x={cx} y={cy + 4} fontSize={14} fontWeight="700" fill={colors.text} textAnchor="middle">
          {total >= 1000 ? formatAxisNumber(total) : String(Math.round(total))}
        </SvgText>
      </Svg>
      <View style={{ gap: 4 }}>
        {slices.map((slice, index) => (
          <View key={slice.name} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <View style={{ width: 8, height: 8, borderRadius: 4, backgroundColor: SERIES_COLORS[index % SERIES_COLORS.length] }} />
            <Text style={{ ...typography.caption, color: colors.textSecondary, flex: 1 }} numberOfLines={1}>
              {slice.name}
            </Text>
            <Text style={{ ...typography.caption, fontWeight: '600' }}>{formatAxisNumber(slice.value)}</Text>
          </View>
        ))}
      </View>
    </View>
  );
}

function GaugeChartBody({ width, height, value }: { width: number; height: number; value: number }) {
  const cx = width / 2;
  const cy = height * 0.62;
  const r = Math.min(width, height) * 0.36;
  const clamped = Math.max(0, Math.min(100, value));
  const start = Math.PI;
  const end = 0;
  const needleAngle = start + ((end - start) * clamped) / 100;
  const arcPath = (from: number, to: number) => {
    const x1 = cx + r * Math.cos(from);
    const y1 = cy + r * Math.sin(from);
    const x2 = cx + r * Math.cos(to);
    const y2 = cy + r * Math.sin(to);
    const large = to - from > Math.PI ? 1 : 0;
    return `M ${x1} ${y1} A ${r} ${r} 0 ${large} 1 ${x2} ${y2}`;
  };
  const nx = cx + (r - 12) * Math.cos(needleAngle);
  const ny = cy + (r - 12) * Math.sin(needleAngle);

  return (
    <Svg width={width} height={height}>
      <Path d={arcPath(start, end)} stroke={colors.surfaceMuted} strokeWidth={14} fill="none" strokeLinecap="round" />
      <Path
        d={arcPath(start, needleAngle)}
        stroke={colors.primary}
        strokeWidth={14}
        fill="none"
        strokeLinecap="round"
      />
      <Line x1={cx} y1={cy} x2={nx} y2={ny} stroke={colors.ink} strokeWidth={3} strokeLinecap="round" />
      <Circle cx={cx} cy={cy} r={5} fill={colors.ink} />
      <SvgText x={cx} y={cy - r * 0.35} fontSize={22} fontWeight="700" fill={colors.text} textAnchor="middle">
        {clamped.toFixed(0)}%
      </SvgText>
    </Svg>
  );
}

export function CockpitChartView({ chart, valueAsMoney }: Props) {
  const { width: windowWidth } = useWindowDimensions();
  const chartWidth = Math.max(280, windowWidth - spacing.md * 2 - spacing.md * 2);
  const chartHeight = Math.min(chart.height ?? 280, 240);

  const parsedSeries = useMemo(() => parseCategorySeries(chart), [chart]);
  const categories = chart.categories ?? [];
  const hasData = chartHasData(chart);
  const emptyLabel = chart.emptyMessage ?? 'Sem dados para exibir.';

  const type = chart.type ?? 'column';
  const isMoney =
    valueAsMoney ??
    (chart.id.includes('cashflow') ||
      chart.id.includes('sales') ||
      chart.id.includes('cost') ||
      chart.id.includes('chart_account') ||
      chart.valuePrefix !== '');

  let body: ReactNode = null;
  if (!hasData) {
    body = <Text style={{ ...typography.caption, color: colors.textMuted }}>{emptyLabel}</Text>;
  } else if (type === 'donut') {
    body = <DonutChartBody width={chartWidth} height={chartHeight} slices={parseDonutSeries(chart)} />;
  } else if (type === 'gauge') {
    body = <GaugeChartBody width={chartWidth} height={chartHeight - 20} value={Number(chart.value ?? 0)} />;
  } else if (type === 'areaspline' || type === 'line' || type === 'spline') {
    body = (
      <AreaLineChartBody
        width={chartWidth}
        height={chartHeight}
        categories={categories}
        series={parsedSeries}
        valueAsMoney={isMoney}
      />
    );
  } else if (type === 'bar') {
    body = (
      <ColumnChartBody
        width={chartWidth}
        height={Math.max(chartHeight, categories.length * 28)}
        categories={categories}
        series={parsedSeries}
        horizontal
        valueAsMoney={isMoney}
      />
    );
  } else {
    body = (
      <ColumnChartBody
        width={chartWidth}
        height={chartHeight}
        categories={categories}
        series={parsedSeries}
        valueAsMoney={isMoney}
      />
    );
  }

  return (
    <GlassListCard style={{ marginBottom: spacing.sm, borderRadius: radius.lg }}>
      <Text style={{ ...typography.subtitle, marginBottom: 4 }}>{chart.title}</Text>
      {chart.subtitle ? (
        <Text style={{ ...typography.caption, color: colors.textMuted, marginBottom: spacing.sm }}>{chart.subtitle}</Text>
      ) : null}
      {body}
      {hasData && type !== 'donut' && type !== 'gauge' ? (
        <ChartLegend
          labels={parsedSeries.map((s) => s.name)}
          colors={SERIES_COLORS}
        />
      ) : null}
    </GlassListCard>
  );
}
