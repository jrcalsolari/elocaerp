import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { PressableScale } from './PressableScale';

type Props = {
  icon: keyof typeof FontAwesome6.glyphMap;
  label: string;
  subtitle?: string;
  onPress: () => void;
  tone?: 'default' | 'danger';
};

export function MenuScreenLink({ icon, label, subtitle, onPress, tone = 'default' }: Props) {
  const haptics = useFieldHaptics();

  return (
    <PressableScale
      onPress={() => {
        void haptics.lightImpact();
        onPress();
      }}
    >
      <View
        style={{
          flexDirection: 'row',
          alignItems: 'center',
          paddingVertical: spacing.md,
          gap: spacing.md,
          minHeight: 56,
        }}
      >
        <View
          style={{
            width: 44,
            height: 44,
            borderRadius: 22,
            backgroundColor: tone === 'danger' ? '#FEE2E2' : colors.surfaceMuted,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <FontAwesome6 name={icon} size={18} color={tone === 'danger' ? colors.danger : colors.ink} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={{ ...typography.subtitle, color: tone === 'danger' ? colors.danger : colors.text }}>{label}</Text>
          {subtitle ? <Text style={{ ...typography.caption, marginTop: 2, color: colors.textMuted }}>{subtitle}</Text> : null}
        </View>
        <FontAwesome6 name="chevron-right" size={12} color={colors.textMuted} />
      </View>
    </PressableScale>
  );
}
