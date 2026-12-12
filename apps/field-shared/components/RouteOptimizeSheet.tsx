import { Modal, Pressable, ScrollView, Text, View } from 'react-native';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { SuggestOptimizePayload } from '../routeDayTypes';
import { colors, radius, spacing, typography } from '../theme/tokens';
import { buttonIcons } from '../icons';
import { Button } from './Button';
import { GlassChrome } from './GlassSurface';
import { SheetHandle } from './SheetHandle';
import type { VisitListItem } from './VisitCard';
import { stopNumberForVisit } from '../visitRouteOrder';

type Props = {
  visible: boolean;
  loading?: boolean;
  applying?: boolean;
  suggestion: SuggestOptimizePayload | null;
  visitsById: Record<string, VisitListItem>;
  onDismiss: () => void;
  onApply: () => void;
};

function OrderColumn({
  title,
  visitIds,
  visitsById,
}: {
  title: string;
  visitIds: string[];
  visitsById: Record<string, VisitListItem>;
}) {
  return (
    <View style={{ flex: 1, minWidth: 0 }}>
      <Text style={{ ...typography.caption, fontWeight: '700', marginBottom: spacing.xs, color: colors.textMuted }}>
        {title}
      </Text>
      {visitIds.map((id, index) => {
        const visit = visitsById[id];
        if (!visit) {
          return null;
        }
        return (
          <Text key={id} style={{ ...typography.body, marginBottom: 4 }} numberOfLines={1}>
            {stopNumberForVisit(visit, index)}. {visit.client_name ?? visit.service_order?.number ?? 'Visita'}
          </Text>
        );
      })}
    </View>
  );
}

export function RouteOptimizeSheet({
  visible,
  loading,
  applying,
  suggestion,
  visitsById,
  onDismiss,
  onApply,
}: Props) {
  const insets = useSafeAreaInsets();

  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onDismiss}>
      <Pressable style={{ flex: 1, backgroundColor: colors.overlay, justifyContent: 'flex-end' }} onPress={onDismiss}>
        <Pressable onPress={(e) => e.stopPropagation()}>
          <GlassChrome
            style={{
              borderTopLeftRadius: radius.xl,
              borderTopRightRadius: radius.xl,
              paddingHorizontal: spacing.md,
              paddingBottom: Math.max(insets.bottom, spacing.md) + 88,
              maxHeight: '80%',
            }}
          >
            <SheetHandle />
            <Animated.View entering={FadeInDown.duration(220)}>
              <Text style={{ ...typography.titleLarge, marginTop: spacing.sm }}>Sugerir melhor ordem</Text>
              <Text style={{ ...typography.body, color: colors.textSecondary, marginTop: spacing.xs }}>
                Compare a agenda atual com uma ordem otimizada por proximidade. Nada muda até você confirmar.
              </Text>

              {loading ? (
                <Text style={{ ...typography.body, marginTop: spacing.lg, color: colors.textMuted }}>Calculando…</Text>
              ) : suggestion ? (
                <>
                  <Text style={{ ...typography.caption, marginTop: spacing.md, color: colors.textMuted }}>
                    {suggestion.metrics.with_coords}/{suggestion.metrics.stops} paradas com coordenadas
                    {suggestion.metrics.total_distance_m != null
                      ? ` · ${(suggestion.metrics.total_distance_m / 1000).toFixed(1)} km`
                      : ''}
                    {suggestion.metrics.total_duration_s != null
                      ? ` · ${Math.round(suggestion.metrics.total_duration_s / 60)} min`
                      : ''}
                  </Text>
                  {!suggestion.changed ? (
                    <Text style={{ ...typography.body, marginTop: spacing.md, color: colors.success }}>
                      A ordem atual já está otimizada para deslocamento.
                    </Text>
                  ) : (
                    <ScrollView style={{ marginTop: spacing.md, maxHeight: 220 }}>
                      <View style={{ flexDirection: 'row', gap: spacing.md }}>
                        <OrderColumn title="Atual" visitIds={suggestion.current_order} visitsById={visitsById} />
                        <OrderColumn title="Sugerida" visitIds={suggestion.suggested_order} visitsById={visitsById} />
                      </View>
                    </ScrollView>
                  )}
                </>
              ) : null}

              <View style={{ marginTop: spacing.lg, gap: spacing.xs }}>
                <Button
                  label="Aplicar ordem sugerida"
                  variant="success"
                  icon={buttonIcons.check}
                  fullWidth
                  loading={applying}
                  disabled={!suggestion?.changed || applying || loading}
                  onPress={onApply}
                />
                <Button
                  label="Manter ordem atual"
                  variant="ghost"
                  icon={buttonIcons.cancel}
                  fullWidth
                  disabled={applying}
                  onPress={onDismiss}
                />
              </View>
            </Animated.View>
          </GlassChrome>
        </Pressable>
      </Pressable>
    </Modal>
  );
}
