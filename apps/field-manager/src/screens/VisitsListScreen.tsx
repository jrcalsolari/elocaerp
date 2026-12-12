import { FontAwesome6 } from '@expo/vector-icons';
import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import type { RouteProp } from '@react-navigation/native';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Platform, RefreshControl, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { useAnimatedScrollHandler, useSharedValue } from 'react-native-reanimated';
import { type AgendaTab, formatAgendaDayLabel, shiftIsoDate, todayIsoDate } from '../../../field-shared/agenda';
import { shouldHighlightNextVisitInList, visitsForAgendaList } from '../../../field-shared/agendaList';
import { Button } from '../../../field-shared/components/Button';
import { DayHero } from '../../../field-shared/components/DayHero';
import { DispatchSummaryBar } from '../../../field-shared/components/DispatchSummaryBar';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GreetingHeader } from '../../../field-shared/components/GreetingHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { SearchField } from '../../../field-shared/components/SearchField';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { useHeroRefreshPulse } from '../../../field-shared/hooks/useHeroRefreshPulse';
import { HorizontalPickerChips } from '../../../field-shared/components/HorizontalPickerChips';
import { SegmentedPills } from '../../../field-shared/components/SegmentedPills';
import { SectionHeader } from '../../../field-shared/components/SectionHeader';
import { VisitCard, type VisitListItem } from '../../../field-shared/components/VisitCard';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { WeekStrip } from '../../../field-shared/components/WeekStrip';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';

const AnimatedFlatList = Animated.createAnimatedComponent(FlatList<VisitListItem>);

