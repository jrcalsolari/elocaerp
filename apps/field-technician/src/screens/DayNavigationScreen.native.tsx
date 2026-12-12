import { useNavigation, useRoute, type RouteProp } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Linking, Platform, Pressable, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { WebView } from 'react-native-webview';
import {
  buildOsmMapHtml,
  colors,
  formatHttpError,
  formatRoadDistance,
  formatRoadDuration,
  haversineMeters,
  regionFromPoints,
  sortVisitsForRoute,
  statusColor,
  stopNumberForVisit,
  spacing,
  type RouteDayPayload,
  type VisitListItem,
  visitCoord,
} from '../../../field-shared';
import { PrimaryFooterCTA } from '../../../field-shared/components/PrimaryFooterCTA';
import { buttonIcons } from '../../../field-shared/icons';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList } from '../navigation/types';

type NavRoute = RouteProp<ActivitiesStackParamList, 'DayNavigation'>;

function openExternalNavigation(lat: number, lng: number, label: string, provider: 'google' | 'waze') {
  const encoded = encodeURIComponent(label);
  const url =
    provider === 'waze'
      ? `https://waze.com/ul?ll=${lat},${lng}&navigate=yes`
      : Platform.select({
          ios: `comgooglemaps://?daddr=${lat},${lng}&directionsmode=driving`,
          default: `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`,
        });
  if (url) {
    void Linking.openURL(url).catch(() => {
      void Linking.openURL(`geo:${lat},${lng}?q=${lat},${lng}(${encoded})`);
    });
  }
}

