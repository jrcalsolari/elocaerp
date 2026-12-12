import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import type { MetricTone } from './MetricCard';
import { metricToneFromCockpit } from './MetricCard';
import { colors, radius, spacing, typography } from '../theme/tokens';

export type CompactMetricItem = {
  key: string;
  label: string;
  value: number;
  /** Quando definido, substitui a animação numérica (ex.: moeda). */
  displayOverride?: string;
  tone?: MetricTone | string;
  icon?: keyof typeof FontAwesome6.glyphMap;
  onPress?: () => void;
};

function toneColor(tone: MetricTone): string {
  switch (tone) {
    case 'success':
      return colors.success;
    case 'warning':
      return colors.warning;
    case 'danger':
      return colors.danger;
    default:
      return colors.primary;
  }
}

function resolveTone(tone?: MetricTone | string): MetricTone {
  if (tone === 'success' || tone === 'warning' || tone === 'danger' || tone === 'neutral') {
    return tone;
  }
  return metricToneFromCockpit(tone);
}

type Props = {
  items: CompactMetricItem[];
  columns?: 3 | 4;
  accentColor?: string;
};

function MetricCell({
  item,
  widthPercent,
  featured = false,
  accentColor,
}: {
  item: CompactMetricItem;
  widthPercent: string;
  featured?: boolean;
  accentColor?: string;
}) {
  const tone = resolveTone(item.tone);
  const tint = toneColor(tone);
  const iconColor = accentColor ?? tint;

  const body = (
    <GlassChrome
      style={{
        width: widthPercent,
        borderRadius: radius.md,
        paddingVertical: featured ? spacing.sm : spacing.xs,
        paddingHorizontal: spacing.sm,
        minHeight: featured ? 72 : 64,
        overflow: 'hidden',
        marginBottom: spacing.xs,
      }}
    >
      <View style={{ position: 'absolute', left: 0, top: 0, bottom: 0, width: 3, backgroundColor: tint }} />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, paddingLeft: 4 }}>
        {item.icon ? (
          <View
            style={{
              width: 32,
              height: 32,
              borderRadius: radius.sm,
              backgroundColor: colors.accentSoft,
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <FontAwesome6 name={item.icon} size={14} color={iconColor} />
          </View>
        ) : null}
        <View style={{ flex: 1, minWidth: 0 }}>
          {item.displayOverride ? (
            <Text
              style={{
                ...typography.subtitle,
                fontSize: featured ? 20 : 16,
                color: tint,
                lineHeight: featured ? 24 : 20,
              }}
              numberOfLines={1}
              adjustsFontSizeToFit
            >
              {item.displayOverride}
            </Text>
          ) : (
            <AnimatedNumber
              value={item.value}
              style={{
                ...typography.subtitle,
                fontSize: featured ? 22 : 18,
                color: tint,
                lineHeight: featured ? 26 : 22,
              }}
            />
          )}
          <Text style={{ ...typography.caption, fontSize: 11, color: colors.textSecondary, marginTop: 2 }} numberOfLines={2}>
            {item.label}
          </Text>
        </View>
      </View>
    </GlassChrome>
  );

  if (!item.onPress) {
    return body;
  }

  return (
    <PressableScale onPress={item.onPress} style={{ width: widthPercent }}>
      {body}
    </PressableScale>
  );
}

/** Faixa densa de KPIs para painéis do gestor (3–4 por linha). */
export function CompactMetricGrid({ items, columns = 3, accentColor }: Props) {
  if (items.length === 0) {
    return null;
  }

  const [featured, ...rest] = items;
  const cellWidth = columns === 4 ? '24%' : '32%';

  return (
    <View style={{ marginBottom: spacing.sm }}>
      {featured ? (
        <MetricCell item={featured} widthPercent="100%" featured accentColor={accentColor} />
      ) : null}
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' }}>
        {rest.map((item) => (
          <MetricCell key={item.key} item={item} widthPercent={cellWidth} accentColor={accentColor} />
        ))}
      </View>
    </View>
  );
}
