import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { colors, spacing, typography } from '../theme/tokens';

type Props = {
  visible: boolean;
  manualOffline?: boolean;
};

export function OfflineBanner({ visible, manualOffline }: Props) {
  if (!visible) {
    return null;
  }

  const copy = manualOffline
    ? 'Modo offline — fila local até sincronizar'
    : 'Sem conexão — enfileirando operações';

  return (
    <View
      accessibilityRole="text"
      accessibilityLiveRegion="polite"
      style={{
        backgroundColor: colors.ink,
        paddingVertical: spacing.sm,
        paddingHorizontal: spacing.md,
        flexDirection: 'row',
        alignItems: 'center',
        justifyContent: 'center',
        gap: spacing.sm,
      }}
    >
      <FontAwesome6 name="wifi" size={14} color="rgba(255,255,255,0.5)" />
      <Text style={{ ...typography.caption, color: '#FFFFFF', fontWeight: '600', flex: 1, textAlign: 'center' }}>{copy}</Text>
    </View>
  );
}