export function DayNavigationScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<ActivitiesStackParamList>>();
  const route = useRoute<NavRoute>();
  const insets = useSafeAreaInsets();
  const { client, bootstrap, openVisit, visits: sessionVisits, loadVisits } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [mapFit, setMapFit] = useState(0);

  const date = route.params.date;
  const focusVisitId = route.params.focusVisitId;

  const [dayVisits, setDayVisits] = useState<VisitListItem[]>([]);
  const [routeDay, setRouteDay] = useState<RouteDayPayload | null>(null);
  const [userLocation, setUserLocation] = useState<{ latitude: number; longitude: number } | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [activeStopIndex, setActiveStopIndex] = useState(0);

  const orderedVisits = useMemo(() => sortVisitsForRoute(dayVisits), [dayVisits]);

  const mappable = useMemo(
    () =>
      orderedVisits
        .map((visit, index) => ({ visit, coord: visitCoord(visit), index }))
        .filter((row): row is { visit: VisitListItem; coord: NonNullable<ReturnType<typeof visitCoord>>; index: number } =>
          row.coord != null,
        ),
    [orderedVisits],
  );

  useEffect(() => {
    if (focusVisitId) {
      const idx = orderedVisits.findIndex((v) => v.id === focusVisitId);
      if (idx >= 0) {
        setActiveStopIndex(idx);
      }
    }
  }, [focusVisitId, orderedVisits]);

  const loadData = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      let list = sessionVisits.filter((v) => {
        if (!v.scheduled_at) {
          return false;
        }
        return v.scheduled_at.slice(0, 10) === date;
      });
      if (list.length === 0) {
        await loadVisits('refresh', { date, tab: 'scheduled' });
        const { data } = await client.get<{ data: VisitListItem[] }>('/field/visits', {
          params: { mine: 1, date, tab: 'scheduled' },
        });
        list = data.data ?? [];
      }
      setDayVisits(sortVisitsForRoute(list));

      let originLat: number | undefined;
      let originLng: number | undefined;
      try {
        const Location = await import('expo-location');
        const permission = await Location.requestForegroundPermissionsAsync();
        if (permission.status === 'granted') {
          const position = await Promise.race([
            Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced }),
            new Promise<null>((resolve) => setTimeout(() => resolve(null), 4000)),
          ]);
          if (position) {
            originLat = position.coords.latitude;
            originLng = position.coords.longitude;
            setUserLocation({ latitude: originLat, longitude: originLng });
          }
        }
      } catch {
        // a rota segue só com as paradas
      }

      const { data: routePayload } = await client.get<RouteDayPayload>('/field/mobile/route/day', {
        params: {
          date,
          ...(originLat != null && originLng != null ? { origin_lat: originLat, origin_lng: originLng } : {}),
        },
      });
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

  useEffect(() => {
    if (!userLocation || mappable.length === 0) {
      return;
    }
    const target = mappable[Math.min(activeStopIndex, mappable.length - 1)]?.coord;
    if (!target) {
      return;
    }
    const distance = haversineMeters(userLocation, target);
    if (distance < 350 && activeStopIndex < orderedVisits.length - 1) {
      // proximity hint only — no auto transition
    }
  }, [userLocation, mappable, activeStopIndex, orderedVisits.length]);

  const polylineCoords = routeDay?.coordinates?.length
    ? routeDay.coordinates
    : mappable.map((row) => row.coord);

  const initialRegion = useMemo(() => {
    const points = [...polylineCoords];
    if (userLocation) {
      points.push(userLocation);
    }
    return regionFromPoints(points);
  }, [polylineCoords, userLocation]);

  const mapHtml = useMemo(
    () =>
      buildOsmMapHtml({
        latitude: initialRegion.latitude,
        longitude: initialRegion.longitude,
        latitudeDelta: initialRegion.latitudeDelta,
        routeColor: primary,
        route: polylineCoords,
        user: userLocation,
        pins: mappable.map(({ visit, coord, index }) => ({
          id: visit.id,
          latitude: coord.latitude,
          longitude: coord.longitude,
          label: visit.client_name ?? visit.service_order?.number ?? 'Visita',
          color: statusColor(visit.status).accent,
          stop: stopNumberForVisit(visit, index),
        })),
      }),
    [initialRegion, mappable, polylineCoords, primary, userLocation],
  );

  const activeVisit = orderedVisits[activeStopIndex] ?? null;
  const activeLeg = routeDay?.legs?.[activeStopIndex];
  const instruction =
    activeLeg?.summary ??
    (activeVisit?.address_label ? `Siga até ${activeVisit.address_label}` : 'Siga até a próxima parada');

  const openActiveVisit = async () => {
    if (!activeVisit) {
      return;
    }
    const detail = await openVisit(activeVisit.id);
    if (detail) {
      navigation.navigate('VisitDetail', { initial: detail });
    }
  };

  const recenter = () => {
    setMapFit((value) => value + 1);
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      <WebView
        key={`day-route-${mapFit}-${polylineCoords.length}-${userLocation ? 'gps' : 'nogps'}`}
        style={{ flex: 1, backgroundColor: '#e7eef6' }}
        originWhitelist={['*']}
        source={{ html: mapHtml }}
        javaScriptEnabled
        domStorageEnabled
        setSupportMultipleWindows={false}
        onMessage={(event) => {
          try {
            const payload = JSON.parse(event.nativeEvent.data) as { id?: string };
            const index = orderedVisits.findIndex((visit) => visit.id === payload.id);
            if (index >= 0) {
              setActiveStopIndex(index);
            }
          } catch {
            // mensagem do mapa ignorada
          }
        }}
      />
      {loading ? (
        <View style={{ position: 'absolute', top: insets.top + 64, alignSelf: 'center' }}>
          <ActivityIndicator size="large" color={primary} />
        </View>
      ) : null}

      <View
        style={{
          position: 'absolute',
          top: insets.top + 8,
          left: spacing.md,
          right: spacing.md,
          flexDirection: 'row',
          justifyContent: 'space-between',
          alignItems: 'center',
        }}
      >
        <Pressable
          onPress={() => navigation.goBack()}
          style={{
            backgroundColor: colors.surface,
            paddingHorizontal: 14,
            paddingVertical: 10,
            borderRadius: 20,
            minHeight: 44,
            justifyContent: 'center',
          }}
        >
          <Text style={{ fontWeight: '600', color: colors.ink }}>Fechar</Text>
        </Pressable>
        <Pressable
          onPress={recenter}
          style={{
            backgroundColor: colors.surface,
            paddingHorizontal: 14,
            paddingVertical: 10,
            borderRadius: 20,
            minHeight: 44,
            justifyContent: 'center',
          }}
        >
          <Text style={{ fontWeight: '600', color: colors.ink }}>Centralizar</Text>
        </Pressable>
      </View>

      <View
        style={{
          position: 'absolute',
          left: spacing.md,
          right: spacing.md,
          top: insets.top + 60,
          backgroundColor: colors.surface,
          borderRadius: 16,
          padding: spacing.md,
          opacity: 0.96,
        }}
      >
        <Text style={{ fontWeight: '700', fontSize: 16, color: colors.ink }}>
          Parada {activeStopIndex + 1} de {orderedVisits.length || '—'}
        </Text>
        <Text style={{ marginTop: 4, color: colors.textSecondary }} numberOfLines={2}>
          {instruction}
        </Text>
        {routeDay ? (
          <Text style={{ marginTop: 4, fontSize: 12, color: colors.textMuted }}>
            Rota do dia · {formatRoadDistance(routeDay.total_distance_m)} · {formatRoadDuration(routeDay.total_duration_s)} de carro
          </Text>
        ) : null}
        {error ? <Text style={{ marginTop: 4, color: colors.danger }}>{error}</Text> : null}
        {activeVisit && visitCoord(activeVisit) ? (
          <View style={{ flexDirection: 'row', gap: spacing.sm, marginTop: spacing.sm }}>
            <Pressable
              onPress={() => {
                const c = visitCoord(activeVisit);
                if (c) {
                  openExternalNavigation(c.latitude, c.longitude, activeVisit.client_name ?? 'Destino', 'google');
                }
              }}
              style={{ paddingVertical: 8, paddingHorizontal: 12, backgroundColor: colors.surfaceMuted, borderRadius: 12 }}
            >
              <Text style={{ fontWeight: '600', color: colors.primary }}>Google Maps</Text>
            </Pressable>
            <Pressable
              onPress={() => {
                const c = visitCoord(activeVisit);
                if (c) {
                  openExternalNavigation(c.latitude, c.longitude, activeVisit.client_name ?? 'Destino', 'waze');
                }
              }}
              style={{ paddingVertical: 8, paddingHorizontal: 12, backgroundColor: colors.surfaceMuted, borderRadius: 12 }}
            >
              <Text style={{ fontWeight: '600', color: colors.primary }}>Waze</Text>
            </Pressable>
          </View>
        ) : null}
      </View>

      <PrimaryFooterCTA
        label={activeVisit ? 'Abrir visita' : 'Atualizar rota'}
        variant="primary"
        icon={activeVisit ? buttonIcons.openVisit : buttonIcons.refresh}
        onPress={() => (activeVisit ? void openActiveVisit() : void loadData())}
        secondaryLabel={activeStopIndex < orderedVisits.length - 1 ? 'Próxima parada' : undefined}
        secondaryIcon={buttonIcons.next}
        secondaryOnPress={
          activeStopIndex < orderedVisits.length - 1
            ? () => setActiveStopIndex((i) => Math.min(i + 1, orderedVisits.length - 1))
            : undefined
        }
        secondaryVariant="warning"
      />
    </View>
  );
}
