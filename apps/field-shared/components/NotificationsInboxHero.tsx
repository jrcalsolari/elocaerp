import { FontAwesome6 } from '@expo/vector-icons';
import { Text, View } from 'react-native';
import { AnimatedNumber } from './AnimatedNumber';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';

type Props = {
  unread: number;
  total: number;
  accentColor?: string;
  scrollY?: unknown;
  onMarkAllRead?: () => void;
};

export function NotificationsInboxHero({ unread, total, accentColor = colors.primary, onMarkAllRead }: Props) {
  return (
    <GlassChrome
      style={{
        borderRadius: radius.xl,
        padding: spacing.md,
        marginBottom: spacing.sm,
        ...shadow.card,
      }}
    >
      <View style={{ height: 4, borderRadius: 2, backgroundColor: accentColor, marginBottom: spacing.md, width: '40%' }} />
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
        <View style={{ flex: 1 }}>
          <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 1.1 }}>
            Caixa de alertas
          </Text>
          <Text style={{ ...typography.titleLarge, fontSize: 20, marginTop: spacing.xs }}>Notificações</Text>
          <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: spacing.sm, marginTop: spacing.sm }}>
            <AnimatedNumber
              value={unread}
              style={{ ...typography.titleLarge, fontSize: 28, color: unread > 0 ? colors.ink : colors.textMuted }}
            />
            <Text style={{ ...typography.label, color: colors.textSecondary }}>não lidas</Text>
            <Text style={{ ...typography.caption, color: colors.textMuted }}>· {total} total</Text>
          </View>
        </View>
        <View
          style={{
            width: 48,
            height: 48,
            borderRadius: 24,
            backgroundColor: colors.surfaceMuted,
            alignItems: 'center',
            justifyContent: 'center',
          }}
        >
          <FontAwesome6 name="bell" size={20} color={unread > 0 ? accentColor : colors.textMuted} />
        </View>
      </View>
      {unread > 0 && onMarkAllRead ? (
        <PressableScale onPress={onMarkAllRead} scaleTo={0.98} style={{ marginTop: spacing.md }}>
          <View
            style={{
              backgroundColor: colors.ink,
              borderRadius: radius.pill,
              paddingVertical: spacing.sm,
              alignItems: 'center',
            }}
          >
            <Text style={{ ...typography.subtitle, fontSize: 14, color: '#fff' }}>Marcar todas como lidas</Text>
          </View>
        </PressableScale>
      ) : null}
    </GlassChrome>
  );
}
