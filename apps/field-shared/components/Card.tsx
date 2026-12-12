import type { ReactNode } from 'react';
import { View, type ViewProps } from 'react-native';
import { colors, radius, shadow, spacing } from '../theme/tokens';

type Props = ViewProps & {
  children: ReactNode;
  padded?: boolean;
};

export function Card({ children, padded = true, style, ...rest }: Props) {
  return (
    <View
      {...rest}
      style={[
        {
          backgroundColor: colors.surface,
          borderRadius: radius.lg,
          padding: padded ? spacing.md : 0,
          marginBottom: spacing.sm,
        },
        shadow.card,
        style,
      ]}
    >
      {children}
    </View>
  );
}
