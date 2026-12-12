import { useEffect, useMemo, useState } from 'react';
import type { AxiosInstance } from 'axios';
import { FlatList, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FadeInUp } from '../../../field-shared/components/FadeInUp';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { formatScheduled } from '../../../field-shared/fieldVisitUi';
import { colors, radius, spacing, typography } from '../../../field-shared/theme/tokens';
import { useFieldSession } from '../context/FieldSessionContext';

type Row = {
  id: string;
  number?: string;
  status?: string;
  status_label?: string;
  subject?: string | null;
  description?: string | null;
  customer_name?: string | null;
  requester_email?: string | null;
  priority?: string | null;
  priority_label?: string | null;
  category_label?: string | null;
  channel_label?: string | null;
  updated_at?: string | null;
};

type Props = { client: AxiosInstance; onBack: () => void };

function Pill({ label, tone = 'muted' }: { label: string; tone?: 'accent' | 'warning' | 'muted' }) {
  const backgroundColor = tone === 'warning' ? '#FEF3C7' : tone === 'accent' ? colors.accentSoft : colors.surfaceMuted;
  const color = tone === 'warning' ? colors.warning : tone === 'accent' ? colors.primary : colors.textSecondary;
  return (
    <View style={{ backgroundColor, paddingHorizontal: 10, paddingVertical: 4, borderRadius: radius.pill }}>
      <Text style={{ ...typography.caption, fontWeight: '600', color }}>{label}</Text>
    </View>
  );
}

function priorityTone(priority?: string | null): 'warning' | 'muted' {
  return priority === 'critical' || priority === 'high' ? 'warning' : 'muted';
}

export function TicketsScreen({ client, onBack }: Props) {
  const { bootstrap } = useFieldSession();
  const primary = bootstrap?.theme?.primary ?? colors.primary;
  const insets = useSafeAreaInsets();
  const [rows, setRows] = useState<Row[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    void (async () => {
      try {
        const { data } = await client.get<{ data: Row[] }>('/field/mobile/tickets');
        setRows(data.data ?? []);
      } catch {
        setError('Não foi possível carregar os chamados.');
      } finally {
        setLoading(false);
      }
    })();
  }, [client]);

  const urgent = useMemo(
    () => rows.filter((row) => row.priority === 'critical' || row.priority === 'high').length,
    [rows],
  );

  return (
    <FieldStackScaffold
      title="Chamados"
      subtitle="Em aberto"
      onBack={onBack}
      backLabel="Menu"
      accentColor={primary}
      metrics={[
        { icon: 'ticket', label: 'Abertos', value: rows.length },
        { icon: 'bolt', label: 'Prioridade alta', value: urgent },
      ]}
    >
      {loading ? (
        <VisitListSkeleton rows={4} />
      ) : (
        <FlatList
          data={rows}
          keyExtractor={(row) => row.id}
          contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl + insets.bottom, flexGrow: 1 }}
          ListEmptyComponent={
            <EmptyState
              title={error || 'Nenhum chamado aberto'}
              message={error ? 'Puxe a lista de novo em instantes.' : 'Quando um chamado entrar, ele aparece aqui com cliente e prioridade.'}
              icon="ticket"
            />
          }
          renderItem={({ item, index }) => (
            <FadeInUp delay={index * 28}>
              <GlassListCard>
                <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: spacing.sm }}>
                  <Text style={typography.timeHero}>{item.number ?? 'Chamado'}</Text>
                  {item.status_label ? <Pill label={item.status_label} tone="accent" /> : null}
                </View>
                <Text style={{ ...typography.subtitle, marginTop: spacing.sm }}>{item.subject || 'Sem assunto'}</Text>
                {item.customer_name ? (
                  <Text style={{ ...typography.body, marginTop: spacing.xs, color: colors.textSecondary }}>{item.customer_name}</Text>
                ) : null}
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: spacing.sm }}>
                  {item.priority_label ? <Pill label={item.priority_label} tone={priorityTone(item.priority)} /> : null}
                  {item.category_label ? <Pill label={item.category_label} /> : null}
                  {item.channel_label ? <Pill label={item.channel_label} /> : null}
                </View>
                {item.description ? (
                  <Text style={{ ...typography.body, marginTop: spacing.sm, color: colors.textSecondary }} numberOfLines={3}>
                    {item.description}
                  </Text>
                ) : null}
                <Text style={{ ...typography.caption, marginTop: spacing.sm, color: colors.textMuted }}>
                  {[item.requester_email, item.updated_at ? formatScheduled(item.updated_at) : ''].filter(Boolean).join(' · ')}
                </Text>
              </GlassListCard>
            </FadeInUp>
          )}
        />
      )}
    </FieldStackScaffold>
  );
}
