import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { GlassChrome } from './GlassSurface';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

type Props = {
  title?: string;
  children: ReactNode;
};

export function MenuGlassSection({ title, children }: Props) {
  return (
    <View style={{ marginBottom: spacing.md }}>
      {title ? (
        <Text
          style={{
            ...typography.caption,
            color: colors.textMuted,
            marginBottom: spacing.sm,
            marginLeft: spacing.xs,
            textTransform: 'uppercase',
            letterSpacing: 1.1,
          }}
        >
          {title}
        </Text>
      ) : null}
      <GlassChrome
        style={{
          borderRadius: radius.xl,
          paddingHorizontal: spacing.lg,
          paddingVertical: spacing.lg,
          ...shadow.card,
        }}
      >
        <View style={{ gap: spacing.sm }}>{children}</View>
      </GlassChrome>
    </View>
  );
}
