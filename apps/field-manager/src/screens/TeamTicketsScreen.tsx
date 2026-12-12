import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { FlatList, Text } from 'react-native';
import { formatHttpError } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { MenuStackParamList } from '../navigation/types';

type TicketRow = {
  id: string;
  number?: string | null;
  subject?: string | null;
  customer_name?: string | null;
  status_label?: string | null;
  priority_label?: string | null;
};

export function TeamTicketsScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { loadTeamTickets } = useManagerSession();
  const [items, setItems] = useState<TicketRow[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    setError('');
    try {
      setItems(await loadTeamTickets());
    } catch (err) {
      setItems([]);
      setError(formatHttpError(err, 'Não foi possível carregar os chamados.'));
    } finally {
      setLoading(false);
    }
  }, [loadTeamTickets]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  return (
    <FieldStackScaffold
      title="Chamados"
      subtitle="Abertos no atendimento"
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={colors.primary}
      metrics={[{ icon: 'ticket', label: 'Abertos', value: items.length }]}
    >
      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl, flexGrow: 1 }}
        ListHeaderComponent={error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.sm }}>{error}</Text> : null}
        ListEmptyComponent={
          loading ? null : (
            <EmptyState
              title="Nenhum chamado aberto"
              message="Quando o módulo de chamados estiver ativo, os tickets em aberto aparecem aqui."
              icon="ticket"
            />
          )
        }
        renderItem={({ item }) => (
          <GlassListCard>
            <Text style={typography.subtitle}>{item.subject?.trim() || item.number || 'Chamado'}</Text>
            <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 4 }}>
              {[item.number, item.customer_name, item.priority_label, item.status_label].filter(Boolean).join(' · ')}
            </Text>
          </GlassListCard>
        )}
      />
    </FieldStackScaffold>
  );
}
