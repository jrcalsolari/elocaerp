import { useEffect, useRef } from 'react';
import { ScrollView, Text, View } from 'react-native';
import { Gesture, GestureDetector } from 'react-native-gesture-handler';
import Animated, { clamp, useAnimatedStyle, useSharedValue, withSpring } from 'react-native-reanimated';
import { formatAgendaDayLabel } from '../agenda';
import { formatVisitMapTime } from '../mapUi';
import type { VisitListItem } from './VisitCard';
import { Button } from './Button';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import { SheetHandle } from './SheetHandle';
import { resolveActivityColor } from '../theme/activityColor';
import { colors, radius, spacing, typography, shadow } from '../theme/tokens';

const EXPAND_DRAG = 160;
const SHEET_GAP = 12;
const SPRING = { damping: 22, stiffness: 220, overshootClamping: true };

type Props = {
  dateIso: string;
  visitCount: number;
  mapPinCount: number;
  summaryExtra?: string;
  nextVisit?: VisitListItem | null;
  previewVisits?: VisitListItem[];
  onPressNext?: () => void;
  onPressVisit?: (visitId: string) => void;
  onStartRoute?: () => void;
  footerHint?: string;
  accentColor?: string;
  bottomInset: number;
  /** Altura da área do mapa, para a folha não passar do calendário. */
  containerHeight?: number;
  /** Limite inferior do calendário. A folha para abaixo deste ponto. */
  topLimit?: number;
};

export function MapVisitBottomSheet({
  dateIso,
  visitCount,
  mapPinCount,
  summaryExtra,
  nextVisit,
  previewVisits = [],
  onPressNext,
  onPressVisit,
  onStartRoute,
  footerHint,
  accentColor = colors.primary,
  bottomInset,
  containerHeight = 0,
  topLimit = 0,
}: Props) {
  const accentBar = resolveActivityColor(nextVisit?.activity_type?.color, accentColor);
  const progress = useSharedValue(0);
  const dragStart = useSharedValue(0);
  const listRoom = useSharedValue(220);
  const headerHeight = useRef(200);

  const syncRoom = (header = headerHeight.current) => {
    headerHeight.current = header;
    if (containerHeight <= 0 || topLimit <= 0) {
      listRoom.value = 220;
      return;
    }
    const room = containerHeight - bottomInset - topLimit - SHEET_GAP - spacing.sm - header - spacing.sm - spacing.md;
    listRoom.value = Math.max(120, room);
  };

  useEffect(() => {
    syncRoom();
  }, [containerHeight, topLimit, bottomInset]);

  const pan = Gesture.Pan()
    .onBegin(() => {
      dragStart.value = progress.value;
    })
    .onUpdate((event) => {
      progress.value = clamp(dragStart.value - event.translationY / EXPAND_DRAG, 0, 1);
    })
    .onEnd((event) => {
      const projected = progress.value - event.velocityY / 1400;
      progress.value = withSpring(projected > 0.5 ? 1 : 0, SPRING);
    });

  const expandedBlockStyle = useAnimatedStyle(() => ({
    opacity: progress.value,
    maxHeight: progress.value * listRoom.value,
    marginTop: progress.value * spacing.sm,
    overflow: 'hidden' as const,
  }));

  const dragHintStyle = useAnimatedStyle(() => ({
    opacity: 1 - progress.value,
    maxHeight: (1 - progress.value) * 28,
    marginTop: (1 - progress.value) * spacing.sm,
    overflow: 'hidden' as const,
  }));

  const extraVisits = previewVisits.filter((visit) => visit.id !== nextVisit?.id).slice(0, 4);

  return (
      <Animated.View
        style={{
          position: 'absolute',
          left: spacing.md,
          right: spacing.md,
          bottom: bottomInset,
          zIndex: 8,
        }}
      >
        <GlassChrome
          style={{
            borderRadius: radius.xl,
            paddingTop: spacing.sm,
            paddingHorizontal: spacing.md,
            paddingBottom: spacing.md,
            ...shadow.elevated,
          }}
        >
          <GestureDetector gesture={pan}>
          <View
            onLayout={(event) => {
              syncRoom(event.nativeEvent.layout.height);
            }}
          >
          <SheetHandle />
          <Text style={{ ...typography.caption, color: colors.textMuted, textTransform: 'uppercase', letterSpacing: 0.8 }}>
            {formatAgendaDayLabel(dateIso)}
          </Text>
          <Text style={{ ...typography.subtitle, marginTop: spacing.xs }}>
            {visitCount === 1 ? '1 visita' : `${visitCount} visitas`} · {mapPinCount} no mapa
          </Text>
          {summaryExtra ? (
            <Text style={{ ...typography.body, marginTop: 2, color: colors.ink, fontWeight: '600' }}>{summaryExtra}</Text>
          ) : null}
          {onStartRoute ? (
            <View style={{ marginTop: spacing.sm }}>
              <Button label="Iniciar rota do dia" variant="warning" icon="route" fullWidth onPress={onStartRoute} />
            </View>
          ) : null}
          {nextVisit || extraVisits.length > 0 ? (
            <Animated.Text style={[{ ...typography.caption, color: colors.textMuted, textAlign: 'center' }, dragHintStyle]}>
              Arraste para ver as visitas
            </Animated.Text>
          ) : null}
          </View>
          </GestureDetector>

          <Animated.View style={expandedBlockStyle}>
            <ScrollView nestedScrollEnabled showsVerticalScrollIndicator={false} keyboardShouldPersistTaps="handled">
            {nextVisit && onPressNext ? (
              <PressableScale onPress={onPressNext}>
                <View
                  style={{
                    padding: spacing.md,
                    borderRadius: radius.lg,
                    backgroundColor: colors.canvas,
                    borderLeftWidth: 4,
                    borderLeftColor: accentBar,
                  }}
                >
                  <Text style={{ ...typography.caption, color: colors.textMuted }}>
                    Próxima visita · {formatVisitMapTime(nextVisit.scheduled_at)}
                  </Text>
                  <Text style={{ ...typography.titleLarge, fontSize: 20, marginTop: 4 }} numberOfLines={1}>
                    {nextVisit.client_name ?? nextVisit.service_order?.number ?? 'Visita'}
                  </Text>
                  {nextVisit.service_order?.number ? (
                    <Text style={{ ...typography.caption, marginTop: 4, color: colors.textSecondary }}>
                      {nextVisit.service_order.number}
                    </Text>
                  ) : null}
                  <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.ink, fontWeight: '600' }}>
                    Abrir detalhe →
                  </Text>
                </View>
              </PressableScale>
            ) : null}
            {extraVisits.map((visit) => (
              <PressableScale
                key={visit.id}
                onPress={() => onPressVisit?.(visit.id)}
                style={{
                  paddingVertical: spacing.sm,
                  borderTopWidth: 1,
                  borderTopColor: colors.borderSubtle,
                }}
              >
                <Text style={{ ...typography.caption, color: colors.textMuted }}>{formatVisitMapTime(visit.scheduled_at)}</Text>
                <Text style={{ ...typography.subtitle, marginTop: 2 }} numberOfLines={1}>
                  {visit.client_name ?? visit.service_order?.number ?? 'Visita'}
                </Text>
              </PressableScale>
            ))}
            </ScrollView>
          </Animated.View>

          {footerHint ? (
            <Text style={{ ...typography.caption, marginTop: spacing.sm, textAlign: 'center', color: colors.textMuted }}>{footerHint}</Text>
          ) : null}
        </GlassChrome>
      </Animated.View>
  );
}
