import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';
import { colors, formatHttpError, formatRecordDate, spacing, typography } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { ManagerListMetaBar } from '../components/ManagerListMetaBar';
import { ManagerListToolbar } from '../components/ManagerListToolbar';
import { useManagerSession } from '../context/ManagerSessionContext';
import type { HomeStackParamList } from '../navigation/types';

type Row = {
  id: string;
  description?: string | null;
  due_date?: string | null;
  amount?: number;
  status_label?: string;
  status_tone?: string;
  partner_name?: string | null;
};

export function FinancialTitlesListScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'FinancialTitlesList'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const { loadFinancialTitles } = useManagerSession();
  const accent = colors.primary;
  const isReceivable = route.params.type === 'receivable';

  const [rows, setRows] = useState<Row[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const handle = setTimeout(() => setDebouncedSearch(search.trim()), 400);
    return () => clearTimeout(handle);
  }, [search]);

  const fetchRows = useCallback(
    async (nextPage: number, mode: 'replace' | 'append') => {
      const result = await loadFinancialTitles(route.params.type, {
        page: nextPage,
        q: debouncedSearch || undefined,
      });
      setLastPage(result.lastPage);
      setTotal(result.total);
      setPage(nextPage);
      setRows((current) => (mode === 'append' ? [...current, ...(result.data as Row[])] : (result.data as Row[])));
    },
    [debouncedSearch, loadFinancialTitles, route.params.type],
  );

  useEffect(() => {
    setLoading(true);
    setError('');
    void fetchRows(1, 'replace')
      .catch((reason) => setError(formatHttpError(reason, 'Não foi possível carregar títulos.')))
      .finally(() => setLoading(false));
  }, [fetchRows]);

  const pageSum = useMemo(() => rows.reduce((sum, row) => sum + Number(row.amount ?? 0), 0), [rows]);

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader
        title={route.params.title}
        subtitle="Somente consulta — baixas no ERP web"
        onBack={() => navigation.goBack()}
        accent={accent}
      />
      <ManagerListToolbar search={search} onSearchChange={setSearch} placeholder="Descrição, parceiro ou valor…" />
      {!loading && rows.length > 0 ? (
        <ManagerListMetaBar
          total={total}
          page={page}
          lastPage={lastPage}
          extra={pageSum.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
        />
      ) : null}
      {error ? <Text style={{ ...typography.body, color: colors.danger, paddingHorizontal: spacing.md }}>{error}</Text> : null}
      <FlatList
        data={rows}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingTop: 0, paddingBottom: tabBarContentPaddingBottom, flexGrow: 1 }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => {
              setRefreshing(true);
              void fetchRows(1, 'replace').finally(() => setRefreshing(false));
            }}
            tintColor={accent}
          />
        }
        onEndReached={() => {
          if (page < lastPage) {
            void fetchRows(page + 1, 'append');
          }
        }}
        onEndReachedThreshold={0.35}
        ListHeaderComponent={loading ? <VisitListSkeleton rows={3} /> : null}
        ListEmptyComponent={!loading ? <EmptyState title="Nenhum título" /> : null}
        renderItem={({ item }) => (
          <PressableScale
            onPress={() => navigation.navigate('FinancialTitleDetail', { id: item.id, title: item.description ?? route.params.title })}
            style={{ marginBottom: spacing.sm }}
          >
            <GlassListCard>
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
                  <FontAwesome6 name={isReceivable ? 'arrow-down' : 'arrow-up'} size={14} color={accent} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={{ ...typography.subtitle }} numberOfLines={2}>
                    {item.description ?? item.partner_name ?? 'Título'}
                  </Text>
                  <Text style={{ ...typography.caption, color: colors.textMuted, marginTop: 4 }}>
                    Venc.: {formatRecordDate(item.due_date)}
                    {item.partner_name ? ` · ${item.partner_name}` : ''}
                  </Text>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: spacing.xs }}>
                    <Text style={{ ...typography.subtitle, color: accent }}>
                      {Number(item.amount ?? 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                    </Text>
                    {item.status_label ? <StatusChip label={item.status_label} tone={item.status_tone} /> : null}
                  </View>
                </View>
              </View>
            </GlassListCard>
          </PressableScale>
        )}
      />
    </ScreenScaffold>
  );
}
