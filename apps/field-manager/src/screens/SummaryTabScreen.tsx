import { useNavigation } from '@react-navigation/native';
import { useCallback, useEffect, useState } from 'react';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { useAnimatedScrollHandler, useSharedValue } from 'react-native-reanimated';
import { colors, formatHttpError, shiftIsoDate, spacing, todayIsoDate, typography, visitStatusLabelFromCatalog } from '../../../field-shared';
import { MenuGlassSection } from '../../../field-shared/components/MenuGlassSection';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { GreetingHeader } from '../../../field-shared/components/GreetingHeader';
import { MenuScreenLink } from '../../../field-shared/components/MenuScreenLink';
import { CompactMetricGrid, type CompactMetricItem } from '../../../field-shared/components/CompactMetricGrid';
import { metricToneFromCockpit } from '../../../field-shared/components/MetricCard';
import { useHeroRefreshPulse } from '../../../field-shared/hooks/useHeroRefreshPulse';
import { FontAwesome6 } from '@expo/vector-icons';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { WeekStrip } from '../../../field-shared/components/WeekStrip';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { statusColor } from '../../../field-shared/theme/statusColors';
import { CockpitChartView } from '../components/cockpit/CockpitChartView';
import type { CockpitChartModel } from '../components/cockpit/cockpitChartTypes';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';

type CockpitWidget = {
  key: string;
  label: string;
  value: number;
  tone?: string;
};

type TeamRow = {
  field_technician_id: string;
  name: string | null;
  visits_by_status: Record<string, number>;
  visits_total: number;
};

const CHARTS = ['field_agenda_buckets', 'field_execution_breakdown', 'field_open_by_technician', 'field_completed_technician'];

const STATUS_ORDER = ['scheduled', 'en_route', 'in_progress', 'paused', 'completed', 'impeded', 'pending', 'cancelled'];

const AnimatedScrollView = Animated.createAnimatedComponent(ScrollView);

const WIDGET_ICONS: Record<string, keyof typeof FontAwesome6.glyphMap> = {
  field_visits_today: 'calendar-day',
  field_visits_tomorrow: 'calendar-plus',
  field_visits_overdue: 'triangle-exclamation',
  field_visits_in_progress: 'person-digging',
};

