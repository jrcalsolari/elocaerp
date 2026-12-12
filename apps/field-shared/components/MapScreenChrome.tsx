import type { ReactNode } from 'react';
import { View, type LayoutChangeEvent } from 'react-native';
import { WeekStrip } from './WeekStrip';
import { GlassChrome } from './GlassSurface';
import { colors, radius, shadow, spacing } from '../theme/tokens';

type Props = {
  selectedDate: string;
  onSelectDate: (isoDate: string) => void;
  accent?: string;
  topInset: number;
  actions?: ReactNode;
  onLayout?: (event: LayoutChangeEvent) => void;
};

export function MapScreenChrome({ selectedDate, onSelectDate, accent, topInset, actions, onLayout }: Props) {
  return (
    <View
      onLayout={onLayout}
      pointerEvents="box-none"
      style={{
        position: 'absolute',
        top: topInset + spacing.xs,
        left: spacing.md,
        right: spacing.md,
        zIndex: 20,
      }}
    >
      <GlassChrome
        style={{
          borderRadius: radius.lg,
          paddingVertical: spacing.xs,
          paddingHorizontal: spacing.sm,
          ...shadow.elevated,
          elevation: 16,
        }}
      >
        <WeekStrip compact selectedDate={selectedDate} onSelectDate={onSelectDate} accent={accent ?? colors.primary} />
        {actions ? <View style={{ marginTop: spacing.sm }}>{actions}</View> : null}
      </GlassChrome>
    </View>
  );
}
