import { useEffect } from 'react';
import { Text, View } from 'react-native';
import Animated, { useAnimatedStyle, useSharedValue, withRepeat, withSequence, withSpring, withTiming } from 'react-native-reanimated';
import { formatAgendaDayLabel } from '../agenda';
import { formatScheduledTime } from '../fieldVisitUi';
import { colors, radius, shadow, spacing, typography } from '../theme/tokens';
import type { DispatchDaySummary } from './DispatchSummaryBar';
import type { VisitListItem } from './VisitCard';
import { GlassChrome } from './GlassSurface';
import { PressableScale } from './PressableScale';
import { StatusChip } from './StatusChip';

type Props = {
  date: string;
  summary: DispatchDaySummary;
  nextVisit: VisitListItem | null;
  accent?: string;
  onOpenNext?: () => void;
  /** Quando falso, não mostra o aviso de “nenhuma visita” no lugar do card. */
  showEmptyNext?: boolean;
  /** @deprecated Parallax desativado — evita sobreposição com a lista. */
  scrollY?: unknown;
};

export function DayHero({ date, summary, nextVisit, accent = colors.primary, onOpenNext, showEmptyNext = true }: Props) {
  const dayLabel = formatAgendaDayLabel(date);
  const total = Math.max(summary.total, 1);
  const done = summary.completed;
  const progressTarget = Math.min(1, done / total);
  const progress = useSharedValue(progressTarget);
  const breathe = useSharedValue(1);

  useEffect(() => {
    progress.value = withSpring(progressTarget, { damping: 20, stiffness: 90 });
  }, [progress, progressTarget]);

  useEffect(() => {
    breathe.value = withRepeat(
      withSequence(withTiming(1.08, { duration: 2800 }), withTiming(1, { duration: 2800 })),
      -1,
      true,
    );
  }, [breathe]);

  const progressStyle = useAnimatedStyle(() => ({
    transform: [{ scaleX: Math.max(progress.value, 0.02) }],
  }));

  const orbStyle = useAnimatedStyle(() => ({
    opacity: 0.22,
    transform: [{ scale: breathe.value }],
  }));

  const openPct = summary.total > 0 ? Math.round((summary.scheduled / summary.total) * 100) : 0;

  return (
    <View style={{ marginBottom: spacing.md }}>
      <GlassChrome
        style={{
          borderRadius: radius.xl,
          overflow: 'hidden',
          ...shadow.card,
        }}
      >
        <Animated.View
          pointerEvents="none"
          style={[
            {
              position: 'absolute',
              top: -48,
              right: -32,
              width: 120,
              height: 120,
              borderRadius: 60,
              backgroundColor: accent,
            },
            orbStyle,
          ]}
        />
        <View style={{ height: 4, backgroundColor: accent }} />

        <View style={{ padding: spacing.md }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <View style={{ flex: 1 }}>
              <Text
                style={{
                  ...typography.caption,
                  color: accent,
                  textTransform: 'uppercase',
                  letterSpacing: 1.2,
                  fontFamily: typography.subtitle.fontFamily,
                }}
              >
                {dayLabel}
              </Text>
              <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: spacing.sm, marginTop: spacing.xs }}>
                <Text style={{ ...typography.titleLarge, fontSize: 32 }}>{summary.total}</Text>
                <Text style={{ ...typography.label, color: colors.textMuted }}>
                  {summary.total === 1 ? 'visita' : 'visitas'}
                </Text>
              </View>
            </View>
            <View
              style={{
                backgroundColor: colors.surfaceMuted,
                borderRadius: radius.md,
                paddingVertical: spacing.sm,
                paddingHorizontal: spacing.md,
                alignItems: 'center',
                minWidth: 72,
              }}
            >
              <Text style={{ ...typography.subtitle, fontSize: 16, color: accent }}>{openPct}%</Text>
              <Text style={{ ...typography.caption, fontSize: 11 }}>em aberto</Text>
            </View>
          </View>

          <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginTop: spacing.sm }}>
            <Text style={typography.caption}>
              {done === 1 ? '1 concluída' : `${done} concluídas`}
            </Text>
            <Text style={typography.caption}>
              {summary.impeded === 1 ? '1 impedida' : `${summary.impeded} impedidas`}
            </Text>
          </View>

          <View
            style={{
              marginTop: spacing.md,
              height: 6,
              borderRadius: radius.pill,
              backgroundColor: colors.surfaceMuted,
              overflow: 'hidden',
            }}
          >
            <Animated.View
              style={[
                {
                  height: '100%',
                  width: '100%',
                  backgroundColor: accent,
                  borderRadius: radius.pill,
                  transformOrigin: 'left center',
                },
                progressStyle,
              ]}
            />
          </View>

          {nextVisit ? (
            <PressableScale onPress={onOpenNext} disabled={!onOpenNext} style={{ marginTop: spacing.md }}>
              <View
                style={{
                  borderRadius: radius.lg,
                  backgroundColor: colors.ink,
                  padding: spacing.md,
                }}
              >
                <Text style={{ ...typography.caption, color: 'rgba(255,255,255,0.65)' }}>Próxima visita</Text>
                <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: spacing.md, marginTop: spacing.sm }}>
                  <Text style={{ ...typography.timeHero, color: '#FFFFFF', fontSize: 20 }}>{formatScheduledTime(nextVisit.scheduled_at)}</Text>
                  <View style={{ flex: 1 }}>
                    <Text style={{ ...typography.subtitle, color: '#FFFFFF' }} numberOfLines={2}>
                      {nextVisit.client_name ?? nextVisit.service_order?.number ?? 'Visita'}
                    </Text>
                    {nextVisit.address_label ? (
                      <Text style={{ ...typography.caption, color: 'rgba(255,255,255,0.7)', marginTop: 4 }} numberOfLines={2}>
                        {nextVisit.address_label}
                      </Text>
                    ) : null}
                  </View>
                </View>
                <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: spacing.sm }}>
                  <StatusChip status={nextVisit.status} />
                  {onOpenNext ? (
                    <View
                      style={{
                        backgroundColor: '#FFFFFF',
                        paddingHorizontal: spacing.md,
                        paddingVertical: spacing.xs,
                        borderRadius: radius.pill,
                      }}
                    >
                      <Text style={{ ...typography.subtitle, fontSize: 14, color: colors.ink }}>Abrir</Text>
                    </View>
                  ) : null}
                </View>
              </View>
            </PressableScale>
          ) : showEmptyNext ? (
            <Text style={{ ...typography.body, color: colors.textSecondary, marginTop: spacing.md }}>
              Nenhuma visita em aberto neste dia.
            </Text>
          ) : null}
        </View>
      </GlassChrome>
    </View>
  );
}
