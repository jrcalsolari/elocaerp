import { useState } from 'react';
import { Modal, Pressable, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { FontAwesome6 } from '@expo/vector-icons';
import { brazilianStateLabel, brazilianStates } from '../brazilianStates';
import { colors, radius, spacing, touchMinHeight, typography } from '../theme/tokens';
import { FieldError } from './TextField';

type Props = {
  label?: string;
  value: string;
  onChange: (code: string) => void;
  error?: string;
  disabled?: boolean;
};

export function StateField({ label = 'UF', value, onChange, error, disabled = false }: Props) {
  const [open, setOpen] = useState(false);
  const insets = useSafeAreaInsets();
  const invalid = Boolean(error);
  const selectedLabel = brazilianStateLabel(value);

  return (
    <View style={{ marginBottom: spacing.md }}>
      <Text style={{ ...typography.label, marginBottom: spacing.xs, color: invalid ? colors.danger : colors.text }}>{label}</Text>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={selectedLabel || 'Escolher UF'}
        disabled={disabled}
        onPress={() => setOpen(true)}
        style={{
          minHeight: touchMinHeight,
          borderWidth: invalid ? 2 : 0,
          borderColor: invalid ? colors.danger : 'transparent',
          borderRadius: radius.md,
          paddingHorizontal: spacing.md,
          backgroundColor: invalid ? '#FEF2F2' : colors.surfaceMuted,
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'space-between',
          gap: spacing.sm,
          opacity: disabled ? 0.6 : 1,
        }}
      >
        <Text
          numberOfLines={1}
          style={{
            ...typography.body,
            flex: 1,
            color: selectedLabel ? colors.text : invalid ? '#F5B4B4' : colors.textMuted,
          }}
        >
          {selectedLabel || 'Selecione'}
        </Text>
        <FontAwesome6 name="chevron-down" size={12} color={invalid ? colors.danger : colors.textMuted} />
      </Pressable>
      <FieldError message={error} />

      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: colors.overlay }}>
          <Pressable style={{ flex: 1 }} onPress={() => setOpen(false)} accessibilityLabel="Fechar lista de UF" />
          <View
            style={{
              maxHeight: '72%',
              backgroundColor: colors.surface,
              borderTopLeftRadius: radius.xl,
              borderTopRightRadius: radius.xl,
              paddingTop: spacing.md,
              paddingBottom: Math.max(insets.bottom, spacing.md),
            }}
          >
            <Text style={{ ...typography.subtitle, paddingHorizontal: spacing.md, marginBottom: spacing.sm }}>Escolha a UF</Text>
            <ScrollView keyboardShouldPersistTaps="handled">
              {brazilianStates.map((state) => {
                const selected = state.code === value;
                return (
                  <Pressable
                    key={state.code}
                    onPress={() => {
                      onChange(state.code);
                      setOpen(false);
                    }}
                    style={{
                      minHeight: touchMinHeight,
                      paddingHorizontal: spacing.md,
                      flexDirection: 'row',
                      alignItems: 'center',
                      justifyContent: 'space-between',
                      backgroundColor: selected ? colors.accentSoft : colors.surface,
                    }}
                  >
                    <Text style={{ ...typography.body, color: colors.text, fontWeight: selected ? '700' : '400' }}>
                      {state.code} - {state.label}
                    </Text>
                    {selected ? <FontAwesome6 name="check" size={14} color={colors.primary} /> : null}
                  </Pressable>
                );
              })}
            </ScrollView>
          </View>
        </View>
      </Modal>
    </View>
  );
}
