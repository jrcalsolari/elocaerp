import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';

type Props = {
  label?: string;
  onPress: () => void;
  accentColor?: string;
};

export function ManagerHeaderCreateButton({ label = 'Novo', onPress, accentColor = colors.primary }: Props) {
  return (
    <PressableScale onPress={onPress} scaleTo={0.96}>
      <View
        style={{
          flexDirection: 'row',
          alignItems: 'center',
          gap: spacing.xs,
          backgroundColor: accentColor,
          paddingHorizontal: spacing.sm,
          paddingVertical: spacing.xs,
          borderRadius: radius.pill,
          minHeight: 36,
        }}
      >
        <FontAwesome6 name="plus" size={12} color="#fff" />
        <Text style={{ ...typography.caption, color: '#fff', fontWeight: '600' }}>{label}</Text>
      </View>
    </PressableScale>
  );
}
