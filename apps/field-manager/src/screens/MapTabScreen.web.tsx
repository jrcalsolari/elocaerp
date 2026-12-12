import { FontAwesome6 } from '@expo/vector-icons';
import { useFocusEffect, useNavigation } from '@react-navigation/native';
import type { CompositeNavigationProp } from '@react-navigation/native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, FlatList, Linking, Pressable, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import {
  colors,
  EmptyState,
  formatAgendaDayLabel,
  formatHttpError,
  mapsQueryUrl,
  shiftIsoDate,
  spacing,
  statusColor,
  todayIsoDate,
  typography,
  visitCoord,
  type VisitListItem,
} from '../../../field-shared';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { FieldStackParamList } from '../navigation/types';

type MapNavigation = NativeStackNavigationProp<FieldStackParamList>;

export function MapTabScreen() {
  const navigation = useNavigation<MapNavigation>();
  const { client, openVisit } = useManagerSession();
  const accent = colors.primary;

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
    void loadMapVisits();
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

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.background }} edges={['bottom']}>
      <View style={{ paddingHorizontal: spacing.md, paddingTop: spacing.md }}>
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          <Pressable onPress={() => setDate((d) => shiftIsoDate(d, -1))} style={{ minWidth: 48, minHeight: 48, justifyContent: 'center', alignItems: 'center' }}>
            <FontAwesome6 name="chevron-left" size={18} color={accent} />
          </Pressable>
          <View style={{ flex: 1, alignItems: 'center' }}>
            <Text style={typography.subtitle}>{formatAgendaDayLabel(date)}</Text>
            <Text style={typography.caption}>Web — visitas e GPS no Google Maps</Text>
          </View>
          <Pressable onPress={() => setDate((d) => shiftIsoDate(d, 1))} style={{ minWidth: 48, minHeight: 48, justifyContent: 'center', alignItems: 'center' }}>
            <FontAwesome6 name="chevron-right" size={18} color={accent} />
          </Pressable>
        </View>
        <Pressable onPress={() => void loadMapVisits()} disabled={loading} style={{ alignSelf: 'center', marginTop: spacing.xs, paddingVertical: 8 }}>
          <Text style={{ color: accent, fontWeight: '600' }}>{loading ? 'Atualizando…' : 'Atualizar'}</Text>
        </Pressable>
      </View>

      {loading && visits.length === 0 ? (
        <ActivityIndicator style={{ flex: 1 }} color={accent} />
      ) : mappable.length === 0 && technicianPins.length === 0 ? (
        <EmptyState title="Mapa vazio" message={error || 'Nenhuma visita ou posição GPS.'} />
      ) : (
        <FlatList
          ListHeaderComponent={
            technicianPins.length > 0 ? (
              <View style={{ marginBottom: spacing.md }}>
                <Text style={typography.subtitle}>Colaboradores (GPS)</Text>
                {technicianPins.map((pin) => (
                  <View key={pin.field_technician_id} style={{ marginTop: spacing.sm, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                    <Text style={typography.body}>{pin.technician_name ?? 'Colaborador'}</Text>
                    <Pressable onPress={() => void Linking.openURL(mapsQueryUrl({ latitude: pin.latitude, longitude: pin.longitude }))}>
                      <Text style={{ color: accent, fontWeight: '600' }}>Maps</Text>
                    </Pressable>
                  </View>
                ))}
              </View>
            ) : null
          }
          data={mappable}
          keyExtractor={(row) => row.visit.id}
          contentContainerStyle={{ padding: spacing.md }}
          renderItem={({ item: { visit, coord } }) => (
            <View
              style={{
                marginBottom: spacing.sm,
                padding: spacing.md,
                borderRadius: 12,
                borderWidth: 1,
                borderColor: colors.border,
                backgroundColor: colors.surface,
              }}
            >
              <Text style={typography.subtitle}>{visit.service_order?.number ?? 'Visita'}</Text>
              <Text style={{ ...typography.caption, color: statusColor(visit.status).text }}>{visit.technician_name ?? visit.client_name}</Text>
              <View style={{ flexDirection: 'row', gap: spacing.md, marginTop: spacing.sm }}>
                <Pressable
                  onPress={async () => {
                    const detail = await openVisit(visit.id);
                    if (detail) {
                      navigation.navigate('VisitDetail', { initial: detail });
                    }
                  }}
                >
                  <Text style={{ color: accent, fontWeight: '600' }}>Detalhe</Text>
                </Pressable>
                {coord ? (
                  <Pressable onPress={() => void Linking.openURL(mapsQueryUrl(coord))}>
                    <Text style={{ color: accent, fontWeight: '600' }}>Google Maps</Text>
                  </Pressable>
                ) : null}
              </View>
            </View>
          )}
        />
      )}
    </SafeAreaView>
  );
}
