import type { ReactNode } from 'react';
import { View } from 'react-native';
import type { MenuCockpitMetric } from './MenuCockpitPanel';
import { StackScreenHeader } from './StackScreenHeader';
import { StackStatsStrip } from './StackStatsStrip';
import { colors, spacing } from '../theme/tokens';

type Props = {
  title: string;
  subtitle?: string;
  onBack: () => void;
  backLabel?: string;
  accentColor?: string;
  metrics?: MenuCockpitMetric[];
  toolbar?: ReactNode;
  footer?: ReactNode;
  children: ReactNode;
};

export function FieldStackScaffold({
  title,
  subtitle,
  onBack,
  backLabel,
  accentColor = colors.primary,
  metrics,
  toolbar,
  footer,
  children,
}: Props) {
  return (
    <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      <StackScreenHeader title={title} subtitle={subtitle} onBack={onBack} backLabel={backLabel} accentColor={accentColor} />
      {metrics && metrics.length > 0 ? (
        <View style={{ paddingHorizontal: spacing.md, marginBottom: spacing.sm }}>
          <StackStatsStrip metrics={metrics} accentColor={accentColor} />
        </View>
      ) : null}
      {toolbar ? <View style={{ paddingHorizontal: spacing.md, marginBottom: spacing.sm }}>{toolbar}</View> : null}
      <View style={{ flex: 1 }}>{children}</View>
      {footer}
    </View>
  );
}
