import { Text, View } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import type { MetricTone } from './MetricCard';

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

type Props = {
  label: string;
  value: number;
  tone?: MetricTone;
  accentColor?: string;
  onPress?: () => void;
  scrollY?: unknown;
};

export function CockpitHeroPanel({ label, value, tone = 'neutral', accentColor, onPress }: Props) {
  const accent = accentColor ?? toneColor(tone);

  const panel = (
    <GlassChrome
      style={{
        borderRadius: radius.xl,
        overflow: 'hidden',
        marginBottom: spacing.md,
        ...shadow.card,
      }}
    >
      <View style={{ height: 4, backgroundColor: accent }} />
      <View style={{ padding: spacing.md }}>
        <AnimatedNumber
          value={value}
          style={{ ...typography.titleLarge, fontSize: 36, color: toneColor(tone), letterSpacing: -0.5 }}
        />
        <Text style={{ ...typography.label, marginTop: spacing.sm, color: colors.textSecondary }}>{label}</Text>
      </View>
    </GlassChrome>
  );

  if (!onPress) {
    return panel;
  }

  return (
    <PressableScale onPress={onPress} scaleTo={0.98}>
      {panel}
    </PressableScale>
  );
}
