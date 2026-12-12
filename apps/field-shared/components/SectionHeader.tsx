import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';

type Props = {
  title: string;
  trailing?: ReactNode;
};

export function SectionHeader({ title, trailing }: Props) {
  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'space-between',
        marginTop: spacing.lg,
        marginBottom: spacing.sm,
      }}
    >
      <Text
        style={{
          ...typography.caption,
          color: colors.textMuted,
          textTransform: 'uppercase',
          letterSpacing: 1.1,
          fontFamily: typography.subtitle.fontFamily,
        }}
      >
        {title}
      </Text>
      {trailing}
    </View>
  );
}
