import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

export type MenuCockpitMetric = {
  icon: keyof typeof FontAwesome6.glyphMap;
  label: string;
  value: number;
  hint?: string;
  /** Quando definido, substitui contador animado (ex.: ON/OFF). */
  displayOverride?: string;
};

type Props = {
  accentColor?: string;
  eyebrow?: string;
  title: string;
  metrics: MenuCockpitMetric[];
};

export function MenuCockpitPanel({ accentColor = colors.primary, eyebrow = 'Cockpit', title, metrics }: Props) {
  return (
    <GlassChrome
      style={{
        borderRadius: radius.xl,
        padding: spacing.lg,
        marginBottom: spacing.md,
        ...shadow.elevated,
      }}
    >
      <View style={{ height: 4, width: '32%', borderRadius: 2, backgroundColor: accentColor, marginBottom: spacing.md }} />
      <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 1.1 }}>{eyebrow}</Text>
      <Text style={{ ...typography.displayHero, fontSize: 26, marginTop: spacing.xs }}>{title}</Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.md, marginTop: spacing.lg }}>
        {metrics.map((metric) => (
          <View key={metric.label} style={{ flex: 1, minWidth: 120 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginBottom: spacing.xs }}>
              <FontAwesome6 name={metric.icon} size={14} color={accentColor} />
              <Text style={{ ...typography.caption, color: colors.textMuted }}>{metric.label}</Text>
            </View>
            {metric.displayOverride ? (
              <Text style={{ ...typography.timeHero, fontSize: 28, color: colors.ink }}>{metric.displayOverride}</Text>
            ) : (
              <AnimatedNumber value={metric.value} style={{ ...typography.timeHero, fontSize: 28, color: colors.ink }} />
            )}
            {metric.hint ? (
              <Text style={{ ...typography.caption, marginTop: 4, color: colors.textSecondary }}>{metric.hint}</Text>
            ) : null}
          </View>
        ))}
      </View>
    </GlassChrome>
  );
}