export function VisitsListScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<FieldStackParamList>>();
  const route = useRoute<RouteProp<FieldStackParamList, 'VisitsList'>>();
  const {
    bootstrap,
    visits,
    visitSummary,
    loading,
    refreshing,
    listError,
    technicians,
    loadVisits,
    openVisit,
    optimizeRoute,
    loadDispatchCalendar,
  } = useManagerSession();
  const [optimizeMessage, setOptimizeMessage] = useState('');
  const insets = useSafeAreaInsets();
  const accent = colors.primary;
  const heroPulse = useHeroRefreshPulse(refreshing);
  const scrollY = useSharedValue(0);
  const onListScroll = useAnimatedScrollHandler((event) => {
    scrollY.value = event.contentOffset.y;
  });

  const [viewMode, setViewMode] = useState<'list' | 'calendar'>('list');
  const [calendarDays, setCalendarDays] = useState<
    { date: string; scheduled: number; impeded: number; completed: number; total: number }[]
  >([]);
  const [date, setDate] = useState(route.params?.date ?? todayIsoDate());
  const [tab, setTab] = useState<AgendaTab>(route.params?.tab ?? 'scheduled');
  const [technicianId, setTechnicianId] = useState<string | undefined>();
  const [searchDraft, setSearchDraft] = useState('');
  const [search, setSearch] = useState('');

  const fetchList = useCallback(
    (mode: 'initial' | 'refresh' = 'initial') =>
      loadVisits(mode, { date, tab, q: search || undefined, technician_id: technicianId }),
    [date, tab, search, technicianId, loadVisits],
  );

  useEffect(() => {
    fetchList('initial');
  }, [fetchList]);

  useEffect(() => {
    if (route.params?.date) {
      setDate(route.params.date);
    }
    if (route.params?.tab) {
      setTab(route.params.tab);
    }
    if (route.params?.calendarView) {
      setViewMode('calendar');
    }
    if (route.params && Object.prototype.hasOwnProperty.call(route.params, 'technicianId')) {
      setTechnicianId(route.params.technicianId);
    }
  }, [route.params, route.params?.date, route.params?.tab, route.params?.calendarView, route.params?.technicianId]);

  useEffect(() => {
    if (viewMode !== 'calendar') {
      return;
    }
    const from = shiftIsoDate(date, -7);
    const to = shiftIsoDate(date, 7);
    void loadDispatchCalendar(from, to, technicianId).then(setCalendarDays);
  }, [viewMode, date, technicianId, loadDispatchCalendar]);

  const subtitle = useMemo(
    () => `${visits.length} visita(s) · ${formatAgendaDayLabel(date)}`,
    [visits.length, date],
  );

  const nextVisit = tab === 'scheduled' && visits.length > 0 ? visits[0] : null;

  const listVisits = useMemo(
    () =>
      visitsForAgendaList(visits, {
        tab,
        heroNextVisit: nextVisit,
        showHeroNext: Boolean(visitSummary) && viewMode === 'list',
        editingOrder: false,
      }),
    [visits, tab, nextVisit, visitSummary, viewMode],
  );

  const highlightNextInList = shouldHighlightNextVisitInList({
    tab,
    showHeroNext: Boolean(visitSummary) && viewMode === 'list',
    heroNextVisit: nextVisit,
  });

  const headerControls = (
    <>
      <GreetingHeader
        displayName={bootstrap?.company_name ?? 'Despacho'}
        companyName={bootstrap?.company_name}
        logoUrl={bootstrap?.logo_url}
        trailing={
          <PressableScale
            onPress={() => navigation.navigate('CreateVisit', { defaultDate: date })}
            accessibilityLabel="Nova visita"
            scaleTo={0.92}
            style={{
              minWidth: 48,
              minHeight: 48,
              borderRadius: 24,
              backgroundColor: colors.ink,
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <FontAwesome6 name="plus" size={18} color="#fff" />
          </PressableScale>
        }
      />
      <WeekStrip selectedDate={date} onSelectDate={setDate} accent={accent} />
      <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textMuted, textAlign: 'center' }}>{subtitle}</Text>

        <SegmentedPills
          options={[
            { value: 'list' as const, label: 'Lista' },
            { value: 'calendar' as const, label: 'Calendário' },
          ]}
          value={viewMode}
          onChange={setViewMode}
        />

        {visitSummary ? (
          <FadeInUp key={`${date}-${heroPulse}`} delay={60}>
            <DayHero
              date={date}
              summary={visitSummary}
              nextVisit={nextVisit}
              accent={accent}
              scrollY={viewMode === 'list' ? scrollY : undefined}
              onOpenNext={
                nextVisit
                  ? () => {
                      void (async () => {
                        const detail = await openVisit(nextVisit.id);
                        if (detail) {
                          navigation.navigate('VisitDetail', { initial: detail });
                        }
                      })();
                    }
                  : undefined
              }
            />
            <DispatchSummaryBar summary={visitSummary} tab={tab} onSelectTab={setTab} accent={accent} />
          </FadeInUp>
        ) : null}

        <SectionHeader title="Colaboradores" />
        <HorizontalPickerChips
          items={[
            { id: '__all__', label: 'Todos' },
            ...technicians.map((tech) => ({ id: tech.id, label: tech.name })),
          ]}
          selectedId={technicianId ?? '__all__'}
          onSelect={(id) => setTechnicianId(id === '__all__' ? undefined : id)}
        />

        <SearchField
          value={searchDraft}
          onChangeText={setSearchDraft}
          placeholder="Buscar nº da O.S."
          onSubmitEditing={() => setSearch(searchDraft.trim())}
        />
        {technicianId ? (
          <View style={{ marginTop: spacing.sm }}>
            <Button
              label="Otimizar ordem da rota"
              variant="secondary"
              fullWidth
              onPress={async () => {
                setOptimizeMessage('');
                const error = await optimizeRoute(technicianId, date);
                setOptimizeMessage(error ?? 'Ordem sugerida aplicada.');
              }}
            />
          </View>
        ) : null}
        {optimizeMessage ? (
          <Text style={{ ...typography.caption, marginTop: spacing.xs }}>{optimizeMessage}</Text>
        ) : null}
        {listError ? (
          <Text style={{ ...typography.caption, color: colors.danger, marginTop: spacing.xs }}>{listError}</Text>
        ) : null}
    </>
  );

  return (
    <ScreenScaffold
      scroll={false}
      contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}
    >
      {viewMode === 'calendar' ? (
        <>
          <View style={{ paddingHorizontal: spacing.md, paddingTop: spacing.md }}>{headerControls}</View>
          <ScrollView contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom }}>
            {calendarDays.map((day, index) => {
              const active = day.date === date;
              return (
                <FadeInUp key={day.date} delay={index * 24}>
                  <PressableScale
                    onPress={() => {
                      setDate(day.date);
                      setViewMode('list');
                    }}
                    scaleTo={0.98}
                  >
                    <GlassListCard
                      style={{
                        borderLeftWidth: active ? 4 : 0,
                        borderLeftColor: active ? accent : 'transparent',
                      }}
                    >
                      <Text style={typography.subtitle}>{day.date.split('-').reverse().join('/')}</Text>
                      <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textMuted }}>
                        {day.total} visita(s) · {day.scheduled} agend. · {day.impeded} imp.
                      </Text>
                    </GlassListCard>
                  </PressableScale>
                </FadeInUp>
              );
            })}
          </ScrollView>
        </>
      ) : (
        <AnimatedFlatList
          data={listVisits}
          keyExtractor={(item) => item.id}
          style={{ flex: 1 }}
          onScroll={onListScroll}
          scrollEventThrottle={16}
          removeClippedSubviews={Platform.OS === 'android' ? false : undefined}
          contentContainerStyle={{ padding: spacing.md, paddingBottom: tabBarContentPaddingBottom, flexGrow: 1 }}
          ListHeaderComponent={
            <View style={{ paddingTop: insets.top + spacing.sm, marginBottom: spacing.xs }}>{headerControls}</View>
          }
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={() => fetchList('refresh')} tintColor={accent} />
          }
          renderItem={({ item, index }) => (
            <FadeInUp delay={index * 36}>
              <VisitCard
                visit={item}
                isNext={highlightNextInList && index === 0}
                isLast={index === listVisits.length - 1}
                dimmed={tab === 'completed' || item.status === 'completed'}
                onPress={async () => {
                  const detail = await openVisit(item.id);
                  if (detail) {
                    navigation.navigate('VisitDetail', { initial: detail });
                  }
                }}
              />
            </FadeInUp>
          )}
          ListEmptyComponent={
            loading && visits.length === 0 ? (
              <VisitListSkeleton />
            ) : (
              <EmptyState title="Nenhuma visita" message="Ajuste filtros, dia ou busca para localizar atendimentos." />
            )
          }
        />
      )}
    </ScreenScaffold>
  );
}
