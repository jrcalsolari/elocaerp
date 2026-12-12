import { useCallback, useEffect, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, Text, View } from 'react-native';
import { useNavigation } from '@react-navigation/native';
import type { NavigationProp } from '@react-navigation/native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { formatAgendaDayLabel, todayIsoDate } from '../../../field-shared/agenda';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { VisitBookingRow } from '../../../field-shared/components/VisitBookingRow';
import type { VisitListItem } from '../../../field-shared/components/VisitCard';
import { fieldPendingStatusLabel, serviceOrderLabel } from '../../../field-shared/fieldStatusCatalog';
import { formatScheduled } from '../../../field-shared/fieldVisitUi';
import { parseAppDateTime } from '../../../field-shared/parseAppDateTime';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';
import type { MainTabParamList } from '../navigation/types';

type VisitRow = {
  id: string;
  status: string;
  scheduled_at?: string | null;
  service_order_number?: string | null;
  activity_type?: string | null;
  activity_color?: string | null;
  client_name?: string | null;
  address_label?: string | null;
  latitude?: number | null;
  longitude?: number | null;
};

type PendingRow = {
  id: string;
  field_visit_id?: string | null;
  title?: string | null;
  description?: string | null;
  status?: string | null;
  due_at?: string | null;
  service_order_number?: string | null;
  visit_sequence?: number | null;
};

function localDateKey(iso?: string | null): string {
  const date = parseAppDateTime(iso);
  if (!date) {
    return '';
  }
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
}

function toVisitCard(row: VisitRow): VisitListItem {
  return {
    id: row.id,
    status: row.status,
    scheduled_at: row.scheduled_at,
    service_order: row.service_order_number ? { number: row.service_order_number } : null,
    client_name: row.client_name,
    activity_type: row.activity_type ? { name: row.activity_type, color: row.activity_color } : null,
    address_label: row.address_label,
    latitude: row.latitude,
    longitude: row.longitude,
  };
}

function SectionLabel({ children }: { children: string }) {
  return (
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
      {children}
    </Text>
  );
}

function QuietEmpty({ message }: { message: string }) {
  return (
    <Text style={{ ...typography.body, color: colors.textSecondary, marginBottom: spacing.md }}>{message}</Text>
  );
}

export function PendingTasksScreen({ onBack }: { onBack: () => void }) {
  const { client, bootstrap, openVisit } = useFieldSession();
  const navigation = useNavigation();
  const insets = useSafeAreaInsets();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');
  const [visits, setVisits] = useState<VisitRow[]>([]);
  const [pendings, setPendings] = useState<PendingRow[]>([]);

  const load = useCallback(async (mode: 'initial' | 'refresh' = 'initial') => {
    if (mode === 'refresh') {
      setRefreshing(true);
    } else {
      setLoading(true);
    }
    setError('');
    try {
      const { data } = await client.get<{
        data: { visits: VisitRow[]; pendings: PendingRow[] };
      }>('/field/mobile/pending-tasks');
      setVisits(data.data?.visits ?? []);
      setPendings(data.data?.pendings ?? []);
    } catch {
      setError('Não foi possível carregar as tarefas.');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [client]);

  useEffect(() => {
    void load();
  }, [load]);

  const groups = useMemo(() => {
    const buckets = new Map<string, VisitRow[]>();
    for (const visit of visits) {
      const key = localDateKey(visit.scheduled_at) || 'sem-data';
      const rows = buckets.get(key) ?? [];
      rows.push(visit);
      buckets.set(key, rows);
    }
    return [...buckets.entries()];
  }, [visits]);

  const openVisitById = async (visitId: string) => {
    const detail = await openVisit(visitId);
    if (!detail?.data?.id) {
      return;
    }
    navigation.getParent<NavigationProp<MainTabParamList>>()?.navigate('ActivitiesTab', {
      screen: 'VisitDetail',
      params: { initial: detail },
    });
  };

  return (
    <FieldStackScaffold
      title="Tarefas pendentes"
      subtitle="Visitas abertas e pendências"
      onBack={onBack}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'route', label: 'Visitas', value: visits.length },
        { icon: 'clipboard-list', label: 'Pendências', value: pendings.length },
      ]}
    >
      {loading && visits.length === 0 && pendings.length === 0 ? (
        <VisitListSkeleton rows={4} />
      ) : (
        <ScrollView
          contentContainerStyle={{
            paddingHorizontal: spacing.md,
            paddingBottom: spacing.xxl + insets.bottom,
            flexGrow: 1,
          }}
          refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void load('refresh')} tintColor={primary} />}
        >
          {error ? (
            <EmptyState title="Não foi possível carregar" message={error} icon="list-check" />
          ) : visits.length === 0 && pendings.length === 0 ? (
            <EmptyState
              title="Nada pendente"
              message="Quando houver visita em aberto ou pendência registrada, ela aparece aqui."
              icon="list-check"
            />
          ) : (
            <>
              <SectionLabel>Visitas a concluir</SectionLabel>
              {visits.length === 0 ? <QuietEmpty message="Nenhuma visita em aberto." /> : null}
              {groups.map(([day, rows]) => (
                <View key={day}>
                  <Text style={{ ...typography.subtitle, marginBottom: spacing.sm, marginTop: spacing.xs }}>
                    {day === 'sem-data' ? 'Sem agendamento' : formatAgendaDayLabel(day)}
                  </Text>
                  {rows.map((row, index) => (
                    <VisitBookingRow
                      key={row.id}
                      visit={toVisitCard(row)}
                      isNext={day === todayIsoDate() && index === 0 && row.status !== 'impeded'}
                      isLast={index === rows.length - 1}
                      onPress={() => void openVisitById(row.id)}
                    />
                  ))}
                </View>
              ))}

              <SectionLabel>Pendências em aberto</SectionLabel>
              {pendings.length === 0 ? <QuietEmpty message="Nenhuma pendência registrada." /> : null}
              {pendings.map((item) => (
                <GlassListCard key={item.id}>
                  <Text style={typography.title}>{item.title ?? 'Pendência'}</Text>
                  <Text style={{ ...typography.caption, marginTop: spacing.xs, color: colors.textSecondary }}>
                    {serviceOrderLabel(item.service_order_number)}
                    {item.visit_sequence != null ? ` · Visita #${item.visit_sequence}` : ''}
                    {item.due_at ? ` · ${formatScheduled(item.due_at)}` : ''}
                  </Text>
                  {item.description ? (
                    <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary }} numberOfLines={3}>
                      {item.description}
                    </Text>
                  ) : null}
                  {item.status ? (
                    <View
                      style={{
                        alignSelf: 'flex-start',
                        marginTop: spacing.sm,
                        paddingHorizontal: 10,
                        paddingVertical: 4,
                        borderRadius: radius.pill,
                        backgroundColor: colors.surfaceMuted,
                      }}
                    >
                      <Text style={{ ...typography.caption, fontWeight: '600' }}>{fieldPendingStatusLabel(item.status)}</Text>
                    </View>
                  ) : null}
                </GlassListCard>
              ))}
            </>
          )}
        </ScrollView>
      )}
    </FieldStackScaffold>
  );
}