export function SummaryTabScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<FieldStackParamList>>();
  const { bootstrap, loadFieldDashboard, loadTeamDay } = useManagerSession();
  const insets = useSafeAreaInsets();
  const accent = colors.primary;

  const [widgets, setWidgets] = useState<CockpitWidget[]>([]);
  const [charts, setCharts] = useState<CockpitChartModel[]>([]);
  const [teamDate, setTeamDate] = useState(todayIsoDate());
  const [team, setTeam] = useState<TeamRow[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const [teamError, setTeamError] = useState('');
  const heroPulse = useHeroRefreshPulse(refreshing);
  const scrollY = useSharedValue(0);
  const onScroll = useAnimatedScrollHandler((event) => {
    scrollY.value = event.contentOffset.y;
  });

  const fetchDashboard = useCallback(async (mode: 'initial' | 'refresh' = 'initial') => {
    if (mode === 'refresh') {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError('');
    setTeamError('');
    const [dashboardResult, teamResult] = await Promise.allSettled([loadFieldDashboard(), loadTeamDay(teamDate)]);
    if (dashboardResult.status === 'fulfilled') {
      setWidgets(dashboardResult.value.widgets);
      setCharts(dashboardResult.value.charts);
    } else {
      setError(formatHttpError(dashboardResult.reason, 'Não foi possível carregar os indicadores.'));
    }
    if (teamResult.status === 'fulfilled') {
      setTeam(teamResult.value.technicians);
    } else {
      setTeam([]);
      setTeamError(formatHttpError(teamResult.reason, 'Não foi possível carregar a equipe.'));
    }
    setLoading(false);
    setRefreshing(false);
  }, [loadFieldDashboard, loadTeamDay, teamDate]);

  useEffect(() => {
    void fetchDashboard(widgets.length === 0 ? 'initial' : 'refresh');
  }, [fetchDashboard]);

  const openDespacho = (date?: string, technicianId?: string) => {
    navigation.navigate('VisitsList', { date: date ?? todayIsoDate(), technicianId });
  };

  const openMenu = (screen: 'TeamPendings' | 'TeamExpenses' | 'TeamTickets') => {
    navigation.navigate(screen);
  };

  const metricItems: CompactMetricItem[] = widgets.map((widget, index) => ({
    key: widget.key,
    label: widget.label,
    value: widget.value,
    tone: metricToneFromCockpit(widget.tone),
    icon: WIDGET_ICONS[widget.key] ?? (index === 0 ? 'calendar-day' : 'hashtag'),
    onPress: () =>
      openDespacho(widget.key === 'field_visits_tomorrow' ? shiftIsoDate(todayIsoDate(), 1) : todayIsoDate()),
  }));
  const visibleCharts = CHARTS.map((id) => charts.find((chart) => chart.id === id)).filter((chart): chart is CockpitChartModel => chart != null);
  const teamTotal = team.reduce((sum, row) => sum + row.visits_total, 0);

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <AnimatedScrollView
        style={{ flex: 1 }}
        onScroll={onScroll}
        scrollEventThrottle={16}
        contentContainerStyle={{
          padding: spacing.md,
          paddingTop: insets.top + spacing.md,
          paddingBottom: tabBarContentPaddingBottom,
          flexGrow: 1,
        }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => fetchDashboard('refresh')} tintColor={accent} />}
      >
        <GreetingHeader
          displayName={bootstrap?.company_name ?? 'Gestor'}
          accent={accent}
          companyName={bootstrap?.company_name}
          logoUrl={bootstrap?.logo_url}
        />

        {loading && widgets.length === 0 ? <VisitListSkeleton rows={3} /> : null}
        {error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.md }}>{error}</Text> : null}

        <SectionHeader title="Operação agora" />
        {metricItems.length > 0 ? (
          <FadeInUp key={`metrics-${heroPulse}`}>
            <CompactMetricGrid items={metricItems} columns={3} accentColor={accent} />
          </FadeInUp>
        ) : null}

        <SectionHeader title="Equipe no dia" trailing={<Text style={{ ...typography.caption, color: colors.textMuted }}>{teamTotal} visitas</Text>} />
        {teamError ? <Text style={{ ...typography.caption, color: colors.danger, marginBottom: spacing.sm }}>{teamError}</Text> : null}
        <WeekStrip selectedDate={teamDate} onSelectDate={setTeamDate} accent={accent} />
        {team.length === 0 && !loading ? (
          <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: spacing.sm }}>Nenhum colaborador com licença ativa.</Text>
        ) : (
          team.map((row) => (
            <PressableScale
              key={row.field_technician_id}
              onPress={() => openDespacho(teamDate, row.field_technician_id)}
              style={{ marginTop: spacing.sm }}
            >
              <GlassListCard style={{ marginBottom: 0 }}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
                  <Text style={{ ...typography.subtitle, flex: 1 }} numberOfLines={1}>
                    {row.name ?? 'Colaborador'}
                  </Text>
                  <Text style={{ ...typography.subtitle, color: accent }}>{row.visits_total}</Text>
                </View>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.sm }}>
                  {STATUS_ORDER.filter((status) => (row.visits_by_status[status] ?? 0) > 0).map((status) => {
                    const tone = statusColor(status);
                    return (
                      <View key={status} style={{ backgroundColor: tone.bg, borderRadius: 999, paddingHorizontal: 8, paddingVertical: 4 }}>
                        <Text style={{ ...typography.caption, color: tone.text }}>
                          {row.visits_by_status[status]} {visitStatusLabelFromCatalog(status)}
                        </Text>
                      </View>
                    );
                  })}
                  {row.visits_total === 0 ? (
                    <Text style={{ ...typography.caption, color: colors.textMuted }}>Sem visitas neste dia</Text>
                  ) : null}
                </View>
              </GlassListCard>
            </PressableScale>
          ))
        )}

        {visibleCharts.length > 0 ? <SectionHeader title="Gráficos de campo" /> : null}
        {visibleCharts.map((chart) => (
          <CockpitChartView key={chart.id} chart={chart} />
        ))}

        <SectionHeader title="Para acompanhar" />
        <MenuGlassSection>
          <MenuScreenLink
            icon="clipboard-list"
            label="Pendências da equipe"
            subtitle="O que ficou em aberto nas visitas"
            onPress={() => openMenu('TeamPendings')}
          />
          <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          <MenuScreenLink
            icon="wallet"
            label="Despesas da equipe"
            subtitle="Lançamentos recentes"
            onPress={() => openMenu('TeamExpenses')}
          />
          <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          <MenuScreenLink
            icon="ticket"
            label="Chamados abertos"
            subtitle="Atendimento que ainda não virou visita"
            onPress={() => openMenu('TeamTickets')}
          />
          <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          <MenuScreenLink
            icon="calendar-day"
            label="Despacho de hoje"
            subtitle="Agenda operacional da equipe"
            onPress={() => openDespacho(todayIsoDate())}
          />
          <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          <MenuScreenLink
            icon="circle-plus"
            label="Nova visita"
            subtitle="Criar O.S. e atribuir colaborador"
            onPress={() => navigation.navigate('CreateVisit', { defaultDate: todayIsoDate() })}
          />
          <View style={{ height: 1, backgroundColor: colors.borderSubtle }} />
          <MenuScreenLink icon="map-location-dot" label="Mapa ao vivo" onPress={() => navigation.navigate('MapLive')} />
        </MenuGlassSection>
      </AnimatedScrollView>
    </ScreenScaffold>
  );
}
