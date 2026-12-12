import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import type { MenuCockpitMetric } from './MenuCockpitPanel';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { colors, radius, spacing, typography } from '../theme/tokens';

type Props = {
  metrics: MenuCockpitMetric[];
  accentColor?: string;
};

export function StackStatsStrip({ metrics, accentColor = colors.primary }: Props) {
  return (
    <GlassChrome
      style={{
        borderRadius: radius.lg,
        padding: spacing.md,
        flexDirection: 'row',
        gap: spacing.md,
      }}
    >
      {metrics.map((metric) => (
        <View key={metric.label} style={{ flex: 1, minWidth: 0 }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.xs, marginBottom: 4 }}>
            <FontAwesome6 name={metric.icon} size={12} color={accentColor} />
            <Text style={{ ...typography.caption, color: colors.textMuted }} numberOfLines={1}>
              {metric.label}
            </Text>
          </View>
          {metric.displayOverride ? (
            <Text style={{ ...typography.subtitle, fontSize: 22 }}>{metric.displayOverride}</Text>
          ) : (
            <AnimatedNumber value={metric.value} style={{ ...typography.subtitle, fontSize: 22, color: colors.ink }} />
          )}
        </View>
      ))}
    </GlassChrome>
  );
}
