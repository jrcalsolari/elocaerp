import { Text, View } from 'react-native';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';

export type MetricTone = 'neutral' | 'success' | 'warning' | 'danger';

type Props = {
  label: string;
  value: string | number;
  tone?: MetricTone;
  onPress?: () => void;
  /** KPI principal — largura total e tipografia hero */
  variant?: 'default' | 'hero';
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

function toneFromLegacy(tone?: string): MetricTone {
  switch (tone) {
    case 'red':
      return 'danger';
    case 'green':
    case 'emerald':
      return 'success';
    case 'amber':
      return 'warning';
    default:
      return 'neutral';
  }
}

export function MetricCard({ label, value, tone = 'neutral', onPress, variant = 'default' }: Props) {
  const isHero = variant === 'hero';
  const content = (
    <GlassChrome
      style={{
        width: isHero ? '100%' : ('47%' as const),
        borderRadius: radius.lg,
        padding: isHero ? spacing.lg : spacing.md,
        marginBottom: spacing.sm,
        ...(isHero ? shadow.elevated : shadow.card),
      }}
    >
      {typeof value === 'number' ? (
        <AnimatedNumber
          value={value}
          style={{
            ...(isHero ? typography.displayHero : typography.display),
            fontSize: isHero ? 36 : 26,
            color: toneColor(tone),
          }}
        />
      ) : (
        <Text
          style={{
            ...(isHero ? typography.displayHero : typography.display),
            fontSize: isHero ? 36 : 26,
            color: toneColor(tone),
          }}
          numberOfLines={1}
        >
          {value}
        </Text>
      )}
      <Text style={{ ...typography.label, marginTop: spacing.xs, color: colors.textSecondary }} numberOfLines={2}>
        {label}
      </Text>
    </GlassChrome>
  );

  if (!onPress) {
    return content;
  }

  return (
    <PressableScale onPress={onPress} style={{ width: isHero ? '100%' : '47%' }}>
      {content}
    </PressableScale>
  );
}

export { toneFromLegacy as metricToneFromCockpit };
