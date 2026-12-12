import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

type Props = {
  icon: string;
  label: string;
  hint?: string;
  onPress?: () => void;
  onLongPress?: () => void;
  delayLongPress?: number;
  caption?: boolean;
};

export function VisitMenuRow({ icon, label, hint, onPress, onLongPress, delayLongPress = 600, caption }: Props) {
  return (
    <PressableScale
      onPress={onPress}
      onLongPress={onLongPress}
      delayLongPress={onLongPress ? delayLongPress : undefined}
      disabled={!onPress && !onLongPress}
      accessibilityRole="button"
      accessibilityLabel={label}
    >
      <View
        style={{
          minHeight: 52,
          flexDirection: 'row',
          alignItems: 'center',
          gap: spacing.md,
          paddingVertical: spacing.xs,
        }}
      >
        {!caption ? (
          <View
            style={{
              width: 40,
              height: 40,
              borderRadius: 20,
              backgroundColor: colors.surfaceMuted,
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <FontAwesome6 name={icon as 'pen-nib'} size={16} color={colors.ink} />
          </View>
        ) : null}
        <View style={{ flex: 1 }}>
          <Text style={{ ...(caption ? typography.caption : typography.subtitle), fontSize: caption ? 13 : 16 }}>
            {label}
          </Text>
          {hint ? (
            <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>{hint}</Text>
          ) : null}
        </View>
        {!caption ? <FontAwesome6 name="chevron-right" size={12} color={colors.textMuted} /> : null}
      </View>
    </PressableScale>
  );
}
