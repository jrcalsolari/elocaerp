import { Text, View } from 'react-native';
import { visitStatusLabel } from '../fieldVisitUi';
import { statusColor } from '../theme/statusColors';
import { colors, radius, typography } from '../theme/tokens';

type Props = {
  /** Status de visita (app técnico). */
  status?: string;
  labels?: Record<string, string>;
  /** Rótulo pronto (listagens ERP / Despacho). */
  label?: string;
  tone?: string;
};

function erpTonePalette(tone?: string): { bg: string; text: string } {
  switch (tone) {
    case 'success':
    case 'green':
    case 'emerald':
      return { bg: '#DCFCE7', text: colors.success };
    case 'warning':
    case 'amber':
      return { bg: '#FEF3C7', text: colors.warning };
    case 'danger':
    case 'red':
      return { bg: '#FEE2E2', text: colors.danger };
    default:
      return { bg: colors.surfaceMuted, text: colors.textSecondary };
  }
}

export function StatusChip({ status, labels, label, tone }: Props) {
  if (label) {
    const palette = erpTonePalette(tone);
    return (
      <View
        style={{
          alignSelf: 'flex-start',
          backgroundColor: palette.bg,
          paddingHorizontal: 10,
          paddingVertical: 4,
          borderRadius: radius.pill,
        }}
      >
        <Text style={{ ...typography.caption, fontWeight: '600', color: palette.text }}>{label}</Text>
      </View>
    );
  }

  const palette = statusColor(status ?? '');
  return (
    <View
      style={{
        alignSelf: 'flex-start',
        backgroundColor: palette.bg,
        paddingHorizontal: 10,
        paddingVertical: 4,
        borderRadius: radius.pill,
      }}
    >
      <Text style={{ ...typography.caption, fontWeight: '600', color: palette.text }}>
        {visitStatusLabel(status ?? '', labels)}
      </Text>
    </View>
  );
}
