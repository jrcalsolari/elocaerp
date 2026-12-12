import { FontAwesome6 } from '@expo/vector-icons';
import { useFocusEffect, useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Platform, Pressable, RefreshControl, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Animated, { useAnimatedScrollHandler, useSharedValue } from 'react-native-reanimated';
import { type AgendaTab, formatAgendaDayLabel, todayIsoDate } from '../../../field-shared/agenda';
import { shouldHighlightNextVisitInList, visitsForAgendaList } from '../../../field-shared/agendaList';
import { formatHttpError } from '../../../field-shared/httpErrors';
import type { SuggestOptimizePayload } from '../../../field-shared/routeDayTypes';
import { sortVisitsForRoute } from '../../../field-shared/visitRouteOrder';
import { Button } from '../../../field-shared/components/Button';
import { DayRouteTimeline } from '../../../field-shared/components/DayRouteTimeline';
import { RouteOptimizeSheet } from '../../../field-shared/components/RouteOptimizeSheet';
import { SegmentedPills } from '../../../field-shared/components/SegmentedPills';
import { DayHero } from '../../../field-shared/components/DayHero';
import { DispatchSummaryBar } from '../../../field-shared/components/DispatchSummaryBar';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GreetingHeader } from '../../../field-shared/components/GreetingHeader';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { SearchField } from '../../../field-shared/components/SearchField';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { SyncStatusBanner } from '../../../field-shared/components/SyncStatusBanner';
import { VisitCard } from '../../../field-shared/components/VisitCard';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { useHeroRefreshPulse } from '../../../field-shared/hooks/useHeroRefreshPulse';
import { WeekStrip } from '../../../field-shared/components/WeekStrip';
import { buttonIcons } from '../../../field-shared/icons';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession, type Visit, type VisitListFilters } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList } from '../navigation/types';

const AnimatedFlatList = Animated.createAnimatedComponent(FlatList<Visit>);

