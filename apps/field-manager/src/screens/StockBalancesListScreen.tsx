import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';
import { colors, formatHttpError, spacing, typography } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { ManagerListToolbar } from '../components/ManagerListToolbar';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

type Row = {
  id?: string;
  product_name?: string;
  warehouse_name?: string;
  quantity?: number;
  sku?: string | null;
};

export function StockBalancesListScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'StockBalancesList'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadStockBalances } = useManagerSession();
  const accent = colors.primary;

  const [rows, setRows] = useState<Row[]>([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  const fetchRows = useCallback(async () => {
    const data = await loadStockBalances();
    setRows(data as Row[]);
  }, [loadStockBalances]);

  useEffect(() => {
    setLoading(true);
    void fetchRows()
      .catch((reason) => setError(formatHttpError(reason, 'Não foi possível carregar estoque.')))
      .finally(() => setLoading(false));
  }, [fetchRows]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) {
      return rows;
    }
    return rows.filter(
      (row) =>
        (row.product_name ?? '').toLowerCase().includes(q) ||
        (row.sku ?? '').toLowerCase().includes(q) ||
        (row.warehouse_name ?? '').toLowerCase().includes(q),
    );
  }, [rows, search]);

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader
        title={route.params.title ?? 'Estoque'}
        subtitle="Posição por produto e depósito"
        onBack={() => navigation.goBack()}
        accent={accent}
      />
      <ManagerListToolbar search={search} onSearchChange={setSearch} placeholder="Produto, SKU ou depósito…" />
      {error ? <Text style={{ ...typography.body, color: colors.danger, paddingHorizontal: spacing.md }}>{error}</Text> : null}
      <FlatList
        data={filtered}
        keyExtractor={(item, index) => item.id ?? `${item.sku}-${index}`}
        contentContainerStyle={{ padding: spacing.md, paddingTop: 0, paddingBottom: tabBarContentPaddingBottom, flexGrow: 1 }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void fetchRows().finally(() => setRefreshing(false));
            }}
            tintColor={accent}
          />
        }
        ListHeaderComponent={loading ? <VisitListSkeleton rows={3} /> : null}
        ListEmptyComponent={!loading ? <EmptyState title="Sem saldos" subtitle="Nenhum item corresponde à busca." /> : null}
        renderItem={({ item }) => (
          <GlassListCard style={{ marginBottom: spacing.sm }}>
            <View style={{ flexDirection: 'row', gap: spacing.sm }}>
              <View
                style={{
                  width: 36,
                  height: 36,
                  borderRadius: 10,
                  backgroundColor: colors.accentSoft,
                  alignItems: 'center',
                  justifyContent: 'center',
                }}
              >
                <FontAwesome6 name="boxes-stacked" size={14} color={accent} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={{ ...typography.subtitle }} numberOfLines={1}>
                  {item.product_name ?? item.sku ?? 'Produto'}
                </Text>
                {item.sku ? <Text style={{ ...typography.caption, color: colors.textMuted }}>SKU {item.sku}</Text> : null}
                <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 2 }}>{item.warehouse_name ?? 'Depósito'}</Text>
                <Text style={{ ...typography.subtitle, color: accent, marginTop: spacing.xs }}>Saldo: {item.quantity ?? 0}</Text>
              </View>
            </View>
          </GlassListCard>
        )}
      />
    </ScreenScaffold>
  );
}
