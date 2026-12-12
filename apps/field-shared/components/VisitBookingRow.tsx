import { FontAwesome6 } from '@expo/vector-icons';
import { Linking, Platform, Text, View, type ViewStyle } from 'react-native';
import { formatScheduledTime } from '../fieldVisitUi';
import { resolveActivityColor, withHexAlpha } from '../theme/activityColor';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import { useFieldHaptics } from '../hooks/useFieldHaptics';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import { StatusChip } from './StatusChip';
import type { VisitListItem } from './VisitCard';

type Props = {
  visit: VisitListItem;
  onPress: () => void;
  onOpenMaps?: () => void;
  style?: ViewStyle;
  /** Primeira visita operacional da lista — destaque visual */
  isNext?: boolean;
  /** Último item da timeline (esconde linha) */
  isLast?: boolean;
  /** Visita concluída — peso reduzido */
  dimmed?: boolean;
  /** Número da parada na rota do dia (1-based) */
  stopNumber?: number;
};

function spineColor(status: string, isNext: boolean, accent: string): string {
  if (status === 'completed') {
    return colors.success;
  }
  if (status === 'impeded' || status === 'cancelled') {
    return colors.danger;
  }
  if (isNext) {
    return withHexAlpha(accent, '99');
  }
  return colors.borderSubtle;
}

export function VisitBookingRow({
  visit,
  onPress,
  onOpenMaps,
  style,
  isNext = false,
  isLast = false,
  dimmed = false,
  stopNumber,
}: Props) {
  const haptics = useFieldHaptics();
  const accent = resolveActivityColor(visit.activity_type?.color);
  const opacity = dimmed ? 0.55 : 1;
  const hasMaps = (visit.latitude != null && visit.longitude != null) || Boolean(onOpenMaps);

  const openMaps = () => {
    void haptics.lightImpact();
    if (onOpenMaps) {
      onOpenMaps();
      return;
    }
    if (visit.latitude != null && visit.longitude != null) {
      void Linking.openURL(
        `https://www.google.com/maps/search/?api=1&query=${visit.latitude},${visit.longitude}`,
      );
    }
  };

  return (
    <PressableScale
      onPress={() => {
        void haptics.selection();
        onPress();
      }}
      accessibilityRole="button"
      scaleTo={isNext ? 0.98 : 0.99}
      style={{ width: '100%', alignSelf: 'stretch' }}
    >
      <View
        style={[
          {
            flexDirection: 'row',
            alignItems: 'flex-start',
            width: '100%',
            marginBottom: spacing.md,
            opacity,
            overflow: 'visible',
          },
          style,
        ]}
      >
        <View style={{ width: 78, alignItems: 'center' }}>
          {stopNumber != null ? (
            <View
              style={{
                width: 28,
                height: 28,
                borderRadius: 14,
                backgroundColor: isNext ? colors.ink : colors.surfaceMuted,
                alignItems: 'center',
                justifyContent: 'center',
                marginBottom: 4,
              }}
            >
              <Text style={{ ...typography.caption, fontWeight: '700', color: isNext ? '#fff' : colors.textSecondary }}>
                {stopNumber}
              </Text>
            </View>
          ) : null}
          <Text
            numberOfLines={1}
            style={{ ...typography.timeHero, fontSize: isNext ? 20 : 16, color: isNext ? colors.ink : colors.textSecondary }}
          >
            {formatScheduledTime(visit.scheduled_at)}
          </Text>
          {!isLast ? (
            <View
              style={{
                width: 2,
                height: 32,
                backgroundColor: spineColor(visit.status, isNext, accent),
                marginTop: spacing.xs,
                borderRadius: 1,
              }}
            />
          ) : null}
        </View>

        <GlassChrome
          style={{
            flex: 1,
            minWidth: 0,
            borderRadius: radius.lg,
            padding: spacing.md,
            borderLeftWidth: 4,
            borderLeftColor: accent,
            ...(Platform.OS === 'ios' ? (isNext ? shadow.elevated : shadow.card) : {}),
          }}
        >
          <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.sm }}>
            <Text style={{ ...typography.caption, color: colors.textMuted, flex: 1 }} numberOfLines={1}>
              {visit.service_order?.number ?? 'O.S.'}
            </Text>
            {isNext ? (
              <View
                style={{
                  backgroundColor: colors.ink,
                  paddingHorizontal: 8,
                  paddingVertical: 3,
                  borderRadius: radius.pill,
                }}
              >
                <Text style={{ ...typography.caption, fontSize: 10, fontWeight: '700', color: '#fff', letterSpacing: 0.6 }}>
                  PRÓXIMA
                </Text>
              </View>
            ) : null}
          </View>
          <Text style={{ ...typography.title, marginTop: 4, fontSize: isNext ? 20 : 18 }} numberOfLines={2}>
            {visit.client_name ?? 'Cliente não informado'}
          </Text>
          {visit.address_label ? (
            <Text style={{ ...typography.caption, marginTop: spacing.xs }} numberOfLines={2}>
              {visit.address_label}
            </Text>
          ) : null}
          {visit.technician_name ? (
            <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 2 }} numberOfLines={1}>
              {visit.technician_name}
            </Text>
          ) : null}
          <View
            style={{
              flexDirection: 'row',
              flexWrap: 'wrap',
              alignItems: 'center',
              gap: spacing.xs,
              marginTop: spacing.sm,
            }}
          >
            <StatusChip status={visit.status} />
            {visit.activity_type?.name ? (
              <View style={{ backgroundColor: withHexAlpha(accent, '22'), paddingHorizontal: 8, paddingVertical: 2, borderRadius: radius.pill }}>
                <Text style={{ ...typography.caption, color: accent, fontSize: 11, fontWeight: '600' }} numberOfLines={1}>
                  {visit.activity_type.name}
                </Text>
              </View>
            ) : null}
          </View>
        </GlassChrome>

        <View style={{ justifyContent: 'center', paddingLeft: spacing.xs }}>
          {hasMaps ? (
            <PressableScale
              onPress={openMaps}
              scaleTo={0.92}
              style={{
                width: 40,
                height: 40,
                borderRadius: 20,
                backgroundColor: colors.ink,
                alignItems: 'center',
                justifyContent: 'center',
              }}
              accessibilityLabel="Abrir mapa"
            >
              <FontAwesome6 name="location-arrow" size={14} color="#fff" />
            </PressableScale>
          ) : (
            <FontAwesome6 name="chevron-right" size={14} color={colors.textMuted} />
          )}
        </View>
      </View>
    </PressableScale>
  );
}
