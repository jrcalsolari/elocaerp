import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useState } from 'react';
import { FlatList, Text } from 'react-native';
import { fieldPendingStatusLabel, formatHttpError, serviceOrderLabel } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { MenuStackParamList } from '../navigation/types';

type PendingRow = {
  id: string;
  title: string;
  status?: string;
  service_order_number?: string | null;
  visit_sequence?: number | null;
};

export function TeamPendingsScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { loadTeamPendings } = useManagerSession();
  const [items, setItems] = useState<PendingRow[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    setError('');
    try {
      setItems(await loadTeamPendings());
    } catch (err) {
      setItems([]);
      setError(formatHttpError(err, 'Não foi possível carregar as pendências.'));
    } finally {
      setLoading(false);
    }
  }, [loadTeamPendings]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const openCount = items.filter((item) => (item.status ?? 'open') === 'open').length;

  return (
    <FieldStackScaffold
      title="Pendências"
      subtitle="Itens em aberto na equipe"
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={colors.primary}
      metrics={[{ icon: 'clipboard-list', label: 'Em aberto', value: openCount }]}
    >
      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl, flexGrow: 1 }}
        ListHeaderComponent={error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.sm }}>{error}</Text> : null}
        ListEmptyComponent={
          loading ? null : <EmptyState title="Nenhuma pendência" message="A equipe não tem pendências registradas." icon="clipboard-list" />
        }
        renderItem={({ item }) => (
          <GlassListCard>
            <Text style={typography.subtitle}>{item.title}</Text>
            <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 4 }}>
              {serviceOrderLabel(item.service_order_number)}
              {item.visit_sequence ? ` · visita ${item.visit_sequence}` : ''}
              {' · '}
              {fieldPendingStatusLabel(item.status ?? 'open')}
            </Text>
          </GlassListCard>
        )}
      />
    </FieldStackScaffold>
  );
}
