import { useFocusEffect, useNavigation } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { WebView } from 'react-native-webview';
import {
  buildOsmMapHtml,
  colors,
  formatHttpError,
  formatRoadDistance,
  formatRoadDuration,
  GlassChrome,
  MapScreenChrome,
  MapVisitBottomSheet,
  regionFromPoints,
  radius,
  sortVisitsForRoute,
  spacing,
  stopNumberForVisit,
  statusColor,
  todayIsoDate,
  typography,
  visitCoord,
  type RouteDayPayload,
  type VisitListItem,
} from '../../../field-shared';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList, MainTabParamList } from '../navigation/types';

type MapNavigation = CompositeNavigationProp<
  BottomTabNavigationProp<MainTabParamList, 'MapTab'>,
  NativeStackNavigationProp<ActivitiesStackParamList>
>;

export function MapTabScreen() {
  const navigation = useNavigation<MapNavigation>();
  const insets = useSafeAreaInsets();
  const [mapFrame, setMapFrame] = useState({ height: 0, calendarBottom: 0 });
  const { client, bootstrap, openVisit } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [date, setDate] = useState(todayIsoDate());
  const [visits, setVisits] = useState<VisitListItem[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [userLocation, setUserLocation] = useState<{ latitude: number; longitude: number } | null>(null);
  const [roadRoute, setRoadRoute] = useState<RouteDayPayload | null>(null);
  const [routeNote, setRouteNote] = useState('');

  const loadMapVisits = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const { data } = await client.get<{ data: VisitListItem[] }>('/field/visits', {
        params: { mine: 1, date, tab: 'scheduled' },
      });
      setVisits(sortVisitsForRoute(data.data ?? []));
    } catch (err) {
      setVisits([]);
      setError(formatHttpError(err, 'Não foi possível carregar o mapa.'));
    } finally {
      setLoading(false);
    }
  }, [client, date]);

  useEffect(() => {
    loadMapVisits();
  }, [loadMapVisits]);

  useFocusEffect(
    useCallback(() => {
      const timer = setInterval(() => {
        void loadMapVisits();
      }, 60_000);

      return () => clearInterval(timer);
    }, [loadMapVisits]),
  );

  useEffect(() => {
    void (async () => {
      try {
        const Location = await import('expo-location');
        const permission = await Location.requestForegroundPermissionsAsync();
        if (permission.status !== 'granted') {
          return;
        }
        const position = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
        setUserLocation({
          latitude: position.coords.latitude,
          longitude: position.coords.longitude,
        });
      } catch {
        // map still works with visit pins only
      }
    })();
  }, []);

  const orderedVisits = useMemo(() => sortVisitsForRoute(visits), [visits]);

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
    if (mappable.length === 0) {
      setRoadRoute(null);
      setRouteNote('');
      return;
    }
    let cancelled = false;
    setRouteNote('Calculando o melhor caminho…');
    void client
      .get<RouteDayPayload>('/field/mobile/route/day', {
        params: {
          date,
          ...(userLocation
            ? { origin_lat: userLocation.latitude, origin_lng: userLocation.longitude }
            : {}),
        },
      })
      .then(({ data }) => {
        if (cancelled) {
          return;
        }
        if ((data.coordinates?.length ?? 0) >= 2) {
          setRoadRoute(data);
          setRouteNote(
            `${formatRoadDistance(data.total_distance_m)} · ${formatRoadDuration(data.total_duration_s)} de carro`,
          );
          return;
        }
        setRoadRoute(null);
        setRouteNote('Rota de carro indisponível.');
      })
      .catch(() => {
        if (cancelled) {
          return;
        }
        setRoadRoute(null);
        setRouteNote('Rota de carro indisponível.');
      });
    return () => {
      cancelled = true;
    };
  }, [client, date, mappable, userLocation]);

  const routeLine = roadRoute?.coordinates?.length ? roadRoute.coordinates : [];

  const withoutCoords = visits.length - mappable.length;
  const nextVisit = orderedVisits[0] ?? null;

  const initialRegion = useMemo(() => {
    const points = mappable.map((row) => row.coord);
    if (userLocation) {
      points.push(userLocation);
    }
    return regionFromPoints(points);
  }, [mappable, userLocation]);

  const mapHtml = useMemo(
    () =>
      buildOsmMapHtml({
        latitude: initialRegion.latitude,
        longitude: initialRegion.longitude,
        latitudeDelta: initialRegion.latitudeDelta,
        routeColor: primary,
        route: routeLine,
        user: userLocation,
        pins: mappable.map(({ visit, coord, index }) => ({
          id: visit.id,
          latitude: coord.latitude,
          longitude: coord.longitude,
          label: visit.service_order?.number ?? 'Visita',
          color: statusColor(visit.status).accent,
          stop: stopNumberForVisit(visit, index),
        })),
      }),
    [initialRegion, mappable, primary, routeLine, userLocation],
  );

  const openVisitOnMap = async (visitId: string) => {
    const detail = await openVisit(visitId);
    if (detail) {
      navigation.navigate('ActivitiesTab', {
        screen: 'VisitDetail',
        params: { initial: detail },
      });
    }
  };

  const startDayRoute = (focusVisitId?: string) => {
    navigation.navigate('ActivitiesTab', {
      screen: 'DayNavigation',
      params: { date, focusVisitId },
    });
  };

  return (
    <View
      style={{ flex: 1, backgroundColor: colors.canvas }}
      onLayout={(event) => {
        const height = event.nativeEvent.layout.height;
        setMapFrame((frame) => (frame.height === height ? frame : { ...frame, height }));
      }}
    >
      <WebView
        key={`osm-map-${date}-${roadRoute?.coordinates.length ?? 0}-${userLocation ? 'gps' : 'nogps'}`}
        style={{ flex: 1, backgroundColor: '#e7eef6' }}
        originWhitelist={['*']}
        source={{ html: mapHtml }}
        javaScriptEnabled
        domStorageEnabled
        cacheEnabled
        setSupportMultipleWindows={false}
        onMessage={(event) => {
          try {
            const payload = JSON.parse(event.nativeEvent.data) as { id?: string };
            if (payload.id) {
              void openVisitOnMap(payload.id);
            }
          } catch {
            // mensagem do mapa ignorada
          }
        }}
      />

      <MapScreenChrome
        selectedDate={date}
        onSelectDate={setDate}
        accent={primary}
        topInset={insets.top}
        onLayout={(event) => {
          const bottom = event.nativeEvent.layout.y + event.nativeEvent.layout.height;
          setMapFrame((frame) => (frame.calendarBottom === bottom ? frame : { ...frame, calendarBottom: bottom }));
        }}
      />

      {visits.length === 0 ? (
        <View
          style={{
            position: 'absolute',
            left: spacing.md,
            right: spacing.md,
            bottom: tabBarContentPaddingBottom + spacing.sm,
            zIndex: 20,
            elevation: 24,
          }}
        >
          <GlassChrome style={{ borderRadius: radius.xl, padding: spacing.md, alignItems: 'center' }}>
            {loading ? (
              <ActivityIndicator color={primary} />
            ) : (
              <Text style={{ ...typography.body, color: colors.textSecondary, textAlign: 'center' }}>
                {error || 'Não há visitas agendadas para este dia.'}
              </Text>
            )}
          </GlassChrome>
        </View>
      ) : (
        <>
          <MapVisitBottomSheet
            dateIso={date}
            visitCount={visits.length}
            mapPinCount={mappable.length}
            nextVisit={nextVisit}
            previewVisits={orderedVisits}
            onPressNext={nextVisit ? () => void openVisitOnMap(nextVisit.id) : undefined}
            onPressVisit={(visitId) => void openVisitOnMap(visitId)}
            onStartRoute={mappable.length > 0 ? () => startDayRoute(nextVisit?.id) : undefined}
            summaryExtra={routeNote || undefined}
            footerHint={
              withoutCoords === 1
                ? '1 visita sem coordenadas no endereço'
                : withoutCoords > 1
                  ? `${withoutCoords} visitas sem coordenadas no endereço`
                  : undefined
            }
            accentColor={primary}
            bottomInset={tabBarContentPaddingBottom}
            containerHeight={mapFrame.height}
            topLimit={mapFrame.calendarBottom + spacing.sm}
          />
        </>
      )}
    </View>
  );
}
