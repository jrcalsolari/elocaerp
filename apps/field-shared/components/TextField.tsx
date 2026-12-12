import { useState } from 'react';
import { Text, TextInput, View, type TextInputProps } from 'react-native';
import { colors, radius, spacing, touchMinHeight, typography } from '../theme/tokens';

type Props = TextInputProps & {
  label?: string;
  error?: string;
};

export function FieldError({ message }: { message?: string }) {
  if (!message) {
    return null;
  }

  return (
    <Text accessibilityRole="alert" style={{ ...typography.caption, color: colors.danger, marginTop: spacing.xs }}>
      {message}
    </Text>
  );
}

export function TextField({ label, error, style, onFocus, onBlur, ...rest }: Props) {
  const [focused, setFocused] = useState(false);
  const invalid = Boolean(error);

  return (
    <View style={{ marginBottom: spacing.sm }}>
      {label ? (
        <Text
          style={{
            ...typography.label,
            marginBottom: spacing.sm,
            color: invalid ? colors.danger : colors.textSecondary,
          }}
        >
          {label}
        </Text>
      ) : null}
      <TextInput
        {...rest}
        placeholderTextColor={invalid ? '#F5B4B4' : colors.textMuted}
        onFocus={(e) => {
          setFocused(true);
          onFocus?.(e);
        }}
        onBlur={(e) => {
          setFocused(false);
          onBlur?.(e);
        }}
        style={[
          {
            minHeight: touchMinHeight,
            borderWidth: invalid || focused ? 2 : 0,
            borderColor: invalid ? colors.danger : focused ? colors.ink : 'transparent',
            borderRadius: radius.md,
            paddingHorizontal: spacing.md,
            paddingVertical: spacing.sm,
            backgroundColor: invalid ? '#FEF2F2' : colors.surfaceMuted,
            color: colors.text,
            ...typography.body,
          },
          style,
        ]}
      />
      <FieldError message={error} />
    </View>
  );
}
