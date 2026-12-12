import { FontAwesome6 } from '@expo/vector-icons';
import { TextInput, View } from 'react-native';
import { FieldError } from './TextField';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import { colors, radius, spacing, touchMinHeight, typography } from '../theme/tokens';

type Props = {
  value: string;
  onChangeText: (text: string) => void;
  placeholder?: string;
  onSubmitEditing?: () => void;
  error?: string;
};

export function SearchField({ value, onChangeText, placeholder = 'Buscar…', onSubmitEditing, error }: Props) {
  const invalid = Boolean(error);

  return (
    <View style={{ marginBottom: spacing.sm }}>
    <GlassChrome
      style={{
        flexDirection: 'row',
        alignItems: 'center',
        minHeight: touchMinHeight,
        borderRadius: radius.pill,
        paddingHorizontal: spacing.md,
        marginBottom: 0,
        ...(invalid ? { borderWidth: 2, borderColor: colors.danger, backgroundColor: '#FEF2F2' } : {}),
      }}
    >
      <FontAwesome6 name="magnifying-glass" size={15} color={colors.textMuted} style={{ marginRight: spacing.sm }} />
      <TextInput
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        placeholderTextColor={colors.textMuted}
        style={{ flex: 1, ...typography.body, paddingVertical: spacing.sm }}
        returnKeyType="search"
        onSubmitEditing={onSubmitEditing}
        clearButtonMode="while-editing"
      />
      {value.length > 0 ? (
        <PressableScale
          onPress={() => onChangeText('')}
          scaleTo={0.9}
          accessibilityLabel="Limpar busca"
          style={{
            width: 28,
            height: 28,
            borderRadius: 14,
            backgroundColor: colors.surfaceMuted,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <FontAwesome6 name="xmark" size={12} color={colors.textMuted} />
        </PressableScale>
      ) : null}
    </GlassChrome>
    <FieldError message={error} />
    </View>
  );
}
