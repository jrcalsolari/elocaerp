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
  visitStatusLabel,
  sortVisitsForRoute,
  stopNumberForVisit,
  type VisitListItem,
} from '../../../field-shared';
import { Button } from '../../../field-shared/components/Button';
import { buttonIcons } from '../../../field-shared/icons';
import { useFieldSession } from '../context/FieldSessionContext';
import type { ActivitiesStackParamList, MainTabParamList } from '../navigation/types';

type MapNavigation = CompositeNavigationProp<
  BottomTabNavigationProp<MainTabParamList, 'MapTab'>,
  NativeStackNavigationProp<ActivitiesStackParamList>
>;

export function MapTabScreen() {
  const navigation = useNavigation<MapNavigation>();
  const { bootstrap, openVisit, sendCurrentGps, client } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;

  const [date, setDate] = useState(todayIsoDate());
  const [visits, setVisits] = useState<VisitListItem[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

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
      setError(formatHttpError(err, 'Não foi possível carregar visitas.'));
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
  const withoutCoords = visits.length - mappable.length;

  const openVisitDetail = async (visitId: string) => {
    const detail = await openVisit(visitId);
    if (detail) {
      navigation.navigate('ActivitiesTab', {
        screen: 'VisitDetail',
        params: { initial: detail },
      });
    }
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.background }} edges={['bottom']}>
      <View style={{ paddingHorizontal: spacing.md, paddingTop: spacing.md }}>
        <View style={{ flexDirection: 'row', alignItems: 'center' }}>
          <Pressable
            onPress={() => setDate((d) => shiftIsoDate(d, -1))}
            style={{ minWidth: 48, minHeight: 48, justifyContent: 'center', alignItems: 'center' }}
          >
            <FontAwesome6 name="chevron-left" size={18} color={primary} />
          </Pressable>
          <View style={{ flex: 1, alignItems: 'center' }}>
            <Text style={typography.subtitle}>{formatAgendaDayLabel(date)}</Text>
            <Text style={typography.caption}>Versão web — abra endereços no Google Maps</Text>
          </View>
          <Pressable
            onPress={() => setDate((d) => shiftIsoDate(d, 1))}
            style={{ minWidth: 48, minHeight: 48, justifyContent: 'center', alignItems: 'center' }}
          >
            <FontAwesome6 name="chevron-right" size={18} color={primary} />
          </Pressable>
        </View>
        <View style={{ flexDirection: 'row', justifyContent: 'center', gap: spacing.lg, marginTop: spacing.xs }}>
          <Pressable onPress={() => void loadMapVisits()} style={{ minHeight: 44, justifyContent: 'center' }}>
            <Text style={{ color: primary, fontWeight: '600' }}>Atualizar</Text>
          </Pressable>
          <Pressable onPress={() => sendCurrentGps()} style={{ minHeight: 44, justifyContent: 'center' }}>
            <Text style={{ color: primary, fontWeight: '600' }}>Enviar GPS</Text>
          </Pressable>
        </View>
      </View>

      {loading && visits.length === 0 ? (
        <ActivityIndicator style={{ flex: 1 }} color={primary} />
      ) : mappable.length === 0 ? (
        <EmptyState
          title="Sem pontos no mapa"
          message={error ? error : withoutCoords > 0 ? `${withoutCoords} visita(s) sem coordenadas.` : 'Nenhuma visita agendada.'}
        />
      ) : (
        <>
        <View style={{ paddingHorizontal: spacing.md, paddingBottom: spacing.sm }}>
          <Button
            label="Ver rota do dia (lista)"
            variant="warning"
            icon={buttonIcons.route}
            fullWidth
            onPress={() =>
              navigation.navigate('ActivitiesTab', {
                screen: 'DayNavigation',
                params: { date },
              })
            }
          />
        </View>
        <FlatList
          data={mappable}
          keyExtractor={(row) => row.visit.id}
          contentContainerStyle={{ padding: spacing.md }}
          renderItem={({ item: { visit, coord }, index }) => {
            const palette = statusColor(visit.status);
            return (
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
                <Text style={typography.subtitle}>
                  #{stopNumberForVisit(visit, index)} · {visit.service_order?.number ?? 'Visita'}
                </Text>
                <Text style={{ ...typography.caption, marginTop: 4, color: palette.text }}>
                  {visitStatusLabel(visit.status)}
                </Text>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.sm }}>
                  <Pressable onPress={() => void openVisitDetail(visit.id)} style={{ minHeight: 44, justifyContent: 'center' }}>
                    <Text style={{ color: primary, fontWeight: '600' }}>Abrir visita</Text>
                  </Pressable>
                  {coord ? (
                    <Pressable
                      onPress={() => void Linking.openURL(mapsQueryUrl(coord))}
                      style={{ minHeight: 44, justifyContent: 'center' }}
                    >
                      <Text style={{ color: primary, fontWeight: '600' }}>Google Maps</Text>
                    </Pressable>
                  ) : null}
                </View>
              </View>
            );
          }}
        />
        </>
      )}
    </SafeAreaView>
  );
}
