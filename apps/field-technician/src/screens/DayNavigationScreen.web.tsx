import { useNavigation, useRoute, type RouteProp } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Linking, ScrollView, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import {
  colors,
  DayRouteTimeline,
  formatHttpError,
  mapsQueryUrl,
  sortVisitsForRoute,
  spacing,
  type RouteDayPayload,
  type VisitListItem,
  visitCoord,
} from '../../../field-shared';
import { Button } from '../../../field-shared/components/Button';
import { buttonIcons } from '../../../field-shared/icons';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList } from '../navigation/types';

type NavRoute = RouteProp<ActivitiesStackParamList, 'DayNavigation'>;

function formatDistance(meters: number): string {
  if (meters >= 1000) {
    return `${(meters / 1000).toFixed(1)} km`;
  }
  return `${Math.round(meters)} m`;
}

function formatDuration(seconds: number): string {
  const mins = Math.round(seconds / 60);
  if (mins < 60) {
    return `${mins} min`;
  }
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return `${h}h ${m}min`;
}

/** Web: lista ordenada + links externos (sem mapa nativo). */
export function DayNavigationScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<ActivitiesStackParamList>>();
  const route = useRoute<NavRoute>();
  const insets = useSafeAreaInsets();
  const { client, bootstrap, openVisit, sessionVisits, loadVisits } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const date = route.params.date;
  const focusVisitId = route.params.focusVisitId;

  const [dayVisits, setDayVisits] = useState<VisitListItem[]>([]);
  const [routeDay, setRouteDay] = useState<RouteDayPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const orderedVisits = useMemo(() => sortVisitsForRoute(dayVisits), [dayVisits]);

  const loadData = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      let list = sessionVisits.filter((v) => v.scheduled_at?.slice(0, 10) === date);
      if (list.length === 0) {
        await loadVisits('refresh', { date, tab: 'scheduled' });
        const { data } = await client.get<{ data: VisitListItem[] }>('/field/visits', {
          params: { mine: 1, date, tab: 'scheduled' },
        });
        list = data.data ?? [];
      }
      setDayVisits(sortVisitsForRoute(list));

      const { data: routePayload } = await client.get<RouteDayPayload>('/field/mobile/route/day', { params: { date } });
      setRouteDay(routePayload);
    } catch (err) {
      setError(formatHttpError(err, 'Não foi possível carregar a rota.'));
    } finally {
      setLoading(false);
    }
  }, [client, date, loadVisits, sessionVisits]);

  useEffect(() => {
    void loadData();
  }, [loadData]);

  const openVisitById = async (visitId: string) => {
    const detail = await openVisit(visitId);
    if (detail) {
      navigation.navigate('VisitDetail', { initial: detail });
    }
  };

  if (loading && !routeDay) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', backgroundColor: colors.canvas }}>
        <ActivityIndicator size="large" color={primary} />
      </View>
    );
  }

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: colors.canvas }}
      contentContainerStyle={{ padding: spacing.md, paddingTop: insets.top + spacing.sm, paddingBottom: spacing.xl }}
    >
      <Button label="Fechar" variant="ghost" icon={buttonIcons.close} onPress={() => navigation.goBack()} accentColor={primary} />
      <Text style={{ fontWeight: '700', fontSize: 20, marginTop: spacing.md, color: colors.ink }}>Rota do dia (web)</Text>
      <Text style={{ marginTop: spacing.xs, color: colors.textSecondary }}>
        Navegação embutida no mapa está disponível no app nativo. Aqui você vê a ordem e abre cada endereço no Google Maps.
      </Text>
      {routeDay ? (
        <Text style={{ marginTop: spacing.sm, color: colors.textMuted }}>
          Total estimado · {formatDistance(routeDay.total_distance_m)} · {formatDuration(routeDay.total_duration_s)}
        </Text>
      ) : null}
      {error ? <Text style={{ marginTop: spacing.sm, color: colors.danger }}>{error}</Text> : null}
      <View style={{ marginTop: spacing.lg }}>
        <DayRouteTimeline
          visits={orderedVisits}
          highlightNextId={focusVisitId ?? orderedVisits[0]?.id}
          onPressVisit={(id) => void openVisitById(id)}
          onNavigateVisit={(id) => {
            const visit = orderedVisits.find((v) => v.id === id);
            const coord = visit ? visitCoord(visit) : null;
            if (coord) {
              void Linking.openURL(mapsQueryUrl(coord));
            }
          }}
        />
      </View>
    </ScrollView>
  );
}
