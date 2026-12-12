import { FontAwesome6 } from '@expo/vector-icons';
import type { ReactNode } from 'react';
import { Text, View } from 'react-native';
import { colors, radius, spacing, typography } from '../theme/tokens';

type Props = {
  title: string;
  lines?: string[];
  badge?: string;
  icon?: keyof typeof FontAwesome6.glyphMap;
  accentColor?: string;
  trailing?: ReactNode;
};

export function DetailEntityCard({
  title,
  lines = [],
  badge,
  icon = 'circle',
  accentColor = colors.primary,
  trailing,
}: Props) {
  const visibleLines = lines.filter((line) => line.trim().length > 0);

  return (
    <View
      style={{
        flexDirection: 'row',
        alignItems: 'flex-start',
        gap: spacing.sm,
        paddingVertical: spacing.sm,
        borderBottomWidth: 1,
        borderBottomColor: colors.borderSubtle,
      }}
    >
      <View
        style={{
          width: 36,
          height: 36,
          borderRadius: radius.sm,
          backgroundColor: colors.surfaceMuted,
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        <FontAwesome6 name={icon} size={14} color={accentColor} />
      </View>
      <View style={{ flex: 1, minWidth: 0 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, flexWrap: 'wrap' }}>
          <Text style={{ ...typography.subtitle, flexShrink: 1 }} numberOfLines={2}>
            {title}
          </Text>
          {badge ? (
            <View
              style={{
                backgroundColor: colors.accentSoft,
                paddingHorizontal: 8,
                paddingVertical: 2,
                borderRadius: radius.pill,
              }}
            >
              <Text style={{ ...typography.caption, color: accentColor, fontWeight: '600' }}>{badge}</Text>
            </View>
          ) : null}
        </View>
        {visibleLines.map((line) => (
          <Text key={line} style={{ ...typography.caption, color: colors.textSecondary, marginTop: 3 }} numberOfLines={2}>
            {line}
          </Text>
        ))}
      </View>
      {trailing}
    </View>
  );
}
