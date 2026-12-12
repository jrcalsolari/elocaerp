import { Platform, View, useWindowDimensions } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { TransitionButtonVariant } from '../fieldVisitUi';
import { colors, shadow, spacing } from '../theme/tokens';
import { Button } from './Button';

type Props = {
  label: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  accentColor?: string;
  variant?: TransitionButtonVariant;
  secondaryLabel?: string;
  secondaryOnPress?: () => void;
  secondaryVariant?: TransitionButtonVariant;
  secondaryDisabled?: boolean;
  icon?: string;
  secondaryIcon?: string;
};

export function PrimaryFooterCTA({
  label,
  onPress,
  loading,
  disabled,
  accentColor,
  variant = 'primary',
  secondaryLabel,
  secondaryOnPress,
  secondaryVariant = 'secondary',
  secondaryDisabled,
  icon,
  secondaryIcon,
}: Props) {
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const isWeb = Platform.OS === 'web';
  const maxWidth = isWeb ? Math.min(520, width - spacing.md * 2) : undefined;

  return (
    <View
      style={{
        paddingHorizontal: spacing.md,
        paddingTop: spacing.sm,
        paddingBottom: Math.max(insets.bottom, spacing.sm),
        backgroundColor: colors.surface,
        borderTopWidth: 1,
        borderTopColor: colors.borderSubtle,
        ...shadow.footer,
        zIndex: 30,
        elevation: 12,
        alignItems: isWeb ? 'center' : 'stretch',
      }}
    >
      <View style={{ width: '100%', maxWidth, gap: spacing.xs }}>
      {secondaryLabel && secondaryOnPress ? (
        <Button
          label={secondaryLabel}
          onPress={secondaryOnPress}
          disabled={secondaryDisabled || loading}
          variant={secondaryVariant}
          fullWidth
          accentColor={accentColor}
          icon={secondaryIcon}
        />
      ) : null}
      <Button
        label={label}
        onPress={onPress}
        loading={loading}
        disabled={disabled}
        variant={variant}
        fullWidth
        accentColor={accentColor}
        icon={icon}
      />
      </View>
    </View>
  );
}
