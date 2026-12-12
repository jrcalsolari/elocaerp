import { useNavigation } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Text } from 'react-native';
import { fieldExpenseStatusLabel, formatHttpError, formatRecordDate, serviceOrderLabel } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { FieldStackScaffold } from '../../../field-shared/components/FieldStackScaffold';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { colors, spacing, typography } from '../../../field-shared/theme/tokens';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { MenuStackParamList } from '../navigation/types';

type ExpenseRow = {
  id: string;
  amount: number;
  description?: string | null;
  status?: string;
  service_order_number?: string | null;
  created_at?: string | null;
};

function money(amount: number): string {
  return amount.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

export function TeamExpensesScreen() {
  const navigation = useNavigation<NativeStackNavigationProp<MenuStackParamList>>();
  const { loadTeamExpenses } = useManagerSession();
  const [items, setItems] = useState<ExpenseRow[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  const refresh = useCallback(async () => {
    setError('');
    try {
      setItems(await loadTeamExpenses());
    } catch (err) {
      setItems([]);
      setError(formatHttpError(err, 'Não foi possível carregar as despesas.'));
    } finally {
      setLoading(false);
    }
  }, [loadTeamExpenses]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  const total = useMemo(() => items.reduce((sum, item) => sum + Number(item.amount || 0), 0), [items]);

  return (
    <FieldStackScaffold
      title="Despesas"
      subtitle="Lançamentos recentes da equipe"
      onBack={() => navigation.goBack()}
      backLabel="Menu"
      accentColor={colors.primary}
      metrics={[{ icon: 'wallet', label: 'Total listado', value: items.length, displayOverride: money(total) }]}
    >
      <FlatList
        data={items}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingBottom: spacing.xxl, flexGrow: 1 }}
        ListHeaderComponent={error ? <Text style={{ ...typography.body, color: colors.danger, marginBottom: spacing.sm }}>{error}</Text> : null}
        ListEmptyComponent={
          loading ? null : <EmptyState title="Nenhuma despesa" message="A equipe ainda não lançou despesas." icon="wallet" />
        }
        renderItem={({ item }) => (
          <GlassListCard>
            <Text style={typography.subtitle}>{money(Number(item.amount))}</Text>
            <Text style={{ ...typography.body, marginTop: 4 }} numberOfLines={2}>
              {item.description?.trim() || 'Sem descrição'}
            </Text>
            <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 4 }}>
              {serviceOrderLabel(item.service_order_number)}
              {item.created_at ? ` · ${formatRecordDate(item.created_at)}` : ''}
              {' · '}
              {fieldExpenseStatusLabel(item.status ?? 'submitted')}
            </Text>
          </GlassListCard>
        )}
      />
    </FieldStackScaffold>
  );
}
