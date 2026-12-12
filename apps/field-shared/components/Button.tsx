import { FontAwesome6 } from '@expo/vector-icons';
import { ActivityIndicator, Pressable, Text, View, type ViewStyle } from 'react-native';
import type { ButtonIconName } from '../icons';
import { colors, radius, spacing, touchMinHeight, typography } from '../theme/tokens';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'success' | 'warning';

type Props = {
  label: string;
  onPress: () => void;
  disabled?: boolean;
  loading?: boolean;
  variant?: Variant;
  fullWidth?: boolean;
  style?: ViewStyle;
  /** Accent para secondary/ghost; primary usa ink por padrão */
  accentColor?: string;
  /** Nome FontAwesome6 (ex.: `buttonIcons.route`). */
  icon?: ButtonIconName | string;
  iconSize?: number;
};

export function Button({
  label,
  onPress,
  disabled = false,
  loading = false,
  variant = 'primary',
  fullWidth = false,
  style,
  accentColor,
  icon,
  iconSize = 17,
}: Props) {
  const brand = accentColor ?? colors.primary;
  let bg: string = colors.ink;
  let borderWidth = 0;
  let borderColor = colors.border;
  let textColor = '#FFFFFF';

  switch (variant) {
    case 'secondary':
      bg = colors.surfaceMuted;
      borderWidth = 0;
      borderColor = 'transparent';
      textColor = colors.ink;
      break;
    case 'ghost':
      bg = 'transparent';
      textColor = brand;
      break;
    case 'danger':
      bg = colors.danger;
      textColor = '#FFFFFF';
      break;
    case 'success':
      bg = colors.success;
      textColor = '#FFFFFF';
      break;
    case 'warning':
      bg = colors.warning;
      textColor = '#FFFFFF';
      break;
    default:
      break;
  }

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      accessibilityRole="button"
      style={({ pressed }) => ({
        minHeight: touchMinHeight,
        width: fullWidth ? '100%' : undefined,
        paddingHorizontal: 20,
        paddingVertical: 12,
        borderRadius: radius.md,
        backgroundColor: bg,
        borderWidth,
        borderColor,
        alignItems: 'center',
        justifyContent: 'center',
        opacity: pressed || disabled ? 0.88 : 1,
        transform: [{ scale: pressed && !disabled ? 0.98 : 1 }],
        ...style,
      })}
    >
      {loading ? (
        <ActivityIndicator color={textColor} />
      ) : (
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: spacing.sm }}>
          {icon ? (
            <FontAwesome6 name={icon as never} size={iconSize} color={textColor} />
          ) : null}
          <Text style={{ ...typography.subtitle, fontSize: 16, color: textColor }}>{label}</Text>
        </View>
      )}
    </Pressable>
  );
}
