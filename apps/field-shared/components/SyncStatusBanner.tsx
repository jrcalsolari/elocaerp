import { FontAwesome6 } from '@expo/vector-icons';
import { ActivityIndicator, Text, View } from 'react-native';
import { syncPushPhaseLabel, type SyncPushPhase } from '../syncQueueUi';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';

type Props = {
  pendingCount: number;
  message?: string;
  syncPhase?: SyncPushPhase;
  onPressSync?: () => void;
};

export function SyncStatusBanner({ pendingCount, message, syncPhase = 'idle', onPressSync }: Props) {
  const phaseHint = syncPushPhaseLabel(syncPhase);
  const showQueue = pendingCount > 0 || syncPhase === 'syncing' || syncPhase === 'failed';

  if (!showQueue && !message) {
    return null;
  }

  const failed = syncPhase === 'failed';
  const syncing = syncPhase === 'syncing';

  const tone = failed
    ? { stripe: colors.danger, iconBg: '#FECACA', fg: colors.danger }
    : syncing
      ? { stripe: colors.primary, iconBg: colors.accentSoft, fg: colors.primary }
      : { stripe: colors.ink, iconBg: colors.surfaceMuted, fg: colors.ink };

  return (
    <View style={{ marginTop: spacing.xs, marginBottom: spacing.sm }}>
      {showQueue ? (
        <PressableScale onPress={onPressSync} disabled={!onPressSync || syncing} scaleTo={0.98}>
          <GlassChrome
            style={{
              paddingVertical: spacing.md,
              paddingHorizontal: spacing.md,
              borderRadius: radius.lg,
              flexDirection: 'row',
              alignItems: 'center',
              gap: spacing.md,
              borderLeftWidth: 4,
              borderLeftColor: tone.stripe,
              ...shadow.card,
            }}
          >
            <View
              style={{
                width: 40,
                height: 40,
                borderRadius: 20,
                backgroundColor: tone.iconBg,
                alignItems: 'center',
                justifyContent: 'center',
              }}
            >
              {syncing ? (
                <ActivityIndicator size="small" color={tone.fg} />
              ) : (
                <FontAwesome6 name={failed ? 'triangle-exclamation' : 'cloud-arrow-up'} size={16} color={tone.fg} />
              )}
            </View>
            <View style={{ flex: 1 }}>
              <Text style={{ ...typography.subtitle, fontSize: 15, color: tone.fg }}>
                {syncing
                  ? pendingCount === 1
                    ? 'Enviando 1 operação…'
                    : `Enviando ${pendingCount} operações…`
                  : pendingCount === 1
                    ? '1 item na fila'
                    : `${pendingCount} itens na fila`}
              </Text>
              {phaseHint && !syncing ? (
                <Text style={{ ...typography.caption, marginTop: 4, color: colors.textMuted }}>{phaseHint}</Text>
              ) : null}
              {onPressSync && !syncing ? (
                <Text style={{ ...typography.caption, marginTop: 4, color: colors.ink, fontWeight: '600' }}>
                  Toque para sincronizar
                </Text>
              ) : null}
            </View>
            {onPressSync && !syncing ? <FontAwesome6 name="chevron-right" size={14} color={colors.textMuted} /> : null}
          </GlassChrome>
        </PressableScale>
      ) : null}
      {message ? (
        <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textSecondary }}>
          {message.includes('migrations') || message.includes('tenants:migrate')
            ? 'Não foi possível atualizar os dados. Avise o administrador.'
            : message}
        </Text>
      ) : null}
    </View>
  );
}