export function ActivitiesListScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<ActivitiesStackParamList>>();
  const {
    technician,
    visits,
    visitSummary,
    loading,
    refreshing,
    syncMessage,
    pendingSyncCount,
    syncPushPhase,
    pushSync,
    loadVisits,
    openVisit,
    bootstrap,
    reorderAgenda,
    suggestOptimize,
    applyOptimize,
  } = useFieldSession();

  const insets = useSafeAreaInsets();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const heroPulse = useHeroRefreshPulse(refreshing);
  const scrollY = useSharedValue(0);
  const onListScroll = useAnimatedScrollHandler((event) => {
    scrollY.value = event.contentOffset.y;
  });
  const allowReorder = bootstrap?.mobile_settings?.allow_reorder_agenda === true;
  const [date, setDate] = useState(todayIsoDate());
  const [tab, setTab] = useState<AgendaTab>('scheduled');
  const [search, setSearch] = useState('');
  const [searchDraft, setSearchDraft] = useState('');
  const [editingOrder, setEditingOrder] = useState(false);
  const [orderIds, setOrderIds] = useState<string[]>([]);
  const [orderMessage, setOrderMessage] = useState('');
  const [orderBusy, setOrderBusy] = useState(false);
  const [agendaView, setAgendaView] = useState<'list' | 'timeline'>('list');
  const [optimizeVisible, setOptimizeVisible] = useState(false);
  const [optimizeLoading, setOptimizeLoading] = useState(false);
  const [optimizeApplying, setOptimizeApplying] = useState(false);
  const [optimizeSuggestion, setOptimizeSuggestion] = useState<SuggestOptimizePayload | null>(null);
  const [optimizeMessage, setOptimizeMessage] = useState('');

  const routingEnabled = bootstrap?.modules?.routing === true;

  const fetchList = useCallback(
    (mode: 'initial' | 'refresh' = 'initial') => {
      const filters: VisitListFilters = { date, tab, q: search || undefined };
      return loadVisits(mode, filters);
    },
    [date, tab, search, loadVisits],
  );

  useEffect(() => {
    if (searchDraft.trim() === '' && search !== '') {
      setSearch('');
    }
  }, [search, searchDraft]);

  useEffect(() => {
    fetchList('initial');
  }, [fetchList]);

  useFocusEffect(
    useCallback(() => {
      void fetchList('refresh');
    }, [fetchList]),
  );

  useEffect(() => {
    setOrderIds(visits.map((visit) => visit.id));
  }, [visits]);

  const orderedVisits = editingOrder
    ? orderIds
        .map((id) => visits.find((visit) => visit.id === id))
        .filter((visit): visit is (typeof visits)[number] => visit != null)
    : visits;

  const nextVisit = useMemo(() => {
    if (tab !== 'scheduled' || editingOrder || orderedVisits.length === 0) {
      return null;
    }
    return orderedVisits[0];
  }, [tab, editingOrder, orderedVisits]);

  const listVisits = useMemo(
    () =>
      visitsForAgendaList(orderedVisits, {
        tab,
        heroNextVisit: nextVisit,
        showHeroNext: Boolean(visitSummary),
        editingOrder,
      }),
    [orderedVisits, tab, nextVisit, visitSummary, editingOrder],
  );

  const highlightNextInList = shouldHighlightNextVisitInList({
    tab,
    editingOrder,
    showHeroNext: Boolean(visitSummary),
    heroNextVisit: nextVisit,
  });

  const openVisitById = useCallback(
    async (visitId: string) => {
      const detail = await openVisit(visitId);
      if (detail) {
        navigation.navigate('VisitDetail', { initial: detail });
      }
    },
    [navigation, openVisit],
  );

  const moveVisit = (index: number, direction: -1 | 1) => {
    const nextIndex = index + direction;
    if (nextIndex < 0 || nextIndex >= orderIds.length) {
      return;
    }
    setOrderIds((prev) => {
      const copy = [...prev];
      const temp = copy[index];
      copy[index] = copy[nextIndex];
      copy[nextIndex] = temp;
      return copy;
    });
  };

  const routeOrderedVisits = useMemo(() => sortVisitsForRoute(orderedVisits), [orderedVisits]);

  const visitsById = useMemo(() => {
    const map: Record<string, Visit> = {};
    for (const visit of visits) {
      map[visit.id] = visit;
    }
    return map;
  }, [visits]);

  const openDayNavigation = useCallback(
    (visitId?: string) => {
      navigation.navigate('DayNavigation', { date, focusVisitId: visitId });
    },
    [navigation, date],
  );

  const openSuggestOptimize = async () => {
    setOptimizeVisible(true);
    setOptimizeLoading(true);
    setOptimizeMessage('');
    setOptimizeSuggestion(null);
    try {
      const data = await suggestOptimize(date);
      if (!data) {
        setOptimizeMessage('Não foi possível sugerir ordem. Verifique o módulo de roteirização e endereços com coordenadas.');
      } else {
        setOptimizeSuggestion(data);
      }
    } catch (error) {
      setOptimizeMessage(formatHttpError(error, 'Não foi possível sugerir ordem.'));
    } finally {
      setOptimizeLoading(false);
    }
  };

  const applySuggestedOrder = async () => {
    if (!optimizeSuggestion?.suggested_order?.length) {
      return;
    }
    setOptimizeApplying(true);
    setOptimizeMessage('');
    const error = await applyOptimize(date, optimizeSuggestion.suggested_order);
    if (error) {
      setOptimizeMessage(error);
    } else {
      setOptimizeVisible(false);
      setOptimizeSuggestion(null);
      setOptimizeMessage('Ordem otimizada aplicada.');
    }
    setOptimizeApplying(false);
  };

  const saveOrder = async () => {
    setOrderBusy(true);
    setOrderMessage('');
    const error = await reorderAgenda(date, orderIds);
    if (error) {
      setOrderMessage(error);
    } else {
      setEditingOrder(false);
      setOrderMessage('Ordem da agenda atualizada.');
    }
    setOrderBusy(false);
  };

  const listHeader = (
    <>
      <FadeInUp delay={0}>
        <GreetingHeader
          displayName={technician?.name}
          accent={primary}
          companyName={bootstrap?.company_name}
          logoUrl={bootstrap?.logo_url}
        />
      </FadeInUp>
      <FadeInUp delay={40}>
        <WeekStrip selectedDate={date} onSelectDate={setDate} accent={primary} />
      </FadeInUp>
      <Text style={{ ...typography.caption, color: colors.textMuted, textAlign: 'center', marginBottom: spacing.sm }}>
        {formatAgendaDayLabel(date)} · {date.split('-').reverse().join('/')}
      </Text>

      {visitSummary ? (
        <FadeInUp key={`${date}-${heroPulse}`} delay={80}>
          <DayHero
            date={date}
            summary={visitSummary}
            nextVisit={nextVisit}
            accent={primary}
            scrollY={scrollY}
            onOpenNext={nextVisit ? () => void openVisitById(nextVisit.id) : undefined}
            showEmptyNext={tab === 'scheduled'}
          />
          <DispatchSummaryBar summary={visitSummary} tab={tab} onSelectTab={setTab} accent={primary} />
        </FadeInUp>
      ) : null}

      <SearchField
        value={searchDraft}
        onChangeText={(value) => {
          setSearchDraft(value);
          if (value.trim() === '') {
            setSearch('');
          }
        }}
        placeholder="Buscar nº da O.S."
        onSubmitEditing={() => setSearch(searchDraft.trim())}
      />
      <SyncStatusBanner
        pendingCount={pendingSyncCount}
        syncPhase={syncPushPhase}
        message={syncMessage || undefined}
        onPressSync={() => pushSync()}
      />
      {allowReorder && tab === 'scheduled' && visits.length > 1 ? (
        <View style={{ marginBottom: spacing.sm, gap: spacing.xs }}>
          {editingOrder ? (
            <>
              <Button
                label="Salvar ordem da agenda"
                icon={buttonIcons.save}
                onPress={() => void saveOrder()}
                loading={orderBusy}
                disabled={orderBusy}
                fullWidth
              />
              <Button
                label="Cancelar"
                variant="ghost"
                icon={buttonIcons.cancel}
                onPress={() => setEditingOrder(false)}
                disabled={orderBusy}
                fullWidth
                accentColor={primary}
              />
            </>
          ) : (
            <Button
              label="Reordenar agenda"
              variant="secondary"
              icon={buttonIcons.reorder}
              onPress={() => setEditingOrder(true)}
              fullWidth
            />
          )}
          {orderMessage ? <Text style={typography.caption}>{orderMessage}</Text> : null}
        </View>
      ) : null}

      {routingEnabled && allowReorder && tab === 'scheduled' && visits.length > 1 && !editingOrder ? (
        <Button
          label="Sugerir melhor ordem"
          variant="secondary"
          icon={buttonIcons.optimize}
          onPress={() => void openSuggestOptimize()}
          fullWidth
        />
      ) : null}
      {optimizeMessage && !optimizeVisible ? (
        <Text style={{ ...typography.caption, marginBottom: spacing.xs }}>{optimizeMessage}</Text>
      ) : null}

      {tab === 'scheduled' && visits.length > 0 && !editingOrder ? (
        <View style={{ marginTop: spacing.md, marginBottom: spacing.sm }}>
          <SegmentedPills
            options={[
              { value: 'list' as const, label: 'Lista' },
              { value: 'timeline' as const, label: 'Linha do tempo' },
            ]}
            value={agendaView}
            onChange={(next) => setAgendaView(next)}
          />
        </View>
      ) : null}

      {agendaView === 'timeline' && tab === 'scheduled' && routeOrderedVisits.length > 0 && !editingOrder ? (
        <DayRouteTimeline
          visits={routeOrderedVisits}
          highlightNextId={nextVisit?.id}
          onPressVisit={(visitId) => void openVisitById(visitId)}
          onNavigateVisit={(visitId) => openDayNavigation(visitId)}
        />
      ) : null}

      {agendaView === 'list' && listVisits.length > 0 ? (
        <Text
          style={{
            ...typography.caption,
            marginTop: spacing.md,
            marginBottom: spacing.sm,
            color: colors.textMuted,
            textTransform: 'uppercase',
            letterSpacing: 1.1,
          }}
        >
          Agenda do dia
        </Text>
      ) : null}
    </>
  );

  const timelineVisible =
    agendaView === 'timeline' && tab === 'scheduled' && !editingOrder && routeOrderedVisits.length > 0;

  const flatListData: Visit[] = timelineVisible ? [] : listVisits;

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <AnimatedFlatList
        data={flatListData}
        keyExtractor={(item: Visit) => item.id}
        style={{ flex: 1 }}
        onScroll={onListScroll}
        scrollEventThrottle={16}
        removeClippedSubviews={Platform.OS === 'android' ? false : undefined}
        contentContainerStyle={{
          paddingHorizontal: spacing.md,
          paddingBottom: tabBarContentPaddingBottom,
          flexGrow: 1,
        }}
        ListHeaderComponent={<View style={{ paddingTop: insets.top + spacing.sm }}>{listHeader}</View>}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={() => fetchList('refresh')} tintColor={primary} />
        }
        renderItem={({ item, index }: { item: Visit; index: number }) => (
            <FadeInUp delay={editingOrder ? 0 : index * 36} disabled={editingOrder}>
              {editingOrder ? (
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.xs, marginBottom: spacing.xs }}>
                  <Pressable
                    onPress={() => moveVisit(index, -1)}
                    disabled={index === 0}
                    style={{ minWidth: 44, minHeight: 44, justifyContent: 'center', alignItems: 'center' }}
                  >
                    <FontAwesome6 name="chevron-up" size={16} color={index === 0 ? colors.textSecondary : primary} />
                  </Pressable>
                  <Pressable
                    onPress={() => moveVisit(index, 1)}
                    disabled={index === orderIds.length - 1}
                    style={{ minWidth: 44, minHeight: 44, justifyContent: 'center', alignItems: 'center' }}
                  >
                    <FontAwesome6
                      name="chevron-down"
                      size={16}
                      color={index === orderIds.length - 1 ? colors.textSecondary : primary}
                    />
                  </Pressable>
                  <Text style={typography.caption}>#{index + 1}</Text>
                </View>
              ) : null}
              <VisitCard
                visit={item}
                isNext={highlightNextInList && index === 0}
                isLast={index === listVisits.length - 1}
                dimmed={tab === 'completed' || item.status === 'completed'}
                onPress={async () => {
                  if (editingOrder) {
                    return;
                  }
                  await openVisitById(item.id);
                }}
              />
            </FadeInUp>
          )}
        ListEmptyComponent={
          timelineVisible || visits.length > 0 ? null : loading && visits.length === 0 ? (
            <VisitListSkeleton />
          ) : (
            <EmptyState
              icon={tab === 'completed' ? 'circle-check' : tab === 'impeded' ? 'triangle-exclamation' : 'calendar-day'}
              title={
                tab === 'scheduled'
                  ? 'Não há atendimentos agendados'
                  : tab === 'impeded'
                    ? 'Nenhuma visita impedida'
                    : 'Nenhuma visita concluída'
              }
              message={
                search
                  ? 'Nenhuma O.S. corresponde à busca neste dia.'
                  : 'Altere o dia ou aguarde novas atribuições do despacho.'
              }
            />
          )
        }
      />
      <RouteOptimizeSheet
        visible={optimizeVisible}
        loading={optimizeLoading}
        applying={optimizeApplying}
        suggestion={optimizeSuggestion}
        visitsById={visitsById}
        onDismiss={() => {
          setOptimizeVisible(false);
          setOptimizeSuggestion(null);
        }}
        onApply={() => void applySuggestedOrder()}
      />
    </ScreenScaffold>
  );
}
