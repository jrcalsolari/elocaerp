import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import Animated, { useAnimatedScrollHandler, useSharedValue } from 'react-native-reanimated';
import { CockpitHeroPanel } from '../../../field-shared/components/CockpitHeroPanel';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { MetricCard } from '../../../field-shared/components/MetricCard';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { useHeroRefreshPulse } from '../../../field-shared/hooks/useHeroRefreshPulse';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MenuStackParamList } from '../navigation/types';

const AnimatedScrollView = Animated.createAnimatedComponent(ScrollView);

export function ProductivityScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { loadProductivity, bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [metrics, setMetrics] = useState({
    completed_30d: 0,
    impeded_30d: 0,
    scheduled_open: 0,
    status_events_30d: 0,
    on_site_hours_30d: 0,
    period_days: 30,
  });
  const [refreshing, setRefreshing] = useState(false);
  const [loading, setLoading] = useState(true);
  const heroPulse = useHeroRefreshPulse(refreshing);
  const scrollY = useSharedValue(0);
  const onScroll = useAnimatedScrollHandler((event) => {
    scrollY.value = event.contentOffset.y;
  });

  const refresh = useCallback(async () => {
    setRefreshing(true);
    setMetrics(await loadProductivity());
    setRefreshing(false);
    setLoading(false);
  }, [loadProductivity]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const secondary = [
    { label: 'Impedidas (30 dias)', value: metrics.impeded_30d, tone: 'warning' as const },
    { label: 'Abertas agora', value: metrics.scheduled_open, tone: 'neutral' as const },
    { label: 'Transições (30 dias)', value: metrics.status_events_30d, tone: 'neutral' as const },
    { label: 'Horas em atendimento', value: metrics.on_site_hours_30d ?? 0, tone: 'success' as const },
  ];

  return (
    <FieldStackScaffold
      title="Produtividade"
      subtitle={`Últimos ${metrics.period_days} dias`}
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'circle-check', label: 'Concluídas', value: metrics.completed_30d },
        { icon: 'bolt', label: 'Transições', value: metrics.status_events_30d },
      ]}
    >
      <AnimatedScrollView
        onScroll={onScroll}
        scrollEventThrottle={16}
        contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} tintColor={primary} />}
      >
        {loading ? <VisitListSkeleton rows={2} /> : null}
        {!loading ? (
          <>
            <FadeInUp key={`hero-${heroPulse}`}>
              <CockpitHeroPanel
                label="Visitas concluídas no período"
                value={metrics.completed_30d}
                tone="success"
                accentColor={primary}
                scrollY={scrollY}
              />
            </FadeInUp>
            <FadeInUp key={`grid-${heroPulse}`} delay={40}>
              <MenuGlassSection title="Detalhes">
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
                  {secondary.map((card) => (
                    <MetricCard key={card.label} label={card.label} value={card.value} tone={card.tone} />
                  ))}
                </View>
              </MenuGlassSection>
            </FadeInUp>
            <Text style={{ ...typography.caption, marginTop: spacing.lg, color: colors.textMuted, textAlign: 'center' }}>
              Métricas calculadas com base nas transições registradas no app.
            </Text>
          </>
        ) : null}
      </AnimatedScrollView>
    </FieldStackScaffold>
  );
}
