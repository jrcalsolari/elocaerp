import { Text, View } from 'react-native';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { PressableScale } from './PressableScale';

type Option<T extends string> = { value: T; label: string };

type Props<T extends string> = {
  options: Option<T>[];
  value: T;
  onChange: (value: T) => void;
  /** Cor do segmento ativo (padrão: ink). */
  accentColor?: string;
};

export function SegmentedPills<T extends string>({ options, value, onChange, accentColor = colors.ink }: Props<T>) {
  const haptics = useFieldHaptics();

  const select = (next: T) => {
    if (next === value) {
      return;
    }
    void haptics.selection();
    onChange(next);
  };

  return (
    <View
      style={{
        flexDirection: 'row',
        width: '100%',
        padding: 4,
        borderRadius: radius.pill,
        backgroundColor: colors.surfaceMuted,
        marginBottom: spacing.sm,
      }}
    >
      {options.map((option) => {
        const active = value === option.value;
        return (
          <PressableScale
            key={option.value}
            onPress={() => select(option.value)}
            scaleTo={0.97}
            style={{
              flex: 1,
              flexBasis: 0,
              minHeight: 44,
              borderRadius: radius.pill,
              alignItems: 'center',
              justifyContent: 'center',
              paddingHorizontal: spacing.sm,
              backgroundColor: active ? accentColor : 'transparent',
            }}
          >
            <Text
              style={{
                ...typography.caption,
                fontWeight: '600',
                color: active ? '#fff' : colors.textSecondary,
              }}
            >
              {option.label}
            </Text>
          </PressableScale>
        );
      })}
    </View>
  );
}
