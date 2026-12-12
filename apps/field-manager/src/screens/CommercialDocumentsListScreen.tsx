import { useNavigation, useRoute } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native';
import type { RouteProp } from '@react-navigation/native';
import { FontAwesome6 } from '@expo/vector-icons';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';
import type { BottomTabNavigationProp } from '@react-navigation/bottom-tabs';
import { colors, formatHttpError, formatRecordDate, spacing, typography } from '../../../field-shared';
import { EmptyState } from '../../../field-shared/components/EmptyState';
import { GlassListCard } from '../../../field-shared/components/GlassListCard';
import { PressableScale } from '../../../field-shared/components/PressableScale';
import { ScreenScaffold } from '../../../field-shared/components/ScreenScaffold';
import { StackScreenHeader } from '../../../field-shared/components/StackScreenHeader';
import { StatusChip } from '../../../field-shared/components/StatusChip';
import { VisitListSkeleton } from '../../../field-shared/components/Skeleton';
import { tabBarContentPaddingBottom } from '../../../field-shared/navigation/floatingTabBarStyles';
import { ManagerHeaderCreateButton } from '../components/ManagerHeaderCreateButton';
import { ManagerListMetaBar } from '../components/ManagerListMetaBar';
import { ManagerListToolbar } from '../components/ManagerListToolbar';
import { useManagerSession } from '../context/ManagerSessionContext';
import { openCreateForCommercialType } from '../navigation/managerRoutes';
import type { HomeStackParamList, MainTabParamList } from '../navigation/types';

type Row = {
  id: string;
  number?: string | null;
  status_label?: string;
  status_tone?: string;
  total?: number;
  issue_date?: string | null;
  partner_name?: string | null;
  type_label?: string | null;
};

const TYPE_ICONS: Record<string, keyof typeof FontAwesome6.glyphMap> = {
  quotation: 'file-invoice',
  sale: 'cart-shopping',
  rental: 'truck-ramp-box',
  ticket: 'headset',
  service_order: 'screwdriver-wrench',
};

export function CommercialDocumentsListScreen() {
  const route = useRoute<RouteProp<HomeStackParamList, 'CommercialDocumentsList'>>();
  const navigation = useNavigation<NativeStackNavigationProp<HomeStackParamList>>();
  const tabs = navigation.getParent<BottomTabNavigationProp<MainTabParamList>>();
  const { loadCommercialDocuments } = useManagerSession();
  const accent = colors.primary;
  const commercialType = route.params.type;

  const [rows, setRows] = useState<Row[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [search, setSearch] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const handle = setTimeout(() => setDebouncedSearch(search.trim()), 400);
    return () => clearTimeout(handle);
  }, [search]);

  const fetchPage = useCallback(
    async (nextPage: number, mode: 'replace' | 'append') => {
      try {
        const result = await loadCommercialDocuments(commercialType, {
          page: nextPage,
          q: debouncedSearch || undefined,
        });
        setLastPage(result.lastPage);
        setTotal(result.total);
        setPage(nextPage);
        setRows((current) => (mode === 'append' ? [...current, ...(result.data as Row[])] : (result.data as Row[])));
        setError('');
      } catch (reason) {
        setError(formatHttpError(reason, 'Não foi possível carregar a lista.'));
      }
    },
    [commercialType, debouncedSearch, loadCommercialDocuments],
  );

  useEffect(() => {
    setLoading(true);
    void fetchPage(1, 'replace').finally(() => setLoading(false));
  }, [fetchPage]);

  const onRefresh = async () => {
    setRefreshing(true);
    await fetchPage(1, 'replace');
    setRefreshing(false);
  };

  const loadMore = async () => {
    if (loadingMore || page >= lastPage) {
      return;
    }
    setLoadingMore(true);
    await fetchPage(page + 1, 'append');
    setLoadingMore(false);
  };

  const listTotalValue = useMemo(
    () => rows.reduce((sum, row) => sum + Number(row.total ?? 0), 0),
    [rows],
  );

  const canCreate = ['quotation', 'ticket', 'rental', 'sale'].includes(commercialType);
  const icon = TYPE_ICONS[commercialType] ?? 'file-lines';

  return (
    <ScreenScaffold scroll={false} contentStyle={{ paddingHorizontal: 0, paddingTop: 0, flex: 1 }}>
      <StackScreenHeader
        title={route.params.title}
        subtitle="Toque para abrir a ficha completa"
        onBack={() => navigation.goBack()}
        accent={accent}
        trailing={
          canCreate ? (
            <ManagerHeaderCreateButton label="Novo" onPress={() => openCreateForCommercialType(tabs, commercialType)} accentColor={accent} />
          ) : undefined
        }
      />
      <ManagerListToolbar
        search={search}
        onSearchChange={setSearch}
        placeholder="Buscar número, cliente ou observação…"
        onSubmitSearch={() => void fetchPage(1, 'replace')}
      />
      {!loading && rows.length > 0 ? (
        <ManagerListMetaBar
          total={total}
          page={page}
          lastPage={lastPage}
          extra={
            listTotalValue > 0
              ? listTotalValue.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
              : undefined
          }
        />
      ) : null}
      {loading && rows.length === 0 ? (
        <View style={{ padding: spacing.md }}>
          <VisitListSkeleton rows={4} />
        </View>
      ) : null}
      {error ? <Text style={{ ...typography.body, color: colors.danger, paddingHorizontal: spacing.md }}>{error}</Text> : null}
      <FlatList
        data={rows}
        keyExtractor={(item) => item.id}
        contentContainerStyle={{ padding: spacing.md, paddingTop: 0, paddingBottom: tabBarContentPaddingBottom, flexGrow: 1 }}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => void onRefresh()} tintColor={accent} />}
        onEndReached={() => void loadMore()}
        onEndReachedThreshold={0.35}
        ListEmptyComponent={
          !loading ? (
            <EmptyState
              title="Nenhum documento"
              subtitle={debouncedSearch ? 'Tente outro termo de busca.' : 'Use Novo para registrar pelo celular.'}
            />
          ) : null
        }
        renderItem={({ item }) => (
          <PressableScale
            onPress={() => navigation.navigate('CommercialDocumentDetail', { id: item.id, title: item.number ?? route.params.title })}
            style={{ marginBottom: spacing.sm }}
          >
            <GlassListCard>
              <View style={{ flexDirection: 'row', gap: spacing.sm, alignItems: 'flex-start' }}>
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
                  <FontAwesome6 name={icon} size={15} color={accent} />
                </View>
                <View style={{ flex: 1, minWidth: 0 }}>
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
                    <Text style={{ ...typography.subtitle, flex: 1 }} numberOfLines={1}>
                      {item.number ?? 'Sem número'}
                    </Text>
                    {item.status_label ? <StatusChip label={item.status_label} tone={item.status_tone} /> : null}
                  </View>
                  {item.partner_name ? (
                    <Text style={{ ...typography.caption, color: colors.textSecondary, marginTop: 4 }} numberOfLines={1}>
                      {item.partner_name}
                    </Text>
                  ) : null}
                  <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginTop: spacing.xs, alignItems: 'center' }}>
                    <Text style={{ ...typography.caption, color: colors.textMuted }}>{formatRecordDate(item.issue_date)}</Text>
                    {item.total != null ? (
                      <Text style={{ ...typography.subtitle, color: accent, fontSize: 15 }}>
                        {Number(item.total).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}
                      </Text>
                    ) : null}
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
