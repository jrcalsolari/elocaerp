import { Text, View } from 'react-native';
import { syncOperationLabel, type SyncOperation } from '../storage';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { GlassListCard } from './GlassListCard';

type Props = {
  index: number;
  operation: SyncOperation;
  queuePhase: 'idle' | 'syncing' | 'failed';
};

function rowStatusLabel(phase: Props['queuePhase']): { text: string; color: string; bg: string } {
  if (phase === 'syncing') {
    return { text: 'Enviando', color: colors.primary, bg: colors.accentSoft };
  }
  if (phase === 'failed') {
    return { text: 'Falhou', color: colors.danger, bg: '#FEE2E2' };
  }
  return { text: 'Na fila', color: '#92400E', bg: '#FEF3C7' };
}

export function SyncQueueRow({ index, operation, queuePhase }: Props) {
  const status = rowStatusLabel(queuePhase);

  return (
    <GlassListCard>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.sm }}>
        <Text style={{ ...typography.timeHero, fontSize: 16, color: colors.textMuted }}>#{index + 1}</Text>
        <View
          style={{
            paddingHorizontal: 10,
            paddingVertical: 4,
            borderRadius: radius.pill,
            backgroundColor: status.bg,
          }}
        >
          <Text style={{ ...typography.caption, fontWeight: '600', color: status.color }}>{status.text}</Text>
        </View>
      </View>
      <Text style={{ ...typography.subtitle, marginTop: spacing.sm }}>{syncOperationLabel(operation)}</Text>
    </GlassListCard>
  );
}
