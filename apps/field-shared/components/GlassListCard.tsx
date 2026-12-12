import type { ReactNode } from 'react';
import { View, type ViewStyle } from 'react-native';
import { GlassChrome } from './GlassSurface';
import { radius, shadow, spacing } from '../theme/tokens';

type Props = {
  children: ReactNode;
  style?: ViewStyle;
};

export function GlassListCard({ children, style }: Props) {
  return (
    <GlassChrome
      style={{
        borderRadius: radius.lg,
        padding: spacing.md,
        marginBottom: spacing.sm,
        ...shadow.card,
        ...style,
      }}
    >
      {children}
    </GlassChrome>
  );
}
