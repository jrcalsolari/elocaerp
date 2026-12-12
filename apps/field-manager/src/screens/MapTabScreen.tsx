import { useFocusEffect, useNavigation } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import MapView, { Marker, type Region } from 'react-native-maps';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import {
  colors,
  EmptyState,
  formatHttpError,
  MapScreenChrome,
  MapVisitBottomSheet,
  regionFromPoints,
  spacing,
  statusColor,
  todayIsoDate,
  visitCoord,
  type VisitListItem,
} from '../../../field-shared';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';

type MapNavigation = NativeStackNavigationProp<FieldStackParamList>;

export function MapTabScreen() {
  const navigation = useNavigation<MapNavigation>();
  const insets = useSafeAreaInsets();
  const [mapFrame, setMapFrame] = useState({ height: 0, calendarBottom: 0 });
  const { client, openVisit } = useManagerSession();
  const primary = colors.primary;

  const [date, setDate] = useState(todayIsoDate());
  const [visits, setVisits] = useState<VisitListItem[]>([]);
  const [technicianPins, setTechnicianPins] = useState<
    { field_technician_id: string; technician_name?: string | null; latitude: number; longitude: number }[]
  >([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const loadMapVisits = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [visitsRes, locationsRes] = await Promise.all([
        client.get<{ data: VisitListItem[] }>('/field/visits', {
          params: { date, tab: 'scheduled' },
        }),
        client.get<{
          data: {
            field_technician_id: string;
            technician_name?: string | null;
            latitude: number;
            longitude: number;
          }[];
        }>('/field/mobile/technicians/locations'),
      ]);
      setVisits(visitsRes.data.data ?? []);
      setTechnicianPins(locationsRes.data.data ?? []);
    } catch (err) {
      setVisits([]);
      setTechnicianPins([]);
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

  const mappable = useMemo(
    () => visits.map((v) => ({ visit: v, coord: visitCoord(v) })).filter((row) => row.coord != null),
    [visits],
  );

  const nextVisit = visits[0] ?? null;

  const initialRegion = useMemo((): Region => {
    const points = [
      ...mappable.map((row) => row.coord!),
      ...technicianPins.map((pin) => ({ latitude: pin.latitude, longitude: pin.longitude })),
    ];
    return regionFromPoints(points);
  }, [mappable, technicianPins]);

  const openNext = async (visitId: string) => {
    const detail = await openVisit(visitId);
    if (detail) {
      navigation.navigate('VisitDetail', { initial: detail });
    }
  };

  const mapActions = (
    <Pressable
      onPress={() => void loadMapVisits()}
      disabled={loading}
      style={{ alignSelf: 'center', minHeight: 44, justifyContent: 'center', paddingHorizontal: spacing.md }}
    >
      <Text style={{ color: colors.ink, fontWeight: '600' }}>{loading ? 'Atualizando…' : 'Atualizar mapa'}</Text>
    </Pressable>
  );

  const empty = visits.length === 0 && technicianPins.length === 0;

  return (
    <View style={{ flex: 1, backgroundColor: colors.canvas }}>
      {loading && empty ? (
        <ActivityIndicator style={{ flex: 1 }} color={primary} />
      ) : empty ? (
        <>
          <MapScreenChrome selectedDate={date} onSelectDate={setDate} accent={primary} topInset={insets.top} actions={mapActions} />
          <EmptyState title="Mapa vazio" message={error || 'Nenhuma visita agendada neste dia.'} icon="map-location-dot" />
        </>
      ) : (
        <View
          style={{ flex: 1 }}
          onLayout={(event) => {
            const height = event.nativeEvent.layout.height;
            setMapFrame((frame) => (frame.height === height ? frame : { ...frame, height }));
          }}
        >
          <MapView style={{ flex: 1 }} initialRegion={initialRegion}>
            {technicianPins.map((pin) => (
              <Marker
                key={`tech-${pin.field_technician_id}`}
                coordinate={{ latitude: pin.latitude, longitude: pin.longitude }}
                title={pin.technician_name ?? 'Colaborador'}
                description="Última posição GPS"
                pinColor={colors.ink}
              />
            ))}
            {mappable.map(({ visit, coord }) => (
              <Marker
                key={visit.id}
                coordinate={coord!}
                title={visit.service_order?.number ?? 'Visita'}
                description={visit.technician_name ?? visit.client_name ?? undefined}
                pinColor={statusColor(visit.status).accent}
                onCalloutPress={() => void openNext(visit.id)}
              />
            ))}
          </MapView>

          <MapScreenChrome
            selectedDate={date}
            onSelectDate={setDate}
            accent={primary}
            topInset={insets.top}
            actions={mapActions}
            onLayout={(event) => {
              const bottom = event.nativeEvent.layout.y + event.nativeEvent.layout.height;
              setMapFrame((frame) => (frame.calendarBottom === bottom ? frame : { ...frame, calendarBottom: bottom }));
            }}
          />

          <MapVisitBottomSheet
            dateIso={date}
            visitCount={visits.length}
            mapPinCount={mappable.length}
            summaryExtra={`${technicianPins.length} colaborador(es) no mapa`}
            nextVisit={nextVisit}
            previewVisits={visits}
            onPressNext={nextVisit ? () => void openNext(nextVisit.id) : undefined}
            onPressVisit={(visitId) => void openNext(visitId)}
            accentColor={primary}
            bottomInset={tabBarContentPaddingBottom}
            containerHeight={mapFrame.height}
            topLimit={mapFrame.calendarBottom + spacing.sm}
          />
        </View>
      )}
    </View>
  );
}
