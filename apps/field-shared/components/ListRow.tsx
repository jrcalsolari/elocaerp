import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { FontAwesome6 } from '@expo/vector-icons';
import { colors, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

type Props = {
  leading?: ReactNode;
  title: string;
  subtitle?: string;
  meta?: string;
  trailing?: ReactNode;
  onPress?: () => void;
  showChevron?: boolean;
};

export function ListRow({ leading, title, subtitle, meta, trailing, onPress, showChevron }: Props) {
  const content = (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        paddingVertical: spacing.md,
        paddingHorizontal: spacing.md,
        gap: spacing.md,
        minHeight: 72,
        backgroundColor: colors.surface,
        borderBottomWidth: 1,
        borderBottomColor: colors.borderSubtle,
      }}
    >
      {leading ? <View style={{ alignItems: 'center', minWidth: 52 }}>{leading}</View> : null}
      <View style={{ flex: 1, minWidth: 0 }}>
        <Text style={typography.subtitle} numberOfLines={1}>
          {title}
        </Text>
        {subtitle ? (
          <Text style={{ ...typography.caption, marginTop: 2 }} numberOfLines={1}>
            {subtitle}
          </Text>
        ) : null}
        {meta ? (
          <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 2 }} numberOfLines={1}>
            {meta}
          </Text>
        ) : null}
      </View>
      {trailing}
      {showChevron ? <FontAwesome6 name="chevron-right" size={14} color={colors.textMuted} /> : null}
    </View>
  );

  if (onPress) {
    return (
      <PressableScale onPress={onPress} accessibilityRole="button">
        {content}
      </PressableScale>
    );
  }
  return content;
}
